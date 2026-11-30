<?php

return [
    'attributes' => [
        'indents' => [
            'branch_id' => 'branch',
            'department_id' => 'department',
            'cost_centre_id' => 'cost centre',
            'issue_store_id' => 'issue store',
            'priority' => 'priority',
            'indent_date' => 'indent date',
            'required_at' => 'required date',
            'purpose' => 'purpose',
            'remarks' => 'remarks',
            'items' => 'items',
            'items.*.ingredient_id' => 'item',
            'items.*.unit_id' => 'unit',
            'items.*.requested_qty' => 'requested quantity',
            'items.*.remarks' => 'item remarks',
            'decision' => 'decision',
            'lines' => 'lines',
            'lines.*.id' => 'line',
            'lines.*.approved_qty' => 'approved quantity',
            'lines.*.reason' => 'line reason',
        ],
    ],
];
