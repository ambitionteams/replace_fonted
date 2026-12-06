<?php

namespace App\Providers;

use App\Auth\LegacyAwareUserProvider;
use App\Services\Brand\BrandService;
use App\Services\Brand\ThemeManager;
use App\Services\Pricing\PricingService;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(PricingService::class);
        $this->app->singleton(BrandService::class);
        $this->app->singleton(ThemeManager::class);
    }

    public function boot(): void
    {
        Auth::provider('legacy-eloquent', fn ($app, array $config) => new LegacyAwareUserProvider($app['hash'], $config['model']));

        // White-label: admin settings overlay config('ambition.*'), then the active theme's views are registered.
        $this->app->make(BrandService::class)->apply();
        $this->app->make(ThemeManager::class)->boot();
    }
}
