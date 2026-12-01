<?php

use Modules\Order\Services\Order\OrderServiceInterface;
use Modules\Order\Services\Reason\ReasonServiceInterface;
use Modules\User\Enums\PermissionAction as Action;

return [
    'permissions' => [
        'orders' => [
            Action::Index,
            Action::Show,
            Action::Create,
            Action::Edit,
            Action::Export,
            Action::Cancel,
            Action::Refund,
            Action::Active,
            Action::Upcoming,
            Action::ReceivePayment,
            Action::UpdateStatus,
            Action::Financials,
            Action::Print,
        ],
        'reasons' => [Action::Index, Action::Show, Action::Create, Action::Edit, Action::Destroy, Action::Export],
    ],

    // WhatsApp ordering: Evolution webhook token. Set WHATSAPP_ORDER_WEBHOOK_TOKEN in .env (never commit the value).
    'whatsapp_orders' => [
        'webhook_token' => env('WHATSAPP_ORDER_WEBHOOK_TOKEN'),
        'customer_sync_token' => env('WHATSAPP_CUSTOMER_SYNC_TOKEN'),
        'upi_id' => env('WHATSAPP_UPI_ID'),
        'upi_name' => env('WHATSAPP_UPI_NAME'),
    ],

    'export_resources' => [
        'orders' => OrderServiceInterface::class,
        'reasons' => ReasonServiceInterface::class,
    ],
];
