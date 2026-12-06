<?php

namespace Modules\Product\Http\Controllers\Api\V1;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Validation\Rule;
use Modules\Product\Models\Cuisine;
use Modules\Product\Models\Product;
use Modules\Support\ApiResponse;

/** Admin API for cuisines and each product's cuisines. The storefront reads them from the public menu. */
class CuisineController extends Controller
{
    public function index(): JsonResponse
    {
        $rows = Cuisine::query()->withCount('products')->orderBy('sort_order')->orderBy('name')->get()
            ->map(fn (Cuisine $c) => [
                'id' => $c->id, 'name' => $c->name, 'slug' => $c->slug, 'sort_order' => $c->sort_order,
                'is_active' => $c->is_active, 'product_count' => $c->products_count,
            ]);

        return ApiResponse::success(body: $rows);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $this->validated($request, null);
        $cuisine = Cuisine::query()->create($data);

        return ApiResponse::success(body: $cuisine, message: 'Cuisine created.', code: 201);
    }

    public function update(Request $request, int $id): JsonResponse
    {
        $cuisine = Cuisine::query()->findOrFail($id);
        $cuisine->update($this->validated($request, $id));

        return ApiResponse::success(body: $cuisine->refresh(), message: 'Cuisine updated.');
    }

    public function destroy(int $id): JsonResponse
    {
        Cuisine::query()->findOrFail($id)->delete();

        return ApiResponse::success(message: 'Cuisine deleted.');
    }

    /** Replaces the cuisines of one product. Send an empty list to clear them. */
    public function syncProduct(Request $request, int $productId): JsonResponse
    {
        $product = Product::query()->findOrFail($productId);
        $data = $request->validate([
            'cuisine_ids' => ['present', 'array', 'max:10'],
            'cuisine_ids.*' => ['integer', 'exists:cuisines,id'],
        ]);
        $product->cuisines()->sync(array_values(array_unique($data['cuisine_ids'])));

        return ApiResponse::success(
            body: $product->cuisines()->get(['cuisines.id', 'cuisines.name', 'cuisines.slug'])->values(),
            message: 'Cuisines saved.',
        );
    }

    private function validated(Request $request, ?int $id): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'min:2', 'max:60', Rule::unique('cuisines', 'name')->ignore($id)],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:999'],
            'is_active' => ['nullable', 'boolean'],
        ]);
        $data['name'] = trim($data['name']);
        $data['slug'] = \Illuminate\Support\Str::slug($data['name']);
        $data['sort_order'] = (int) ($data['sort_order'] ?? 0);
        $data['is_active'] = (bool) ($data['is_active'] ?? true);

        return $data;
    }
}
