<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Default payment gateway
    |--------------------------------------------------------------------------
    |
    | Driver bound to App\Payments\PaymentGateway:
    | - "fake": creates pending charges locally and accepts webhooks signed
    |   with HMAC-SHA256, exactly like a real provider would send them
    |   (development and tests only);
    | - "boleto-api": issues boletos on the boleto-api service and receives
    |   its boleto.paid / boleto.canceled webhooks.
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
    | and gives the units (and the coupon use) back. A charge that can be
    | paid for longer (a boleto, until its due date plus the grace days)
    | keeps its order pending until the charge expires.
    |
    */

    'pending_order_ttl_minutes' => (int) env('PENDING_ORDER_TTL_MINUTES', 30),

    'gateways' => [

        'fake' => [
            'webhook_secret' => env('PAYMENT_FAKE_WEBHOOK_SECRET', ''),
        ],

        'boleto-api' => [
            'url' => env('BOLETO_API_URL', ''),
            'key' => env('BOLETO_API_KEY', ''),
            'webhook_secret' => env('BOLETO_API_WEBHOOK_SECRET', ''),
            'due_days' => (int) env('BOLETO_API_DUE_DAYS', 3),
            // business days after the last payable day, for the bank to confirm the payment
            'grace_days' => (int) env('BOLETO_API_GRACE_DAYS', 3),
            'timeout' => (int) env('BOLETO_API_TIMEOUT', 10),
        ],

    ],

];
