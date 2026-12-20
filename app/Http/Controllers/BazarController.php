<?php

namespace App\Http\Controllers;

use App\Enums\UserRole;
use App\Models\BazarVoucher;
use App\Models\Buyer;
use App\Models\Event;
use App\Models\Family;
use App\Models\Hub;
use App\Models\MenuItem;
use App\Models\Tenant;
use App\Models\User;
use App\Services\Fnb\FoodCheckoutService;
use App\Services\Settings\SiteSettingService;
use App\Services\Ticketing\TicketPurchaseService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

class BazarController extends Controller
{
    private function loadCatalogProps(Event $event): array
    {
        app(FoodCheckoutService::class)->releaseExpiredFoodHolds($event->id);

        $hubs = Hub::where('event_id', $event->id)
            ->where('is_active', true)
            ->orderBy('sort_order')
            ->get(['id', 'code', 'name', 'zone_note']);

        $tenants = Tenant::where('event_id', $event->id)
            ->where('is_active', true)
            ->with(['menuItems' => fn ($q) => $q->orderBy('sort_order')])
            ->orderBy('name')
            ->get()
            ->map(fn (Tenant $t) => [
                'id' => $t->id,
                'name' => $t->name,
                'category' => $t->category,
                'booth_number' => $t->booth_number,
                'logo_path' => $t->logo_path,
                'description' => $t->description,
                'is_open' => $t->is_open,
                'menu_items' => $t->menuItems->map(fn (MenuItem $m) => [
                    'id' => $m->id,
                    'name' => $m->name,
                    'description' => $m->description,
                    'image' => $m->image_path,
                    'price' => $m->price,
                    'stock_qty' => $m->availableStock(),
                    'is_available' => $m->is_available,
                ]),
            ]);

        return [
            'event' => [
                'id' => $event->id,
                'name' => $event->name,
                'venue_name' => $event->venue_name,
                'fb_sales_open' => $event->fb_sales_open,
            ],
            'hubs' => $hubs,
            'tenants' => $tenants,
            'feeSettings' => $event->feeSettingsSummary(),
        ];
    }

    private function parseBoothCodes(string $range, int $fallbackIndex): array
    {
        if (preg_match('/([A-Z]+)-?(\d+)\s*(?:s\/d|sd|-|to)\s*([A-Z]+)-?(\d+)/i', $range, $m)) {
            $prefix = strtoupper($m[1]);
            $start = (int) $m[2];
            $end = (int) $m[4];
            $pad = max(2, strlen($m[2]));
            if ($end >= $start && ($end - $start) <= 50) {
                $codes = [];
                for ($i = $start; $i <= $end; $i++) {
                    $codes[] = $prefix . '-' . str_pad((string) $i, $pad, '0', STR_PAD_LEFT);
                }

                return $codes;
            }
        }

        $letter = chr(65 + $fallbackIndex);

        return array_map(fn ($n) => $letter . '-' . str_pad((string) $n, 2, '0', STR_PAD_LEFT), range(1, 6));
    }

    private function extractBoothCode(?string $boothNumber): ?string
    {
        if (! $boothNumber) {
            return null;
        }
        if (preg_match('/\b([A-Z]+-\d{2,3})\b/i', $boothNumber, $m)) {
            return strtoupper($m[1]);
        }

        return null;
    }

    private function buildBoothMap(Event $event, array $cms): array
    {
        $zonesRaw = ! empty($cms['bazar_zones']) && is_array($cms['bazar_zones'])
            ? $cms['bazar_zones']
            : SiteSettingService::defaultCms()['bazar_zones'];

        $tenants = Tenant::where('event_id', $event->id)
            ->withCount('menuItems')
            ->orderByDesc('is_active')
            ->orderBy('id')
            ->get();

        $tenantByCode = [];
        foreach ($tenants as $tenant) {
            $code = $this->extractBoothCode($tenant->booth_number);
            if ($code && ! isset($tenantByCode[$code])) {
                $tenantByCode[$code] = $tenant;
            }
        }

        $boothZones = [];
        $availableBooths = [];
        $total = 0;
        $occupied = 0;
        $pending = 0;

        foreach (array_values($zonesRaw) as $idx => $zone) {
            $codes = $this->parseBoothCodes((string) ($zone['booths'] ?? ''), $idx);
            $slots = [];
            $zoneAvailable = 0;
            $zoneOccupied = 0;

            foreach ($codes as $code) {
                $tenant = $tenantByCode[$code] ?? null;
                $total++;

                if ($tenant && $tenant->is_active) {
                    $status = 'occupied';
                    $occupied++;
                    $zoneOccupied++;
                } elseif ($tenant) {
                    $status = 'pending';
                    $pending++;
                } else {
                    $status = 'available';
                    $zoneAvailable++;
                    $availableBooths[] = [
                        'code' => $code,
                        'zone' => $zone['code'] ?? ('Zona ' . chr(65 + $idx)),
                        'zone_title' => $zone['title'] ?? 'Area Bazar',
                    ];
                }

                $slots[] = [
                    'code' => $code,
                    'status' => $status,
                    'tenant_name' => $tenant?->name,
                    'tenant_category' => $tenant?->category,
                    'is_open' => $tenant ? (bool) $tenant->is_open : false,
                    'menu_count' => $tenant ? (int) $tenant->menu_items_count : 0,
                ];
            }

            $boothZones[] = [
                'code' => $zone['code'] ?? ('Zona ' . chr(65 + $idx)),
                'title' => $zone['title'] ?? 'Area Bazar',
                'booths' => $zone['booths'] ?? ($codes[0] . ' s/d ' . end($codes)),
                'dotClass' => $zone['dotClass'] ?? 'bg-[#007B69]',
                'available_count' => $zoneAvailable,
                'occupied_count' => $zoneOccupied,
                'total_count' => count($codes),
                'slots' => $slots,
            ];
        }

        return [
            'boothZones' => $boothZones,
            'availableBooths' => $availableBooths,
            'boothSummary' => [
                'total' => $total,
                'occupied' => $occupied,
                'pending' => $pending,
                'available' => count($availableBooths),
            ],
        ];
    }

    public function infoBooth(Request $request, SiteSettingService $siteSettings): Response
    {
        $event = Event::where('is_active', true)->firstOrFail();
        $cms = $siteSettings->getCmsContent();
        $catalog = $this->loadCatalogProps($event);
        $boothMap = $this->buildBoothMap($event, $cms);

        return Inertia::render('bazar/InfoBooth', array_merge($catalog, $boothMap, [
            'event' => array_merge($catalog['event'], [
                'commission_percent' => (float) ($event->fb_commission_percent ?? 10),
            ]),
            'cms' => $cms,
            'registeredTenant' => $request->session()->get('registeredTenant'),
        ]));
    }

    public function showTenantRegister(Request $request, SiteSettingService $siteSettings): Response
    {
        $event = Event::where('is_active', true)->first();
        $cms = $siteSettings->getCmsContent();
        $boothMap = $event ? $this->buildBoothMap($event, $cms) : [
            'boothZones' => [],
            'availableBooths' => [],
            'boothSummary' => ['total' => 0, 'occupied' => 0, 'pending' => 0, 'available' => 0],
        ];

        return Inertia::render('tenant/Register', array_merge($boothMap, [
            'event' => [
                'name' => $event?->name ?? 'GALAKSI 2027',
                'venue_name' => $event?->venue_name ?? 'Graha Cakrawala UM',
                'commission_percent' => (float) ($event?->fb_commission_percent ?? 10),
            ],
            'cms' => $cms,
            'registeredTenant' => $request->session()->get('registeredTenant'),
        ]));
    }

    public function storeTenantRegister(Request $request): RedirectResponse
    {
        $event = Event::where('is_active', true)->firstOrFail();

        $validated = $request->validate([
            'name' => 'required|string|max:120',
            'category' => 'required|string|max:80',
            'preferred_booth' => 'nullable|string|max:30',
            'redirect_to' => 'nullable|string|in:info-booth,register',
            'description' => 'nullable|string|max:500',
            'operator_name' => 'required|string|max:120',
            'operator_phone' => 'required|string|min:8|max:30',
            'operator_email' => 'required|email|max:150|unique:users,email',
            'operator_password' => 'required|string|min:6',
            'menus' => 'nullable|array',
            'menus.*.name' => 'required_with:menus|string|max:120',
            'menus.*.price' => 'required_with:menus|integer|min:1000',
            'menus.*.description' => 'nullable|string|max:200',
        ], [
            'operator_email.unique' => 'Email ini sudah terdaftar sebagai akun pengelola.',
        ]);

        $preferredCode = $this->extractBoothCode($validated['preferred_booth'] ?? null);
        if ($preferredCode) {
            $alreadyTaken = Tenant::where('event_id', $event->id)
                ->get(['booth_number'])
                ->contains(fn (Tenant $t) => $this->extractBoothCode($t->booth_number) === $preferredCode);

            if ($alreadyTaken) {
                return back()
                    ->withErrors(['preferred_booth' => "Booth {$preferredCode} sudah terisi atau sedang menunggu ACC. Pilih booth kosong lainnya."])
                    ->withInput();
            }
        }

        $registered = DB::transaction(function () use ($event, $validated, $preferredCode) {
            $user = User::create([
                'name' => trim($validated['operator_name']),
                'email' => strtolower(trim($validated['operator_email'])),
                'phone' => trim($validated['operator_phone']),
                'password' => $validated['operator_password'],
                'role' => UserRole::TENANT,
                'is_active' => false,
            ]);

            $boothLabel = $preferredCode
                ? "{$preferredCode} (Menunggu ACC)"
                : 'Menunggu Penempatan';

            $tenant = Tenant::create([
                'event_id' => $event->id,
                'user_id' => $user->id,
                'code' => 'TNT-' . strtoupper(Str::random(4)),
                'name' => trim($validated['name']),
                'category' => trim($validated['category']),
                'booth_number' => $boothLabel,
                'description' => ! empty($validated['description']) ? trim($validated['description']) : null,
                'is_open' => false,
                'is_active' => false,
            ]);

            $menus = is_array($validated['menus'] ?? null) ? array_values($validated['menus']) : [];
            foreach ($menus as $idx => $menu) {
                $menuName = trim((string) ($menu['name'] ?? ''));
                if ($menuName === '') {
                    continue;
                }
                MenuItem::create([
                    'tenant_id' => $tenant->id,
                    'name' => $menuName,
                    'price' => (int) $menu['price'],
                    'description' => ! empty($menu['description']) ? trim((string) $menu['description']) : null,
                    'is_available' => true,
                    'sort_order' => $idx + 1,
                ]);
            }

            return [
                'code' => $tenant->code,
                'name' => $tenant->name,
                'category' => $tenant->category,
                'booth_number' => $boothLabel,
                'operator_name' => $user->name,
                'operator_email' => $user->email,
                'menu_count' => count($menus),
            ];
        });

        $targetRoute = ($validated['redirect_to'] ?? 'register') === 'info-booth'
            ? 'bazar.info-booth'
            : 'tenant.register';

        return redirect()
            ->route($targetRoute)
            ->with('registeredTenant', $registered);
    }

    public function index(Request $request, SiteSettingService $siteSettings): Response|RedirectResponse
    {
        if ($token = $request->query('token')) {
            return redirect()->route('buyer.portal', ['token' => $token, 'tab' => 'bazar']);
        }

        $event = Event::where('is_active', true)->firstOrFail();

        $activeBuyer = null;
        $buyerId = $request->session()->get('buyer_portal_id');
        $familyId = $request->session()->get('parent_family_id') ?? $request->user()?->linkedFamilyForEvent($event->id)?->id;
        if (! $buyerId && $familyId) {
            $family = Family::find($familyId);
            if ($family) {
                $activeBuyer = Buyer::where('phone', $family->phone)->first(['id', 'name', 'phone', 'portal_token']);
                $buyerId = $activeBuyer?->id;
            }
        } elseif ($buyerId) {
            $activeBuyer = Buyer::find($buyerId, ['id', 'name', 'phone', 'portal_token']);
        }

        $vouchers = ($buyerId || $familyId)
            ? BazarVoucher::where('event_id', $event->id)
                ->where(function ($q) use ($buyerId, $familyId) {
                    if ($buyerId) {
                        $q->where('buyer_id', $buyerId);
                    }
                    if ($familyId) {
                        $q->orWhereHas('ticket', fn ($tq) => $tq->where('family_id', $familyId));
                    }
                })
                ->where('status', 'active')
                ->with('ticket:id,ticket_code,seat_code')
                ->latest()
                ->get()
                ->map(fn (BazarVoucher $v) => [
                    'id' => $v->id,
                    'code' => $v->code,
                    'amount' => $v->amount,
                    'ticket_code' => $v->ticket?->ticket_code,
                    'seat_code' => $v->ticket?->seat_code,
                ])
            : collect();

        return Inertia::render('bazar/Index', array_merge($this->loadCatalogProps($event), [
            'cms' => $siteSettings->getCmsContent(),
            'activeBuyer' => $activeBuyer,
            'vouchers' => $vouchers,
        ]));
    }

    public function checkout(Request $request, FoodCheckoutService $checkoutService, TicketPurchaseService $ticketPurchaseService): RedirectResponse
    {
        $validated = $request->validate([
            'portal_token' => 'nullable|string|max:80',
            'hub_id' => 'required|integer|exists:hubs,id',
            'voucher_code' => 'nullable|string|max:40',
            'name' => 'nullable|string|max:120',
            'phone' => 'nullable|string|min:9|max:30',
            'email' => 'nullable|email|max:150',
            'buyer_note' => 'nullable|string|max:500',
            'items' => 'required|array|min:1',
            'items.*.menu_item_id' => 'required|integer|exists:menu_items,id',
            'items.*.qty' => 'required|integer|min:1|max:50',
            'items.*.notes' => 'nullable|string|max:200',
        ]);

        if (! empty($validated['portal_token'])) {
            $tokenBuyer = Buyer::where('portal_token', $validated['portal_token'])->firstOrFail();
            $user = $request->user();
            $sessionBuyerId = (int) $request->session()->get('buyer_portal_id');
            $linkedFamily = $user?->linkedFamilyForEvent()
                ?? ($request->session()->get('parent_family_id') ? Family::find($request->session()->get('parent_family_id')) : null);

            $ownsToken = ($user?->isAdmin() ?? false)
                || ($sessionBuyerId > 0 && $sessionBuyerId === (int) $tokenBuyer->id)
                || ($linkedFamily && ((int) $linkedFamily->buyer_id === (int) $tokenBuyer->id || ($linkedFamily->phone && $tokenBuyer->phone && ltrim(preg_replace('/\D+/', '', $linkedFamily->phone) ?? '', '0') === ltrim(preg_replace('/\D+/', '', $tokenBuyer->phone) ?? '', '0'))))
                || ($user && (($user->email && $tokenBuyer->email && strcasecmp($user->email, $tokenBuyer->email) === 0) || ($user->phone && $tokenBuyer->phone && ltrim(preg_replace('/\D+/', '', $user->phone) ?? '', '0') === ltrim(preg_replace('/\D+/', '', $tokenBuyer->phone) ?? '', '0'))));

            abort_unless($ownsToken, 403, 'Token portal pembeli tidak cocok dengan sesi Anda.');
        } elseif (empty($validated['phone'])) {
            $sessionBuyer = $ticketPurchaseService->resolveVisitorBuyer(
                $request,
                null,
                $validated['name'] ?? null,
                $request->user()?->email
            );

            if (! $sessionBuyer && ($user = $request->user())) {
                $phoneDigits = preg_replace('/\D+/', '', (string) ($user->phone ?? '')) ?? '';
                if (str_starts_with($phoneDigits, '62')) {
                    $phoneDigits = '0'.substr($phoneDigits, 2);
                }
                $email = strtolower(trim((string) $user->email));
                $sessionBuyer = ($email !== '' ? Buyer::where('email', $email)->first() : null)
                    ?? ($phoneDigits !== '' ? Buyer::where('phone', $phoneDigits)->first() : null);

                if (! $sessionBuyer) {
                    $sessionBuyer = Buyer::create([
                        'name' => trim((string) ($validated['name'] ?: $user->name)),
                        'phone' => $phoneDigits !== '' ? $phoneDigits : '0800'.random_int(10000000, 99999999),
                        'email' => $email !== '' ? $email : null,
                        'portal_token' => 'BYR-'.strtoupper(Str::random(12)),
                        'default_hub_id' => Hub::where('is_active', true)->value('id'),
                    ]);
                }
            }

            if (! $sessionBuyer) {
                return back()->withErrors(['phone' => 'Nomor WhatsApp akun belum tersedia. Silakan lengkapi profil atau daftar akun terlebih dahulu.']);
            }

            $validated['portal_token'] = $sessionBuyer->portal_token;
            $validated['phone'] = $sessionBuyer->phone;
            $validated['name'] = trim((string) ($validated['name'] ?: $sessionBuyer->name));
        }

        if (empty($validated['name'])) {
            $validated['name'] = $request->user()?->name ?? 'Pengunjung GALAKSI';
        }

        $event = Event::where('is_active', true)->firstOrFail();
        $result = $checkoutService->createBatchOrder($event, $validated);
        $request->session()->put('buyer_portal_id', $result['buyer']->id);

        if (! empty($result['paid_by_voucher'])) {
            return redirect()
                ->route('buyer.portal', ['token' => $result['buyer']->portal_token, 'tab' => 'orders'])
                ->with('success', 'Pesanan Bazar F&B lunas menggunakan Voucher Bazar VVIP!');
        }

        return redirect()->route('payments.show', $result['payment']->payment_code);
    }
}
