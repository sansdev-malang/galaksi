<?php

namespace App\Providers;

use App\Services\Settings\SiteSettingService;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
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

        RateLimiter::for('lookup', function (Request $request) {
            return Limit::perMinute(20)->by($request->ip() ?: 'lookup');
        });

        RateLimiter::for('register', function (Request $request) {
            return Limit::perMinute(8)->by($request->ip() ?: 'register');
        });

        RateLimiter::for('parent-verify', function (Request $request) {
            $key = ($request->user()?->id ? 'u:'.$request->user()->id.'|' : '').($request->ip() ?: 'parent');

            return Limit::perMinute(10)->by($key);
        });

        RateLimiter::for('checkout', function (Request $request) {
            $key = $request->user()?->id
                ? 'u:'.$request->user()->id
                : 'ip:'.($request->ip() ?: 'checkout');

            return Limit::perMinute(15)->by($key);
        });

        RateLimiter::for('public-submit', function (Request $request) {
            return Limit::perMinute(6)->by($request->ip() ?: 'public-submit');
        });

        RateLimiter::for('push-subscribe', function (Request $request) {
            return Limit::perMinute(20)->by($request->ip() ?: 'push');
        });
    }
}
