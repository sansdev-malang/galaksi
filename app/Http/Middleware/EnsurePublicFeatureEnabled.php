<?php

namespace App\Http\Middleware;

use App\Services\Settings\SiteSettingService;
use Closure;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

class EnsurePublicFeatureEnabled
{
    private const FEATURE_LABELS = [
        'eticket' => 'Halaman e-Ticket',
        'bazar' => 'Halaman Bazar F&B',
        'info_booth' => 'Info Booth & Pendaftaran Tenant',
        'informasi' => 'Halaman Informasi Acara & Venue',
        'sponsor' => 'Halaman Sponsor & Kemitraan',
        'liputan' => 'Halaman Liputan & Galeri',
        'parent_portal' => 'Portal Wali Murid SAANS',
    ];

    public function handle(Request $request, Closure $next, string $feature): Response
    {
        if (SiteSettingService::isPublicFeatureEnabled($feature)) {
            return $next($request);
        }

        $cms = app(SiteSettingService::class)->getCmsContent();
        $behavior = data_get($cms, 'public_visibility.disabled_behavior', 'redirect_home');
        $label = self::FEATURE_LABELS[$feature] ?? 'Halaman publik ini';
        $message = "{$label} sedang dinonaktifkan sementara oleh panitia.";

        if ($request->expectsJson() && ! $request->header('X-Inertia')) {
            return response()->json([
                'message' => $message,
            ], 403);
        }

        if ($behavior === 'coming_soon' && ($request->isMethod('GET') || $request->isMethod('HEAD'))) {
            return Inertia::render('public/Unavailable', [
                'featureKey' => $feature,
                'featureLabel' => $label,
                'message' => $message,
            ])->toResponse($request);
        }

        return redirect('/')->with('error', $message);
    }
}
