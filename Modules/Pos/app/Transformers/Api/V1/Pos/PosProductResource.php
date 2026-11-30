<?php

namespace Modules\Pos\Transformers\Api\V1\Pos;

use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\DB;
use Modules\Order\Support\PricingCatalog;
use Modules\Product\Models\Product;
use Modules\Product\Support\ServingWindow;

/** @mixin Product */
class PosProductResource extends JsonResource
{
    /** @var array<int, string> branch timezone by menu id */
    private static array $timezones = [];

    /**
     * Transform the resource into an array.
     */
    public function toArray(Request $request): array
    {
        $windows = ServingWindow::windowsFor([$this->id])[$this->id] ?? [];
        $now = CarbonImmutable::now($this->branchTimezone());

        return [
            'pricing_taxes' => PricingCatalog::taxes($this->resource->taxes),
            'id' => $this->id,
            'name' => $this->name,
            'thumbnail' => $this->thumbnail?->preview_image_url,
            'price' => $this->price,
            'selling_price' => $this->selling_price,
            'has_special_price' => $this->hasSpecialPrice(),
            'is_new' => $this->isNew(),
            // Staff cannot add an item outside its serving window. No windows = served all day.
            'serving_now' => ServingWindow::isServingAt($windows, $now),
            'serving_text' => ServingWindow::describe($windows),
            'serving_from' => ServingWindow::nextStart($windows, $now),
            'category_ids' => $this->relationLoaded('categories') ? $this->categories->pluck('id') : [],
            'options' => $this->relationLoaded('options')
                ? PosProductOptionResource::collection($this->options)
                : [],
        ];
    }

    /** Serving windows are in the branch's timezone, so "now" must be too. */
    private function branchTimezone(): string
    {
        $menuId = (int) $this->menu_id;

        return self::$timezones[$menuId] ??= (string) (DB::table('menus')
            ->join('branches', 'branches.id', '=', 'menus.branch_id')
            ->where('menus.id', $menuId)
            ->value('branches.timezone') ?: 'UTC');
    }
}
