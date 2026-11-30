<?php

use Modules\User\Enums\PermissionAction as Action;

return [
    'name' => 'SalesInsights',

    'permissions' => [
        'sales_insights' => [Action::Index],
    ],

    // Read-only database account used for every query in this module. It only has SELECT on the
    // forkiva schema, so the module cannot write even if a query is wrong. Credentials come from .env.
    'readonly' => [
        'username' => env('SALES_RO_DB_USERNAME'),
        'password' => env('SALES_RO_DB_PASSWORD'),
    ],
];
