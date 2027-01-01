<?php

namespace App\Http\Controllers;

use App\Enums\PaymentStatus;
use App\Enums\TicketStatus;
use App\Enums\UserRole;
use App\Models\Event;
use App\Models\Family;
use App\Models\FoodPaymentBatch;
use App\Models\Payment;
use App\Models\Ticket;
use App\Models\TicketOrder;
use App\Models\TicketTier;
use App\Models\TicketUpgrade;
use App\Models\User;
use App\Models\VipSeat;
use App\Models\VvipSeat;
use App\Services\Fnb\FoodCheckoutService;
use App\Services\Payment\PaymentFulfillmentService;
use App\Services\Payment\WinpayDriver;
use App\Services\Payment\WinpayVaChannels;
use App\Services\Settings\SiteSettingService;
use App\Services\Ticketing\TicketPurchaseService;
use App\Services\Ticketing\TicketUpgradeService;
use App\Support\PhoneNumber;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;
use Inertia\Response;

class TicketCheckoutController extends Controller
{
    public function showETicketCenter(Request $request, SiteSettingService $siteSettings, TicketPurchaseService $purchaseService): Response
    {
        $event = Event::where('is_active', true)->first();
        if ($event) {
            $purchaseService->releaseExpiredTicketHoldsThrottled($event->id);
        }

        $tiers = $event
            ? TicketTier::where('event_id', $event->id)
                ->where('is_active', true)
                ->whereIn('code', ['FESTIVAL', 'VIP2', 'VIP1', 'VVIP'])
                ->orderBy('level')
                ->get()
                ->map(fn (TicketTier $t) => [
                    'id' => $t->id,
                    'code' => $t->code,
                    'name' => $t->name,
                    'public_price' => (int) ($t->public_price > 0 ? $t->public_price : $t->price),
                    'kk_upgrade_price' => (int) $t->kk_upgrade_price,
                    'min_price' => (int) $t->min_price,
                    'is_public_purchasable' => $t->is_public_purchasable,
                    'quota' => $t->quota,
                    'available_quota' => $t->availableQuota(),
                    'wristband_color' => $t->wristband_color,
                    'wristband_label' => $t->wristband_label,
                    'ticket_type_label' => $t->ticket_type_label,
                    'open_gate_label' => $t->open_gate_label,
                    'gate_label' => $t->gate_label,
                    'zone_label' => $t->zone_label,
                    'benefits' => $t->benefits ?? [],
                ])
            : collect();

        $vvipSeatsPreview = $event
            ? VvipSeat::where('event_id', $event->id)
                ->orderBy('row_label')
                ->orderBy('seat_number')
                ->limit(12)
                ->get(['id', 'seat_code', 'status'])
            : collect();

        $user = $request->user();
        $visitorBuyer = $purchaseService->resolveVisitorBuyer($request);
        $parentFamilyId = $request->session()->get('parent_family_id');
        $linkedFamily = $user?->linkedFamilyForEvent($event?->id)
            ?? ($parentFamilyId ? Family::whereKey($parentFamilyId)->where('is_active', true)->first() : null);
        $isParentSession = $linkedFamily !== null;
        $canLinkFamily = (bool) (! $linkedFamily && (! $user || $user->buyer_account_type !== 'general'));
        $ticketPurchaseStatus = $event
            ? $event->ticketPurchaseStatusFor($isParentSession)
            : [
                'is_open' => true,
                'reason' => 'open',
                'audience' => 'public',
                'audience_label' => 'Pengunjung Umum',
                'starts_at' => null,
                'ends_at' => null,
                'starts_at_label' => null,
                'ends_at_label' => null,
                'message' => 'Pembelian tiket dibuka.',
            ];
        $scheduleOverview = $event
            ? [
                'parent' => $event->ticketPurchaseStatusFor(true),
                'public' => $event->ticketPurchaseStatusFor(false),
            ]
            : null;

        $myTickets = collect();
        $activeCartCount = 0;

        if ($visitorBuyer || $linkedFamily) {
            $myTickets = Ticket::where(function ($q) use ($visitorBuyer, $linkedFamily) {
                if ($visitorBuyer) {
                    $q->where('buyer_id', $visitorBuyer->id);
                }
                if ($linkedFamily) {
                    $visitorBuyer
                        ? $q->orWhere('family_id', $linkedFamily->id)
                        : $q->where('family_id', $linkedFamily->id);
                }
            })
                ->where('status', '!=', TicketStatus::CANCELLED->value)
                ->where(fn ($oq) => $oq->whereDoesntHave('order')->orWhereHas('order', fn ($q) => $q->where('status', '!=', 'in_cart')))
                ->with(['currentTier:id,code,name,wristband_color,wristband_label,open_gate_label,gate_label', 'order:id,paid_at,created_at', 'bazarVoucher:id,ticket_id,code,amount,status'])
                ->latest()
                ->get()
                ->map(fn (Ticket $t) => $this->formatDigitalTicket($t, false, $siteSettings->getCmsContent()['open_gate_label'] ?? null));

            if ($visitorBuyer) {
                $activeCartCount = TicketOrder::where('buyer_id', $visitorBuyer->id)
                    ->where('status', 'in_cart')
                    ->where(fn ($q) => $q->whereNull('expires_at')->orWhere('expires_at', '>', now()))
                    ->count();
            }
        }

        $searchQuery = trim((string) $request->query('q', ''));
        $redactPublicSearch = ($visitorBuyer === null && $linkedFamily === null && ! ($user?->isAdmin() ?? false));
        $globalOpenGate = $siteSettings->getCmsContent()['open_gate_label'] ?? null;
        $searchedTickets = $searchQuery !== ''
            ? $purchaseService->searchPublicTickets($searchQuery, 10)->map(fn (Ticket $t) => $this->formatDigitalTicket($t, $redactPublicSearch, $globalOpenGate))
            : collect();

        $loginDemo = $siteSettings->getLoginDemoSettings();
        $demoBuyerAccounts = ($loginDemo['enabled'] ?? false)
            ? $siteSettings->getDemoAccountsForRole('buyer', 10)
            : [];

        return Inertia::render('tickets/ETicket', [
            'initialTab' => $request->query('tab') === 'my' ? 'my' : 'order',
            'initialTier' => strtoupper((string) $request->query('tier', '')),
            'initialQuery' => (string) $request->query('q', ''),
            'isParentLoggedIn' => $isParentSession,
            'canLinkFamily' => $canLinkFamily,
            'buyerAccountType' => $user?->buyer_account_type,
            'myTickets' => $myTickets,
            'searchedTickets' => $searchedTickets,
            'activeCartCount' => $activeCartCount,
            'portalUrl' => $visitorBuyer ? route('buyer.portal', $visitorBuyer->portal_token) : null,
            'demoBuyerAccounts' => $demoBuyerAccounts,
            'demoPasswordHint' => ($loginDemo['enabled'] ?? false) ? ($loginDemo['demo_password_hint'] ?? '') : '',
            'canResetPassword' => Route::has('password.request'),
            'event' => [
                'id' => $event?->id ?? 1,
                'name' => $event?->name ?? 'GALAKSI 2027',
                'tagline' => $event?->tagline ?? 'Gelaran Aktualisasi Talenta, Seni dan Prestasi',
                'venue_name' => $event?->venue_name ?? 'Graha Cakrawala UM',
                'ticket_sales_open' => $ticketPurchaseStatus['is_open'],
            ],
            'ticketPurchaseStatus' => $ticketPurchaseStatus,
            'scheduleOverview' => $scheduleOverview,
            'tiers' => $tiers,
            'vvipSeatsPreview' => $vvipSeatsPreview,
            'vipSeatMap' => $event ? VipSeat::cachedMapPayloadForEvent($event->id) : ['vip1Rows' => [], 'vip2Rows' => [], 'vvipTotal' => 200],
            'cms' => $siteSettings->getCmsContent(),
            'feeSettings' => $event?->feeSettingsSummary() ?? ['qris_fee_percent' => 0.7, 'fb_runner_fee' => 2000],
        ]);
    }

    public function seatsJson(TicketPurchaseService $purchaseService, SiteSettingService $siteSettings): JsonResponse
    {
        $eventId = $siteSettings->getActiveEventId();
        if (! $eventId) {
            return response()->json(['vip1Rows' => [], 'vip2Rows' => [], 'vvipTotal' => 200]);
        }

        $purchaseService->releaseExpiredTicketHoldsThrottled($eventId);

        return response()->json(VipSeat::cachedMapPayloadForEvent($eventId));
    }

    public function lookupPublic(Request $request, TicketPurchaseService $purchaseService): RedirectResponse
    {
        $validated = $request->validate([
            'query' => 'required|string|max:120',
        ], [
            'query.required' => 'Silakan masukkan kode e-Ticket, No. HP, atau email Anda.',
        ]);

        $query = trim($validated['query']);
        $tickets = $purchaseService->searchPublicTickets($query, 10);

        if ($tickets->isEmpty()) {
            return back()->withErrors([
                'query' => 'e-Ticket tidak ditemukan. Periksa kembali kode tiket, No. HP, atau email Anda.',
            ]);
        }

        return redirect()->route('tickets.center', [
            'tab' => 'my',
            'q' => $query,
        ]);
    }

    private function formatDigitalTicket(Ticket $t, bool $redactSensitive = false, ?string $globalOpenGate = null): array
    {
        $rawPhone = (string) ($t->holder_phone ?? '');
        $maskedPhone = $rawPhone;
        if ($redactSensitive && $rawPhone !== '') {
            $len = strlen($rawPhone);
            $maskedPhone = $len > 6
                ? substr($rawPhone, 0, 4).str_repeat('*', max(2, $len - 7)).substr($rawPhone, -3)
                : str_repeat('*', $len);
        }

        $openGateTime = $t->currentTier?->resolvedOpenGateTime($globalOpenGate) ?? '07.30 WIB';
        $gatePrefix = $t->currentTier?->resolvedGateLabel() ?? 'Gate Utama Timur';

        return [
            'id' => $t->id,
            'code' => $t->ticket_code,
            'qrToken' => $redactSensitive ? null : $t->qr_token,
            'holderName' => $t->holder_name,
            'holderPhone' => $maskedPhone,
            'tierCode' => $t->currentTier?->code ?? 'FESTIVAL',
            'tierName' => $t->currentTier?->name ?? 'Festival',
            'wristbandColor' => $t->currentTier?->wristband_color ?? 'emerald',
            'wristbandLabel' => $t->currentTier?->resolvedWristbandLabel(),
            'openGateLabel' => $openGateTime,
            'seatLabel' => $t->seat_code ? "Kursi {$t->seat_code}" : ($t->currentTier?->name ?? 'Zona Festival'),
            'gateLabel' => "{$gatePrefix} · {$openGateTime}",
            'status' => $t->status->value,
            'checkedInAt' => $t->checked_in_at?->timezone('Asia/Jakarta')->format('d M Y, H:i').($t->checked_in_at ? ' WIB' : ''),
            'paidAmount' => (int) $t->total_paid_amount,
            'issuedAt' => ($t->order?->paid_at ?? $t->created_at)?->timezone('Asia/Jakarta')->format('d M Y, H:i').' WIB',
            'hasVoucher' => $t->bazarVoucher !== null,
            'voucherCode' => $redactSensitive ? null : $t->bazarVoucher?->code,
        ];
    }

    public function showPublic(Request $request, TicketPurchaseService $purchaseService): Response
    {
        $event = Event::where('is_active', true)->firstOrFail();
        $purchaseService->releaseExpiredTicketHolds($event->id);
        $visitorBuyer = $purchaseService->resolveVisitorBuyer($request);
        $isParentSession = $purchaseService->isParentBuyer($event, $visitorBuyer);
        $ticketPurchaseStatus = $event->ticketPurchaseStatusFor($isParentSession);

        $publicTiers = TicketTier::where('event_id', $event->id)
            ->where('is_active', true)
            ->where('is_public_purchasable', true)
            ->orderByDesc('level')
            ->get()
            ->map(fn (TicketTier $t) => [
                'id' => $t->id,
                'code' => $t->code,
                'name' => $t->name,
                'price' => (int) ($t->public_price > 0 ? $t->public_price : $t->price),
                'available_quota' => $t->availableQuota(),
                'wristband_color' => $t->wristband_color,
                'wristband_label' => $t->wristband_label,
                'ticket_type_label' => $t->ticket_type_label,
                'open_gate_label' => $t->open_gate_label,
                'zone_label' => $t->zone_label,
                'benefits' => $t->benefits ?? [],
            ]);

        return Inertia::render('tickets/PublicCheckout', [
            'event' => [
                'id' => $event->id,
                'name' => $event->name,
                'ticket_sales_open' => $ticketPurchaseStatus['is_open'],
            ],
            'ticketPurchaseStatus' => $ticketPurchaseStatus,
            'tiers' => $publicTiers,
            'vipSeatMap' => VipSeat::mapPayloadForEvent($event->id),
            'feeSettings' => $event->feeSettingsSummary(),
        ]);
    }

    public function storePublic(Request $request, TicketPurchaseService $purchaseService): RedirectResponse
    {
        $validated = $request->validate([
            'quantities' => 'required|array|min:1',
            'quantities.*' => 'required|integer|min:0|max:5',
            'seat_codes' => 'sometimes|array|max:5',
            'seat_codes.*' => 'required|string|max:24',
            'name' => 'required|string|max:120',
            'phone' => 'required|string|min:9|max:30',
            'email' => 'nullable|email|max:150',
            'payment_method' => 'nullable|string|in:qris,va',
            'payment_channel' => 'nullable|string|max:30',
        ]);

        $event = Event::where('is_active', true)->firstOrFail();
        $existingBuyer = $purchaseService->resolveVisitorBuyer(
            $request,
            $validated['phone'],
            $validated['name'],
            $validated['email'] ?? null,
        );
        $result = $purchaseService->createPublicMultiOrder($event, $validated['quantities'], $validated, $existingBuyer);
        $request->session()->put('buyer_portal_id', $result['buyer']->id);

        return redirect()->route('payments.show', $result['payment']->payment_code);
    }

    public function storePublicCart(Request $request, TicketPurchaseService $purchaseService): RedirectResponse
    {
        $validated = $request->validate([
            'quantities' => 'required|array|min:1',
            'quantities.*' => 'required|integer|min:0|max:5',
            'seat_codes' => 'sometimes|array|max:5',
            'seat_codes.*' => 'required|string|max:24',
            'name' => 'nullable|string|max:120',
            'phone' => 'nullable|string|max:30',
            'email' => 'nullable|email|max:150',
        ]);

        $event = Event::where('is_active', true)->firstOrFail();
        $buyer = $purchaseService->resolveVisitorBuyer(
            $request,
            $validated['phone'] ?? null,
            $validated['name'] ?? null,
            $validated['email'] ?? null,
        );
        abort_unless($buyer !== null, 403);

        $purchaseService->createCartHold($event, $validated['quantities'], $buyer, $validated);

        return redirect()->route('buyer.portal', $buyer->portal_token)
            ->with('success', 'Tiket masuk ke keranjang Anda selama 5 menit. Silakan lanjutkan pembayaran QRIS atau batalkan.');
    }

    public function store(Request $request, TicketPurchaseService $purchaseService): RedirectResponse
    {
        $validated = $request->validate([
            'tier_id' => 'required|integer|exists:ticket_tiers,id',
            'qty' => 'required|integer|min:1|max:10',
            'donation_amount' => 'nullable|integer|min:0',
            'name' => 'required|string|max:120',
            'phone' => 'required|string|min:9|max:30',
            'email' => 'nullable|email|max:150',
            'payment_method' => 'nullable|string|in:qris,va',
            'payment_channel' => 'nullable|string|max:30',
        ]);

        $event = Event::where('is_active', true)->firstOrFail();
        $existingBuyer = $purchaseService->resolveVisitorBuyer(
            $request,
            $validated['phone'],
            $validated['name'],
            $validated['email'] ?? null,
        );
        $result = $purchaseService->createOrder($event, $validated, $existingBuyer);
        $request->session()->put('buyer_portal_id', $result['buyer']->id);

        return redirect()->route('payments.show', $result['payment']->payment_code);
    }

    private function canSimulatePayment(Request $request, Payment $payment): bool
    {
        if ($payment->gateway !== 'manual_sim' || $payment->status !== PaymentStatus::PENDING) {
            return false;
        }

        $activeDriver = strtolower(trim((string) config('services.winpay.driver', 'manual_sim')));

        return $activeDriver === 'manual_sim'
            || app()->environment('local', 'testing')
            || ($request->user()?->isAdmin() ?? false);
    }

    private function assertCanAccessPayment(Request $request, Payment $payment): void
    {
        $user = $request->user();
        if ($user?->isAdmin()) {
            return;
        }

        $payable = $payment->payable;
        $ownerBuyer = match (true) {
            $payable instanceof TicketOrder => $payable->buyer,
            $payable instanceof TicketUpgrade => $payable->ticket?->buyer,
            $payable instanceof FoodPaymentBatch => $payable->buyer,
            default => null,
        };
        $ownerFamilyId = match (true) {
            $payable instanceof TicketOrder => $payable->family_id,
            $payable instanceof TicketUpgrade => $payable->ticket?->family_id,
            default => null,
        };

        $sessionBuyerId = (int) $request->session()->get('buyer_portal_id');
        if ($ownerBuyer && $sessionBuyerId > 0 && $sessionBuyerId === (int) $ownerBuyer->id) {
            return;
        }

        $sessionFamilyId = (int) $request->session()->get('parent_family_id');
        $linkedFamilyId = $user?->linkedFamilyForEvent()?->id;
        if ($ownerFamilyId && (($sessionFamilyId > 0 && $sessionFamilyId === (int) $ownerFamilyId) || ($linkedFamilyId && (int) $linkedFamilyId === (int) $ownerFamilyId))) {
            return;
        }

        if ($user && $ownerBuyer) {
            $emailMatch = $user->email && $ownerBuyer->email && strcasecmp(trim($user->email), trim($ownerBuyer->email)) === 0;
            if ($emailMatch || PhoneNumber::matches($user->phone, $ownerBuyer->phone)) {
                return;
            }
        }

        abort(403, 'Anda tidak memiliki akses ke halaman pembayaran ini.');
    }

    public function showPayment(Request $request, string $paymentCode): Response
    {
        $payment = Payment::where('payment_code', $paymentCode)
            ->with('payable')
            ->firstOrFail();

        $this->assertCanAccessPayment($request, $payment);

        $portalToken = null;
        $summaryTitle = 'Pembayaran GALAKSI';
        $summaryLines = [];
        $backToParent = false;

        $payable = $payment->payable;
        $isTicketPricesMasked = app(SiteSettingService::class)->isTicketPricesMasked();
        $isTicketPayment = ! ($payable instanceof FoodPaymentBatch);
        $qrisFeeFormatted = $payment->qris_fee_amount > 0
            ? ($isTicketPayment && $isTicketPricesMasked ? 'Rp ?K' : 'Rp '.number_format((int) $payment->qris_fee_amount, 0, ',', '.'))
            : null;

        if ($payable instanceof TicketOrder) {
            $payable->load(['buyer', 'tickets.currentTier', 'family']);
            $portalToken = $payable->buyer?->portal_token;
            $backToParent = $payable->family_id !== null && session('parent_family_id') === $payable->family_id;
            $tierNames = $payable->tickets
                ->map(fn (Ticket $t) => $t->currentTier?->name)
                ->filter()
                ->unique()
                ->values()
                ->implode(', ');
            $seatList = $payable->tickets->pluck('seat_code')->filter()->implode(', ');
            $summaryTitle = $payable->channel === 'kk_vvip'
                ? 'Paket Tiket Kursi VVIP'
                : ($payable->channel === 'kk_claim'
                    ? 'Klaim & Upgrade Tiket KK'
                    : ($tierNames !== '' ? "Pembelian Tiket {$tierNames}" : 'Pembelian Tiket'));
            $summaryLines = array_filter([
                'No. Order' => $payable->order_number,
                'Pemesan' => $payable->family?->parent_name ?? $payable->buyer?->name,
                'Jumlah Tiket' => $payable->tickets->count().' tiket',
                'Kursi Pilihan' => $seatList ?: ($payable->channel === 'kk_vvip' ? 'Ditentukan Panitia' : null),
                'Harga Tiket' => $qrisFeeFormatted
                    ? ($isTicketPricesMasked ? 'Rp ?K' : 'Rp '.number_format((int) $payable->total_amount, 0, ',', '.'))
                    : null,
                'Biaya Transaksi' => $qrisFeeFormatted,
            ]);
        } elseif ($payable instanceof TicketUpgrade) {
            $payable->load(['ticket.buyer', 'fromTier', 'toTier']);
            $portalToken = $payable->ticket?->buyer?->portal_token;
            $summaryTitle = "Upgrade Tiket {$payable->ticket?->ticket_code}";
            $summaryLines = array_filter([
                'No. Upgrade' => $payable->upgrade_number,
                'Dari Kelas' => $payable->fromTier?->name,
                'Ke Kelas' => $payable->toTier?->name,
                'Kursi Tujuan' => $payable->target_seat_code ?: null,
                'Nominal Upgrade' => $qrisFeeFormatted
                    ? ($isTicketPricesMasked ? 'Rp ?K' : 'Rp '.number_format((int) $payable->total_amount, 0, ',', '.'))
                    : null,
                'Biaya Transaksi' => $qrisFeeFormatted,
            ]);
        } elseif ($payable instanceof FoodPaymentBatch) {
            $payable->load(['buyer', 'hub', 'foodOrders.tenant', 'voucher']);
            $portalToken = $payable->buyer?->portal_token;
            $tenantNames = $payable->foodOrders
                ->map(fn ($o) => $o->tenant?->name)
                ->filter()
                ->unique()
                ->values();
            $boothCount = $payable->foodOrders->count();
            $summaryTitle = $tenantNames->count() === 1
                ? "Pesanan Bazar · {$tenantNames->first()}"
                : ($boothCount > 1 ? "Pesanan Bazar · {$boothCount} Tenant" : 'Pesanan Kuliner Bazar');
            $summaryLines = array_filter([
                'No. Batch' => $payable->batch_number,
                'Pemesan' => $payable->buyer?->name,
                'Hub Antar' => $payable->hub?->name,
                'Jumlah Booth' => $payable->foodOrders->count().' tenant',
                'Subtotal Menu' => 'Rp '.number_format((int) $payable->gross_amount, 0, ',', '.'),
                'Biaya Layanan' => $payable->runner_fee_amount > 0 ? 'Rp '.number_format((int) $payable->runner_fee_amount, 0, ',', '.') : null,
                'Voucher Bazar VVIP' => $payable->voucher_discount_amount > 0 ? '-Rp '.number_format((int) $payable->voucher_discount_amount, 0, ',', '.').($payable->voucher ? " ({$payable->voucher->code})" : '') : null,
                'Biaya Transaksi' => $qrisFeeFormatted,
            ]);
        }

        $portalUrl = $portalToken ? route('buyer.portal', $portalToken) : route('home');

        $vaChannelCode = WinpayVaChannels::extractChannelFromMethod($payment->method);
        $vaChannelMeta = WinpayVaChannels::find($vaChannelCode);
        $rawPayload = is_array($payment->raw_payload) ? $payment->raw_payload : [];

        return Inertia::render('payment/Show', [
            'payment' => [
                'payment_code' => $payment->payment_code,
                'is_ticket_payment' => $isTicketPayment,
                'gateway' => $payment->gateway,
                'method' => $payment->method,
                'method_label' => WinpayVaChannels::formatMethodLabel($payment->method),
                'is_va' => $vaChannelCode !== null,
                'va_channel' => $vaChannelCode,
                'va_channel_name' => $vaChannelMeta['name'] ?? ($vaChannelCode ? "Bank {$vaChannelCode}" : null),
                'va_channel_accent' => $vaChannelMeta['accent'] ?? '#005E50',
                'va_number' => $rawPayload['va_number'] ?? trim((string) ($rawPayload['virtualAccountData']['virtualAccountNo'] ?? '')) ?: null,
                'va_name' => $rawPayload['va_name'] ?? ($rawPayload['virtualAccountData']['virtualAccountName'] ?? null),
                'va_guide' => $vaChannelMeta['guide'] ?? null,
                'amount' => $payment->amount,
                'status' => $payment->status->value,
                'qr_string' => $payment->qr_string,
                'payment_url' => $payment->payment_url,
                'expires_at' => $payment->expires_at?->toIso8601String(),
                'paid_at' => $payment->paid_at?->toIso8601String(),
            ],
            'summary' => [
                'title' => $summaryTitle,
                'lines' => $summaryLines,
            ],
            'portalUrl' => $portalUrl,
            'canSimulate' => $this->canSimulatePayment($request, $payment),
        ]);
    }

    public function downloadQrImage(Request $request, string $paymentCode, WinpayDriver $winpay): HttpResponse
    {
        $payment = Payment::where('payment_code', $paymentCode)->firstOrFail();
        $this->assertCanAccessPayment($request, $payment);

        $image = $winpay->fetchQrImageBinary($payment->payment_url);
        abort_if($image === null, 404, 'Gambar QRIS WINPAY tidak tersedia untuk diunduh.');

        $safeCode = preg_replace('/[^A-Za-z0-9\-_]/', '', $payment->payment_code) ?: 'payment';
        $disposition = $request->boolean('download') ? 'attachment' : 'inline';

        return response($image['body'], 200, [
            'Content-Type' => $image['mime'],
            'Content-Disposition' => "{$disposition}; filename=\"qris-{$safeCode}.{$image['ext']}\"",
            'Cache-Control' => 'private, max-age=300',
        ]);
    }

    public function simulatePaid(Request $request, string $paymentCode, PaymentFulfillmentService $fulfillment): RedirectResponse
    {
        $payment = Payment::where('payment_code', $paymentCode)->with('payable')->firstOrFail();
        $this->assertCanAccessPayment($request, $payment);
        if ($payment->gateway !== 'manual_sim') {
            abort(403, 'Simulasi hanya tersedia untuk gateway manual_sim.');
        }

        abort_unless($this->canSimulatePayment($request, $payment), 403);

        $paidPayment = $fulfillment->markPaid($payment, ['simulated_at' => now()->toIso8601String()]);
        $payable = $paidPayment->payable;

        $token = match (true) {
            $payable instanceof TicketOrder => $payable->buyer?->portal_token,
            $payable instanceof TicketUpgrade => $payable->ticket?->buyer?->portal_token,
            $payable instanceof FoodPaymentBatch => $payable->buyer?->portal_token,
            default => null,
        };

        if ($token) {
            $params = $payable instanceof FoodPaymentBatch ? ['token' => $token, 'tab' => 'orders'] : ['token' => $token];

            return redirect()->route('buyer.portal', $params)->with('success', 'Pembayaran berhasil dikonfirmasi!');
        }

        return back()->with('success', 'Pembayaran berhasil dikonfirmasi.');
    }

    public function checkPaymentStatus(Request $request, string $paymentCode, PaymentFulfillmentService $fulfillment): RedirectResponse
    {
        $payment = Payment::where('payment_code', $paymentCode)->with('payable')->firstOrFail();
        $this->assertCanAccessPayment($request, $payment);

        if ($payment->status === PaymentStatus::PENDING && $payment->gateway === 'winpay') {
            $driver = PaymentFulfillmentService::resolveGateway('winpay');
            $status = method_exists($driver, 'queryPaymentStatus')
                ? $driver->queryPaymentStatus($payment)
                : (method_exists($driver, 'queryQrisStatus') ? $driver->queryQrisStatus($payment) : null);
            if ($status !== null || method_exists($driver, 'queryPaymentStatus')) {
                if ($status && ! empty($status['is_paid'])) {
                    $fulfillment->markPaid($payment, $status['raw_payload'] ?? []);

                    return back()->with('success', 'Pembayaran WINPAY berhasil diverifikasi!');
                }

                $latestCode = (string) ($status['latest_status'] ?? '');
                if (in_array($latestCode, ['02', '05'], true)) {
                    $targetStatus = $latestCode === '02' ? 'expired' : 'cancelled';
                    $payable = $payment->payable;
                    if ($payable instanceof FoodPaymentBatch) {
                        app(FoodCheckoutService::class)->cancelBatch(
                            $payable,
                            $targetStatus,
                            $latestCode === '02'
                                ? 'Pembayaran melewati batas waktu — stok menu dikembalikan.'
                                : 'Pembayaran dibatalkan — stok menu dikembalikan.'
                        );
                    } elseif ($payable instanceof TicketOrder) {
                        app(TicketPurchaseService::class)->cancelPendingOrder($payable, $targetStatus);
                    } elseif ($payable instanceof TicketUpgrade) {
                        app(TicketUpgradeService::class)->cancelUpgrade($payable, $targetStatus);
                    } else {
                        $payment->update([
                            'status' => $latestCode === '02' ? PaymentStatus::EXPIRED : PaymentStatus::CANCELLED,
                        ]);
                    }
                }

                $statusLabel = $status['status_label'] ?? WinpayDriver::describeSnapStatus($latestCode ?: 'PENDING', $status['status_desc'] ?? null);

                return back()->with('success', "Status di WINPAY saat ini: {$statusLabel}.");
            }
        }

        return back();
    }

    public function cancelPayment(Request $request, string $paymentCode, PaymentFulfillmentService $fulfillment): RedirectResponse
    {
        $payment = Payment::where('payment_code', $paymentCode)->with('payable')->firstOrFail();
        $this->assertCanAccessPayment($request, $payment);

        $payable = $payment->payable;
        $retryUrl = match (true) {
            $payable instanceof TicketOrder && $payable->channel === 'kk_vvip' => route('parent.vvip'),
            $payable instanceof TicketOrder && $payable->channel === 'kk_claim' && $payable->buyer?->portal_token => route('buyer.portal', $payable->buyer->portal_token),
            $payable instanceof TicketOrder => route('tickets.center'),
            $payable instanceof TicketUpgrade && $payable->ticket?->buyer?->portal_token => route('buyer.portal', $payable->ticket->buyer->portal_token),
            $payable instanceof FoodPaymentBatch => route('bazar.index'),
            default => route('home'),
        };

        if ($payment->status === PaymentStatus::PAID) {
            return back()->withErrors([
                'payment' => 'Pembayaran sudah lunas. Tiket dan kursi pilihan sudah terkunci sehingga tidak dapat dibatalkan.',
            ]);
        }

        if ($payment->status !== PaymentStatus::PENDING) {
            return redirect($retryUrl)->with('success', 'Tagihan sudah tidak aktif. Anda dapat memilih tiket atau kursi ulang.');
        }

        if ($payment->gateway === 'winpay') {
            $driver = PaymentFulfillmentService::resolveGateway('winpay');
            try {
                if (method_exists($driver, 'queryPaymentStatus')) {
                    $status = $driver->queryPaymentStatus($payment);
                    if ($status && ! empty($status['is_paid'])) {
                        $fulfillment->markPaid($payment, $status['raw_payload'] ?? []);

                        $paidUrl = match (true) {
                            $payable instanceof TicketOrder && $payable->buyer?->portal_token => route('buyer.portal', $payable->buyer->portal_token),
                            $payable instanceof TicketUpgrade && $payable->ticket?->buyer?->portal_token => route('buyer.portal', $payable->ticket->buyer->portal_token),
                            $payable instanceof FoodPaymentBatch && $payable->buyer?->portal_token => route('buyer.portal', ['token' => $payable->buyer->portal_token, 'tab' => 'orders']),
                            default => route('home'),
                        };

                        return redirect($paidUrl)->with('success', 'Pembayaran Anda ternyata sudah masuk di WINPAY! Tiket & kursi Anda sudah aktif.');
                    }
                }
                if (method_exists($driver, 'cancelPayment')) {
                    $driver->cancelPayment($payment, 'Dibatalkan oleh pembeli');
                }
            } catch (\Throwable) {
                // Tetap lanjut lepas hold lokal agar pembeli tidak terkunci menunggu gateway timeout.
            }
        }

        $lockedAlreadyPaid = false;
        DB::transaction(function () use ($payment, &$lockedAlreadyPaid) {
            /** @var Payment $lockedPayment */
            $lockedPayment = Payment::whereKey($payment->id)->lockForUpdate()->firstOrFail();
            if ($lockedPayment->status === PaymentStatus::PAID) {
                $lockedAlreadyPaid = true;

                return;
            }
            if ($lockedPayment->status !== PaymentStatus::PENDING) {
                return;
            }

            $lockedPayable = $lockedPayment->payable;
            if ($lockedPayable instanceof FoodPaymentBatch) {
                app(FoodCheckoutService::class)->cancelBatch(
                    $lockedPayable,
                    'cancelled',
                    'Pembayaran dibatalkan oleh pembeli — stok menu dikembalikan.'
                );
            } elseif ($lockedPayable instanceof TicketOrder) {
                app(TicketPurchaseService::class)->cancelPendingOrder($lockedPayable, 'cancelled');
            } elseif ($lockedPayable instanceof TicketUpgrade) {
                app(TicketUpgradeService::class)->cancelUpgrade($lockedPayable, 'cancelled');
            } else {
                $lockedPayment->update(['status' => PaymentStatus::CANCELLED]);
            }
        });

        if ($lockedAlreadyPaid) {
            return back()->withErrors([
                'payment' => 'Pembayaran baru saja masuk dan lunas. Kursi & tiket sudah terkunci.',
            ]);
        }

        return redirect($retryUrl)->with('success', 'Transaksi dibatalkan dan kursi/kuota Anda telah dilepas kembali. Silakan pilih ulang.');
    }

    public function winpayWebhook(Request $request, PaymentFulfillmentService $fulfillment): JsonResponse
    {
        $driver = PaymentFulfillmentService::resolveGateway('winpay');
        $parsed = $driver->parseWebhook($request);
        $isVa = ! empty($parsed['is_va']);

        if (! $parsed['valid']) {
            return response()->json([
                'responseCode' => $isVa ? '4012500' : '4015200',
                'responseMessage' => 'Invalid Signature',
            ], 401);
        }

        $payment = Payment::query()
            ->when($parsed['payment_code'], fn ($q, $c) => $q->where('payment_code', $c))
            ->when(! $parsed['payment_code'] && $parsed['external_id'], fn ($q, $e) => $q->where('external_id', $e))
            ->first();

        if (! $payment) {
            return response()->json([
                'responseCode' => $isVa ? '4042500' : '4045200',
                'responseMessage' => 'Transaction Not Found',
            ], 404);
        }

        if ($parsed['is_paid']) {
            if ($parsed['callback_amount'] !== null && (int) $payment->amount > 0) {
                $minAccepted = max(1, (int) $payment->amount - max(5000, (int) $payment->qris_fee_amount));
                if ((float) $parsed['callback_amount'] < $minAccepted) {
                    return response()->json([
                        'responseCode' => $isVa ? '4002500' : '4005200',
                        'responseMessage' => 'Amount Mismatch',
                    ], 400);
                }
            }

            $fulfillment->markPaid($payment, $parsed['raw_payload']);
        }

        return response()->json([
            'responseCode' => $isVa ? '2002500' : '2005200',
            'responseMessage' => $isVa ? 'Successful' : 'success',
        ]);
    }
}
