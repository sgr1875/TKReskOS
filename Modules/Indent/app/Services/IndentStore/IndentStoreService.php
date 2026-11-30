<?php

namespace Modules\Indent\Services\IndentStore;

use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Modules\Indent\Support\UnitConversion;
use Modules\Inventory\Models\Unit;
use Illuminate\Support\Collection;
use Modules\Indent\Events\IndentStatusChanged;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Branch\Models\Branch;
use Modules\Indent\Enums\IndentItemStatus;
use Modules\Indent\Enums\IndentStatus;
use Modules\Indent\Models\Indent;
use Modules\Indent\Models\IndentItem;
use Modules\Inventory\Data\StockMovementData;
use Modules\Inventory\Enums\StockMovementType;
use Modules\Inventory\Models\Ingredient;
use Modules\Inventory\Services\FrozenCurrencyRate\FrozenCurrencyRate;
use Modules\Inventory\Services\StockMovement\StockMovementServiceInterface;
use Modules\User\Models\User;

/**
 * Stores-first issue. Stock is reserved when an indent is finally approved, issued by the store against
 * that reservation, then confirmed by the department. Every quantity change to stock goes through
 * the stock movement service; this service never writes ingredient balances itself.
 *
 * Stock is one balance per branch and item, so reservations are checked against the branch balance
 * minus what other open indents still hold.
 */
class IndentStoreService
{
    /** Indent states in which stock is still held for issue. */
    private const OPEN_STATES = [IndentStatus::StoreQueue, IndentStatus::PartiallyIssued];

    public function __construct(
        protected StockMovementServiceInterface $stockMovements,
    ) {}

    /**
     * Reserve stock for every approved line. Called once, when the last approval level signs off.
     * Each line gets what is available now; the rest is recorded as short.
     */
    public function reserve(Indent $indent): void
    {
        $indent->loadMissing('items');

        foreach ($indent->items->sortBy('ingredient_id') as $item) {
            $approved = BigDecimal::of((string) ($item->approved_qty ?? 0));

            if ($approved->isLessThanOrEqualTo(BigDecimal::zero())) {
                continue;
            }

            $ingredient = $this->lockIngredient((int) $item->ingredient_id);
            $available = $this->lineAvailable($indent, $ingredient, $item);
            $reserved = $approved->isGreaterThan($available) ? $available : $approved;

            $item->update([
                'reserved_qty' => $this->scaled($reserved),
                'short_qty' => $this->scaled($approved->minus($reserved)),
            ]);
        }

        $this->refreshStatus($indent->fresh('items'));
    }

    /**
     * Issue stock from the store for the given lines. Each line is capped at what is reserved for it.
     *
     * @param  array<int, array{item_id: int, quantity: int|string|float}>  $lines
     */
    public function issue(int $id, array $lines, User $actor): Indent
    {
        return DB::transaction(function () use ($id, $lines, $actor) {
            $indent = $this->lock($id);
            $this->assertOpen($indent);
            $this->topUpShortLines($indent);

            foreach ($this->validLines($indent, $lines) as $line) {
                $item = $line['item'];
                $quantity = $line['quantity'];
                $outstanding = BigDecimal::of((string) $item->reserved_qty)->minus((string) $item->issued_qty);

                if ($quantity->isGreaterThan($outstanding)) {
                    throw ValidationException::withMessages(['lines' => "Only {$outstanding} is reserved for {$item->ingredient?->name}."]);
                }

                $ingredient = $this->lockIngredient((int) $item->ingredient_id);

                $stockQty = $quantity->multipliedBy($this->factorFor($item, $ingredient));

                if (BigDecimal::of($ingredient->getRawOriginal('current_stock'))->isLessThan($stockQty)) {
                    throw ValidationException::withMessages(['lines' => "Not enough {$item->ingredient?->name} in stock to issue."]);
                }

                $issuedAfter = BigDecimal::of((string) $item->issued_qty)->plus($quantity);

                $this->stockMovements->record(new StockMovementData(
                    branchId: (int) $indent->branch_id,
                    ingredientId: (int) $item->ingredient_id,
                    type: StockMovementType::IndentIssue,
                    quantity: $this->scaled($stockQty),
                    sourceType: 'indent_item',
                    sourceId: $item->id,
                    idempotencyKey: "indent-issue:{$item->id}:{$issuedAfter}",
                    occurredAt: now(),
                    currencyRate: FrozenCurrencyRate::for($this->currency((int) $indent->branch_id)),
                    unitId: $ingredient->unit_id,
                    note: "Issued against {$indent->number}",
                ));

                $item->update(['issued_qty' => $this->scaled($issuedAfter)]);
            }

            $this->refreshStatus($indent->fresh('items'));

            return $this->reload($indent);
        });
    }

    /**
     * Stop issuing: whatever is reserved but not yet issued becomes short and leaves the queue.
     */
    public function closeShort(int $id, User $actor): Indent
    {
        return DB::transaction(function () use ($id, $actor) {
            $indent = $this->lock($id);
            $this->assertOpen($indent);

            foreach ($indent->items as $item) {
                $remaining = BigDecimal::of((string) $item->reserved_qty)->minus((string) $item->issued_qty);

                if ($remaining->isGreaterThan(BigDecimal::zero())) {
                    $item->update([
                        'reserved_qty' => $item->issued_qty,
                        'short_qty' => $this->scaled(BigDecimal::of((string) $item->short_qty)->plus($remaining)),
                    ]);
                }
            }

            $this->refreshStatus($indent->fresh('items'), closing: true);

            return $this->reload($indent);
        });
    }

    /**
     * Requester confirms what arrived. Quantities cannot exceed what was issued and not yet resolved.
     *
     * @param  array<int, array{item_id: int, quantity: int|string|float}>  $lines
     */
    public function receive(int $id, array $lines, User $actor): Indent
    {
        return DB::transaction(function () use ($id, $lines, $actor) {
            $indent = $this->lock($id);
            $this->assertRequester($indent, $actor);
            $this->assertReceivable($indent);

            foreach ($this->validLines($indent, $lines) as $line) {
                $item = $line['item'];
                $open = $this->unresolved($item);

                if ($line['quantity']->isGreaterThan($open)) {
                    throw ValidationException::withMessages(['lines' => "Only {$open} of {$item->ingredient?->name} is waiting to be received."]);
                }

                $item->update(['received_qty' => $this->scaled(BigDecimal::of((string) $item->received_qty)->plus($line['quantity']))]);
            }

            $this->refreshStatus($indent->fresh('items'));

            return $this->reload($indent);
        });
    }

    /**
     * Requester sends unused stock back to the store. Stock goes back onto the branch balance.
     *
     * @param  array<int, array{item_id: int, quantity: int|string|float}>  $lines
     */
    public function returnUnused(int $id, array $lines, User $actor): Indent
    {
        return DB::transaction(function () use ($id, $lines, $actor) {
            $indent = $this->lock($id);
            $this->assertRequester($indent, $actor);
            $this->assertReceivable($indent);

            foreach ($this->validLines($indent, $lines) as $line) {
                $item = $line['item'];
                $open = $this->unresolved($item);

                if ($line['quantity']->isGreaterThan($open)) {
                    throw ValidationException::withMessages(['lines' => "Only {$open} of {$item->ingredient?->name} can be returned."]);
                }

                $returnedAfter = BigDecimal::of((string) $item->returned_qty)->plus($line['quantity']);
                $ingredient = $this->lockIngredient((int) $item->ingredient_id);

                $this->stockMovements->record(new StockMovementData(
                    branchId: (int) $indent->branch_id,
                    ingredientId: (int) $ingredient->id,
                    type: StockMovementType::IndentReturn,
                    quantity: $this->scaled($line['quantity']->multipliedBy($this->factorFor($item, $ingredient))),
                    sourceType: 'indent_item',
                    sourceId: $item->id,
                    idempotencyKey: "indent-return:{$item->id}:{$returnedAfter}",
                    occurredAt: now(),
                    currencyRate: FrozenCurrencyRate::for($this->currency((int) $indent->branch_id)),
                    unitId: $ingredient->unit_id,
                    note: "Returned from {$indent->number}",
                ));

                $item->update(['returned_qty' => $this->scaled($returnedAfter)]);
            }

            $this->refreshStatus($indent->fresh('items'));

            return $this->reload($indent);
        });
    }

    /**
     * Indents waiting on the store, with their lines.
     *
     * @return Collection<int, Indent>
     */
    public function queue(int $branchId): Collection
    {
        return Indent::query()
            ->with(['department:id,name,code', 'items.ingredient:id,name,unit_id', 'items.unit:id,name,symbol'])
            ->where('branch_id', $branchId)
            ->whereIn('status', array_map(fn (IndentStatus $status) => $status->value, self::OPEN_STATES))
            ->orderBy('required_at')
            ->get();
    }

    /**
     * Items that could not be reserved or issued, summed per ingredient. These need purchasing.
     *
     * @return Collection<int, array{ingredient_id: int, name: string, short_qty: string, indents: int}>
     */
    public function shortages(int $branchId): Collection
    {
        return IndentItem::query()
            ->with('ingredient')
            ->whereHas('indent', fn ($query) => $query->where('branch_id', $branchId))
            ->where('short_qty', '>', 0)
            ->get()
            ->groupBy('ingredient_id')
            ->map(fn (Collection $items) => [
                'ingredient_id' => (int) $items->first()->ingredient_id,
                'name' => (string) $items->first()->ingredient?->name,
                'short_qty' => $this->scaled($items->reduce(
                    fn (BigDecimal $total, IndentItem $item) => $total->plus((string) $item->short_qty),
                    BigDecimal::zero(),
                )),
                'indents' => $items->count(),
            ])
            ->values();
    }

    /**
     * Work out the indent status from its lines. Issue phase first, then receipt.
     */
    private function refreshStatus(Indent $indent, bool $closing = false): void
    {
        $items = $indent->items->filter(fn (IndentItem $item) => BigDecimal::of((string) ($item->approved_qty ?? 0))->isGreaterThan(BigDecimal::zero()));

        if ($items->isEmpty()) {
            return;
        }

        $issuePending = $items->contains(fn (IndentItem $item) => $this->outstanding($item)->isGreaterThan(BigDecimal::zero()));
        $totalIssued = $items->reduce(fn (BigDecimal $t, IndentItem $i) => $t->plus((string) $i->issued_qty), BigDecimal::zero());
        $anyShort = $items->contains(fn (IndentItem $item) => BigDecimal::of((string) $item->short_qty)->isGreaterThan(BigDecimal::zero()));

        if ($issuePending) {
            $status = $totalIssued->isGreaterThan(BigDecimal::zero()) ? IndentStatus::PartiallyIssued : IndentStatus::StoreQueue;
        } elseif ($totalIssued->isZero()) {
            // Nothing issued yet: wait in the queue for stock, unless the store closed the indent.
            $status = $closing ? IndentStatus::ShortIssued : IndentStatus::StoreQueue;
        } elseif ($items->every(fn (IndentItem $item) => $this->unresolved($item)->isZero())) {
            $status = IndentStatus::Received;
        } elseif ($items->contains(fn (IndentItem $item) => BigDecimal::of((string) $item->received_qty)->isGreaterThan(BigDecimal::zero())
            || BigDecimal::of((string) $item->returned_qty)->isGreaterThan(BigDecimal::zero()))) {
            $status = IndentStatus::PartiallyReceived;
        } else {
            $status = $anyShort ? IndentStatus::ShortIssued : IndentStatus::Issued;
        }

        $indent->update(['status' => $status]);
        if ($status === IndentStatus::Issued || $status === IndentStatus::ShortIssued) {
            event(new IndentStatusChanged($indent, 'issued'));
        }

        // Lines that have been fully received or returned are closed.
        $items->each(function (IndentItem $item) {
            if ($this->unresolved($item)->isZero() && BigDecimal::of((string) $item->issued_qty)->isGreaterThan(BigDecimal::zero())) {
                $item->update(['status' => IndentItemStatus::Approved->value]);
            }
        });
    }

    /**
     * Reserved but not yet issued.
     */
    private function outstanding(IndentItem $item): BigDecimal
    {
        return BigDecimal::of((string) $item->reserved_qty)->minus((string) $item->issued_qty);
    }

    /**
     * Issued but not yet received or returned.
     */
    private function unresolved(IndentItem $item): BigDecimal
    {
        return BigDecimal::of((string) $item->issued_qty)
            ->minus((string) $item->received_qty)
            ->minus((string) $item->returned_qty);
    }

    /** Stock units per line unit, e.g. 0.001 for grams on a kg stock item. */
    private function factorFor(IndentItem $item, Ingredient $ingredient): BigDecimal
    {
        $lineUnit = Unit::query()->findOrFail($item->unit_id);
        $stockUnit = Unit::query()->findOrFail($ingredient->unit_id);

        return UnitConversion::factor($lineUnit, $stockUnit);
    }

    /** Free stock expressed in the line's unit, so approved quantities can be reserved. */
    private function lineAvailable(Indent $indent, Ingredient $ingredient, IndentItem $item): BigDecimal
    {
        $stock = $this->available((int) $indent->branch_id, $ingredient, $item->id);

        return $stock->dividedBy($this->factorFor($item, $ingredient), 6, RoundingMode::DOWN);
    }

    /**
     * Lines short at approval reserve whatever stock is free now, so the store can issue them.
     */
    private function topUpShortLines(Indent $indent): void
    {
        $indent->loadMissing('items');

        foreach ($indent->items as $item) {
            $approved = BigDecimal::of((string) ($item->approved_qty ?? 0));
            $reserved = BigDecimal::of((string) $item->reserved_qty);
            $missing = $approved->minus($reserved);

            if ($missing->isLessThanOrEqualTo(BigDecimal::zero())) {
                continue;
            }

            $ingredient = $this->lockIngredient((int) $item->ingredient_id);
            $available = $this->lineAvailable($indent, $ingredient, $item);
            $extra = $missing->isGreaterThan($available) ? $available : $missing;

            if ($extra->isGreaterThan(BigDecimal::zero())) {
                $newReserved = $reserved->plus($extra);
                $item->update([
                    'reserved_qty' => $this->scaled($newReserved),
                    'short_qty' => $this->scaled($approved->minus($newReserved)),
                ]);
            }
        }

        $this->refreshStatus($indent->fresh('items'));
    }

    /**
     * Stock still free for this branch: the balance minus what other open indents hold for this item.
     */
    private function available(int $branchId, Ingredient $ingredient, int $excludeItemId): BigDecimal
    {
        $held = IndentItem::query()
            ->whereKeyNot($excludeItemId)
            ->where('ingredient_id', $ingredient->id)
            ->whereHas('indent', fn ($query) => $query
                ->where('branch_id', $branchId)
                ->whereIn('status', array_map(fn (IndentStatus $status) => $status->value, self::OPEN_STATES)))
            ->get()
            ->reduce(fn (BigDecimal $total, IndentItem $item) => $total->plus($this->outstanding($item)->multipliedBy($this->factorFor($item, $ingredient))), BigDecimal::zero());

        $free = BigDecimal::of($ingredient->getRawOriginal('current_stock'))->minus($held);

        return $free->isGreaterThan(BigDecimal::zero()) ? $free : BigDecimal::zero();
    }

    /**
     * @param  array<int, array{item_id: int, quantity: int|string|float}>  $lines
     * @return list<array{item: IndentItem, quantity: BigDecimal}>
     */
    private function validLines(Indent $indent, array $lines): array
    {
        $clean = [];

        foreach ($lines as $index => $line) {
            $quantity = is_numeric($line['quantity'] ?? null) ? BigDecimal::of((string) $line['quantity']) : BigDecimal::zero();

            if ($quantity->isLessThanOrEqualTo(BigDecimal::zero())) {
                continue;
            }

            $item = $indent->items->firstWhere('id', (int) ($line['item_id'] ?? 0));

            if ($item === null) {
                throw ValidationException::withMessages(["lines.{$index}.item_id" => 'This line is not on the indent.']);
            }

            $clean[] = ['item' => $item, 'quantity' => $quantity];
        }

        if ($clean === []) {
            throw ValidationException::withMessages(['lines' => 'Enter a quantity for at least one line.']);
        }

        return $clean;
    }

    private function assertOpen(Indent $indent): void
    {
        if (! in_array($indent->status, self::OPEN_STATES, true)) {
            throw ValidationException::withMessages(['status' => 'This indent is not waiting on the store.']);
        }
    }

    private function assertReceivable(Indent $indent): void
    {
        $allowed = [IndentStatus::Issued, IndentStatus::ShortIssued, IndentStatus::PartiallyReceived, IndentStatus::PartiallyIssued];

        if (! in_array($indent->status, $allowed, true)) {
            throw ValidationException::withMessages(['status' => 'Nothing has been issued for this indent yet.']);
        }
    }

    private function assertRequester(Indent $indent, User $actor): void
    {
        if ((int) $indent->requested_by !== (int) $actor->id) {
            throw new \Illuminate\Auth\Access\AuthorizationException('Only the requester can confirm receipt.');
        }
    }

    private function lock(int $id): Indent
    {
        return Indent::query()->with('items')->lockForUpdate()->findOrFail($id);
    }

    private function lockIngredient(int $id): Ingredient
    {
        return Ingredient::query()->lockForUpdate()->findOrFail($id);
    }

    private function reload(Indent $indent): Indent
    {
        return Indent::query()->with(['items.ingredient:id,name,unit_id', 'items.unit:id,name,symbol'])->findOrFail($indent->id);
    }

    private function currency(int $branchId): string
    {
        return (string) Branch::query()->findOrFail($branchId)->currency;
    }

    private function scaled(BigDecimal $value): string
    {
        return (string) $value->toScale(3, \Brick\Math\RoundingMode::HalfUp);
    }
}
