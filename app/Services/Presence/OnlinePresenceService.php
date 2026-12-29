<?php

namespace App\Services\Presence;

use App\Enums\UserRole;
use App\Models\Buyer;
use App\Models\Family;
use App\Models\OnlinePresence;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

class OnlinePresenceService
{
    public const ONLINE_MINUTES = 2;

    public const IDLE_MINUTES = 5;

    private const CACHE_THROTTLE_SECONDS = 20;

    /**
     * Track authenticated user, parent family, or magic-link buyer portal activity.
     */
    public function trackRequest(Request $request): void
    {
        if ($this->shouldIgnoreRequest($request)) {
            return;
        }

        $actor = $this->resolveActor($request);
        if (! $actor) {
            return;
        }

        $isPing = $request->is('presence/ping');
        $isPageVisit = $isPing || (! $request->expectsJson() || $request->header('X-Inertia') !== null);

        $rawPath = $isPing
            ? (string) $request->input('path', '')
            : '/' . ltrim($request->path(), '/');
        $normalizedPath = $this->normalizePath($rawPath);

        $cacheKey = 'presence:tick:' . $actor['actor_key'];
        $cached = Cache::get($cacheKey);
        $cachedPath = is_array($cached) ? ($cached['path'] ?? null) : null;

        // Throttle DB writes to once every 20s while staying on the same page.
        if ($cached !== null && (! $isPageVisit || $cachedPath === $normalizedPath)) {
            return;
        }

        $now = now();
        $existing = OnlinePresence::where('actor_key', $actor['actor_key'])->first();

        $pathToSave = $isPageVisit && $normalizedPath !== ''
            ? $normalizedPath
            : ($existing?->current_path ?? ($normalizedPath ?: '/'));

        $pageLabel = $this->resolvePageLabel($pathToSave);

        OnlinePresence::updateOrCreate(
            ['actor_key' => $actor['actor_key']],
            [
                'actor_type' => $actor['actor_type'],
                'user_id' => $actor['user_id'],
                'family_id' => $actor['family_id'],
                'buyer_id' => $actor['buyer_id'],
                'name' => Str::limit($actor['name'], 120, ''),
                'role' => $actor['role'],
                'role_label' => Str::limit($actor['role_label'], 60, ''),
                'contact' => $actor['contact'] ? Str::limit($actor['contact'], 120, '') : null,
                'context_label' => $actor['context_label'] ? Str::limit($actor['context_label'], 120, '') : null,
                'current_path' => Str::limit($pathToSave, 255, ''),
                'page_label' => Str::limit($pageLabel, 80, ''),
                'ip_address' => $request->ip(),
                'device_label' => $this->resolveDeviceLabel((string) $request->userAgent()),
                'last_seen_at' => $now,
                'logged_out_at' => null,
            ],
        );

        Cache::put($cacheKey, ['path' => $normalizedPath, 'at' => $now->timestamp], self::CACHE_THROTTLE_SECONDS);
    }

    /**
     * Immediately mark the active actor offline when signing out.
     */
    public function markLogout(Request $request): void
    {
        $keys = [];
        if ($user = $request->user()) {
            $keys[] = 'user:' . $user->id;
        }
        if ($familyId = $request->session()->get('parent_family_id')) {
            $keys[] = 'family:' . $familyId;
        }
        if ($buyerId = $request->session()->get('buyer_portal_id')) {
            $keys[] = 'buyer:' . $buyerId;
        }

        if ($keys === []) {
            return;
        }

        foreach ($keys as $key) {
            Cache::forget('presence:tick:' . $key);
        }

        OnlinePresence::whereIn('actor_key', $keys)->update([
            'logged_out_at' => now(),
        ]);
    }

    /**
     * Build snapshot payload for Superadmin & Admin monitoring page.
     *
     * @return array<string, mixed>
     */
    public function snapshot(): array
    {
        $now = now();
        $onlineCutoff = $now->copy()->subMinutes(self::ONLINE_MINUTES);
        $idleCutoff = $now->copy()->subMinutes(self::IDLE_MINUTES);
        $recentCutoff = $now->copy()->subHours(12);

        $presences = OnlinePresence::where('last_seen_at', '>=', $recentCutoff)
            ->orderByDesc('last_seen_at')
            ->get();

        $activeSessions = [];
        $recentOffline = [];
        $activeUserIds = [];

        $byRole = [
            'super_admin' => 0,
            'admin' => 0,
            'gate_officer' => 0,
            'hub_officer' => 0,
            'tenant' => 0,
            'runner' => 0,
            'parent' => 0,
            'buyer' => 0,
        ];

        $totalOnline = 0;
        $totalIdle = 0;
        $staffOnline = 0;
        $visitorOnline = 0;

        foreach ($presences as $row) {
            $isLoggedOut = $row->logged_out_at !== null && $row->logged_out_at->gte($row->last_seen_at);
            $status = 'offline';
            if (! $isLoggedOut && $row->last_seen_at->gte($onlineCutoff)) {
                $status = 'online';
            } elseif (! $isLoggedOut && $row->last_seen_at->gte($idleCutoff)) {
                $status = 'idle';
            }

            $item = $this->formatPresenceRow($row, $status, $now);

            if ($status !== 'offline') {
                $activeSessions[] = $item;
                if ($row->user_id) {
                    $activeUserIds[$row->user_id] = true;
                }
                if ($status === 'online') {
                    $totalOnline++;
                } else {
                    $totalIdle++;
                }

                $roleKey = $row->role;
                if (array_key_exists($roleKey, $byRole)) {
                    $byRole[$roleKey]++;
                } else {
                    $byRole['buyer']++;
                }

                if (in_array($roleKey, ['super_admin', 'admin', 'gate_officer', 'hub_officer', 'tenant', 'runner'], true)) {
                    $staffOnline++;
                } else {
                    $visitorOnline++;
                }
            } elseif (count($recentOffline) < 40) {
                $recentOffline[] = $item;
            }
        }

        // List active staff accounts not currently online so Admin can spot unstaffed posts
        $staffRoles = [
            UserRole::SUPER_ADMIN->value,
            UserRole::ADMIN->value,
            UserRole::GATE_OFFICER->value,
            UserRole::HUB_OFFICER->value,
            UserRole::TENANT->value,
            UserRole::RUNNER->value,
        ];

        $presenceByUserId = $presences->whereNotNull('user_id')->keyBy('user_id');

        $offlineStaff = User::whereIn('role', $staffRoles)
            ->where('is_active', true)
            ->orderBy('role')
            ->orderBy('name')
            ->get(['id', 'name', 'email', 'phone', 'role'])
            ->filter(fn (User $u) => ! isset($activeUserIds[$u->id]))
            ->map(function (User $u) use ($presenceByUserId, $now) {
                /** @var OnlinePresence|null $last */
                $last = $presenceByUserId->get($u->id);

                return [
                    'actor_key' => 'user:' . $u->id,
                    'actor_type' => 'user',
                    'user_id' => $u->id,
                    'name' => $u->name,
                    'role' => $u->role?->value ?? 'admin',
                    'role_label' => $u->role?->label() ?? 'Panitia',
                    'contact' => $u->phone ?: $u->email,
                    'context_label' => $last?->context_label,
                    'current_path' => $last?->current_path,
                    'page_label' => $last?->page_label ?? 'Belum tercatat aktif',
                    'ip_address' => $last?->ip_address,
                    'device_label' => $last?->device_label,
                    'status' => 'offline',
                    'last_seen_at_iso' => $last?->last_seen_at?->toIso8601String(),
                    'last_seen_time' => $last?->last_seen_at?->format('H:i'),
                    'last_seen_human' => $last ? $this->humanDiff($last->last_seen_at, $now) : 'Belum pernah login',
                    'seconds_ago' => $last ? max(0, $now->diffInSeconds($last->last_seen_at)) : null,
                ];
            })
            ->values()
            ->all();

        return [
            'summary' => [
                'total_online' => $totalOnline,
                'total_idle' => $totalIdle,
                'total_active' => $totalOnline + $totalIdle,
                'staff_online' => $staffOnline,
                'visitor_online' => $visitorOnline,
                'offline_staff_count' => count($offlineStaff),
                'by_role' => $byRole,
                'generated_at' => $now->format('H:i:s'),
                'generated_at_iso' => $now->toIso8601String(),
            ],
            'active_sessions' => $activeSessions,
            'offline_staff' => $offlineStaff,
            'recent_offline' => $recentOffline,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function formatPresenceRow(OnlinePresence $row, string $status, Carbon $now): array
    {
        return [
            'actor_key' => $row->actor_key,
            'actor_type' => $row->actor_type,
            'user_id' => $row->user_id,
            'name' => $row->name,
            'role' => $row->role,
            'role_label' => $row->role_label,
            'contact' => $row->contact,
            'context_label' => $row->context_label,
            'current_path' => $row->current_path,
            'page_label' => $row->page_label ?: $this->resolvePageLabel((string) $row->current_path),
            'ip_address' => $row->ip_address,
            'device_label' => $row->device_label,
            'status' => $status,
            'last_seen_at_iso' => $row->last_seen_at->toIso8601String(),
            'last_seen_time' => $row->last_seen_at->format('H:i:s'),
            'last_seen_human' => $status === 'online'
                ? ($now->diffInSeconds($row->last_seen_at) < 20 ? 'Baru saja' : $this->humanDiff($row->last_seen_at, $now))
                : $this->humanDiff($row->last_seen_at, $now),
            'seconds_ago' => max(0, $now->diffInSeconds($row->last_seen_at)),
        ];
    }

    private function humanDiff(Carbon $timestamp, Carbon $now): string
    {
        $seconds = max(0, $now->diffInSeconds($timestamp));
        if ($seconds < 60) {
            return $seconds . ' dtk lalu';
        }
        $minutes = (int) floor($seconds / 60);
        if ($minutes < 60) {
            return $minutes . ' mnt lalu';
        }
        $hours = (int) floor($minutes / 60);

        return $hours . ' jam lalu';
    }

    private function shouldIgnoreRequest(Request $request): bool
    {
        if ($request->is('up', 'admin/online-users/feed', 'notifications/feed', 'broadcasting/auth', 'push-subscriptions*', '_debugbar*', 'webhooks/*', 'v1.0/*')) {
            return true;
        }

        if ($request->is('logout', 'buyer/logout', 'parent/logout')) {
            return true;
        }

        return false;
    }

    /**
     * @return array{actor_key: string, actor_type: string, user_id: ?int, family_id: ?int, buyer_id: ?int, name: string, role: string, role_label: string, contact: ?string, context_label: ?string}|null
     */
    private function resolveActor(Request $request): ?array
    {
        if ($user = $request->user()) {
            $roleValue = $user->role?->value ?? 'buyer';
            $roleLabel = $user->role?->label() ?? 'Pengunjung Umum';
            $contextLabel = null;

            if ($user->role === UserRole::TENANT) {
                $tenant = $user->activeTenant();
                if ($tenant) {
                    $contextLabel = trim($tenant->name . ($tenant->booth_number ? " ({$tenant->booth_number})" : ''));
                }
            } elseif ($user->role === UserRole::HUB_OFFICER) {
                $hubNames = $user->supervisedHubs()->pluck('name')->filter()->implode(', ');
                $contextLabel = $hubNames !== '' ? $hubNames : 'Petugas Hub Bazar';
            } elseif ($user->role === UserRole::RUNNER) {
                $contextLabel = 'Kurir Bazar F&B';
            } elseif ($user->role === UserRole::BUYER) {
                $family = $user->linkedFamilyForEvent();
                if ($family || $user->buyer_account_type === 'parent') {
                    $roleValue = 'parent';
                    $roleLabel = 'Wali Murid SAANS';
                    if ($family && ! empty($family->children)) {
                        $names = collect($family->children)->pluck('name')->filter()->take(2)->implode(', ');
                        $contextLabel = $names !== '' ? 'Ananda: ' . $names : $family->parent_name;
                    }
                } else {
                    $roleLabel = 'Pengunjung Umum';
                }
            }

            return [
                'actor_key' => 'user:' . $user->id,
                'actor_type' => 'user',
                'user_id' => $user->id,
                'family_id' => null,
                'buyer_id' => null,
                'name' => $user->name,
                'role' => $roleValue,
                'role_label' => $roleLabel,
                'contact' => $user->phone ?: $user->email,
                'context_label' => $contextLabel,
            ];
        }

        if ($familyId = $request->session()->get('parent_family_id')) {
            $family = Family::find($familyId, ['id', 'parent_name', 'phone', 'children']);
            if ($family) {
                $childNames = collect($family->children ?? [])->pluck('name')->filter()->take(2)->implode(', ');

                return [
                    'actor_key' => 'family:' . $family->id,
                    'actor_type' => 'family',
                    'user_id' => null,
                    'family_id' => $family->id,
                    'buyer_id' => null,
                    'name' => $family->parent_name,
                    'role' => 'parent',
                    'role_label' => 'Wali Murid SAANS',
                    'contact' => $family->phone,
                    'context_label' => $childNames !== '' ? 'Ananda: ' . $childNames : 'Portal Wali Murid',
                ];
            }
        }

        $buyer = null;
        if ($buyerId = $request->session()->get('buyer_portal_id')) {
            $buyer = Buyer::find($buyerId, ['id', 'name', 'phone', 'email', 'portal_token']);
        } elseif ($token = $request->route('token')) {
            $buyer = Buyer::where('portal_token', (string) $token)->first(['id', 'name', 'phone', 'email', 'portal_token']);
        }

        if ($buyer) {
            return [
                'actor_key' => 'buyer:' . $buyer->id,
                'actor_type' => 'buyer',
                'user_id' => null,
                'family_id' => null,
                'buyer_id' => $buyer->id,
                'name' => $buyer->name,
                'role' => 'buyer',
                'role_label' => 'Pengunjung Portal',
                'contact' => $buyer->phone ?: $buyer->email,
                'context_label' => 'Portal ' . $buyer->portal_token,
            ];
        }

        return null;
    }

    private function normalizePath(string $rawPath): string
    {
        $path = parse_url($rawPath, PHP_URL_PATH) ?: $rawPath;
        $path = '/' . ltrim(trim($path), '/');

        return $path === '//' ? '/' : $path;
    }

    private function resolvePageLabel(string $path): string
    {
        return match (true) {
            $path === '/' => 'Beranda Publik',
            str_starts_with($path, '/admin/online-users') => 'Monitor User Online',
            str_starts_with($path, '/admin') => 'Admin Panel',
            str_starts_with($path, '/dashboard') => 'Dashboard Ringkasan',
            str_starts_with($path, '/gate') => 'Meja Gate Check-in',
            str_starts_with($path, '/hub') => 'Portal Hub Bazar',
            str_starts_with($path, '/tenant') => 'Portal Tenant F&B',
            str_starts_with($path, '/runner') => 'Portal Runner / Kurir',
            str_starts_with($path, '/e-ticket') => 'Halaman e-Ticket',
            str_starts_with($path, '/bazar') => 'Katalog Bazar F&B',
            str_starts_with($path, '/liputan') => 'Liputan & Dokumentasi',
            str_starts_with($path, '/my/') => 'Portal Tiket & Pesanan',
            str_starts_with($path, '/parent') => 'Portal Wali Murid',
            str_starts_with($path, '/payments/') => 'Halaman Pembayaran',
            str_starts_with($path, '/profil') => 'Profil Pengguna',
            default => $path,
        };
    }

    private function resolveDeviceLabel(string $ua): string
    {
        if ($ua === '') {
            return 'Perangkat Tidak Diketahui';
        }

        $os = match (true) {
            str_contains($ua, 'Android') => 'Android',
            str_contains($ua, 'iPhone') || str_contains($ua, 'iPad') => 'iOS',
            str_contains($ua, 'Windows') => 'Windows',
            str_contains($ua, 'Macintosh') || str_contains($ua, 'Mac OS') => 'macOS',
            str_contains($ua, 'Linux') => 'Linux',
            default => 'Browser',
        };

        $browser = match (true) {
            str_contains($ua, 'Edg/') => 'Edge',
            str_contains($ua, 'OPR/') || str_contains($ua, 'Opera') => 'Opera',
            str_contains($ua, 'Chrome/') || str_contains($ua, 'CriOS/') => 'Chrome',
            str_contains($ua, 'Firefox/') || str_contains($ua, 'FxiOS/') => 'Firefox',
            str_contains($ua, 'Safari/') => 'Safari',
            default => 'Web',
        };

        return "{$os} · {$browser}";
    }
}
