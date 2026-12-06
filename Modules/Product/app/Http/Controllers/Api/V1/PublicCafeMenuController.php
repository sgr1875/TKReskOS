<?php

namespace Modules\Product\Http\Controllers\Api\V1;

use Illuminate\Http\JsonResponse;
use Illuminate\Routing\Controller;
use Modules\Product\Models\Product;

/**
 * Public, read-only menu for the thayar.in cafe website (no login).
 * Returns only sellable, active products of the cafe branch. No cost, stock or internal fields.
 */
class PublicCafeMenuController extends Controller
{
    private const BRANCH_ID = 15;

    public function index(): JsonResponse
    {
        $products = Product::query()
            ->forSale()
            ->where('is_active', true)
            ->whereHas('menu', fn ($q) => $q->where('branch_id', self::BRANCH_ID)->where('is_active', true))
            ->with('categories')
            ->orderBy('id')
            ->get();

        $items = $products->map(function (Product $product) {
            $base = (float) $product->getRawOriginal('price');
            $effective = $base;

            if ($product->hasSpecialPrice()) {
                $effective = (float) $product->getSpecialPrice()->amount();
            }

            $thumb = $product->files()->wherePivot('zone', 'thumbnail')->first();

            return [
                'id' => $product->id,
                'name' => $product->getTranslation('name', 'en'),
                'price' => round($effective, 2),
                'original_price' => $effective !== $base ? round($base, 2) : null,
                'categories' => $product->categories
                    ->map(fn ($c) => $c->getTranslation('name', 'en'))
                    ->values()
                    ->all(),
                'image' => $thumb ? url('storage/'.$thumb->path) : null,
            ];
        })->values();

        return response()
            ->json(['data' => $items])
            ->header('Access-Control-Allow-Origin', 'https://thayar.in')
            ->header('Cache-Control', 'public, max-age=60');
    }
}
