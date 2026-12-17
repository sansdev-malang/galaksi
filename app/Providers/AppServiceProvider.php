<?php

namespace App\Providers;

use App\Services\Settings\SiteSettingService;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(SiteSettingService $siteSettings): void
    {
        $siteSettings->applyRuntimeConfigOverrides();
    }
}
