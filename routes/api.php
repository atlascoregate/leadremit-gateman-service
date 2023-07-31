<?php

use App\Http\Controllers\AvailabilityController;
use Illuminate\Support\Facades\Route;

use App\Http\Controllers\QueryController;
use App\Http\Controllers\ChargeController;
use App\Http\Controllers\RefundController;
use App\Http\Controllers\MerchantController;
use App\Http\Controllers\ConfirmationController;
use App\Http\Controllers\SubmitPinController;

Route::middleware(['api.header'])->group(function () {

    Route::post('charge', ChargeController::class);

    Route::post('submit-pin', SubmitPinController::class);

    Route::get('query/{reference}', QueryController::class);
    Route::post('refund', RefundController::class);
    
    Route::post('merchant', [MerchantController::class, 'create']);
    Route::post('merchant/rotate-keys', [MerchantController::class, 'rotateKeys']);
    Route::get('merchant/{merchant_uuid}', [MerchantController::class, 'show']);

});
