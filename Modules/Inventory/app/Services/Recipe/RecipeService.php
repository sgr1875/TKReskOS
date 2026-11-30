<?php

namespace Modules\Inventory\Services\Recipe;

use DomainException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Recipe cards: versioned dish and prep recipes with ingredient and sub-recipe lines.
 *
 * Rules enforced here:
 * - Only draft versions can be edited. Published versions are immutable; a change creates a new draft version.
 * - A sub-recipe line points at a prep family (recipe_key) and resolves to its latest published version.
 * - Circular references and nesting deeper than MAX_DEPTH are refused on save and on publish.
 * - Quantities are in the ingredient's own unit. No automatic conversion between units.
 * - Dietary class, Jain flag and allergens are derived from ingredients and sub-recipes, never typed.
 * - Cost per portion needs a measured batch yield. Without one it is returned as estimated.
 */
final class RecipeService
{
    public const MAX_DEPTH = 5;

    public const KINDS = ['dish', 'prep'];

    public const DIETARY = ['veg', 'non_veg', 'egg', 'vegan'];

    public function createDraft(string $kind, array $name, ?int $productId = null): int
    {
        if (! in_array($kind, self::KINDS, true)) {
            throw new DomainException('Kind must be dish or prep.');
        }
        if (trim((string) ($name['en'] ?? '')) === '') {
            throw new DomainException('Recipe name (English) is required.');
        }

        return DB::table('recipes')->insertGetId([
            'company_id' => 1,
            'recipe_key' => (string) Str::uuid(),
            'version' => 1,
            'kind' => $kind,
            'status' => 'draft',
            'name' => json_encode($name, JSON_UNESCAPED_UNICODE),
            'product_id' => $productId,
            'portion_qty' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    /**
     * Saves a draft card and its lines. $card: name(array), product_id, cuisine, spice_level, method(string),
     * serving_tool, portion_qty, portion_unit, batch_yield_qty, yield_measured(bool).
     * $lines: list of [type => ingredient|prep, ref => ingredient id or prep recipe_key, quantity, unit, loss_pct].
     */
    public function saveDraft(int $id, array $card, array $lines): void
    {
        $recipe = $this->find($id);
        if ($recipe->status !== 'draft') {
            throw new DomainException('Only a draft can be changed. Create a new version to edit a published recipe.');
        }
        if (trim((string) ($card['name']['en'] ?? '')) === '') {
            throw new DomainException('Recipe name (English) is required.');
        }

        $clean = $this->validateLines($recipe->recipe_key, $lines);

        DB::transaction(function () use ($id, $card, $clean) {
            DB::table('recipes')->where('id', $id)->update([
                'name' => json_encode($card['name'], JSON_UNESCAPED_UNICODE),
                'product_id' => $card['product_id'] ?? null,
                'cuisine' => $card['cuisine'] ?? null,
                'spice_level' => $card['spice_level'] ?? null,
                'method' => $card['method'] ?? null,
                'serving_tool' => $card['serving_tool'] ?? null,
                'portion_qty' => (float) ($card['portion_qty'] ?? 1),
                'portion_unit' => $card['portion_unit'] ?? null,
                'batch_yield_qty' => isset($card['batch_yield_qty']) && $card['batch_yield_qty'] !== '' ? (float) $card['batch_yield_qty'] : null,
                'yield_measured' => (bool) ($card['yield_measured'] ?? false),
                'image_media_id' => isset($card['image_media_id']) && $card['image_media_id'] !== '' ? (int) $card['image_media_id'] : null,
                'updated_at' => now(),
            ]);
            DB::table('recipe_lines')->where('recipe_id', $id)->delete();
            foreach ($clean as $i => $l) {
                DB::table('recipe_lines')->insert($l + ['recipe_id' => $id, 'sort' => $i, 'created_at' => now(), 'updated_at' => now()]);
            }
        });
    }

    /** Validates the lines against the stock units, published sub-recipes, cycles and depth. */
    private function validateLines(string $ownKey, array $lines): array
    {
        if ($lines === []) {
            throw new DomainException('A recipe needs at least one ingredient or prep line.');
        }

        $out = [];
        foreach ($lines as $n => $l) {
            $row = $n + 1;
            $qty = (float) ($l['quantity'] ?? 0);
            $loss = (float) ($l['loss_pct'] ?? 0);
            if ($qty <= 0) {
                throw new DomainException("Line $row: quantity must be more than 0.");
            }
            if ($loss < 0 || $loss >= 95) {
                throw new DomainException("Line $row: loss must be between 0 and 95 percent.");
            }

            if (($l['type'] ?? '') === 'ingredient') {
                $ing = DB::table('ingredients as i')->join('units as u', 'u.id', '=', 'i.unit_id')
                    ->where('i.id', (int) ($l['ref'] ?? 0))->whereNull('i.deleted_at')
                    ->first(['i.id', 'u.symbol']);
                if (! $ing) {
                    throw new DomainException("Line $row: ingredient not found.");
                }
                $symbol = $this->en($ing->symbol);
                $unit = trim((string) ($l['unit'] ?? $symbol));
                if ($unit !== $symbol) {
                    throw new DomainException("Line $row: unit must be $symbol (the ingredient's stock unit). Conversions are not automatic.");
                }
                $out[] = ['line_type' => 'ingredient', 'ingredient_id' => $ing->id, 'sub_recipe_key' => null,
                    'quantity' => $qty, 'unit' => $symbol, 'loss_pct' => $loss];
            } elseif (($l['type'] ?? '') === 'prep') {
                $key = (string) ($l['ref'] ?? '');
                $sub = $this->latestPublished($key);
                if (! $sub) {
                    throw new DomainException("Line $row: the prep has no published version yet.");
                }
                if ($key === $ownKey) {
                    throw new DomainException("Line $row: a recipe cannot use itself.");
                }
                if ($this->reaches($key, $ownKey, 1)) {
                    throw new DomainException("Line $row: this prep already uses this recipe (circular reference).");
                }
                $out[] = ['line_type' => 'prep', 'ingredient_id' => null, 'sub_recipe_key' => $key,
                    'quantity' => $qty, 'unit' => $sub->portion_unit, 'loss_pct' => $loss];
            } else {
                throw new DomainException("Line $row: type must be ingredient or prep.");
            }
        }

        if ($this->depthOf($out) > self::MAX_DEPTH) {
            throw new DomainException('Nesting is deeper than '.self::MAX_DEPTH.' levels.');
        }

        return $out;
    }

    /** True if published recipe $from (through prep lines) reaches $target. */
    private function reaches(string $from, string $target, int $depth): bool
    {
        if ($depth > self::MAX_DEPTH + 1) {
            return true; // too deep: treat as a refusal
        }
        $sub = $this->latestPublished($from);
        if (! $sub) {
            return false;
        }
        $keys = DB::table('recipe_lines')->where('recipe_id', $sub->id)->where('line_type', 'prep')
            ->pluck('sub_recipe_key')->all();
        foreach ($keys as $k) {
            if ($k === $target || $this->reaches($k, $target, $depth + 1)) {
                return true;
            }
        }

        return false;
    }

    private function depthOf(array $lines, int $depth = 1): int
    {
        $max = $depth;
        foreach ($lines as $l) {
            if ($l['line_type'] === 'prep') {
                $sub = $this->latestPublished($l['sub_recipe_key']);
                if ($sub) {
                    $subLines = DB::table('recipe_lines')->where('recipe_id', $sub->id)->get()->map(fn ($r) => (array) $r)->all();
                    $max = max($max, $this->depthOf($subLines, $depth + 1));
                }
            }
        }

        return $max;
    }

    /**
     * Deletes a draft version and its lines. Blocked when another recipe uses this one as a prep.
     * Published versions are locked (costs and history depend on them); retire them instead.
     */
    public function delete(int $id): void
    {
        $recipe = $this->find($id);
        if ($recipe->status !== 'draft') {
            throw new DomainException('Published versions are locked. Retire the recipe instead.');
        }

        $usedBy = DB::table('recipe_lines')
            ->where('sub_recipe_key', $recipe->recipe_key)
            ->where('recipe_id', '!=', $id)
            ->count();
        if ($usedBy > 0) {
            throw new DomainException('Another recipe uses this prep. Remove it from that recipe first.');
        }

        DB::transaction(function () use ($id) {
            DB::table('recipe_lines')->where('recipe_id', $id)->delete();
            DB::table('recipes')->where('id', $id)->delete();
        });
    }

    /**
     * Takes a published recipe out of use. It stays in history and keeps its cost, but it cannot be
     * picked as a prep in new recipes.
     */
    public function retire(int $id): void
    {
        $recipe = $this->find($id);
        if ($recipe->status !== 'published') {
            throw new DomainException('Only a published recipe can be retired.');
        }

        DB::table('recipes')->where('id', $id)->update(['status' => 'retired', 'updated_at' => now()]);
    }

    public function publish(int $id, int $userId): void
    {
        $recipe = $this->find($id);
        if ($recipe->status !== 'draft') {
            throw new DomainException('Only a draft can be published.');
        }
        if ((float) $recipe->portion_qty <= 0) {
            throw new DomainException('Portion quantity must be more than 0 before publishing.');
        }
        $lines = DB::table('recipe_lines')->where('recipe_id', $id)->get()->map(fn ($r) => (array) $r)->all();
        if ($lines === []) {
            throw new DomainException('A recipe needs at least one line before publishing.');
        }
        // Re-check cycles and depth against the current published versions.
        $this->validateLines($recipe->recipe_key, array_map(fn ($l) => [
            'type' => $l['line_type'],
            'ref' => $l['line_type'] === 'prep' ? $l['sub_recipe_key'] : $l['ingredient_id'],
            'quantity' => $l['quantity'], 'unit' => $l['unit'], 'loss_pct' => $l['loss_pct'],
        ], $lines));

        $attrs = $this->attributes($id);
        DB::transaction(function () use ($recipe, $id, $attrs, $userId) {
            DB::table('recipes')->where('recipe_key', $recipe->recipe_key)->where('status', 'published')
                ->update(['status' => 'superseded', 'updated_at' => now()]);
            DB::table('recipes')->where('id', $id)->update([
                'status' => 'published',
                'published_at' => now(),
                'published_by' => $userId,
                'dietary_class' => $attrs['dietary_class'],
                'jain_safe' => $attrs['jain_safe'],
                'allergens' => json_encode($attrs['allergens']),
                'updated_at' => now(),
            ]);
            if ($recipe->product_id) {
                DB::table('products')->where('id', $recipe->product_id)->update(['recipe_key' => $recipe->recipe_key]);
            }
        });
    }

    /** Creates the next draft version by copying the latest published version and its lines. */
    public function newVersion(string $recipeKey): int
    {
        $latest = DB::table('recipes')->where('recipe_key', $recipeKey)->orderByDesc('version')->first();
        if (! $latest) {
            throw new DomainException('Recipe not found.');
        }
        if ($latest->status === 'draft') {
            throw new DomainException('A draft version already exists. Edit it instead.');
        }
        $data = (array) $latest;
        unset($data['id']);
        $data['version'] = (int) $latest->version + 1;
        $data['status'] = 'draft';
        $data['published_at'] = null;
        $data['published_by'] = null;
        $data['created_at'] = now();
        $data['updated_at'] = now();
        $newId = DB::table('recipes')->insertGetId($data);
        $lines = DB::table('recipe_lines')->where('recipe_id', $latest->id)->get()->map(fn ($r) => (array) $r)->all();
        foreach ($lines as $l) {
            unset($l['id']);
            $l['recipe_id'] = $newId;
            $l['created_at'] = now();
            $l['updated_at'] = now();
            DB::table('recipe_lines')->insert($l);
        }

        return $newId;
    }

    /**
     * Cost of one batch and per portion. Uses current ingredient cost_per_unit and sub-recipe cost per portion.
     * Returns estimated=true when the batch yield has not been measured.
     */
    public function cost(int $id, int $depth = 1): array
    {
        if ($depth > self::MAX_DEPTH + 1) {
            throw new DomainException('Recipe nesting is too deep to cost.');
        }
        $r = $this->find($id);
        $lines = DB::table('recipe_lines as l')->leftJoin('ingredients as i', 'i.id', '=', 'l.ingredient_id')
            ->where('l.recipe_id', $id)->orderBy('l.sort')
            ->get(['l.*', 'i.name as ing_name', 'i.cost_per_unit']);

        $total = 0.0;
        $detail = [];
        foreach ($lines as $l) {
            $loss = (float) $l->loss_pct;
            $gross = (float) $l->quantity / (1 - $loss / 100);
            if ($l->line_type === 'ingredient') {
                $unit = (float) ($l->cost_per_unit ?? 0);
                $name = $this->en($l->ing_name);
            } else {
                $sub = $this->latestPublished($l->sub_recipe_key);
                if (! $sub) {
                    throw new DomainException('A sub-recipe has no published version.');
                }
                $subCost = $this->cost($sub->id, $depth + 1);
                $unit = (float) ($subCost['cost_per_portion'] ?? 0);
                $name = $this->en($sub->name);
            }
            $lineCost = $gross * $unit;
            $total += $lineCost;
            $detail[] = ['name' => $name, 'quantity' => (float) $l->quantity, 'unit' => $l->unit, 'cost' => round($lineCost, 4)];
        }

        $yield = (float) ($r->batch_yield_qty ?? 0);
        $perPortion = $yield > 0 ? $total / $yield : null;
        $estimated = ! (bool) $r->yield_measured || $yield <= 0;

        DB::table('recipes')->where('id', $id)->update([
            'cost_per_portion' => $perPortion,
            'cost_calculated_at' => now(),
        ]);

        return [
            'batch_cost' => round($total, 4),
            'cost_per_portion' => $perPortion === null ? null : round($perPortion, 4),
            'estimated' => $estimated,
            'lines' => $detail,
        ];
    }

    /** Derived dietary class, Jain flag and allergens across the whole recipe tree. */
    public function attributes(int $id): array
    {
        $ings = $this->collectIngredients($id, 1);
        $classes = array_column($ings, 'dietary_class');

        if (in_array(null, $classes, true) || in_array('', $classes, true)) {
            $dietary = 'unclassified';
        } elseif (in_array('non_veg', $classes, true)) {
            $dietary = 'non_veg';
        } elseif (in_array('egg', $classes, true)) {
            $dietary = 'egg';
        } elseif ($classes !== [] && count(array_unique($classes)) === 1 && $classes[0] === 'vegan') {
            $dietary = 'vegan';
        } else {
            $dietary = 'veg';
        }

        $jain = ! in_array(true, array_map(fn ($i) => (bool) $i['contains_onion_garlic'], $ings), true);
        $allergens = [];
        foreach ($ings as $i) {
            foreach (json_decode((string) ($i['allergens'] ?? '[]'), true) ?: [] as $a) {
                $allergens[$a] = true;
            }
        }

        return ['dietary_class' => $dietary, 'jain_safe' => $jain, 'allergens' => array_keys($allergens)];
    }

    private function collectIngredients(int $id, int $depth): array
    {
        if ($depth > self::MAX_DEPTH + 1) {
            return [];
        }
        $rows = DB::table('recipe_lines as l')->leftJoin('ingredients as i', 'i.id', '=', 'l.ingredient_id')
            ->where('l.recipe_id', $id)
            ->get(['l.line_type', 'l.sub_recipe_key', 'i.dietary_class', 'i.contains_onion_garlic', 'i.allergens']);
        $out = [];
        foreach ($rows as $r) {
            if ($r->line_type === 'ingredient') {
                $out[] = ['dietary_class' => $r->dietary_class, 'contains_onion_garlic' => (bool) $r->contains_onion_garlic, 'allergens' => $r->allergens];
            } else {
                $sub = $this->latestPublished($r->sub_recipe_key);
                if ($sub) {
                    $out = array_merge($out, $this->collectIngredients($sub->id, $depth + 1));
                }
            }
        }

        return $out;
    }

    /** Sets the facts that drive derived attributes for one ingredient. */
    public function setIngredientAttributes(int $ingredientId, ?string $dietary, bool $onionGarlic, array $allergens): void
    {
        if ($dietary !== null && ! in_array($dietary, self::DIETARY, true)) {
            throw new DomainException('Dietary class must be veg, non_veg, egg or vegan.');
        }
        DB::table('ingredients')->where('id', $ingredientId)->update([
            'dietary_class' => $dietary,
            'contains_onion_garlic' => $onionGarlic,
            'allergens' => json_encode(array_values(array_unique($allergens))),
            'updated_at' => now(),
        ]);
    }

    private function find(int $id): object
    {
        $r = DB::table('recipes')->where('id', $id)->first();
        if (! $r) {
            throw new DomainException('Recipe not found.');
        }

        return $r;
    }

    private function latestPublished(string $key): ?object
    {
        return DB::table('recipes')->where('recipe_key', $key)->where('status', 'published')
            ->orderByDesc('version')->first();
    }

    private function en(mixed $json): string
    {
        $d = is_string($json) ? json_decode($json, true) : $json;

        return is_array($d) ? (string) ($d['en'] ?? reset($d) ?: '') : (string) $json;
    }
}
