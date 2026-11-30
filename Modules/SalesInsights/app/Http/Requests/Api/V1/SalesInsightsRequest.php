<?php

namespace Modules\SalesInsights\Http\Requests\Api\V1;

use Illuminate\Validation\Validator;
use Modules\Core\Http\Requests\Request;
use Modules\SalesInsights\Services\SalesInsightsService;

class SalesInsightsRequest extends Request
{
    /**
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return [
            'date_from' => ['nullable', 'date_format:Y-m-d'],
            'date_to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:date_from'],
            'branch_id' => ['nullable', 'integer', 'exists:branches,id,deleted_at,NULL'],
            'sort' => ['nullable', 'in:quantity,revenue'],
            'limit' => ['nullable', 'integer', 'min:1', 'max:'.SalesInsightsService::MAX_PRODUCT_ROWS],
            'q' => ['nullable', 'string', 'min:2', 'max:100'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator) {
            $from = $this->input('date_from');
            $to = $this->input('date_to');

            if ($from && $to && (strtotime($to) - strtotime($from)) / 86400 >= SalesInsightsService::MAX_DAYS) {
                $validator->errors()->add('date_to', 'The date range is limited to '.SalesInsightsService::MAX_DAYS.' days.');
            }
        });
    }

    protected function availableAttributes(): string
    {
        return 'salesinsights::attributes';
    }
}
