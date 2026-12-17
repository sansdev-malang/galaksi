<?php

namespace App\Http\Controllers\Auth;

use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\LoginRequest;
use App\Models\Event;
use App\Models\User;
use App\Services\Settings\SiteSettingService;
use App\Services\Ticketing\TicketPurchaseService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class AuthenticatedSessionController extends Controller
{
    public function roleSelect(SiteSettingService $siteSettings): Response
    {
        $event = Event::where('is_active', true)->first();

        return Inertia::render('auth/RoleSelect', [
            'event' => [
                'name' => $event?->name ?? 'GALAKSI 2027',
                'tagline' => $event?->tagline ?? 'Gelaran Aktualisasi Talenta, Seni dan Prestasi',
                'venue_name' => $event?->venue_name ?? 'Graha Cakrawala UM',
            ],
            'cms' => $siteSettings->getCmsContent(),
        ]);
    }

    /**
     * Show the login page.
     */
    public function create(Request $request): Response
    {
        $roleKey = strtolower((string) $request->query('role', ''));
        if (! in_array($roleKey, ['admin', 'tenant', 'runner', 'gate', 'hub', 'buyer'], true)) {
            $roleKey = '';
        }

        $demoAccounts = [];
        if (app()->environment('local', 'testing')) {
            $query = User::where('is_active', true)->orderBy('id');
            match ($roleKey) {
                'admin' => $query->whereIn('role', [UserRole::SUPER_ADMIN->value, UserRole::ADMIN->value]),
                'tenant' => $query->where('role', UserRole::TENANT->value),
                'runner' => $query->where('role', UserRole::RUNNER->value),
                'gate' => $query->where('role', UserRole::GATE_OFFICER->value),
                'hub' => $query->where('role', UserRole::HUB_OFFICER->value),
                'buyer' => $query->where('role', UserRole::BUYER->value),
                default => null,
            };

            $demoAccounts = $query->limit(12)->get(['name', 'email', 'role'])
                ->map(fn (User $u) => [
                    'name' => $u->name,
                    'email' => $u->email,
                    'role' => $u->role?->label() ?? 'Panitia',
                ])->all();
        }

        return Inertia::render('auth/Login', [
            'canResetPassword' => Route::has('password.request'),
            'status' => $request->session()->get('status'),
            'roleKey' => $roleKey,
            'demoAccounts' => $demoAccounts,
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

        if ($user?->hasRole(UserRole::BUYER)) {
            $request->session()->forget('parent_family_id');
            $buyer = app(TicketPurchaseService::class)->resolveVisitorBuyer($request);

            $pendingCart = $request->input('pending_cart');
            if ($buyer && is_array($pendingCart) && ! empty($pendingCart['quantities']) && is_array($pendingCart['quantities'])) {
                $event = Event::where('is_active', true)->first();
                if ($event) {
                    try {
                        app(TicketPurchaseService::class)->createCartHold($event, $pendingCart['quantities'], $buyer, [
                            'name' => $pendingCart['name'] ?? $buyer->name,
                            'phone' => $pendingCart['phone'] ?? $buyer->phone,
                        ]);

                        return redirect()->route('buyer.portal', $buyer->portal_token)
                            ->with('success', 'Berhasil login! Tiket pilihan Anda sudah masuk keranjang (berlaku 5 menit).');
                    } catch (\Throwable $e) {
                        return redirect()->route('buyer.portal', $buyer->portal_token)
                            ->with('error', $e->getMessage() ?: 'Tidak dapat menahan tiket di keranjang.');
                    }
                }
            }
        }

        $target = match ($intendedRole) {
            'tenant' => route('tenant.index', absolute: false),
            'runner' => route('runner.index', absolute: false),
            'gate' => route('gate.index', absolute: false),
            'hub' => route('hub.index', absolute: false),
            'admin' => route('dashboard', absolute: false),
            default => route('dashboard', absolute: false),
        };

        return redirect()->intended($target);
    }

    /**
     * Destroy an authenticated session.
     */
    public function destroy(Request $request): RedirectResponse
    {
        Auth::guard('web')->logout();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect('/');
    }
}
