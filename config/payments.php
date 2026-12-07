<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Default payment gateway
    |--------------------------------------------------------------------------
    |
    | Driver bound to App\Payments\PaymentGateway. Only the "fake" driver
    | exists for now: it creates pending charges locally and accepts webhooks
    | signed with HMAC-SHA256, exactly like a real provider would send them.
    |
    */

    'default' => env('PAYMENT_GATEWAY', 'fake'),

    /*
    |--------------------------------------------------------------------------
    | Unpaid order lifetime
    |--------------------------------------------------------------------------
    |
    | A pending order holds its units out of stock. After this many minutes
    | without payment the scheduled orders:expire-pending command cancels it
    | and gives the units (and the coupon use) back.
    |
    */

    'pending_order_ttl_minutes' => (int) env('PENDING_ORDER_TTL_MINUTES', 30),

    'gateways' => [

        'fake' => [
            'webhook_secret' => env('PAYMENT_FAKE_WEBHOOK_SECRET', ''),
        ],

    ],

];
