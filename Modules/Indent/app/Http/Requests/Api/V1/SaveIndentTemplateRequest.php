<?php

namespace Modules\Indent\Http\Requests\Api\V1;

use Modules\Core\Http\Requests\Request;

class SaveIndentTemplateRequest extends Request
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'branch_id' => 'nullable|integer|exists:branches,id',
            'department_id' => 'required|integer|exists:indent_departments,id',
            'name' => 'required|string|max:120',
            'is_active' => 'nullable|boolean',
            'items' => 'required|array|min:1|max:200',
            'items.*.ingredient_id' => 'required|integer|exists:ingredients,id',
            'items.*.unit_id' => 'nullable|integer|exists:units,id',
            'items.*.default_qty' => 'required|numeric|gt:0|max:999999999',
            'items.*.remarks' => 'nullable|string|max:255',
        ];
    }

    /** {@inheritDoc} */
    protected function availableAttributes(): string
    {
        return 'indent::attributes.indents';
    }
}
