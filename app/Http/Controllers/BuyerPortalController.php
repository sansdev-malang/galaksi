<?php

namespace App\Http\Controllers;

use App\Enums\FoodOrderStatus;
use App\Enums\PaymentStatus;
use App\Enums\TicketStatus;
use App\Enums\UserRole;
use App\Models\BazarVoucher;
use App\Models\Buyer;
use App\Models\Event;
use App\Models\Family;
use App\Models\FoodOrder;
use App\Models\FoodPaymentBatch;
use App\Models\Hub;
use App\Models\MenuItem;
use App\Models\Payment;
use App\Models\Tenant;
use App\Models\Ticket;
use App\Models\TicketOrder;
use App\Models\TicketUpgrade;
use App\Models\User;
use App\Models\VipSeat;
use App\Services\Fnb\FoodCheckoutService;
use App\Services\Fnb\FoodOrderWorkflowService;
use App\Services\Payment\WinpayVaChannels;
use App\Services\Presence\OnlinePresenceService;
use App\Services\Settings\SiteSettingService;
use App\Services\Ticketing\ParentTicketingService;
use App\Services\Ticketing\TicketPurchaseService;
use App\Services\Ticketing\TicketUpgradeService;
use App\Support\PhoneNumber;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class BuyerPortalController extends Controller
{
    public function showLogin(Request $request): RedirectResponse
    {
        if ($request->user()) {
            return redirect()->route('dashboard');
        }

        return redirect()->route('login.roles');
    }

    public function logout(Request $request): RedirectResponse
    {
        app(OnlinePresenceService::class)->markLogout($request);

        $request->session()->forget('buyer_portal_id');

        if ($request->user()?->hasRole(UserRole::BUYER)) {
            Auth::guard('web')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();
        }

        return redirect()->route('home');
    }

    public function lookup(Request $request, TicketPurchaseService $purchaseService): RedirectResponse
    {
        $validated = $request->validate([
            'query' => 'required|string|max:120',
        ], [
            'query.required' => 'Silakan masukkan kode e-Ticket, No. HP, atau email Anda.',
        ]);

        $buyer = $purchaseService->resolveBuyerByLookupQuery($validated['query']);

        if (! $buyer) {
            return back()->withErrors([
                'query' => 'e-Ticket tidak ditemukan. Periksa kembali kode tiket, No. HP, email, atau nama Anda.',
            ]);
        }

        $request->session()->forget('parent_family_id');
        $request->session()->put('buyer_portal_id', $buyer->id);

        return redirect()->route('buyer.portal', $buyer->portal_token);
    }

    public function show(
        Request $request,
        string $token,
        TicketUpgradeService $upgradeService,
        SiteSettingService $siteSettings,
        TicketPurchaseService $purchaseService,
        ParentTicketingService $parentService,
    ): Response {
        $buyer = Buyer::where('portal_token', $token)->firstOrFail();
        $request->session()->put('buyer_portal_id', $buyer->id);
        $event = Event::where('is_active', true)->first();
        if ($event) {
            $purchaseService->releaseExpiredTicketHolds($event->id);
        }
        $cms = $siteSettings->getCmsContent();

        $user = $request->user();
        $linkedFamily = null;

        if ($user) {
            $linkedFamily = $user->linkedFamilyForEvent($event?->id);
            if ($linkedFamily) {
                $request->session()->put('parent_family_id', $linkedFamily->id);
            } elseif (! $request->session()->get('parent_login_direct')) {
                $request->session()->forget('parent_family_id');
            }
        }

        if (! $linkedFamily && ($parentFamilyId = $request->session()->get('parent_family_id'))) {
            $candidate = Family::whereKey($parentFamilyId)
                ->where('is_active', true)
                ->when($event, fn ($q) => $q->where('event_id', $event->id))
                ->first();
            if ($candidate) {
                $linkedFamily = $candidate;
            } else {
                $request->session()->forget(['parent_family_id', 'parent_login_direct']);
            }
        }

        $canLinkFamily = (bool) ($user && ! $linkedFamily && $user->buyer_account_type !== 'general');
        $matchingFamilies = ($canLinkFamily && $event)
            ? $this->formatMatchingFamilies($user, $event->id, $parentService)
            : [];

        $justRegisteredPrompt = (bool) ($request->session()->pull('show_family_welcome_prompt') || $request->boolean('welcome'));
        $explicitLinkRequest = (bool) ($canLinkFamily && $request->boolean('link_family'));
        $needsAccountChoice = (bool) ($user?->hasRole(UserRole::BUYER)
            && $canLinkFamily
            && ! $request->session()->get('family_prompt_dismissed', false));
        $showParentPrompt = (bool) ($user?->hasRole(UserRole::BUYER)
            && $canLinkFamily
            && ($explicitLinkRequest || $justRegisteredPrompt || $needsAccountChoice));

        $tickets = Ticket::where(function ($q) use ($buyer, $linkedFamily) {
            $q->where('buyer_id', $buyer->id);
            if ($linkedFamily) {
                $q->orWhere('family_id', $linkedFamily->id);
            }
        })
            ->when($event, fn ($q) => $q->where('event_id', $event->id))
            ->where('status', '!=', TicketStatus::CANCELLED->value)
            ->where(fn ($oq) => $oq->whereDoesntHave('order')->orWhereHas('order', fn ($q) => $q->where('status', '!=', 'in_cart')))
            ->with([
                'event:id,name,start_at,venue_name',
                'order:id,paid_at,created_at',
                'currentTier',
                'initialTier:id,name',
                'bazarVoucher:id,ticket_id,code,amount,status,used_at',
                'upgrades' => fn ($q) => $q->with(['fromTier:id,name', 'toTier:id,name', 'payment:id,payable_type,payable_id,payment_code,status'])->latest(),
            ])
            ->latest()
            ->get()
            ->map(function (Ticket $ticket) use ($upgradeService) {
                $pendingUpgrade = $ticket->upgrades->firstWhere('status', 'pending_payment');

                return [
                    'id' => $ticket->id,
                    'ticket_code' => $ticket->ticket_code,
                    'qr_token' => $ticket->qr_token,
                    'holder_name' => $ticket->holder_name,
                    'holder_phone' => $ticket->holder_phone,
                    'seat_code' => $ticket->seat_code,
                    'channel' => $ticket->channel,
                    'status' => $ticket->status->value,
                    'checked_in_at' => $ticket->checked_in_at?->format('d M Y, H:i'),
                    'purchased_at' => ($ticket->order?->paid_at ?? $ticket->created_at)?->timezone('Asia/Jakarta')->format('d M Y, H:i').' WIB',
                    'initial_tier_name' => $ticket->initialTier?->name,
                    'total_paid_amount' => $ticket->total_paid_amount,
                    'bazar_voucher' => $ticket->bazarVoucher ? [
                        'id' => $ticket->bazarVoucher->id,
                        'code' => $ticket->bazarVoucher->code,
                        'amount' => $ticket->bazarVoucher->amount,
                        'status' => $ticket->bazarVoucher->status,
                        'used_at' => $ticket->bazarVoucher->used_at?->format('d M Y, H:i'),
                    ] : null,
                    'current_tier' => [
                        'id' => $ticket->currentTier->id,
                        'code' => $ticket->currentTier->code,
                        'name' => $ticket->currentTier->name,
                        'level' => $ticket->currentTier->level,
                        'wristband_color' => $ticket->currentTier->wristband_color,
                        'wristband_label' => $ticket->currentTier->wristband_label,
                        'open_gate_label' => $ticket->currentTier->open_gate_label,
                        'gate_label' => $ticket->currentTier->gate_label,
                        'benefits' => $ticket->currentTier->benefits ?? [],
                        'allow_checkin_upgrade' => $ticket->currentTier->allow_checkin_upgrade,
                    ],
                    'upgrade_targets' => $upgradeService->availableTargets($ticket, false),
                    'pending_upgrade_payment_code' => $pendingUpgrade?->payment?->payment_code,
                    'paid_upgrades' => $ticket->upgrades
                        ->where('status', 'paid')
                        ->values()
                        ->map(fn (TicketUpgrade $u) => [
                            'id' => $u->id,
                            'upgrade_number' => $u->upgrade_number,
                            'from_tier' => $u->fromTier?->name,
                            'to_tier' => $u->toTier?->name,
                            'total_amount' => $u->total_amount,
                            'paid_at' => $u->paid_at?->format('d M Y, H:i'),
                            'fulfilled_at' => $u->fulfilled_at?->format('d M Y, H:i'),
                        ]),
                ];
            });

        if ($event) {
            app(FoodCheckoutService::class)->releaseExpiredFoodHolds($event->id);
        }

        $hubs = $event ? Hub::where('event_id', $event->id)->where('is_active', true)->orderBy('sort_order')->get(['id', 'code', 'name', 'zone_note']) : collect();

        $tenants = $event
            ? Tenant::where('event_id', $event->id)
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
                ])
            : collect();

        $foodOrders = FoodOrder::where('buyer_id', $buyer->id)
            ->with(['tenant:id,name,booth_number', 'hub:id,name,zone_note', 'runner.user:id,name', 'items', 'batch.payment:id,payable_type,payable_id,payment_code,status'])
            ->latest()
            ->get()
            ->map(fn (FoodOrder $o) => [
                'id' => $o->id,
                'order_number' => $o->order_number,
                'pickup_pin' => $o->pickup_pin,
                'status' => $o->status->value,
                'status_label' => $o->status->label(),
                'subtotal_amount' => $o->subtotal_amount,
                'buyer_note' => $o->buyer_note,
                'rejection_reason' => $o->rejection_reason,
                'tenant_name' => $o->tenant?->name,
                'booth_number' => $o->tenant?->booth_number,
                'hub_name' => $o->hub?->name,
                'runner_name' => $o->runner?->user?->name,
                'pending_payment_code' => $o->status === FoodOrderStatus::PENDING_PAYMENT ? $o->batch?->payment?->payment_code : null,
                'created_at' => $o->created_at?->format('d M, H:i'),
                'arrived_at_hub_at' => $o->arrived_at_hub_at?->format('H:i'),
                'completed_at' => $o->completed_at?->format('H:i'),
                'items' => $o->items->map(fn ($i) => [
                    'id' => $i->id,
                    'name' => $i->item_name_snapshot,
                    'qty' => $i->qty,
                    'unit_price' => $i->unit_price_snapshot,
                    'line_total' => $i->line_total,
                ]),
            ]);

        $vouchers = BazarVoucher::where(function ($q) use ($buyer, $linkedFamily) {
            $q->where('buyer_id', $buyer->id);
            if ($linkedFamily) {
                $q->orWhereHas('ticket', fn ($tq) => $tq->where('family_id', $linkedFamily->id));
            }
        })
            ->with('ticket:id,ticket_code,seat_code')
            ->latest()
            ->get()
            ->map(fn (BazarVoucher $v) => [
                'id' => $v->id,
                'code' => $v->code,
                'amount' => $v->amount,
                'status' => $v->status,
                'ticket_code' => $v->ticket?->ticket_code,
                'seat_code' => $v->ticket?->seat_code,
                'used_at' => $v->used_at?->format('d M Y, H:i'),
            ]);

        $ticketOrderIds = TicketOrder::where(function ($q) use ($buyer, $linkedFamily) {
            $q->where('buyer_id', $buyer->id);
            if ($linkedFamily) {
                $q->orWhere('family_id', $linkedFamily->id);
            }
        })->pluck('id');

        $foodBatchIds = FoodPaymentBatch::where('buyer_id', $buyer->id)->pluck('id');
        $upgradeIds = TicketUpgrade::whereHas('ticket', fn ($q) => $q->where('buyer_id', $buyer->id))->pluck('id');

        $buyerPayments = Payment::query()
            ->whereIn('status', [PaymentStatus::PENDING->value, PaymentStatus::PAID->value])
            ->where(function ($q) use ($ticketOrderIds, $foodBatchIds, $upgradeIds) {
                $hasCondition = false;
                if ($ticketOrderIds->isNotEmpty()) {
                    $q->orWhere(fn ($sub) => $sub->where('payable_type', TicketOrder::class)->whereIn('payable_id', $ticketOrderIds));
                    $hasCondition = true;
                }
                if ($foodBatchIds->isNotEmpty()) {
                    $q->orWhere(fn ($sub) => $sub->where('payable_type', FoodPaymentBatch::class)->whereIn('payable_id', $foodBatchIds));
                    $hasCondition = true;
                }
                if ($upgradeIds->isNotEmpty()) {
                    $q->orWhere(fn ($sub) => $sub->where('payable_type', TicketUpgrade::class)->whereIn('payable_id', $upgradeIds));
                    $hasCondition = true;
                }
                if (! $hasCondition) {
                    $q->whereRaw('1 = 0');
                }
            })
            ->latest('id')
            ->limit(10)
            ->get()
            ->map(function (Payment $p) {
                $typeLabel = match ($p->payable_type) {
                    TicketOrder::class => 'Pembelian e-Ticket',
                    FoodPaymentBatch::class => 'Pesanan Bazar F&B',
                    TicketUpgrade::class => 'Upgrade Kursi / Tiket',
                    default => 'Transaksi GALAKSI',
                };

                $isExpired = $p->status === PaymentStatus::PENDING && $p->expires_at && $p->expires_at->isPast();

                return [
                    'id' => $p->id,
                    'payment_code' => $p->payment_code,
                    'is_ticket' => $p->payable_type !== FoodPaymentBatch::class,
                    'type_label' => $typeLabel,
                    'method' => $p->method,
                    'method_label' => WinpayVaChannels::formatMethodLabel($p->method),
                    'amount' => (int) ($p->amount ?? 0),
                    'status' => $isExpired ? PaymentStatus::EXPIRED->value : $p->status->value,
                    'expires_at' => $p->expires_at?->timezone('Asia/Jakarta')->format('d M Y, H:i').($p->expires_at ? ' WIB' : ''),
                    'paid_at' => $p->paid_at?->timezone('Asia/Jakarta')->format('d M Y, H:i').($p->paid_at ? ' WIB' : ''),
                    'created_at' => $p->created_at?->timezone('Asia/Jakarta')->format('d M Y, H:i').($p->created_at ? ' WIB' : ''),
                ];
            });

        $pendingPayments = $buyerPayments->where('status', PaymentStatus::PENDING->value)->values();
        $recentPayments = $buyerPayments->where('status', PaymentStatus::PAID->value)->take(5)->values();

        $cartOrders = TicketOrder::where('buyer_id', $buyer->id)
            ->where('status', 'in_cart')
            ->where(fn ($q) => $q->whereNull('expires_at')->orWhere('expires_at', '>', now()))
            ->with(['tickets.currentTier:id,name,code,wristband_color'])
            ->latest()
            ->get()
            ->map(function (TicketOrder $order) use ($event) {
                $qrisFee = $event ? $event->calculateQrisFee((int) $order->total_amount) : (int) $order->qris_fee_amount;
                $items = $order->tickets
                    ->groupBy('current_tier_id')
                    ->map(function ($group) {
                        /** @var Ticket $first */
                        $first = $group->first();

                        return [
                            'tier_name' => $first->currentTier?->name ?? 'Tiket',
                            'tier_code' => $first->currentTier?->code ?? 'FESTIVAL',
                            'qty' => $group->count(),
                            'unit_price' => (int) $first->initial_paid_amount,
                            'subtotal' => (int) $group->sum('initial_paid_amount'),
                        ];
                    })
                    ->values();

                return [
                    'id' => $order->id,
                    'order_number' => $order->order_number,
                    'ticket_count' => $order->tickets->count(),
                    'total_amount' => (int) $order->total_amount,
                    'qris_fee_amount' => $qrisFee,
                    'payable_amount' => (int) $order->total_amount + $qrisFee,
                    'expires_at' => $order->expires_at?->toIso8601String(),
                    'items' => $items,
                ];
            });

        $venueName = $event?->venue_name ?? 'Graha Cakrawala, Universitas Negeri Malang';
        $venueAddress = $event?->venue_address ?? 'Jl. Ambarawa, Sumbersari, Kec. Lowokwaru, Kota Malang';

        $isParentSession = $linkedFamily !== null || ($event && $purchaseService->isParentBuyer($event, $buyer));
        $ticketPurchaseStatus = $event
            ? $event->ticketPurchaseStatusFor($isParentSession)
            : [
                'is_open' => true,
                'reason' => 'open',
                'audience' => $isParentSession ? 'parent' : 'public',
                'audience_label' => $isParentSession ? 'Wali Murid' : 'Pengunjung Umum',
                'starts_at' => null,
                'ends_at' => null,
                'starts_at_label' => null,
                'ends_at_label' => null,
                'message' => 'Pembelian & upgrade tiket sedang dibuka.',
            ];

        return Inertia::render('buyer/Portal', [
            'buyer' => [
                'name' => $buyer->name,
                'phone' => $buyer->phone,
                'email' => $buyer->email,
                'portal_token' => $buyer->portal_token,
                'default_hub_id' => $buyer->default_hub_id ?? $hubs->first()?->id,
            ],
            'ticketPurchaseStatus' => $ticketPurchaseStatus,
            'linkedFamily' => $linkedFamily ? [
                'id' => $linkedFamily->id,
                'parent_name' => $linkedFamily->parent_name,
                'kk_number' => $linkedFamily->kk_number,
                'max_free_tickets' => (int) $linkedFamily->max_free_tickets,
                'claimed_count' => (int) $linkedFamily->claimed_count,
                'remaining_quota' => $linkedFamily->remainingQuota(),
                'children' => array_values($linkedFamily->children ?? []),
                'is_parent_session' => $request->session()->get('parent_family_id') === $linkedFamily->id,
            ] : null,
            'canLinkFamily' => $canLinkFamily,
            'matchingFamilies' => $matchingFamilies,
            'showParentPrompt' => $showParentPrompt,
            'autoOpenFamilyModal' => $explicitLinkRequest,
            'event' => $event ? [
                'id' => $event->id,
                'name' => $event->name,
                'tagline' => $event->tagline,
                'start_at' => $event->start_at?->toIso8601String(),
                'end_at' => $event->end_at?->toIso8601String(),
                'venue_name' => $venueName,
                'venue_address' => $venueAddress,
                'venue_maps_url' => 'https://www.google.com/maps/search/?api=1&query='.urlencode($venueName.' '.$venueAddress),
                'event_date_label' => $cms['event_date_label'] ?? 'Sabtu, 16 Januari 2027',
                'open_gate_label' => $cms['open_gate_label'] ?? 'Open Gate 07.30 WIB',
                'ticket_sales_open' => $event->ticket_sales_open,
                'fb_sales_open' => $event->fb_sales_open,
                'fb_require_checkin' => (bool) ($event->fb_require_checkin ?? true),
            ] : null,
            'bazarEligibility' => $event
                ? app(FoodCheckoutService::class)->resolveOrderEligibility($event, $user, $buyer, $linkedFamily)
                : [
                    'can_order' => false,
                    'require_checkin' => true,
                    'sales_open' => false,
                    'has_ticket' => false,
                    'has_checked_in' => false,
                    'reason' => 'sales_closed',
                    'message' => 'Event belum aktif.',
                ],
            'rundown' => array_values($cms['rundown_items'] ?? []),
            'venueGuides' => array_values($cms['venue_guides'] ?? []),
            'initialTab' => $request->query('tab', $tickets->isEmpty() && $foodOrders->isNotEmpty() ? 'orders' : 'tickets'),
            'tickets' => $tickets,
            'vouchers' => $vouchers,
            'hubs' => $hubs,
            'tenants' => $tenants,
            'foodOrders' => $foodOrders,
            'cartOrders' => $cartOrders,
            'pendingPayments' => $pendingPayments,
            'recentPayments' => $recentPayments,
            'vipSeatMap' => $event ? VipSeat::mapPayloadForEvent($event->id) : ['vip1Rows' => [], 'vip2Rows' => [], 'vvipTotal' => 200],
            'feeSettings' => $event?->feeSettingsSummary() ?? ['qris_fee_percent' => 0.7, 'fb_runner_fee' => 2000],
        ]);
    }

    private function assertCanAccessBuyer(Request $request, Buyer $buyer): void
    {
        $user = $request->user();
        if ($user?->isAdmin()) {
            return;
        }

        if ((int) $request->session()->get('buyer_portal_id') === (int) $buyer->id) {
            return;
        }

        $linkedFamily = $user?->linkedFamilyForEvent()
            ?? ($request->session()->get('parent_family_id')
                ? Family::whereKey($request->session()->get('parent_family_id'))->where('is_active', true)->first()
                : null);

        if ($linkedFamily) {
            if ((int) $linkedFamily->buyer_id === (int) $buyer->id) {
                return;
            }
            if (PhoneNumber::matches($linkedFamily->phone, $buyer->phone)) {
                return;
            }
        }

        if ($user) {
            $emailMatch = $user->email && $buyer->email && strcasecmp(trim($user->email), trim($buyer->email)) === 0;
            if ($emailMatch || PhoneNumber::matches($user->phone, $buyer->phone)) {
                return;
            }
        }

        abort(403, 'Anda tidak memiliki akses ke portal pembeli ini.');
    }

    public function checkoutCart(Request $request, string $token, TicketOrder $ticketOrder, TicketPurchaseService $purchaseService): RedirectResponse
    {
        $buyer = Buyer::where('portal_token', $token)->firstOrFail();
        $this->assertCanAccessBuyer($request, $buyer);
        abort_unless($ticketOrder->buyer_id === $buyer->id, 403);

        $validated = $request->validate([
            'payment_method' => 'nullable|string|in:qris,va',
            'payment_channel' => 'nullable|string|max:30',
        ]);

        $result = $purchaseService->checkoutCartHold(
            $ticketOrder,
            $validated['payment_method'] ?? null,
            $validated['payment_channel'] ?? null
        );

        return redirect()->route('payments.show', $result['payment']->payment_code);
    }

    public function cancelCart(Request $request, string $token, TicketOrder $ticketOrder, TicketPurchaseService $purchaseService): RedirectResponse
    {
        $buyer = Buyer::where('portal_token', $token)->firstOrFail();
        $this->assertCanAccessBuyer($request, $buyer);
        abort_unless($ticketOrder->buyer_id === $buyer->id, 403);

        $purchaseService->cancelCartHold($ticketOrder);

        return redirect()->route('buyer.portal', $buyer->portal_token)
            ->with('success', 'Keranjang tiket dibatalkan dan kuota kursi telah dikembalikan.');
    }

    public function upgrade(Request $request, string $token, Ticket $ticket, TicketUpgradeService $upgradeService): RedirectResponse
    {
        $buyer = Buyer::where('portal_token', $token)->firstOrFail();
        $this->assertCanAccessBuyer($request, $buyer);
        $linkedFamily = $request->user()?->linkedFamilyForEvent() ?? (session('parent_family_id') ? Family::find(session('parent_family_id')) : null);
        $allowed = $ticket->buyer_id === $buyer->id || ($linkedFamily && $ticket->family_id === $linkedFamily->id);
        abort_unless($allowed, 403);

        $validated = $request->validate([
            'to_tier_id' => 'required|integer|exists:ticket_tiers,id',
            'custom_amount' => 'nullable|integer|min:0',
            'seat_code' => 'sometimes|nullable|string|max:24',
            'payment_method' => 'nullable|string|in:qris,va',
            'payment_channel' => 'nullable|string|max:30',
        ]);

        $result = $upgradeService->createUpgradePayment(
            $ticket,
            (int) $validated['to_tier_id'],
            isset($validated['custom_amount']) ? (int) $validated['custom_amount'] : null,
            $validated['payment_method'] ?? null,
            $validated['payment_channel'] ?? null,
            $validated['seat_code'] ?? null,
            $request->exists('seat_code')
        );

        return redirect()->route('payments.show', $result['payment']->payment_code);
    }

    public function completeOrder(Request $request, string $token, FoodOrder $foodOrder, FoodOrderWorkflowService $workflow): RedirectResponse
    {
        $buyer = Buyer::where('portal_token', $token)->firstOrFail();
        $this->assertCanAccessBuyer($request, $buyer);
        abort_unless($foodOrder->buyer_id === $buyer->id, 403);

        $workflow->buyerComplete($foodOrder, $buyer);

        return redirect()->route('buyer.portal', ['token' => $token, 'tab' => 'orders'])
            ->with('success', "Terima kasih! Pesanan {$foodOrder->order_number} selesai.");
    }

    public function showVerifyFamily(
        Request $request,
        TicketPurchaseService $purchaseService,
        ParentTicketingService $parentService,
    ): Response|RedirectResponse {
        $user = $request->user();
        abort_unless($user !== null, 403);

        if (! $user->hasRole(UserRole::BUYER)) {
            return redirect()->route('dashboard');
        }

        $event = Event::where('is_active', true)->first();
        $buyer = $purchaseService->resolveVisitorBuyer($request) ?? $parentService->resolveBuyerForUser($user);
        $request->session()->put('buyer_portal_id', $buyer->id);

        if ($linkedFamily = $user->linkedFamilyForEvent($event?->id)) {
            $request->session()->put('parent_family_id', $linkedFamily->id);

            return redirect()->route('buyer.portal', $buyer->portal_token);
        }

        $matchingFamilies = $event
            ? $this->formatMatchingFamilies($user, $event->id, $parentService)
            : [];

        return Inertia::render('auth/VerifyFamily', [
            'userName' => $user->name,
            'userPhone' => $user->phone,
            'eventName' => $event?->name ?? 'GALAKSI 2027',
            'portalUrl' => route('buyer.portal', $buyer->portal_token),
            'matchingFamilies' => $matchingFamilies,
        ]);
    }

    public function linkFamily(Request $request, ParentTicketingService $parentService): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user !== null, 403);

        $validated = $request->validate([
            'family_id' => 'nullable|integer',
            'identifier' => 'nullable|string|max:40',
            'birth_date' => 'nullable|string|max:30',
            'access_code' => 'nullable|string|max:40',
            'relationship_label' => 'nullable|string|max:40',
            'redirect_to_portal' => 'nullable|boolean',
        ]);

        $family = $parentService->verifyAndLinkFamily($user, null, $validated);
        $user->update(['buyer_account_type' => 'parent']);
        $request->session()->put('parent_family_id', $family->id);
        $request->session()->forget(['family_prompt_dismissed', 'show_family_welcome_prompt']);

        $family->refresh();
        $remaining = max(0, (int) $family->remainingQuota());
        $autoClaimed = 0;
        $actingBuyer = $parentService->resolveBuyerForUser($user);
        $request->session()->put('buyer_portal_id', $actingBuyer->id);

        if ($remaining > 0) {
            try {
                $parentService->redeemSlots(
                    $family,
                    array_fill(0, $remaining, 'FESTIVAL'),
                    $actingBuyer
                );
                $autoClaimed = $remaining;
                $family->refresh();
            } catch (ValidationException $e) {
                Log::info('Auto-claim festival saat verifikasi wali murid dilewati', [
                    'family_id' => $family->id,
                    'user_id' => $user->id,
                    'errors' => $e->errors(),
                ]);
            }
        }

        $childCount = count($family->children ?? []);

        if ($autoClaimed > 0) {
            $message = "Verifikasi berhasil ({$family->parent_name}, {$childCount} anak terdaftar)! {$autoClaimed} tiket Festival gratis otomatis diklaim dan siap digunakan.";
        } elseif ($family->remainingQuota() === 0) {
            $message = "Berhasil terhubung sebagai Wali Murid ({$family->parent_name}, {$childCount} anak terdaftar). Tiket Festival keluarga sudah aktif di Beranda Anda.";
        } else {
            $message = "Berhasil terhubung sebagai Wali Murid ({$family->parent_name}, {$childCount} anak terdaftar). Sisa hak tiket gratis KK: {$family->remainingQuota()} tiket.";
        }

        if ($request->boolean('redirect_to_portal')) {
            return redirect()->route('buyer.portal', $actingBuyer->portal_token)->with('success', $message);
        }

        return back()->with('success', $message);
    }

    public function dismissFamilyPrompt(
        Request $request,
        TicketPurchaseService $purchaseService,
        ParentTicketingService $parentService,
    ): RedirectResponse {
        $choice = $request->input('choice');
        $user = $request->user();
        if ($choice === 'general' && $user) {
            $user->update(['buyer_account_type' => 'general']);
        }

        $request->session()->put('family_prompt_dismissed', true);
        $request->session()->forget('show_family_welcome_prompt');

        if ($request->boolean('redirect_to_portal') && $user) {
            $buyer = $purchaseService->resolveVisitorBuyer($request) ?? $parentService->resolveBuyerForUser($user);
            $request->session()->put('buyer_portal_id', $buyer->id);

            return redirect()->route('buyer.portal', $buyer->portal_token);
        }

        return back();
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function formatMatchingFamilies($user, int $eventId, ParentTicketingService $parentService): array
    {
        return $parentService->findMatchingFamiliesForUser($user, $eventId)
            ->map(function (Family $fam) use ($parentService) {
                $kk = (string) $fam->kk_number;
                $maskedKk = strlen($kk) > 8
                    ? substr($kk, 0, 4).str_repeat('•', max(4, strlen($kk) - 8)).substr($kk, -4)
                    : $kk;
                $children = is_array($fam->children) ? $fam->children : [];
                $units = collect($children)->pluck('unit')->filter()->unique()->values()->all();

                return [
                    'id' => $fam->id,
                    'parent_name' => $fam->parent_name,
                    'masked_kk' => $maskedKk,
                    'children_count' => count($children),
                    'units' => $units,
                    'has_birth_dates' => $parentService->familyHasChildBirthDates($fam),
                    'remaining_quota' => $fam->remainingQuota(),
                ];
            })
            ->all();
    }

    public function unlinkFamily(Request $request): RedirectResponse
    {
        $user = $request->user();
        if ($user) {
            $activeEventId = Event::where('is_active', true)->value('id');
            if ($activeEventId) {
                $ids = Family::where('event_id', $activeEventId)->pluck('id');
                if ($ids->isNotEmpty()) {
                    $user->families()->detach($ids);
                }
            }
            $user->update(['buyer_account_type' => null]);
        }
        $request->session()->forget(['parent_family_id', 'parent_login_direct']);

        return back()->with('success', 'Tautan akun Wali Murid telah dilepas.');
    }

    public function showProfile(Request $request, TicketPurchaseService $purchaseService): Response|RedirectResponse
    {
        $user = $request->user();
        $buyer = $purchaseService->resolveVisitorBuyer($request);
        $parentFamilyId = $request->session()->get('parent_family_id');
        $linkedFamily = $user?->linkedFamilyForEvent()
            ?? ($parentFamilyId ? Family::whereKey($parentFamilyId)->where('is_active', true)->first() : null);

        if (! $buyer && ! $user && ! $linkedFamily) {
            return redirect()->route('login.roles');
        }

        $portalHref = $buyer
            ? route('buyer.portal', $buyer->portal_token)
            : ($linkedFamily ? route('parent.vvip') : route('home'));

        return Inertia::render('buyer/Profile', [
            'profile' => [
                'name' => $user?->name ?? $buyer?->name ?? $linkedFamily?->parent_name ?? '',
                'phone' => $buyer?->phone ?? $user?->phone ?? $linkedFamily?->phone ?? '',
                'email' => $user?->email ?? $buyer?->email ?? $linkedFamily?->email ?? '',
            ],
            'hasPasswordLogin' => $user !== null,
            'portalHref' => $portalHref,
            'roleLabel' => $linkedFamily ? "Wali Murid · KK {$linkedFamily->kk_number}" : ($user?->role?->label() ?? 'Pembeli Tiket / Akun Umum'),
        ]);
    }

    public function updateProfile(Request $request, TicketPurchaseService $purchaseService): RedirectResponse
    {
        $user = $request->user();
        $buyer = $purchaseService->resolveVisitorBuyer($request);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'phone' => ['required', 'string', 'min:9', 'max:30'],
            'email' => array_filter([
                $user ? 'required' : 'nullable',
                'string',
                'lowercase',
                'email',
                'max:150',
                $user ? Rule::unique(User::class)->ignore($user->id) : null,
            ]),
        ]);

        $digits = PhoneNumber::normalize((string) $validated['phone']);

        if ($user) {
            $user->fill([
                'name' => trim($validated['name']),
                'phone' => $digits,
                'email' => $validated['email'] ?? $user->email,
            ]);
            if ($user->isDirty('email')) {
                $user->email_verified_at = null;
            }
            $user->save();
        }

        if ($buyer) {
            $buyer->update([
                'name' => trim($validated['name']),
                'phone' => $digits ?: $buyer->phone,
                'email' => $validated['email'] ?? $buyer->email,
            ]);
        }

        return redirect()->route('buyer.profile')->with('success', 'Profil & informasi akun berhasil diperbarui.');
    }
}
