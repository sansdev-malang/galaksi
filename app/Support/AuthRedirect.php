<?php

namespace App\Support;

use App\Enums\UserRole;
use App\Models\Buyer;
use App\Models\Payment;
use App\Models\TicketOrder;
use App\Models\FoodPaymentBatch;
use App\Models\TicketUpgrade;
use App\Models\User;
use App\Support\PhoneNumber;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class AuthRedirect
{
    public static function resolvePostAuthRedirect(
        Request $request,
        ?User $user,
        string $fallbackUrl,
        ?Buyer $resolvedBuyer = null,
    ): RedirectResponse {
        $intendedUrl = $request->session()->get('url.intended');

        if (! is_string($intendedUrl) || $intendedUrl === '' || ! self::canAccessIntendedUrl($request, $user, $intendedUrl, $resolvedBuyer)) {
            $request->session()->forget('url.intended');

            return redirect($fallbackUrl);
        }

        return redirect()->intended($fallbackUrl);
    }

    public static function canAccessIntendedUrl(
        Request $request,
        ?User $user,
        string $intendedUrl,
        ?Buyer $resolvedBuyer = null,
    ): bool {
        if (! $user || ! $user->is_active) {
            return false;
        }

        $parsed = parse_url($intendedUrl);
        if (! is_array($parsed)) {
            return false;
        }

        if (! empty($parsed['host']) && strcasecmp($parsed['host'], $request->getHost()) !== 0) {
            return false;
        }

        $path = '/'.trim((string) ($parsed['path'] ?? ''), '/');
        $lowerPath = strtolower($path);
        parse_str((string) ($parsed['query'] ?? ''), $queryParams);

        // Do not bounce login directly into auth pages or JSON/telemetry endpoints
        foreach ([
            '/login',
            '/masuk',
            '/register',
            '/forgot-password',
            '/reset-password',
            '/logout',
            '/notifications/feed',
            '/presence/ping',
            '/tickets/seats',
            '/push/subscribe',
            '/admin/online-users/feed',
        ] as $nonPagePrefix) {
            if ($lowerPath === $nonPagePrefix || str_starts_with($lowerPath, $nonPagePrefix.'/')) {
                return false;
            }
        }

        if ($lowerPath === '/admin' || str_starts_with($lowerPath, '/admin/')) {
            $tab = strtolower((string) ($queryParams['tab'] ?? ''));
            $isSuperAdminOnly = in_array($tab, ['integrations', 'data-reset'], true)
                || str_starts_with($lowerPath, '/admin/env-settings')
                || str_starts_with($lowerPath, '/admin/data-reset')
                || str_starts_with($lowerPath, '/admin/reset-simulation-transactions');

            return $isSuperAdminOnly
                ? $user->hasRole(UserRole::SUPER_ADMIN)
                : $user->hasRole(UserRole::SUPER_ADMIN, UserRole::ADMIN);
        }

        if ($lowerPath === '/gate' || str_starts_with($lowerPath, '/gate/')) {
            return $user->hasRole(UserRole::SUPER_ADMIN, UserRole::ADMIN, UserRole::GATE_OFFICER, UserRole::HUB_OFFICER);
        }

        if ($lowerPath === '/hub' || str_starts_with($lowerPath, '/hub/')) {
            return $user->hasRole(UserRole::SUPER_ADMIN, UserRole::ADMIN, UserRole::HUB_OFFICER, UserRole::GATE_OFFICER);
        }

        if ($lowerPath === '/tenant' || str_starts_with($lowerPath, '/tenant/')) {
            return $user->hasRole(UserRole::SUPER_ADMIN, UserRole::ADMIN, UserRole::TENANT);
        }

        if ($lowerPath === '/runner' || str_starts_with($lowerPath, '/runner/')) {
            return $user->hasRole(UserRole::SUPER_ADMIN, UserRole::ADMIN, UserRole::RUNNER);
        }

        if (str_starts_with($lowerPath, '/my/')) {
            if ($user->hasRole(UserRole::SUPER_ADMIN, UserRole::ADMIN)) {
                return true;
            }

            if (! $user->hasRole(UserRole::BUYER) || ! $resolvedBuyer) {
                return false;
            }

            $segments = explode('/', trim($path, '/'));
            $token = $segments[1] ?? '';

            return $token !== '' && hash_equals((string) $resolvedBuyer->portal_token, $token);
        }

        if (str_starts_with($lowerPath, '/payments/')) {
            if ($user->hasRole(UserRole::SUPER_ADMIN, UserRole::ADMIN)) {
                return true;
            }

            $segments = explode('/', trim($path, '/'));
            $paymentCode = $segments[1] ?? '';
            if ($paymentCode === '') {
                return false;
            }

            $payment = Payment::where('payment_code', $paymentCode)->with('payable')->first();
            if (! $payment) {
                return false;
            }

            $payable = $payment->payable;
            $ownerBuyer = match (true) {
                $payable instanceof TicketOrder => $payable->buyer,
                $payable instanceof FoodPaymentBatch => $payable->buyer,
                $payable instanceof TicketUpgrade => $payable->ticket?->buyer,
                default => null,
            };

            if (! $ownerBuyer) {
                return false;
            }

            if ($resolvedBuyer && (int) $resolvedBuyer->id === (int) $ownerBuyer->id) {
                return true;
            }

            $emailMatch = $user->email && $ownerBuyer->email && strcasecmp(trim($user->email), trim($ownerBuyer->email)) === 0;

            return $emailMatch || PhoneNumber::matches($user->phone, $ownerBuyer->phone);
        }

        if ($lowerPath === '/verifikasi-wali' || $lowerPath === '/parent' || str_starts_with($lowerPath, '/parent/')) {
            return $user->hasRole(UserRole::BUYER) && $user->buyer_account_type !== 'general';
        }

        return true;
    }
}
