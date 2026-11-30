<?php

use Modules\User\Enums\PermissionAction as Action;

return [
    'name' => 'Indent',

    // Permission keys produced: admin.<key>.<action>. Each approval level has its own group so roles can
    // grant one level without the other. The chain itself is set in Settings > Indent.
    'permissions' => [
        'indents' => [Action::Index, Action::Show, Action::Create, Action::Edit, Action::Receive],
        'indent_masters' => [Action::Index, Action::Create, Action::Edit, Action::Destroy],
        'indent_store' => [Action::Index, Action::Prepare, Action::Close],
        'indent_approval_department' => [Action::Approve],
        'indent_approval_store' => [Action::Approve],
        'indent_approval_purchase' => [Action::Approve],
        'indent_approval_management' => [Action::Approve],
        'indent_templates' => [Action::Index, Action::Show, Action::Create, Action::Edit, Action::Destroy],
    ],

    /*
     * Default approval chain, used until an admin saves one in Settings > Indent.
     * Level 1 approves first; the indent is approved after the last level.
     */
    'approval_levels' => [
        ['name' => 'Department head', 'permission' => 'admin.indent_approval_department.approve'],
        ['name' => 'Store manager', 'permission' => 'admin.indent_approval_store.approve'],
    ],

    'number_prefix' => 'IND',
];
