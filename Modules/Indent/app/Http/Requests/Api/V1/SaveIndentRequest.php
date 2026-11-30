<?php

namespace Modules\Indent\Http\Requests\Api\V1;

use Modules\Core\Http\Requests\Request;

class SaveIndentRequest extends Request
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            ...$this->getBranchRule(true),
            'branch_id' => 'nullable|integer|exists:branches,id',
            'department_id' => 'required|integer|exists:indent_departments,id',
            'cost_centre_id' => 'nullable|integer|exists:indent_cost_centres,id',
            'issue_store_id' => 'nullable|integer|exists:stock_locations,id',
            'priority' => 'required|string|in:normal,urgent,critical',
            'indent_date' => 'nullable|date',
            'required_at' => 'required|date',
            'purpose' => 'required|string|max:255',
            'remarks' => 'nullable|string|max:1000',
            'items' => 'required|array|min:1|max:200',
            'items.*.ingredient_id' => 'required|integer|exists:ingredients,id',
            'items.*.unit_id' => 'nullable|integer|exists:units,id',
            'items.*.requested_qty' => 'required|numeric|gt:0|max:999999999',
            'items.*.remarks' => 'nullable|string|max:255',
        ];
    }

    /** {@inheritDoc} */
    protected function availableAttributes(): string
    {
        return 'indent::attributes.indents';
    }
}
