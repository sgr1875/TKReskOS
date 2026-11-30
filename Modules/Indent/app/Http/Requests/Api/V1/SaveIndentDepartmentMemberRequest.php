<?php

namespace Modules\Indent\Http\Requests\Api\V1;

use Illuminate\Validation\Rule;
use Modules\Core\Http\Requests\Request;
use Modules\Indent\Models\IndentDepartmentMember;

class SaveIndentDepartmentMemberRequest extends Request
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
            'user_id' => 'required|integer|exists:users,id',
            'role' => ['required', 'string', Rule::in(IndentDepartmentMember::ROLES)],
        ];
    }

    /** {@inheritDoc} */
    protected function availableAttributes(): string
    {
        return 'indent::attributes.indents';
    }
}
