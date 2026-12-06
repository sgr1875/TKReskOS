<?php

namespace Modules\Pos\Services\KitchenViewer;

use Arr;
use Carbon\Carbon;
use DB;
use Illuminate\Database\Eloquent\Builder;
use Modules\Branch\Models\Branch;
use Modules\Category\Models\Category;
use Modules\Core\Contracts\DeliveryFeatureInterface;
use Modules\Order\Enums\AggregatorPlatform;
use Modules\Order\Enums\OrderProductStatus;
use Modules\Order\Enums\OrderStatus;
use Modules\Order\Enums\OrderType;
use Modules\Order\Models\Order;
use Modules\Order\Models\OrderProduct;
use Modules\Order\Support\OrderWriteLock;
use Modules\User\Models\User;
use Throwable;

class KitchenViewerService implements KitchenViewerServiceInterface
{
    private const DEFAULT_KITCHEN_ORDERS_LIMIT = 150;

    private const MAX_KITCHEN_ORDERS_LIMIT = 200;

    /** {@inheritDoc} */
    public function getOrders(?int $branchId = null, ?string $lastUpdatedAt = null, array $filters = []): array
    {
        $user = auth()->user();
        $branchId ??= $user->effective_branch?->id;
        $deliveryFeature = app(DeliveryFeatureInterface::class);

        $categoryIds = $this->resolveKitchenCategoryIds($user);
        $filters = $this->normalizeKitchenFilters($filters);

        $baseQuery = Order::query()
            ->where('branch_id', $branchId)
            ->forKitchenCategories($categoryIds)
            ->visibleForKitchen()
            ->activeOrders()
            ->whereIn('status', $this->kitchenOrderStatusValues());

        $this->applyKitchenFilters($baseQuery, $filters);

        // The queue clears at the outlet's closing time plus the configured minutes: older orders stay in
        // the database but are hidden from the kitchen screen.
        $queueResetAt = $this->kitchenQueueResetAt($branchId);
        if ($queueResetAt !== null) {
            $baseQuery->where('orders.created_at', '>=', $queueResetAt->utc()->toDateTimeString());
        }

        $currentLastUpdatedAt = $this->resolveKitchenLastUpdatedAt($baseQuery, $categoryIds);

        $normalizedLastUpdatedAt = $this->normalizeLastUpdatedAt($lastUpdatedAt);

        if (! is_null($normalizedLastUpdatedAt) && $normalizedLastUpdatedAt === $currentLastUpdatedAt) {
            return [
                'not_modified' => true,
                'last_updated_at' => $currentLastUpdatedAt,
            ];
        }

        $orders = (clone $baseQuery)
            ->select([
                'id',
                'branch_id',
                'source',
                'table_id',
                'customer_id',
                'notes',
                'reference_no',
                'order_number',
                'status',
                'type',
                'payment_status',
                'preparation_started_at',
                'prepared_at',
                'created_at',
                'updated_at',
            ])
            ->with($this->kitchenOrderRelations($categoryIds, $deliveryFeature->enabled()))
            ->when(
                ($filters['source'] ?? null) === 'online',
                fn ($query) => $query->orderByRaw(
                    "CASE orders.source WHEN 'whatsapp' THEN 1 WHEN 'website' THEN 2 WHEN 'swiggy' THEN 3 WHEN 'zomato' THEN 4 ELSE 5 END"
                ),
            )
            ->orderByDesc('updated_at')
            ->limit($filters['limit'] + 1)
            ->get();

        $this->applyChannelPrepTimes($orders);

        $hasMore = $orders->count() > $filters['limit'];

        return [
            'not_modified' => false,
            'orders' => $orders->take($filters['limit'])->values(),
            'has_more' => $hasMore,
            'limit' => $filters['limit'],
            'last_updated_at' => $currentLastUpdatedAt,
        ];
    }

    /**
     * Resolve kitchen category ids
     */
    private function resolveKitchenCategoryIds(User $user): array
    {
        if (empty($user->category_slugs)) {
            return [];
        }

        return Category::query()
            ->whereIn('slug', $user->category_slugs)
            ->get()
            ->flatMap(fn ($category) => $category->descendants()->pluck('id'))
            ->unique()
            ->values()
            ->all();
    }

    /**
     * Normalize kitchen viewer order filters.
     *
     * @param  array<string, mixed>  $filters
     * @return array{search: string, types: array<int, string>, statuses: array<int, string>, limit: int}
     */
    private function normalizeKitchenFilters(array $filters): array
    {
        $search = $filters['search'] ?? '';
        $types = [
            ...Arr::wrap($filters['type'] ?? []),
            ...Arr::wrap($filters['types'] ?? []),
        ];
        $statuses = [
            ...Arr::wrap($filters['status'] ?? []),
            ...Arr::wrap($filters['statuses'] ?? []),
        ];

        return [
            'search' => mb_substr(trim(is_array($search) ? '' : (string) $search), 0, 120),
            'types' => $this->normalizeFilterValues($types, OrderType::values()),
            'statuses' => $this->normalizeFilterValues($statuses, $this->kitchenOrderStatusValues()),
            // 'online' = all Swiggy/Zomato, 'swiggy'/'zomato' = one platform, 'counter' = everything else.
            'source' => in_array($filters['source'] ?? null, ['online', 'counter', 'swiggy', 'zomato', 'whatsapp'], true) ? $filters['source'] : null,
            'limit' => $this->normalizeKitchenLimit($filters['limit'] ?? null),
        ];
    }

    /**
     * Normalize scalar or array filter values against an allowed enum value list.
     *
     * @param  array<int, mixed>  $values
     * @param  array<int, string>  $allowedValues
     * @return array<int, string>
     */
    private function normalizeFilterValues(array $values, array $allowedValues): array
    {
        return collect($values)
            ->filter(fn ($value) => is_string($value) || is_numeric($value))
            ->map(fn ($value) => (string) $value)
            ->filter(fn (string $value) => $value !== '' && in_array($value, $allowedValues, true))
            ->unique()
            ->values()
            ->all();
    }

    /**
     * Kitchen-visible order status values.
     *
     * @return array<int, string>
     */
    private function kitchenOrderStatusValues(): array
    {
        return [
            OrderStatus::Confirmed->value,
            OrderStatus::Preparing->value,
            OrderStatus::Ready->value,
            OrderStatus::Served->value,
        ];
    }

    /**
     * Normalize kitchen order response limit.
     */
    private function normalizeKitchenLimit(mixed $limit): int
    {
        if (is_array($limit) || ! filled($limit)) {
            return self::DEFAULT_KITCHEN_ORDERS_LIMIT;
        }

        return min(self::MAX_KITCHEN_ORDERS_LIMIT, max(1, (int) $limit));
    }

    /**
     * Apply backend kitchen viewer filters.
     *
     * @param  array{search: string, types: array<int, string>, statuses: array<int, string>, limit: int}  $filters
     */
    private function applyKitchenFilters(Builder $query, array $filters): void
    {
        $query
            ->when(
                filled($filters['search']),
                fn (Builder $query) => $query->search($filters['search'])
            )
            ->when(
                count($filters['types']) > 0,
                fn (Builder $query) => $query->whereIn('orders.type', $filters['types'])
            )
            ->when(
                count($filters['statuses']) > 0,
                fn (Builder $query) => $query->whereIn('orders.status', $filters['statuses'])
            )
            ->when(
                $filters['source'] === 'online',
                fn (Builder $query) => $query->whereIn('orders.source', self::onlineSources())
            )
            ->when(
                in_array($filters['source'], self::onlineSources(), true),
                fn (Builder $query) => $query->where('orders.source', $filters['source'])
            )
            ->when(
                $filters['source'] === 'counter',
                fn (Builder $query) => $query->where(
                    fn (Builder $inner) => $inner
                        ->whereNull('orders.source')
                        ->orWhereNotIn('orders.source', self::onlineSources())
                )
            );
    }

    /** Remote channels shown on the online KDS: aggregators, WhatsApp and website orders. */
    public static function onlineSources(): array
    {
        return [...AggregatorPlatform::values(), 'whatsapp', 'website'];
    }

    /**
     * Channel prep timings (Settings > Kitchen): an item with no product prep time of its own takes the
     * timing for its order's channel. Only changes the in-memory value sent to the KDS; nothing is saved.
     */
    public const CHANNEL_PREP_SETTINGS = [
        'swiggy' => ['minutes' => 'swiggy_prep_minutes', 'enabled' => 'swiggy_prep_enabled'],
        'zomato' => ['minutes' => 'zomato_prep_minutes', 'enabled' => 'zomato_prep_enabled'],
        'whatsapp' => ['minutes' => 'whatsapp_prep_minutes', 'enabled' => 'whatsapp_prep_enabled'],
        'website' => ['minutes' => 'online_prep_minutes', 'enabled' => 'online_prep_enabled'],
    ];

    private function applyChannelPrepTimes($orders): void
    {
        foreach ($orders as $order) {
            $keys = self::CHANNEL_PREP_SETTINGS[(string) $order->getRawOriginal('source')] ?? null;
            if ($keys === null || ! filter_var(setting($keys['enabled'], false), FILTER_VALIDATE_BOOLEAN)) {
                continue;
            }
            $minutes = min(240, max(0, (int) setting($keys['minutes'], 0)));
            if ($minutes <= 0 || ! $order->relationLoaded('products')) {
                continue;
            }
            foreach ($order->products as $item) {
                if ((int) $item->prep_time_minutes <= 0) {
                    $item->prep_time_minutes = $minutes;
                }
            }
        }
    }

    /**
     * Resolve the latest visible kitchen order or item update timestamp.
     */
    private function resolveKitchenLastUpdatedAt(Builder $baseQuery, array $categoryIds): ?string
    {
        $orderUpdatedAt = (clone $baseQuery)->max('orders.updated_at');
        $productUpdatedAt = OrderProduct::query()
            ->whereIn('order_id', (clone $baseQuery)->select('orders.id'))
            ->when(
                count($categoryIds),
                fn ($q) => $q->whereHas(
                    'product.categories',
                    fn ($q) => $q->whereIn('id', $categoryIds)
                )
            )
            ->max('order_products.updated_at');

        // A customer changing to or from VIP must refresh the open tickets too.
        $customerUpdatedAt = \Illuminate\Support\Facades\DB::table('users')
            ->whereIn('id', (clone $baseQuery)->whereNotNull('orders.customer_id')->select('orders.customer_id'))
            ->max('updated_at');

        $latest = collect([$orderUpdatedAt, $productUpdatedAt, $customerUpdatedAt])
            ->filter()
            ->map(fn ($timestamp) => Carbon::parse($timestamp))
            ->sortDesc()
            ->first();

        return $latest?->toISOString();
    }

    /**
     * Normalize client timestamps before comparing with the current server value.
     */
    private function normalizeLastUpdatedAt(?string $lastUpdatedAt): ?string
    {
        if (blank($lastUpdatedAt)) {
            return null;
        }

        try {
            return Carbon::parse($lastUpdatedAt)->toISOString();
        } catch (Throwable) {
            return null;
        }
    }

    /**
     * Relations required by the kitchen board payload.
     */
    private function kitchenOrderRelations(array $categoryIds, bool $deliveryEnabled): array
    {
        return [
            'table:id,name',
            'customer:id,name,customer_type',
            'products' => fn ($query) => $query
                ->select([
                    'id',
                    'order_id',
                    'product_id',
                    'prep_time_minutes',
                    'preparation_started_at',
                    'prepared_at',
                    'quantity',
                    'status',
                    'updated_at',
                ])
                ->without('taxes')
                ->with([
                    'product' => fn ($query) => $query
                        ->select('id', 'name')
                        ->without(['branch']),
                    'options' => fn ($query) => $query
                        ->select([
                            'id',
                            'order_product_id',
                            'option_id',
                            'value',
                        ])
                        ->with([
                            'option:id,name',
                            'values' => fn ($query) => $query
                                ->select('option_values.id', 'option_values.label'),
                        ]),
                ])
                ->when(
                    count($categoryIds),
                    fn ($query) => $query->whereHas(
                        'product.categories',
                        fn ($query) => $query->whereIn('id', $categoryIds)
                    )
                )
                ->when(
                    $deliveryEnabled,
                    fn ($query) => $query->with([
                        'order' => fn ($query) => $query
                            ->select('id')
                            ->with('orderDelivery:id,order_id'),
                    ])
                ),
        ];
    }

    /** {@inheritDoc} */
    public function getConfiguration(?int $branchId = null): array
    {
        $user = auth()->user();
        $branch = null;

        $data = [
            'branches' => [],
            'order_types' => [],
            'order_statuses' => $this->kitchenOrderStatuses(),
            'branch_id' => $user->assignedToBranch() ? $user->branch_id : $branchId,
            'settings' => $this->kitchenViewerSettings(),
        ];

        if (is_null($data['branch_id'])) {
            if ($user->assignedToBranch()) {
                $data['branches'][] = [
                    'id' => $user->branch->id,
                    'name' => $user->branch->name,
                    'currency' => $user->branch->currency,
                ];
                $branch = $user->branch;
            } else {
                $data['branches'] = Branch::list();
            }
        }

        if (count($data['branches']) > 0 || ! is_null($data['branch_id'])) {
            if (is_null($data['branch_id'])) {
                $data['branch_id'] = $data['branches'][0]['id'];
            }

            $branch = $branch ?? Branch::select(
                'id',
                'name',
                'order_types',
                'currency')
                ->findOrFail($data['branch_id']);

            $data['order_types'] = array_values(array_filter(
                OrderType::toArrayTrans(),
                fn ($orderType) => in_array($orderType['id'], ($branch->order_types ?: []))
            ));
        }

        return $data;
    }

    /**
     * Kitchen-visible order statuses with translations.
     */
    private function kitchenOrderStatuses(): array
    {
        return OrderStatus::toArrayTrans(
            array_values(array_diff(OrderStatus::values(), $this->kitchenOrderStatusValues()))
        );
    }

    /**
     * Kitchen viewer runtime settings.
     */
    private function kitchenQueueResetAt(?int $branchId): ?\Carbon\CarbonImmutable
    {
        $timezone = (string) (\Illuminate\Support\Facades\DB::table('branches')->where('id', $branchId)->value('timezone') ?: config('app.timezone'));
        $hours = setting('kiosk_hours');
        $minutes = min(240, max(0, (int) setting('kitchen_clear_after_close_minutes', 30)));

        return \Modules\Order\Support\KioskHours::lastCloseAt(is_array($hours) ? $hours : null, $timezone, $minutes);
    }

    private function kitchenViewerSettings(): array
    {
        $autoRefreshEnabled = filter_var(setting('auto_refresh_enabled', false), FILTER_VALIDATE_BOOLEAN);
        $soundEnabled = filter_var(setting('kitchen_sound_enabled', true), FILTER_VALIDATE_BOOLEAN);

        return [
            'served_orders_visibility' => [
                'enabled' => filter_var(setting('kitchen_show_served_orders_enabled', true), FILTER_VALIDATE_BOOLEAN),
                'minutes' => min(20, max(1, (int) setting('kitchen_show_served_orders_minutes', 5))),
            ],
            'auto_refresh' => [
                'enabled' => $autoRefreshEnabled,
                ...($autoRefreshEnabled ? [
                    'mode' => setting('auto_refresh_mode'),
                    'interval' => setting('auto_refresh_interval'),
                    'pause_on_idle' => setting('auto_refresh_pause_on_idle'),
                    'idle_timeout' => setting('auto_refresh_idle_timeout'),
                ] : []),
            ],
            'sounds' => [
                'enabled' => $soundEnabled,
                ...($soundEnabled ? [
                    'new_order' => setting('kitchen_new_order_sound', 'chime'),
                    'order_updated' => setting('kitchen_order_updated_sound', 'double_beep'),
                    'volume' => min(100, max(0, (int) setting('kitchen_sound_volume', 70))),
                ] : []),
            ],
        ];
    }

    /** {@inheritDoc} */
    public function moveOrderProductToNextStatus(int|string $orderId, array|int $ids, array $expectedStatuses = []): Order
    {
        return OrderWriteLock::run($orderId, fn () => $this->moveOrderProductToNextStatusLocked($orderId, $ids, $expectedStatuses));
    }

    /**
     * @param  array<int|string, string>  $expectedStatuses  item id => the status the kitchen screen showed.
     *                                                        An item that has moved on since then is left alone.
     */
    private function moveOrderProductToNextStatusLocked(int|string $orderId, array|int $ids, array $expectedStatuses = []): Order
    {
        $user = auth()->user();
        $categoryIds = $this->resolveKitchenCategoryIds($user);
        $deliveryFeature = app(DeliveryFeatureInterface::class);

        $order = Order::query()
            ->whereIdOrReference($orderId)
            ->whereNot('status', OrderStatus::Served)
            ->activeOrders()
            ->firstOrFail();
        $orderProducts = $order->products()->whereIn('id', Arr::wrap($ids))->get();

        if (count($orderProducts)) {
            DB::transaction(function () use ($order, $orderProducts, $expectedStatuses) {
                /** @var OrderProduct $orderProduct */
                foreach ($orderProducts as $orderProduct) {
                    // Guard against a stale board (another screen or a repeated tap already moved this item).
                    if (array_key_exists($orderProduct->id, $expectedStatuses)
                        && $orderProduct->status->value !== $expectedStatuses[$orderProduct->id]) {
                        continue;
                    }

                    $nextStatus = $orderProduct->status->nextStatus();

                    if ($nextStatus === null || $this->shouldBlockKitchenAdvance($order, $nextStatus)) {
                        continue;
                    }

                    $timing = match ($nextStatus) {
                        OrderProductStatus::Preparing => is_null($orderProduct->preparation_started_at)
                            ? ['preparation_started_at' => now()]
                            : [],
                        OrderProductStatus::Ready => is_null($orderProduct->prepared_at)
                            ? ['prepared_at' => now()]
                            : [],
                        default => [],
                    };

                    $orderProduct->update(['status' => $nextStatus, ...$timing]);
                }

                $order->recalculateOrderStatus();
            });
        }

        return $this->loadKitchenOrder($order->id, $categoryIds, $deliveryFeature->enabled());
    }

    /**
     * Determine whether kitchen progression should stop for a delivery order.
     */
    protected function shouldBlockKitchenAdvance(Order $order, OrderProductStatus $nextStatus): bool
    {
        return $nextStatus === OrderProductStatus::Served
            && app(DeliveryFeatureInterface::class)->enabled()
            && $order->orderDelivery()->exists();
    }

    /**
     * Load a single kitchen order using the board payload shape.
     */
    private function loadKitchenOrder(int $orderId, array $categoryIds, bool $deliveryEnabled): Order
    {
        return Order::query()
            ->select([
                'id',
                'source',
                'branch_id',
                'table_id',
                'customer_id',
                'notes',
                'reference_no',
                'order_number',
                'status',
                'type',
                'payment_status',
                'preparation_started_at',
                'prepared_at',
                'created_at',
                'updated_at',
            ])
            ->with($this->kitchenOrderRelations($categoryIds, $deliveryEnabled))
            ->findOrFail($orderId);
    }
}
