<?php

namespace Modules\Indent\Services\IndentTemplate;

use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Indent\Models\IndentDepartment;
use Modules\Indent\Models\IndentTemplate;
use Modules\Inventory\Models\Ingredient;

/**
 * Department templates: a saved item list per department that users load into a new indent.
 * Templates never change stock; they only pre-fill an indent's lines.
 */
class IndentTemplateService
{
    /**
     * @return Collection<int, IndentTemplate>
     */
    public function list(int $branchId, ?int $departmentId = null): Collection
    {
        return IndentTemplate::query()
            ->with('department:id,name,code')
            ->withCount('items')
            ->where('branch_id', $branchId)
            ->where('is_active', true)
            ->when($departmentId, fn ($query, $id) => $query->where('department_id', $id))
            ->orderBy('name')
            ->get();
    }

    public function find(int $id): IndentTemplate
    {
        return IndentTemplate::query()
            ->with(['department:id,name,code', 'items.ingredient:id,name,unit_id', 'items.unit:id,name,symbol'])
            ->findOrFail($id);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function store(int $branchId, array $data, int $actorId): IndentTemplate
    {
        $this->assertDepartment($branchId, (int) $data['department_id']);
        $items = $this->assertItems($branchId, $data['items']);

        return DB::transaction(function () use ($branchId, $data, $items, $actorId) {
            $template = IndentTemplate::query()->create([
                'branch_id' => $branchId,
                'department_id' => (int) $data['department_id'],
                'name' => $data['name'],
                'is_active' => $data['is_active'] ?? true,
            ]);

            $template->items()->createMany($items);

            return $this->find($template->id);
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(int $id, array $data): IndentTemplate
    {
        $template = IndentTemplate::query()->findOrFail($id);
        $items = isset($data['items']) ? $this->assertItems((int) $template->branch_id, $data['items']) : null;

        if (isset($data['department_id'])) {
            $this->assertDepartment((int) $template->branch_id, (int) $data['department_id']);
        }

        DB::transaction(function () use ($template, $data, $items) {
            $template->update(array_filter([
                'department_id' => $data['department_id'] ?? null,
                'name' => $data['name'] ?? null,
                'is_active' => $data['is_active'] ?? null,
            ], fn ($value) => $value !== null));

            if ($items !== null) {
                $template->items()->delete();
                $template->items()->createMany($items);
            }
        });

        return $this->find($template->id);
    }

    public function destroy(int $id): void
    {
        IndentTemplate::query()->findOrFail($id)->delete();
    }

    private function assertDepartment(int $branchId, int $departmentId): void
    {
        $exists = IndentDepartment::query()
            ->where('branch_id', $branchId)
            ->whereKey($departmentId)
            ->where('is_active', true)
            ->exists();

        if (! $exists) {
            throw ValidationException::withMessages(['department_id' => 'Choose an active department for this branch.']);
        }
    }

    /**
     * Each item must be in this branch or the shared catalogue, appear once, and have a quantity above zero.
     *
     * @param  array<int, array{ingredient_id: int|string, default_qty: int|string|float, remarks?: string|null}>  $items
     * @return list<array{ingredient_id: int, unit_id: int|null, default_qty: string, remarks: string|null}>
     */
    private function assertItems(int $branchId, array $items): array
    {
        if ($items === []) {
            throw ValidationException::withMessages(['items' => 'Add at least one item to the template.']);
        }

        $seen = [];
        $clean = [];

        foreach (array_values($items) as $index => $line) {
            $ingredientId = (int) $line['ingredient_id'];

            if (isset($seen[$ingredientId])) {
                throw ValidationException::withMessages(["items.{$index}.ingredient_id" => 'Each item can appear only once in a template.']);
            }

            $ingredient = Ingredient::query()
                ->where(fn ($query) => $query->where('branch_id', $branchId)->orWhereNull('branch_id'))
                ->find($ingredientId);

            if ($ingredient === null) {
                throw new ModelNotFoundException('Item not found for this branch.');
            }

            $quantity = (float) $line['default_qty'];

            if (! is_numeric($line['default_qty']) || $quantity <= 0) {
                throw ValidationException::withMessages(["items.{$index}.default_qty" => 'Default quantity must be more than zero.']);
            }

            $seen[$ingredientId] = true;
            $clean[] = [
                'ingredient_id' => $ingredientId,
                'unit_id' => isset($line['unit_id']) ? (int) $line['unit_id'] : $ingredient->unit_id,
                'default_qty' => number_format($quantity, 3, '.', ''),
                'remarks' => $line['remarks'] ?? null,
            ];
        }

        return $clean;
    }
}
