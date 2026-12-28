<?php

namespace App\Providers;

use App\Auth\LegacyAwareUserProvider;
use App\Services\Admin\StaffNotifications;
use App\Services\Brand\BrandService;
use App\Services\Brand\ThemeManager;
use App\Services\Pricing\PricingService;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(PricingService::class);
        $this->app->singleton(BrandService::class);
        $this->app->singleton(ThemeManager::class);
        $this->app->singleton(StaffNotifications::class);
    }

    public function boot(): void
    {
        Auth::provider('legacy-eloquent', fn ($app, array $config) => new LegacyAwareUserProvider($app['hash'], $config['model']));

        // Staff permissions (config/permissions.php) are Gates: @can('domains.manage'), Gate::allows(), $user->can().
        Gate::before(fn ($user, string $ability) => \App\Support\Permissions::exists($ability) ? $user->hasPermission($ability) : null);

        // Every change of a client's details, services and domains goes to the client's log.
        foreach ([\App\Models\User::class, \App\Models\Service::class, \App\Models\Domain::class] as $model) {
            $model::observe(\App\Observers\ClientChangeObserver::class);
        }

        // UI kit pagination (resources/views/vendor/pagination/ui.blade.php) for every ->links().
        Paginator::defaultView('pagination::ui');
        Paginator::defaultSimpleView('pagination::simple-ui');

        // White-label: admin settings overlay config('ambition.*'), then the active theme's views are registered.
        $this->app->make(BrandService::class)->apply();
        $this->app->make(\App\Services\Mail\MailSettings::class)->apply(); // SMTP set in the admin (else .env)
        $this->app->make(\App\Services\Whmcs\WhmcsSource::class)->apply(); // WHMCS database set in the admin (else .env)
        $this->app->make(ThemeManager::class)->boot();
    }
}
