<?php

return [
    'uba' => [
        'base_url' => env('UBA_BASE_URL'),
        'api_key'  => env('UBA_API_KEY')
    ],
    'gtb' => [
        'encryption_secret'   => env('GTBANK_ENCRYPTION_SECRET'),
        'base_url'            => env('GTB_BASE_URL'),
        'encryption_base_url' => env('GTB_ENCRYPTION_BASE_URL'),
        'sender'              =>  env('GTB_SENDER'),
        'terminal_id'         => env('GTB_TERMINAL_ID'),
        'merchant_id'         => env('GTB_MERCHANT_ID'),
        'merchant_name'       => env('GTB_MERCHANT_NAME')
    ],
    'fcmb' => [
        'base_url'         => env('FCMB_BASE_URL'),
        'client_id'        => env('FCMB_CLIENT_ID'),
        'client_password'  => env('FCMB_CLIENT_PASSWORD'),
        'product_id'       => env('FCMB_PRODUCT_ID'),
        'subscription_key' => env('FCMB_SUBSCRIPTION_KEY'),
        'terminal_id'      => env('FCMB_TERMINAL_ID'),
    ],
    'polaris' => [
        'base_url' => env('POLARIS_BASE_URL'),
        'api_key'  => env('POLARIS_API_KEY'),
    ],
    'paystack' => [
        'base_url' => env('PAYSTACK_BASE_URL'),
        'api_key'  => env('PAYSTACK_API_KEY')
    ],
    'interswitch' => [
        'token_base_url' => env('INTERSWITCH_TOKEN_BASE_URL'),
        'base_url'       => env('INTERSWITCH_BASE_URL'),
        'client_id'      => env('INTERSWITCH_CLIENT_ID'),
        'client_secret'  => env('INTERSWITCH_CLIENT_SECRET'),
        'exponent'       => env('INTERSWITCH_PUBLIC_EXPONENT'),
        'modulus'        => env('INTERSWITCH_MODULUS')
    ],
];
