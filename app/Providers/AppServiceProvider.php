<?php

namespace App\Providers;

use App\Factory\ProviderFactory;
use Illuminate\Support\ServiceProvider;
use App\Http\Controllers\ChargeController;
use App\Http\Controllers\SubmitOtpController;
use App\Http\Controllers\SubmitPinController;
use App\Http\Controllers\SubmitPhoneController;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->singleton(ChargeController::class, function ($app) {
            return new ChargeController(new ProviderFactory);
        });

        $this->app->singleton(SubmitOtpController::class, function ($app) {
            return new SubmitOtpController(new ProviderFactory);
        });

        $this->app->singleton(SubmitPinController::class, function ($app) {
            return new SubmitPinController(new ProviderFactory);
        });

        $this->app->singleton(SubmitPhoneController::class, function ($app) {
            return new SubmitPhoneController(new ProviderFactory);
        });
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {

    }
}
