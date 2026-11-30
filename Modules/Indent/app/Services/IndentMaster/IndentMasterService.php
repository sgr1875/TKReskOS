<?php

namespace Modules\Indent\Services\IndentMaster;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;
use Modules\Indent\Enums\StockLocationType;
use Modules\Indent\Models\IndentCostCentre;
use Modules\Indent\Models\IndentDepartment;
use Modules\Indent\Models\StockLocation;

/**
 * Departments, cost centres and stock locations, scoped to one branch.
 * Codes are unique per branch; a cost centre must belong to an existing department.
 */
class IndentMasterService
{
    /**
     * @return array<string, class-string<Model>>
     */
    public static function types(): array
    {
        return [
            'departments' => IndentDepartment::class,
            'cost-centres' => IndentCostCentre::class,
            'stock-locations' => StockLocation::class,
        ];
    }

    public function list(string $type, int $branchId): \Illuminate\Support\Collection
    {
        return $this->modelFor($type)::query()
            ->where('branch_id', $branchId)
            ->orderBy('name')
            ->get();
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function store(string $type, int $branchId, array $data, int $actorId): Model
    {
        $class = $this->modelFor($type);

        $this->assertCodeFree($class, $branchId, $data['code']);
        $this->assertDepartment($type, $branchId, $data);

        return $class::query()->create([
            ...$this->attributes($type, $data),
            'branch_id' => $branchId,
            'created_by' => $actorId,
        ]);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(string $type, int $id, array $data): Model
    {
        $class = $this->modelFor($type);
        $record = $class::query()->findOrFail($id);

        $this->assertCodeFree($class, (int) $record->branch_id, $data['code'], $record->getKey());
        $this->assertDepartment($type, (int) $record->branch_id, $data);

        $record->update($this->attributes($type, $data));

        return $record->refresh();
    }

    public function destroy(string $type, int $id): void
    {
        $class = $this->modelFor($type);
        $record = $class::query()->findOrFail($id);

        if ($type === 'departments' && $record->costCentres()->exists()) {
            throw ValidationException::withMessages(['id' => ['Remove the cost centres of this department first.']]);
        }

        $record->delete();
    }

    /**
     * @return class-string<Model>
     */
    private function modelFor(string $type): string
    {
        return self::types()[$type] ?? abort(404);
    }

    /**
     * @param  class-string<Model>  $class
     */
    private function assertCodeFree(string $class, int $branchId, string $code, ?int $ignoreId = null): void
    {
        $taken = $class::query()->withoutGlobalScopes()
            ->where('branch_id', $branchId)
            ->where('code', $code)
            ->when($ignoreId, fn ($query) => $query->whereKeyNot($ignoreId))
            ->exists();

        if ($taken) {
            throw ValidationException::withMessages(['code' => ['This code is already used in this branch.']]);
        }
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function assertDepartment(string $type, int $branchId, array $data): void
    {
        if ($type !== 'cost-centres' && $type !== 'stock-locations') {
            return;
        }

        if (empty($data['department_id'])) {
            return;
        }

        $exists = IndentDepartment::query()->withoutGlobalScopes()
            ->where('branch_id', $branchId)
            ->whereKey($data['department_id'])
            ->exists();

        if (! $exists) {
            throw ValidationException::withMessages(['department_id' => ['Choose a department from this branch.']]);
        }
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function attributes(string $type, array $data): array
    {
        $attributes = [
            'name' => $data['name'],
            'code' => $data['code'],
            'is_active' => (bool) ($data['is_active'] ?? true),
        ];

        if ($type === 'cost-centres') {
            $attributes['department_id'] = $data['department_id'] ?? null;
        }

        if ($type === 'stock-locations') {
            $attributes['type'] = StockLocationType::from($data['type'])->value;
            $attributes['department_id'] = $data['department_id'] ?? null;
        }

        return $attributes;
    }
}
