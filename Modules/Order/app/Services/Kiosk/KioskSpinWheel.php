<?php

namespace Modules\Order\Services\Kiosk;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Voucher\Models\Voucher;
use Modules\Product\Support\ServingWindow;
use Carbon\CarbonImmutable;

/**
 * Spin-the-wheel prize for kiosk bills above the threshold. Each spin issues one single-use reward:
 * a 20% voucher, or a ₹0 free item line (beverage, dessert or mini breakfast) for the cheapest served product
 * in that category on the current menu. Only one discount per order is allowed; the caller enforces that.
 */
class KioskSpinWheel
{
    /** Bills above this amount are eligible for a spin. */
    public const THRESHOLD = 1000;

    /** Wheel segments, in order (the kiosk draws them in this order). */
    public const PRIZES = [
        'percent_20' => ['label' => '20% OFF', 'kind' => 'percent', 'value' => 20],
        'free_beverage' => ['label' => 'FREE Beverage', 'kind' => 'free_item', 'category' => 'Beverages'],
        'free_dessert' => ['label' => 'FREE Dessert', 'kind' => 'free_item', 'category' => 'Desserts'],
        'free_mini_breakfast' => ['label' => 'FREE Mini Breakfast', 'kind' => 'free_item', 'category' => 'Tiffin'],
    ];

    /** Labels in wheel order, for the kiosk. */
    public static function segments(): array
    {
        return array_values(array_map(fn ($p) => $p['label'], self::PRIZES));
    }

    /**
     * Pick a prize among those that can be honoured right now and issue its voucher.
     *
     * @return array{index: int, label: string, code: string, reward: string}|null
     */
    public function spin(int $branchId, int $menuId, string $type): ?array
    {
        $available = [];
        foreach (self::PRIZES as $key => $prize) {
            if ($prize['kind'] === 'percent') {
                $available[$key] = null;

                continue;
            }
            $productId = $this->cheapestServedProduct($branchId, $menuId, $prize['category'], $type);
            if ($productId !== null) {
                $available[$key] = $productId;
            }
        }
        if ($available === []) {
            return null;
        }

        $keys = array_keys($available);
        $key = $keys[random_int(0, count($keys) - 1)];
        $prize = self::PRIZES[$key];
        $index = array_search($key, array_keys(self::PRIZES), true);

        $code = 'SP'.strtoupper(Str::random(8));
        $common = [
            'name' => 'Surprise wheel: '.$prize['label'],
            'code' => $code,
            'description' => 'Issued by the kiosk spin wheel',
            'usage_limit' => 1,
            'per_customer_limit' => 1,
            'used' => 0,
            'is_active' => 1,
            'start_date' => today()->toDateString(),
            'end_date' => today()->toDateString(),
            'branch_id' => $branchId,
        ];

        $voucher = new Voucher;
        if ($prize['kind'] === 'percent') {
            $voucher->forceFill($common + [
                'type' => 'percent',
                'value' => $prize['value'],
                'meta' => ['award' => 'spin', 'reward' => 'percent', 'prize' => $prize['label']],
            ]);
            $reward = 'percent';
        } else {
            $voucher->forceFill($common + [
                'type' => 'fixed',
                'value' => 0,
                'meta' => [
                    'award' => 'spin',
                    'reward' => 'free_item',
                    'product_id' => $available[$key],
                    'prize' => $prize['label'],
                ],
            ]);
            $reward = 'free_item';
        }
        $voucher->save();

        return ['index' => (int) $index, 'label' => $prize['label'], 'code' => $code, 'reward' => $reward];
    }

    /** A spin voucher that is still unused and valid today, or null. */
    public function find(string $code): ?Voucher
    {
        $code = trim($code);
        if ($code === '') {
            return null;
        }

        return Voucher::query()
            ->where('code', $code)
            ->where('meta->award', 'spin')
            ->where('used', 0)
            ->where('is_active', 1)
            ->whereDate('start_date', '<=', today())
            ->whereDate('end_date', '>=', today())
            ->first();
    }

    /** Cheapest active product in the category on this menu that is being served now and allowed for the order type. */
    private function cheapestServedProduct(int $branchId, int $menuId, string $categoryName, string $type): ?int
    {
        $tz = (string) (DB::table('branches')->where('id', $branchId)->value('timezone') ?: 'UTC');
        $rows = DB::table('products as p')
            ->join('product_categories as pc', 'pc.product_id', '=', 'p.id')
            ->join('categories as c', 'c.id', '=', 'pc.category_id')
            ->where('p.menu_id', $menuId)
            ->where('p.is_active', 1)
            ->whereNull('p.deleted_at')
            ->where('c.name', 'like', '%"en":"'.$categoryName.'"%')
            ->orderBy('p.price')
            ->orderBy('p.id')
            ->get(['p.id', 'p.takeaway_available', 'p.dine_in_available']);

        $now = CarbonImmutable::now($tz);
        foreach ($rows as $row) {
            $allowed = $type === 'takeaway' ? $row->takeaway_available : $row->dine_in_available;
            if (! $allowed) {
                continue;
            }
            $windows = ServingWindow::windowsFor([$row->id])[$row->id] ?? [];
            if (ServingWindow::isServingAt($windows, $now)) {
                return (int) $row->id;
            }
        }

        return null;
    }
}
