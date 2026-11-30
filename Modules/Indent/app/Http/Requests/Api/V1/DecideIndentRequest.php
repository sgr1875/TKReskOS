<?php

namespace Modules\Indent\Http\Requests\Api\V1;

use Modules\Core\Http\Requests\Request;

class DecideIndentRequest extends Request
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'decision' => 'required|string|in:approve,reject,return',
            'remarks' => 'nullable|string|max:1000',
            'lines' => 'nullable|array|max:200',
            'lines.*.id' => 'required|integer',
            'lines.*.approved_qty' => 'required|numeric|min:0|max:999999999',
            'lines.*.reason' => 'nullable|string|max:255',
        ];
    }

    /** {@inheritDoc} */
    protected function availableAttributes(): string
    {
        return 'indent::attributes.indents';
    }
}
