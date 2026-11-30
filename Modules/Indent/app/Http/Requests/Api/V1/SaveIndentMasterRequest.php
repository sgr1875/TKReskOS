<?php

namespace Modules\Indent\Http\Requests\Api\V1;

use Modules\Core\Http\Requests\Request;

class SaveIndentMasterRequest extends Request
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $type = (string) $this->route('type');

        return [
            ...$this->getBranchRule(true),
            'branch_id' => 'nullable|integer|exists:branches,id',
            'name' => 'required|string|max:255',
            'code' => 'required|string|max:32|alpha_dash',
            'is_active' => 'nullable|boolean',
            'department_id' => 'nullable|integer|exists:indent_departments,id',
            'type' => $type === 'stock-locations' ? 'required|string|in:store,section' : 'nullable|string|in:store,section',
        ];
    }

    /** {@inheritDoc} */
    protected function availableAttributes(): string
    {
        return 'indent::attributes.indents';
    }
}
