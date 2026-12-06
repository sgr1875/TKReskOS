<?php

namespace Modules\Delivery\Http\Controllers\Api\V1;

use Illuminate\Http\JsonResponse;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;
use Modules\Delivery\Models\DeliverySetting;
use Modules\Order\Services\WhatsApp\WhatsAppOrderBot;
use Modules\Product\Models\Product;
use Modules\Setting\Support\OnlineChannelAvailability;

/**
 * Public, read-only menu for the thayar.in storefront. It lists exactly what the ERP checkout accepts
 * (the same orderable rules and prices), so the storefront never shows an item the checkout would refuse.
 * Prices are GST-inclusive; the checkout adds no tax on top.
 */
class PublicWebsiteMenuController extends Controller
{
    private const BRANCH_ID = 15; // Main Branch

    public function __construct(private WhatsAppOrderBot $bot) {}

    public function index(): JsonResponse
    {
        $branchId = self::BRANCH_ID;
        $settings = DeliverySetting::forBranch($branchId);
        $open = OnlineChannelAvailability::isOpen('website');
        $items = $this->bot->orderableItems($branchId);
        $ids = array_map(fn (array $i) => (int) $i['product_id'], $items);

        $categories = $ids === [] ? collect() : DB::table('product_categories as pc')
            ->join('categories as c', 'c.id', '=', 'pc.category_id')
            ->whereIn('pc.product_id', $ids)
            ->where('c.is_active', 1)
            ->orderBy('c.order')
            ->get(['pc.product_id', 'c.name'])
            ->groupBy('product_id');

        // Cuisine per product (only active cuisines), plus the cuisine list with how many orderable items each has.
        $cuisineRows = $ids === [] ? collect() : DB::table('product_cuisine as pc')
            ->join('cuisines as c', 'c.id', '=', 'pc.cuisine_id')
            ->whereIn('pc.product_id', $ids)
            ->where('c.is_active', 1)
            ->orderBy('c.sort_order')->orderBy('c.name')
            ->get(['pc.product_id', 'c.slug', 'c.name'])
            ->groupBy('product_id');
        $cuisineCounts = [];
        foreach ($cuisineRows as $rows) {
            foreach ($rows as $row) {
                $cuisineCounts[$row->slug] = ($cuisineCounts[$row->slug] ?? 0) + 1;
            }
        }
        $cuisineList = DB::table('cuisines')->where('is_active', 1)->orderBy('sort_order')->orderBy('name')
            ->get(['slug', 'name'])
            ->map(fn ($c) => ['slug' => $c->slug, 'name' => $c->name, 'count' => $cuisineCounts[$c->slug] ?? 0])
            ->values()->all();

        // Packing, as CheckoutPricing charges it: a per-bill flat amount (takeaway_packing_flat, applied to every
        // website order because website delivery orders are stored as takeaway) plus each product's packing_charge x qty.
        // Exposed so the storefront shows the same total the payment step will charge.
        $packingOn = filter_var(setting('packing_enabled', true), FILTER_VALIDATE_BOOLEAN);
        $packingFlat = $packingOn ? round((float) setting('takeaway_packing_flat', 0), 2) : 0.0;
        $packingByProduct = $ids === [] ? collect() : DB::table('products')->whereIn('id', $ids)->pluck('packing_charge', 'id');

        $out = array_map(function (array $item) use ($categories, $cuisineRows, $packingOn, $packingByProduct) {
            $id = (int) $item['product_id'];
            $thumb = storage_path('app/public/kiosk-thumbs/'.$id.'.webp');
            $image = is_file($thumb) ? url('storage/kiosk-thumbs/'.$id.'.webp') : null;
            if ($image === null) {
                $file = Product::find($id)?->files()->wherePivot('zone', 'thumbnail')->first();
                $image = $file ? url('storage/'.$file->path) : null;
            }

            return [
                'id' => $id,
                'name' => $item['name'],
                'price' => round((float) $item['price'], 2),
                'cuisines' => collect($cuisineRows[$id] ?? [])->map(fn ($c) => $c->slug)->values()->all(),
                'categories' => collect($categories[$id] ?? [])
                    ->map(fn ($c) => $this->label((string) $c->name))
                    ->values()
                    ->all(),
                'image' => $image,
                'packing_charge' => $packingOn ? round((float) ($packingByProduct[$id] ?? 0), 2) : 0.0,
            ];
        }, $items);

        return response()->json([
            'branch_id' => $branchId,
            'accepting' => $open,
            'closed_message' => $open ? null : OnlineChannelAvailability::CLOSED_MESSAGE,
            'min_order' => (float) $settings->min_order,
            'cod_enabled' => (bool) $settings->cod_enabled,
            'packing_flat' => $packingFlat,
            'cuisines' => $cuisineList,
            'items' => $out,
        ]);
    }

    /** Category and branch names are stored as JSON translations; show the English label. */
    private function label(string $raw): string
    {
        $decoded = json_decode($raw, true);

        return is_array($decoded) ? (string) ($decoded['en'] ?? reset($decoded)) : $raw;
    }
}
