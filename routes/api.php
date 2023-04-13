<?php

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Api\QueryController;
use App\Http\Controllers\Api\ChargeController;
use App\Http\Controllers\Api\ConfirmationController;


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
    Route::get('query/{merchant_tranx_reference}/{merchant_uuid}', QueryController::class);
});
