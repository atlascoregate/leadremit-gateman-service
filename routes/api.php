<?php

use App\Http\Controllers\AvailabilityController;
use Illuminate\Support\Facades\Route;

use App\Http\Controllers\QueryController;
use App\Http\Controllers\ChargeController;
use App\Http\Controllers\RefundController;
use App\Http\Controllers\MerchantController;
use App\Http\Controllers\ConfirmationController;


Route::group([
    'as' => 'passport.',
    'prefix' => config('passport.path', 'oauth'),
    'namespace' => '\Laravel\Passport\Http\Controllers',
], function () {
    Route::post('/token', [
        'uses' => 'AccessTokenController@issueToken',
        'as' => 'token',
        'middleware' => 'throttle',
    ]);
});

Route::middleware(['client:api_only'])->group(function () {
    Route::post('charge', ChargeController::class);
    Route::post('confirm', ConfirmationController::class);
    Route::get('query/{reference}', QueryController::class);
    Route::post('refund', RefundController::class);
    Route::post('check', AvailabilityController::class);
    
    Route::post('merchant', [MerchantController::class, 'create']);
    Route::post('merchant/rotate-keys', [MerchantController::class, 'rotateKeys']);
    Route::get('merchant/{merchant_uuid}', [MerchantController::class, 'show']);

});
