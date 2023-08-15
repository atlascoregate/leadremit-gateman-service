<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\QueryController;
use App\Http\Controllers\RefundController;
use App\Http\Controllers\InitiateController;
use App\Http\Controllers\SubmitOtpController;
use App\Http\Controllers\SubmitPinController;
use App\Http\Controllers\SubmitPhoneController;
use App\Http\Controllers\RedirectAuthController;


Route::middleware(['api.header'])->group(function () {

    Route::post('initiate', InitiateController::class);

    Route::post('submit-pin', SubmitPinController::class);
    Route::post('submit-otp', SubmitOtpController::class);
    Route::post('submit-phone', SubmitPhoneController::class);

    Route::post('redirect-auth-callback', RedirectAuthController::class);

    Route::get('query/{reference}', QueryController::class);
    Route::post('refund', RefundController::class);
    
    // Route::post('merchant', [MerchantController::class, 'create']);
    // Route::post('merchant/rotate-keys', [MerchantController::class, 'rotateKeys']);
    // Route::get('merchant/{merchant_uuid}', [MerchantController::class, 'show']);
});
