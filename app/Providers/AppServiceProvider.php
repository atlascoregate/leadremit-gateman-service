<?php

namespace App\Providers;

use App\Factory\ProviderFactory;
use Illuminate\Support\ServiceProvider;
use App\Http\Controllers\InitiateController;
use App\Http\Controllers\SubmitOtpController;
use App\Http\Controllers\SubmitPinController;
use App\Http\Controllers\SubmitPhoneController;
use App\Http\Controllers\RedirectAuthController;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->singleton(InitiateController::class, function ($app) {
            return new InitiateController(new ProviderFactory);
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

        $this->app->singleton(RedirectAuthController::class, function ($app) {
            return new RedirectAuthController(new ProviderFactory);
        });
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {

    }
}
