<?php

use Modules\User\Enums\PermissionAction as Action;

return [
    'permissions' => [
        'deliveries' => [Action::Index, Action::Create, Action::Edit],
        'delivery_riders' => [Action::Index, Action::Create, Action::Edit, Action::Destroy],
    ],
];
