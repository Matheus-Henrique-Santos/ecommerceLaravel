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

    'gateways' => [

        'fake' => [
            'webhook_secret' => env('PAYMENT_FAKE_WEBHOOK_SECRET', ''),
        ],

    ],

];
