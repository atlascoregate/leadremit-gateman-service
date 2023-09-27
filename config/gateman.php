<?php

use App\Enums\DcrProvider;

return [
    'api_instance'  => env('API_INSTANCE', 'production'),
    'payment_email' => env('PAYMENT_EMAIL', 'hello@sarepay.com'),
    'secret_key'    => env('ENCRYPTION_SECRET_KEY'),
    'iv'            => env('ENCRYPTION_IV'),
    'public_gateway' => env('PUBLIC_GATEWAY_BASEURL'),
    'testing_provider' => env('TEST_ENV_PROVIDER', DcrProvider::PAYSTACK)
];
