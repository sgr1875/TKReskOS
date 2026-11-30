<?php

namespace Modules\Order\Services\Aggregator;

use Brick\Math\BigDecimal;
use Illuminate\Support\Facades\DB;
use Modules\Order\Enums\AggregatorPlatform;
use Modules\Order\Models\AggregatorSettlement;

/**
 * Books (what the platform orders add up to in TKRestOS) against what each platform actually paid in.
 * Differences are expected to be platform commission and deductions; the closing shows them for review.
 */
class AggregatorReconciliation
{
    /** Orders that never became a sale. */
    private const EXCLUDED_STATUSES = ['cancelled', 'refunded', 'merged'];

    /**
     * @return array{platforms: list<array<string, mixed>>, books_total: string, received_total: string|null, difference_total: string|null, unreceived: int, mismatched: int, platform_dues: string}
     */
    public function forDay(int $branchId, string $date): array
    {
        $sales = DB::table('orders')
            ->where('branch_id', $branchId)
            ->whereDate('business_date', $date)
            ->whereIn('source', AggregatorPlatform::values())
            ->whereNotIn('status', self::EXCLUDED_STATUSES)
            ->groupBy('source')
            ->selectRaw('source, COUNT(*) as orders, SUM(total) as books, SUM(due_amount) as due')
            ->get()
            ->keyBy('source');

        $settlements = AggregatorSettlement::query()
            ->where('branch_id', $branchId)
            ->whereDate('business_date', $date)
            ->get()
            ->keyBy('platform');

        $platforms = [];
        $booksTotal = BigDecimal::zero();
        $receivedTotal = BigDecimal::zero();
        $differenceTotal = BigDecimal::zero();
        $platformDues = BigDecimal::zero();
        $unreceived = 0;
        $mismatched = 0;
        $anyReceived = false;

        foreach (AggregatorPlatform::cases() as $platform) {
            $sale = $sales->get($platform->value);
            $books = BigDecimal::of((string) ($sale->books ?? 0))->toScale(2);
            $due = BigDecimal::of((string) ($sale->due ?? 0))->toScale(2);
            $settlement = $settlements->get($platform->value);
            $received = $settlement ? BigDecimal::of((string) $settlement->received_amount)->toScale(2) : null;
            $difference = $received?->minus($books);

            $booksTotal = $booksTotal->plus($books);
            $platformDues = $platformDues->plus($due);
            if ($received !== null) {
                $anyReceived = true;
                $receivedTotal = $receivedTotal->plus($received);
                $differenceTotal = $differenceTotal->plus($difference);
            }
            if ($books->isGreaterThan(0) && $received === null) {
                $unreceived++;
            }
            if ($difference !== null && ! $difference->isZero()) {
                $mismatched++;
            }

            $platforms[] = [
                'platform' => $platform->value,
                'label' => $platform->label(),
                'orders' => (int) ($sale->orders ?? 0),
                'books' => (string) $books,
                'received' => $received === null ? null : (string) $received,
                'reference' => $settlement?->reference,
                'difference' => $difference === null ? null : (string) $difference,
            ];
        }

        return [
            'platforms' => $platforms,
            'books_total' => (string) $booksTotal,
            'received_total' => $anyReceived ? (string) $receivedTotal : null,
            'difference_total' => $anyReceived ? (string) $differenceTotal : null,
            'unreceived' => $unreceived,
            'mismatched' => $mismatched,
            'platform_dues' => (string) $platformDues,
        ];
    }
}
