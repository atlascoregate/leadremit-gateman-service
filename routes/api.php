<?php

use App\Http\Controllers\CronController;
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\QueryController;
use App\Http\Controllers\RefundController;
use App\Http\Controllers\InitiateController;
use App\Http\Controllers\ProviderController;
use App\Http\Controllers\SubmitOtpController;
use App\Http\Controllers\SubmitPinController;
use App\Http\Controllers\RedirectAuthController;

Route::middleware(['api.header'])->group(function () {
    Route::post('get-provider', ProviderController::class);
    Route::post('initiate', InitiateController::class);
    Route::post('submit-pin', SubmitPinController::class);
    Route::post('submit-otp', SubmitOtpController::class);
    Route::post('redirect-auth-callback', RedirectAuthController::class);
    Route::get('query/{reference}', QueryController::class);
    Route::post('refund', RefundController::class);
});

Route::get('/cron/process', [CronController::class, 'markTransactionAsAbandoned']);
