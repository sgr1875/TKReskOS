<?php

// Swiggy / Zomato webhook secrets. Each platform signs its requests with HMAC-SHA256 over the raw body.
// Set the values in .env (never commit them). Until a secret is set, that platform's webhook is disabled.
return [
    // How outbound messages reach the platforms. 'simulator' writes them to storage/logs/aggregator-simulator.log.
    'channel' => env('AGGREGATOR_CHANNEL', 'simulator'),
    'platforms' => [
        'swiggy' => [
            'webhook_secret' => env('SWIGGY_WEBHOOK_SECRET', ''),
        ],
        'zomato' => [
            'webhook_secret' => env('ZOMATO_WEBHOOK_SECRET', ''),
        ],
    ],
];
