<?php

use App\Http\Middleware\EnsurePublicFeatureEnabled;
use App\Http\Middleware\EnsureUserRole;
use App\Http\Middleware\EnsureVisitorAuthenticated;
use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Middleware\TrackOnlinePresence;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Middleware\AddLinkHeadersForPreloadedAssets;
use Symfony\Component\HttpFoundation\Response;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        channels: __DIR__.'/../routes/channels.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware) {
        $middleware->alias([
            'role' => EnsureUserRole::class,
            'visitor.auth' => EnsureVisitorAuthenticated::class,
            'public.feature' => EnsurePublicFeatureEnabled::class,
        ]);

        $middleware->validateCsrfTokens(except: [
            'webhooks/*',
            'v1.0/qr/qr-mpm-notify',
        ]);

        $middleware->web(append: [
            HandleInertiaRequests::class,
            TrackOnlinePresence::class,
            AddLinkHeadersForPreloadedAssets::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions) {
        $exceptions->respond(function (Response $response) {
            if ($response->getStatusCode() === 419) {
                return back()->with('error', 'Sesi halaman telah habis. Silakan muat ulang atau coba masuk kembali.');
            }

            return $response;
        });
    })->create();
