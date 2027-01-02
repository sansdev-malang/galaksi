<?php

namespace App\Http\Controllers\Auth;

use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\LoginRequest;
use App\Models\Event;
use App\Services\Presence\OnlinePresenceService;
use App\Services\Settings\SiteSettingService;
use App\Services\Ticketing\TicketPurchaseService;
use App\Support\AuthRedirect;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class AuthenticatedSessionController extends Controller
{
    public function roleSelect(Request $request, SiteSettingService $siteSettings): Response
    {
        $event = Event::where('is_active', true)->first();
        $loginDemo = $siteSettings->getLoginDemoSettings();
        $demoBuyerAccounts = ($loginDemo['enabled'] ?? false)
            ? $siteSettings->getDemoAccountsForRole('buyer', 10)
            : [];

        return Inertia::render('auth/RoleSelect', [
            'event' => [
                'name' => $event?->name ?? 'GALAKSI 2027',
                'tagline' => $event?->tagline ?? 'Gelaran Aktualisasi Talenta, Seni dan Prestasi',
                'venue_name' => $event?->venue_name ?? 'Graha Cakrawala UM',
            ],
            'cms' => $siteSettings->getCmsContent(),
            'canResetPassword' => Route::has('password.request'),
            'status' => $request->session()->get('status'),
            'demoBuyerAccounts' => $demoBuyerAccounts,
            'demoPasswordHint' => ($loginDemo['enabled'] ?? false) ? ($loginDemo['demo_password_hint'] ?? '') : '',
        ]);
    }

    public function demoAccounts(Request $request, SiteSettingService $siteSettings): JsonResponse
    {
        $roleKey = strtolower((string) $request->query('role', ''));
        if (! in_array($roleKey, ['admin', 'tenant', 'runner', 'gate', 'hub', 'buyer'], true)) {
            $roleKey = '';
        }

        $loginDemo = $siteSettings->getLoginDemoSettings();
        $enabled = (bool) ($loginDemo['enabled'] ?? false);

        return response()->json([
            'enabled' => $enabled,
            'accounts' => $enabled && $roleKey !== '' ? $siteSettings->getDemoAccountsForRole($roleKey, 16) : [],
            'passwordHint' => $enabled ? ($loginDemo['demo_password_hint'] ?? '') : '',
        ]);
    }

    /**
     * Show the login page.
     */
    public function create(Request $request, SiteSettingService $siteSettings): Response
    {
        $roleKey = strtolower((string) $request->query('role', ''));
        if (! in_array($roleKey, ['admin', 'tenant', 'runner', 'gate', 'hub', 'buyer'], true)) {
            $roleKey = '';
        }

        $loginDemo = $siteSettings->getLoginDemoSettings();
        $demoAccounts = ($loginDemo['enabled'] ?? false)
            ? $siteSettings->getDemoAccountsForRole($roleKey !== '' ? $roleKey : null, 16)
            : [];

        return Inertia::render('auth/Login', [
            'canResetPassword' => Route::has('password.request'),
            'status' => $request->session()->get('status'),
            'roleKey' => $roleKey,
            'demoAccounts' => $demoAccounts,
            'demoPasswordHint' => ($loginDemo['enabled'] ?? false) ? ($loginDemo['demo_password_hint'] ?? '') : '',
        ]);
    }

    /**
     * Handle an incoming authentication request.
     */
    public function store(LoginRequest $request): RedirectResponse
    {
        $request->authenticate();

        $intendedRole = strtolower((string) $request->input('intended_role', ''));
        $user = $request->user();

        if ($intendedRole !== '' && $user) {
            $allowed = match ($intendedRole) {
                'admin' => $user->hasRole(UserRole::SUPER_ADMIN, UserRole::ADMIN),
                'tenant' => $user->hasRole(UserRole::TENANT, UserRole::SUPER_ADMIN, UserRole::ADMIN),
                'runner' => $user->hasRole(UserRole::RUNNER, UserRole::SUPER_ADMIN, UserRole::ADMIN),
                'gate' => $user->hasRole(UserRole::GATE_OFFICER, UserRole::HUB_OFFICER, UserRole::SUPER_ADMIN, UserRole::ADMIN),
                'hub' => $user->hasRole(UserRole::HUB_OFFICER, UserRole::GATE_OFFICER, UserRole::SUPER_ADMIN, UserRole::ADMIN),
                'buyer' => $user->hasRole(UserRole::BUYER, UserRole::SUPER_ADMIN, UserRole::ADMIN),
                default => true,
            };

            if (! $allowed) {
                $actualLabel = $user->role?->label() ?? 'pengguna lain';
                Auth::guard('web')->logout();
                $request->session()->invalidate();
                $request->session()->regenerateToken();

                throw ValidationException::withMessages([
                    'email' => "Akun ini terdaftar sebagai {$actualLabel}. Silakan pilih peran login yang sesuai.",
                ]);
            }
        }

        $request->session()->regenerate();
        $request->session()->forget(['buyer_portal_id', 'parent_family_id', 'parent_login_direct']);

        $buyer = null;
        if ($user?->hasRole(UserRole::BUYER)) {
            $linkedFamily = $user->linkedFamilyForEvent();
            if ($linkedFamily) {
                $request->session()->put('parent_family_id', $linkedFamily->id);
            }
            $buyer = app(TicketPurchaseService::class)->resolveVisitorBuyer($request);

            $pendingCart = $request->input('pending_cart');
            if ($buyer && is_array($pendingCart) && ! empty($pendingCart['quantities']) && is_array($pendingCart['quantities'])) {
                $event = Event::where('is_active', true)->first();
                if ($event) {
                    try {
                        $holdPayload = [
                            'name' => $pendingCart['name'] ?? $buyer->name,
                            'phone' => $pendingCart['phone'] ?? $buyer->phone,
                        ];
                        if (array_key_exists('seat_codes', $pendingCart) && is_array($pendingCart['seat_codes'])) {
                            $holdPayload['seat_codes'] = $pendingCart['seat_codes'];
                        }
                        app(TicketPurchaseService::class)->createCartHold($event, $pendingCart['quantities'], $buyer, $holdPayload);

                        return redirect()->route('buyer.portal', $buyer->portal_token)
                            ->with('success', 'Berhasil login! Tiket pilihan Anda sudah masuk keranjang (berlaku 5 menit).');
                    } catch (\Throwable $e) {
                        return redirect()->route('buyer.portal', $buyer->portal_token)
                            ->with('error', $e->getMessage() ?: 'Tidak dapat menahan tiket di keranjang.');
                    }
                }
            }
        }

        if ($intendedRole === '' && $user) {
            $target = match ($user->role) {
                UserRole::TENANT => route('tenant.index', absolute: false),
                UserRole::RUNNER => route('runner.index', absolute: false),
                UserRole::GATE_OFFICER => route('gate.index', absolute: false),
                UserRole::HUB_OFFICER => route('hub.index', absolute: false),
                default => route('dashboard', absolute: false),
            };
        } else {
            $target = match ($intendedRole) {
                'tenant' => route('tenant.index', absolute: false),
                'runner' => route('runner.index', absolute: false),
                'gate' => route('gate.index', absolute: false),
                'hub' => route('hub.index', absolute: false),
                'admin' => route('dashboard', absolute: false),
                default => route('dashboard', absolute: false),
            };
        }

        return AuthRedirect::resolvePostAuthRedirect($request, $user, $target, $buyer);
    }

    /**
     * Destroy an authenticated session.
     */
    public function destroy(Request $request): RedirectResponse
    {
        app(OnlinePresenceService::class)->markLogout($request);

        Auth::guard('web')->logout();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect('/');
    }
}
