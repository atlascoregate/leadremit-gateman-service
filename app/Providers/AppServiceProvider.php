<?php

namespace App\Providers;

use App\Utilities\Utility;
use Laravel\Passport\Passport;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        Passport::ignoreRoutes();
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $uba_config = config('gateman.uba');

        Http::macro('uba', function () use ($uba_config) {
            return Http::withHeaders([
                "Content-Type" => "application/json",
                "cache-control" => "no-cache"
            ])->baseUrl(Utility::throwFalsey($uba_config['base_url']))
                ->withToken(Utility::throwFalsey($uba_config['api_key']));
        });
    }
}
