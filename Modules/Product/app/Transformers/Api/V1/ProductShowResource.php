<?php

namespace Modules\Product\Transformers\Api\V1;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Modules\Option\Transformers\Api\V1\OptionShowResource;
use Modules\Product\Models\Product;
use Modules\Support\Enums\DateTimeFormat;

/** @mixin Product */
class ProductShowResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     */
    public function toArray(Request $request): array
    {
        return [
            ...(new ProductResource($this))->resolve(),
            'menu_id' => $this->menu_id,
            'description' => $this->description,
            'categories' => $this->relationLoaded('categories') ? $this->categories->pluck('id')->toArray() : [],
            'taxes' => $this->relationLoaded('taxes') ? $this->taxes->pluck('id')->toArray() : [],
            'options' => $this->relationLoaded('options') ? OptionShowResource::collection($this->options) : [],
            'ingredients' => $this->relationLoaded('ingredients') ? IngredientableResource::collection($this->ingredients) : [],
            'inventory_consumption_mode' => $this->inventory_consumption_mode->toTrans(),
            'produced_ingredient_id' => $this->produced_ingredient_id,
            'is_for_sale' => (bool) $this->is_for_sale,
            'internal_kind' => $this->internal_kind,
            'produced_ingredient_quantity' => $this->produced_ingredient_quantity,
            'special_price' => $this->special_price,
            'special_price_type' => $this->special_price_type,
            'packing_charge' => (float) $this->packing_charge,
            'swiggy_price' => $this->swiggy_price === null ? null : (float) $this->swiggy_price,
            'zomato_price' => $this->zomato_price === null ? null : (float) $this->zomato_price,
            'special_price_start' => dateTimeFormat($this->special_price_start, DateTimeFormat::Date),
            'special_price_end' => dateTimeFormat($this->special_price_end, DateTimeFormat::Date),
            'new_from' => dateTimeFormat($this->new_from, DateTimeFormat::Date),
            'new_to' => dateTimeFormat($this->new_to, DateTimeFormat::Date),
        ];
    }
}
