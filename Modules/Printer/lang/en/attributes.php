<?php

return [
    'printers' => [
        'name' => 'Name',
        'branch_id' => 'Branch',
        'is_active' => 'Active',
        'options.qintrix_id' => 'Qintrix ID',
        'options.paper_size' => 'Paper Size',
        'options.invoice_template_id' => 'Invoice template',
        'options.invoice_template_hint' => 'Prints invoices on this printer with the chosen template. Only templates with the same paper size are listed. Leave empty to use the built-in receipt.',
    ],
    'print_agents' => [
        'name' => 'Name',
        'branch_id' => 'Branch',
        'is_active' => 'Active',
        'api_key' => 'API Key',
        'host' => 'Host',
        'port' => 'Port',
    ],
];
