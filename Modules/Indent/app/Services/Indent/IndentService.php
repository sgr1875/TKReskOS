<?php

namespace Modules\Indent\Services\Indent;

use Brick\Math\BigDecimal;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Modules\Indent\Events\IndentStatusChanged;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Indent\Enums\IndentDecision;
use Modules\Indent\Enums\IndentItemStatus;
use Modules\Indent\Enums\IndentStatus;
use Modules\Indent\Models\Indent;
use Modules\Indent\Models\IndentApproval;
use Modules\Indent\Models\IndentCostCentre;
use Modules\Indent\Models\IndentDepartment;
use Modules\Indent\Models\IndentItem;
use Modules\Indent\Models\StockLocation;
use Modules\Indent\Support\UnitConversion;
use Modules\Inventory\Models\Ingredient;
use Modules\Inventory\Models\Unit;
use Modules\User\Models\User;

/**
 * Owns indent state changes. Creating and approving an indent never moves stock.
 * Every change locks the indent row, re-checks its state, and writes an approval record.
 */
class IndentService implements IndentServiceInterface
{
    /** {@inheritDoc} */
    public function paginate(array $filters = [], int $perPage = 20): LengthAwarePaginator
    {
        return Indent::query()
            ->with(['department:id,name,code', 'requester:id,name'])
            ->when($filters['status'] ?? null, fn ($q, $status) => $q->where('status', $status))
            ->when($filters['department_id'] ?? null, fn ($q, $id) => $q->where('department_id', (int) $id))
            ->when($filters['from'] ?? null, fn ($q, $from) => $q->whereDate('indent_date', '>=', $from))
            ->when($filters['to'] ?? null, fn ($q, $to) => $q->whereDate('indent_date', '<=', $to))
            ->when($filters['search'] ?? null, fn ($q, $search) => $q->where('number', 'like', '%'.$search.'%'))
            ->orderByDesc('id')
            ->paginate($perPage)
            ->withQueryString();
    }

    /** {@inheritDoc} */
    public function find(int $id): Indent
    {
        return Indent::query()
            ->with(['department:id,name,code', 'costCentre:id,name', 'issueStore:id,name', 'requester:id,name', 'items.ingredient:id,name,unit_id', 'items.unit:id,name,symbol', 'approvals.actor:id,name'])
            ->findOrFail($id);
    }

    /** {@inheritDoc} */
    public function create(array $data, User $actor): Indent
    {
        return DB::transaction(function () use ($data, $actor) {
            $branchId = (int) $data['branch_id'];
            $this->assertMasters($branchId, $data);

            $indent = Indent::query()->create([
                'branch_id' => $branchId,
                'number' => $this->nextNumber($branchId),
                'department_id' => $data['department_id'],
                'cost_centre_id' => $data['cost_centre_id'] ?? null,
                'issue_store_id' => $data['issue_store_id'] ?? null,
                'requested_by' => $actor->id,
                'status' => IndentStatus::Draft,
                'priority' => $data['priority'],
                'indent_date' => $data['indent_date'] ?? now()->toDateString(),
                'required_at' => $data['required_at'],
                'purpose' => $data['purpose'],
                'remarks' => $data['remarks'] ?? null,
                'current_level' => 1,
            ]);

            $this->replaceItems($indent, $data['items']);

            return $this->find($indent->id);
        });
    }

    /** {@inheritDoc} */
    public function update(int $id, array $data, User $actor): Indent
    {
        return DB::transaction(function () use ($id, $data, $actor) {
            $indent = $this->lock($id);
            $this->assertRequester($indent, $actor);

            if (! $indent->status->isEditable()) {
                $this->fail('status', 'Only drafts and indents returned for clarification can be edited.');
            }

            $this->assertMasters((int) $indent->branch_id, $data);

            $indent->update([
                'department_id' => $data['department_id'],
                'cost_centre_id' => $data['cost_centre_id'] ?? null,
                'issue_store_id' => $data['issue_store_id'] ?? null,
                'priority' => $data['priority'],
                'indent_date' => $data['indent_date'] ?? $indent->indent_date,
                'required_at' => $data['required_at'],
                'purpose' => $data['purpose'],
                'remarks' => $data['remarks'] ?? null,
            ]);

            $this->replaceItems($indent, $data['items']);

            return $this->find($indent->id);
        });
    }

    /** {@inheritDoc} */
    public function submit(int $id, User $actor): Indent
    {
        return DB::transaction(function () use ($id, $actor) {
            $indent = $this->lock($id);
            $this->assertRequester($indent, $actor);

            if (! in_array($indent->status, [IndentStatus::Draft, IndentStatus::Returned], true)) {
                $this->fail('status', 'Only drafts and returned indents can be submitted.');
            }

            if ($indent->items()->count() === 0) {
                $this->fail('items', 'Add at least one item before submitting.');
            }

            // Returned lines are re-decided from the requested quantities at the first level.
            $indent->items()->update(['approved_qty' => null, 'status' => IndentItemStatus::Pending->value]);

            $indent->update([
                'status' => IndentStatus::PendingApproval,
                'current_level' => 1,
                'submitted_at' => now(),
            ]);
            event(new IndentStatusChanged($indent, 'submitted'));

            return $this->find($indent->id);
        });
    }

    /** {@inheritDoc} */
    public function withdraw(int $id, User $actor): Indent
    {
        return DB::transaction(function () use ($id, $actor) {
            $indent = $this->lock($id);
            $this->assertRequester($indent, $actor);

            if (! $indent->status->isWithdrawable()) {
                $this->fail('status', 'This indent can no longer be withdrawn.');
            }

            $indent->update([
                'status' => IndentStatus::Withdrawn,
                'decided_at' => now(),
            ]);

            return $this->find($indent->id);
        });
    }

    /**
     * Record one approval level's decision. Each level may only lower the
     * quantities set by the level before it, never raise them.
     *
     * @param  array{decision: string, remarks?: string|null, lines?: array<int, array{id: int, approved_qty: string|int|float}>}  $data
     */
    public function decide(int $id, array $data, User $actor): Indent
    {
        return DB::transaction(function () use ($id, $data, $actor) {
            $indent = $this->lock($id);

            if ($indent->status !== IndentStatus::PendingApproval) {
                $this->fail('status', 'This indent is not awaiting approval.');
            }

            $level = (int) $indent->current_level;
            $levelConfig = \Modules\Indent\Support\ApprovalChain::level($level);

            if ($levelConfig === null) {
                $this->fail('status', 'The approval chain for this indent is not configured.');
            }

            if (! \Modules\Indent\Support\ApproverAccess::canApproveLevel($actor, $levelConfig, $indent->department_id ? (int) $indent->department_id : null)) {
                throw new AuthorizationException('You are not allowed to approve this level.');
            }

            $decision = IndentDecision::from($data['decision']);
            $remarks = $data['remarks'] ?? null;

            if ($decision !== IndentDecision::Approve && blank($remarks)) {
                $this->fail('remarks', 'A reason is required to reject or return an indent.');
            }

            $items = $indent->items()->lockForUpdate()->get()->keyBy('id');

            if ($decision === IndentDecision::Approve) {
                $lines = $this->approvedLines($items, $data['lines'] ?? [], $level);

                $indent->approvals()->create([
                    'level' => $level,
                    'action' => IndentDecision::Approve->value,
                    'actor_id' => $actor->id,
                    'remarks' => $remarks,
                    'lines' => $lines,
                ]);

                $isLastLevel = $level >= $this->lastLevel();

                $indent->update([
                    'status' => $isLastLevel ? IndentStatus::StoreQueue : IndentStatus::PendingApproval,
                    'current_level' => $isLastLevel ? $level : $level + 1,
                    'decided_at' => $isLastLevel ? now() : null,
                ]);

                if ($isLastLevel) {
                    // Final approval holds stock for the store to issue, and records any shortfall.
                    app(\Modules\Indent\Services\IndentStore\IndentStoreService::class)->reserve($indent->fresh());
                    event(new IndentStatusChanged($indent, 'approved'));
                }

                return $this->find($indent->id);
            }

            $indent->approvals()->create([
                'level' => $level,
                'action' => $decision->value,
                'actor_id' => $actor->id,
                'remarks' => $remarks,
                'lines' => null,
            ]);

            if ($decision === IndentDecision::Reject) {
                $indent->items()->update(['status' => IndentItemStatus::Rejected->value, 'approved_qty' => 0]);
                $indent->update(['status' => IndentStatus::Rejected, 'decided_at' => now()]);
                event(new IndentStatusChanged($indent, 'rejected', $remarks));
            } else {
                // Returned for clarification: the requester edits and resubmits from level 1.
                $indent->update(['status' => IndentStatus::Returned, 'current_level' => 1]);
                event(new IndentStatusChanged($indent, 'returned', $remarks));
            }

            return $this->find($indent->id);
        });
    }

    /**
     * Validate the submitted per-item quantities against the limit set by the previous level.
     * An item left out keeps its current limit. Returns the snapshot stored in the approval history.
     *
     * @param  \Illuminate\Support\Collection<int, IndentItem>  $items
     * @param  array<int, array{id: int, approved_qty: string|int|float}>  $submitted
     * @return array<int, array{item_id: int, approved_qty: string}>
     */
    private function approvedLines($items, array $submitted, int $level): array
    {
        $submittedById = collect($submitted)->keyBy('id');

        $unknown = $submittedById->keys()->diff($items->keys());

        if ($unknown->isNotEmpty()) {
            $this->fail('lines', 'Some lines do not belong to this indent.');
        }

        $snapshot = [];
        $anyApproved = false;

        foreach ($items as $item) {
            $limit = $level === 1
                ? (string) $item->requested_qty
                : (string) ($item->approved_qty ?? $item->requested_qty);

            $requested = $submittedById->get($item->id);
            $quantity = $requested !== null ? (string) $requested['approved_qty'] : $limit;

            if (! is_numeric($quantity) || BigDecimal::of($quantity)->isNegative()) {
                $this->fail('lines', 'Approved quantities must be zero or more.');
            }

            if (BigDecimal::of($quantity)->isGreaterThan($limit)) {
                $this->fail('lines', 'Approved quantity cannot exceed the quantity from the previous level.');
            }

            $quantity = (string) BigDecimal::of($quantity)->stripTrailingZeros();

            $status = match (true) {
                BigDecimal::of($quantity)->isZero() => IndentItemStatus::Rejected,
                BigDecimal::of($quantity)->isEqualTo($limit) => IndentItemStatus::Approved,
                default => IndentItemStatus::PartiallyApproved,
            };

            if (! BigDecimal::of($quantity)->isZero()) {
                $anyApproved = true;
            }

            $item->update([
                'approved_qty' => $quantity,
                'status' => $status->value,
                'reject_reason' => $status === IndentItemStatus::Rejected ? ($submittedById->get($item->id)['reason'] ?? null) : null,
            ]);

            $snapshot[] = ['item_id' => $item->id, 'approved_qty' => $quantity];
        }

        if (! $anyApproved) {
            $this->fail('lines', 'Approve at least one item, or reject the whole indent.');
        }

        return $snapshot;
    }

    /**
     * Items come from the indent's branch or the shared catalogue (no branch).
     */
    private function replaceItems(Indent $indent, array $items): void
    {
        $indent->items()->delete();

        foreach ($items as $line) {
            $ingredient = Ingredient::query()
                ->where(fn ($query) => $query->where('branch_id', $indent->branch_id)->orWhereNull('branch_id'))
                ->findOrFail($line['ingredient_id']);

            // The line unit must convert to the stock unit: kg to g is fine, kg to units is refused.
            $lineUnit = isset($line['unit_id']) ? Unit::query()->findOrFail($line['unit_id']) : $ingredient->unit;
            UnitConversion::factor($lineUnit, $ingredient->unit);

            IndentItem::query()->create([
                'indent_id' => $indent->id,
                'ingredient_id' => $ingredient->id,
                'unit_id' => $line['unit_id'] ?? $ingredient->unit_id,
                'requested_qty' => $line['requested_qty'],
                'remarks' => $line['remarks'] ?? null,
                'status' => IndentItemStatus::Pending,
            ]);
        }
    }

    /**
     * Departments, cost centres and stores must belong to the indent's branch and be active.
     */
    private function assertMasters(int $branchId, array $data): void
    {
        $department = IndentDepartment::query()->withoutGlobalScopes()
            ->where('branch_id', $branchId)->whereKey($data['department_id'])->where('is_active', true)->first();

        if ($department === null) {
            $this->fail('department_id', 'Choose an active department for this branch.');
        }

        if (! empty($data['cost_centre_id'])) {
            $exists = IndentCostCentre::query()->withoutGlobalScopes()
                ->where('branch_id', $branchId)->whereKey($data['cost_centre_id'])
                ->where('department_id', $department->id)->where('is_active', true)->exists();

            if (! $exists) {
                $this->fail('cost_centre_id', 'Choose an active cost centre for this department.');
            }
        }

        if (! empty($data['issue_store_id'])) {
            $exists = StockLocation::query()->withoutGlobalScopes()
                ->where('branch_id', $branchId)->whereKey($data['issue_store_id'])
                ->where('type', 'store')->where('is_active', true)->exists();

            if (! $exists) {
                $this->fail('issue_store_id', 'Choose an active store for this branch.');
            }
        }
    }

    /**
     * Indent numbers look like IND-20261210-0001. The branch row is locked so two
     * requests in the same branch cannot take the same sequence number.
     */
    private function nextNumber(int $branchId): string
    {
        DB::table('branches')->where('id', $branchId)->lockForUpdate()->value('id');

        $prefix = config('indent.number_prefix').'-'.now()->format('Ymd').'-';
        $count = Indent::query()->withTrashed()->where('number', 'like', $prefix.'%')->count();

        do {
            $count++;
            $number = $prefix.str_pad((string) $count, 4, '0', STR_PAD_LEFT);
        } while (Indent::query()->withTrashed()->where('number', $number)->exists());

        return $number;
    }

    private function lock(int $id): Indent
    {
        return Indent::query()->lockForUpdate()->findOrFail($id);
    }

    private function assertRequester(Indent $indent, User $actor): void
    {
        if ((int) $indent->requested_by !== (int) $actor->id) {
            throw new AuthorizationException('Only the requester can change this indent.');
        }
    }

    private function lastLevel(): int
    {
        return \Modules\Indent\Support\ApprovalChain::count();
    }

    /**
     * @return never
     */
    private function fail(string $field, string $message): void
    {
        throw ValidationException::withMessages([$field => [$message]]);
    }
}
