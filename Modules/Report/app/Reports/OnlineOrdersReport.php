<?php

namespace Modules\Report\Reports;

use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Modules\Order\Enums\AggregatorPlatform;
use Modules\Order\Models\Order;
use Modules\Report\Report;
use Modules\Support\Enums\DateTimeFormat;

/**
 * Swiggy and Zomato orders per day: order count, sales total and the dues still open on those orders.
 */
class OnlineOrdersReport extends Report
{
    /** {@inheritDoc} */
    public function key(): string
    {
        return 'online_orders';
    }

    /** {@inheritDoc} */
    public function attributes(): Collection
    {
        return collect([
            'period',
            'platform',
            'orders',
            'total',
            'dues',
        ]);
    }

    /** {@inheritDoc} */
    public function columns(): array
    {
        return [
            'source',
            'business_date',
            'currency',
            'COUNT(id) as orders',
            'SUM(total) as total',
            'SUM(due_amount) as dues',
        ];
    }

    /** {@inheritDoc} */
    public function resource(Model $model): array
    {
        return [
            'period' => dateTimeFormat($model->business_date, DateTimeFormat::Date),
            'platform' => AggregatorPlatform::from($model->source)->label(),
            'orders' => (int) $model->orders,
            'total' => $model->total,
            'dues' => $model->dues,
        ];
    }

    /** {@inheritDoc} */
    public function through(Request $request): array
    {
        return [
            fn (Builder $query, Closure $next) => $next($query)
                ->whereIn('source', AggregatorPlatform::values())
                ->whereNotIn('status', ['cancelled', 'refunded', 'merged'])
                ->groupBy(['source', 'business_date', 'currency']),
        ];
    }

    /** {@inheritDoc} */
    protected function resolveDefaultDateColumn(): void
    {
        $this->model()::$defaultDateColumn = 'business_date';
    }

    /** {@inheritDoc} */
    public function model(): string
    {
        return Order::class;
    }
}
