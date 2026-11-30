<?php

use Modules\User\Enums\PermissionAction as Action;

return [
    'name' => 'Hrms',

    // Permission keys produced: admin.<key>.<action>. Sensitive HR data is split by key so that salary
    // (hrms_payroll) can be granted without employee or attendance access, and the reverse.
    'permissions' => [
        'hrms_employees' => [Action::Index, Action::Show, Action::Create, Action::Edit, Action::Export],
        'hrms_shifts' => [Action::Index, Action::Create, Action::Edit, Action::Destroy],
        'hrms_attendance' => [Action::Index, Action::Create, Action::Edit, Action::Export],
        'hrms_leave' => [Action::Index, Action::Create, Action::Approve, Action::Edit],
        'hrms_payroll' => [Action::Index, Action::Show, Action::Create, Action::Edit, Action::Approve, Action::Export],
    ],
];
