<?php

namespace Modules\Inventory\Http\Controllers\Api\V1;

use DomainException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;
use Modules\Support\ApiResponse;
use Modules\Inventory\Services\Recipe\RecipeImageConverter;
use Modules\Inventory\Services\Recipe\RecipeService;

/** Recipe cards API for the admin Vue pages. Business rules live in RecipeService. */
class RecipeController extends Controller
{
    public function __construct(private RecipeService $recipes) {}

    public function index(): JsonResponse
    {
        $latest = DB::table('recipes')->selectRaw('MAX(id) AS id')->groupBy('recipe_key');
        $rows = DB::table('recipes')->whereIn('id', $latest)->orderBy('kind')->orderBy('id')->get();
        $published = DB::table('recipes')->where('status', 'published')->orderByDesc('version')->get()->unique('recipe_key')->keyBy('recipe_key');

        return ApiResponse::success($rows->map(fn ($r) => [
            'id' => $r->id,
            'recipe_key' => $r->recipe_key,
            'kind' => $r->kind,
            'status' => $r->status,
            'version' => (int) $r->version,
            'name' => $this->en($r->name),
            'dietary_class' => $r->dietary_class,
            'cost_per_portion' => $r->cost_per_portion === null ? null : round((float) $r->cost_per_portion, 2),
            'yield_measured' => (bool) $r->yield_measured,
            'published_version' => $published->get($r->recipe_key)?->version,
        ])->values());
    }

    public function meta(): JsonResponse
    {
        $ingredients = DB::table('ingredients as i')->join('units as u', 'u.id', '=', 'i.unit_id')
            ->whereNull('i.deleted_at')->orderBy('i.name')
            ->get(['i.id', 'i.name', 'i.dietary_class', 'i.contains_onion_garlic', 'i.allergens', 'u.symbol']);
        $preps = DB::table('recipes')->where('kind', 'prep')->where('status', 'published')->orderByDesc('version')
            ->get()->unique('recipe_key')->values();
        $products = DB::table('products')->orderBy('id')->get(['id', 'name']);

        return ApiResponse::success([
            'ingredients' => $ingredients->map(fn ($i) => [
                'id' => $i->id,
                'name' => $this->en($i->name),
                'unit' => $this->en($i->symbol),
                'dietary_class' => $i->dietary_class,
                'contains_onion_garlic' => (bool) $i->contains_onion_garlic,
                'allergens' => json_decode((string) ($i->allergens ?? '[]'), true) ?: [],
            ])->values(),
            'preps' => $preps->map(fn ($p) => ['recipe_key' => $p->recipe_key, 'name' => $this->en($p->name), 'unit' => $p->portion_unit])->values(),
            'products' => $products->map(fn ($p) => ['id' => $p->id, 'name' => $this->en($p->name)])->values(),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $d = $request->validate(['kind' => 'required|in:dish,prep', 'name' => 'required|string|max:120']);
        try {
            $id = $this->recipes->createDraft($d['kind'], ['en' => $d['name']]);
        } catch (DomainException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return ApiResponse::success(['id' => $id], 201);
    }

    public function show(int $id): JsonResponse
    {
        $r = DB::table('recipes')->where('id', $id)->first();
        if (! $r) {
            return response()->json(['message' => 'Recipe not found.'], 404);
        }
        $lines = DB::table('recipe_lines')->where('recipe_id', $id)->orderBy('sort')->get()->map(fn ($l) => [
            'type' => $l->line_type,
            'ref' => $l->line_type === 'prep' ? $l->sub_recipe_key : (string) $l->ingredient_id,
            'quantity' => (float) $l->quantity,
            'unit' => $l->unit,
            'loss_pct' => (float) $l->loss_pct,
        ])->values();

        $cost = null;
        $attrs = $this->recipes->attributes($id);
        if ($r->status !== 'draft') {
            try {
                $cost = $this->recipes->cost($id);
            } catch (DomainException $e) {
                $cost = ['error' => $e->getMessage()];
            }
        }

        return ApiResponse::success([
            'id' => $r->id,
            'recipe_key' => $r->recipe_key,
            'kind' => $r->kind,
            'status' => $r->status,
            'version' => (int) $r->version,
            'card' => [
                'name' => $this->en($r->name),
                'product_id' => $r->product_id,
                'cuisine' => $r->cuisine,
                'spice_level' => $r->spice_level,
                'method' => $r->method,
                'serving_tool' => $r->serving_tool,
                'portion_qty' => (float) $r->portion_qty,
                'portion_unit' => $r->portion_unit,
                'batch_yield_qty' => $r->batch_yield_qty === null ? null : (float) $r->batch_yield_qty,
                'yield_measured' => (bool) $r->yield_measured,
                'image_media_id' => $r->image_media_id,
                'image_url' => $r->image_media_id ? \Modules\Media\Models\Media::query()->find($r->image_media_id)?->preview_image_url : null,
            ],
            'lines' => $lines,
            'attributes' => $attrs,
            'cost' => $cost,
        ]);
    }

    public function update(Request $request, int $id): JsonResponse
    {
        $d = $request->validate([
            'card.name' => 'required|string|max:120',
            'card.product_id' => 'nullable|integer',
            'card.cuisine' => 'nullable|string|max:60',
            'card.spice_level' => 'nullable|string|max:20',
            'card.method' => 'nullable|string|max:5000',
            'card.serving_tool' => 'nullable|string|max:80',
            'card.portion_qty' => 'required|numeric|min:0.0001',
            'card.portion_unit' => 'nullable|string|max:20',
            'card.batch_yield_qty' => 'nullable|numeric|min:0',
            'card.yield_measured' => 'nullable|boolean',
            'card.image_media_id' => 'nullable|integer|exists:media,id',
            'lines' => 'present|array',
            'lines.*.type' => 'required|in:ingredient,prep',
            'lines.*.ref' => 'required|string',
            'lines.*.quantity' => 'required|numeric|min:0.0001',
            'lines.*.unit' => 'nullable|string|max:20',
            'lines.*.loss_pct' => 'nullable|numeric|min:0|max:94.99',
        ]);
        try {
            $card = $d['card'];
            $card['name'] = ['en' => $card['name']];
            $this->recipes->saveDraft($id, $card, $d['lines']);
        } catch (DomainException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return ApiResponse::success(['saved' => true]);
    }

    /** OCR a recipe card photo into suggested lines. Suggestions only; nothing is saved. */
    public function convertImage(Request $request, RecipeImageConverter $converter): JsonResponse
    {
        $d = $request->validate(['media_id' => 'required|integer|exists:media,id']);
        try {
            return ApiResponse::success($converter->convert((int) $d['media_id']));
        } catch (DomainException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }
    }

    public function destroy(int $id): JsonResponse
    {
        try {
            $this->recipes->delete($id);
        } catch (DomainException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return ApiResponse::success(['deleted' => true]);
    }

    public function retire(int $id): JsonResponse
    {
        try {
            $this->recipes->retire($id);
        } catch (DomainException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return ApiResponse::success(['retired' => true]);
    }

    public function publish(int $id): JsonResponse
    {
        try {
            $this->recipes->publish($id, (int) auth()->id());
        } catch (DomainException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return ApiResponse::success(['published' => true]);
    }

    public function newVersion(int $id): JsonResponse
    {
        $key = DB::table('recipes')->where('id', $id)->value('recipe_key');
        try {
            $new = $this->recipes->newVersion((string) $key);
        } catch (DomainException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return ApiResponse::success(['id' => $new], 201);
    }

    public function ingredientAttributes(Request $request, int $ingredientId): JsonResponse
    {
        $d = $request->validate([
            'dietary_class' => 'nullable|in:veg,non_veg,egg,vegan',
            'contains_onion_garlic' => 'nullable|boolean',
            'allergens' => 'nullable|array',
            'allergens.*' => 'string|max:40',
        ]);
        try {
            $this->recipes->setIngredientAttributes($ingredientId, $d['dietary_class'] ?? null,
                (bool) ($d['contains_onion_garlic'] ?? false), $d['allergens'] ?? []);
        } catch (DomainException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return ApiResponse::success(['saved' => true]);
    }

    private function en(mixed $json): string
    {
        $d = is_string($json) ? json_decode($json, true) : $json;

        return is_array($d) ? (string) ($d['en'] ?? reset($d) ?: '') : (string) $json;
    }
}
