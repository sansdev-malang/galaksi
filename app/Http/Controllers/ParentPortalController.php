<?php

namespace App\Http\Controllers;

use App\Enums\PaymentStatus;
use App\Models\BazarVoucher;
use App\Models\Buyer;
use App\Models\Event;
use App\Models\Family;
use App\Models\Hub;
use App\Models\Ticket;
use App\Models\TicketOrder;
use App\Models\TicketTier;
use App\Models\TicketUpgrade;
use App\Models\VipSeat;
use App\Models\VvipSeat;
use App\Services\Ticketing\ParentTicketingService;
use App\Services\Presence\OnlinePresenceService;
use App\Services\Ticketing\TicketPurchaseService;
use App\Services\Ticketing\TicketUpgradeService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

class ParentPortalController extends Controller
{
    public function showLogin(Request $request): RedirectResponse
    {
        if ($this->currentFamily($request)) {
            return redirect()->route('parent.dashboard');
        }

        return $this->redirectUnlinkedParent($request);
    }

    public function login(Request $request, ParentTicketingService $parentService): RedirectResponse
    {
        $validated = $request->validate([
            'kk_number' => 'required|string|max:32',
            'access_code' => 'required|string|max:32',
        ]);

        $family = Family::where('kk_number', trim($validated['kk_number']))
            ->where('access_code', strtoupper(trim($validated['access_code'])))
            ->where('is_active', true)
            ->first();

        if (! $family) {
            return back()->withErrors(['kk_number' => 'Nomor KK atau Kode Akses KK tidak ditemukan / tidak cocok.']);
        }

        $parentService->ensureFamilyBuyer($family);
        session([
            'parent_family_id' => $family->id,
            'parent_login_direct' => true,
        ]);

        return redirect()->route('parent.dashboard');
    }

    public function logout(Request $request): RedirectResponse
    {
        app(OnlinePresenceService::class)->markLogout($request);

        $request->session()->forget(['parent_family_id', 'parent_login_direct', 'buyer_portal_id']);

        return redirect()->route('home');
    }

    public function dashboard(Request $request, ParentTicketingService $parentService, TicketUpgradeService $upgradeService): Response|RedirectResponse
    {
        $family = $this->currentFamily($request);
        if (! $family) {
            return $this->redirectUnlinkedParent($request);
        }

        $parentService->releaseExpiredVvipHolds($family->event_id);
        app(TicketPurchaseService::class)->releaseExpiredTicketHolds($family->event_id);
        $family->refresh();

        $buyer = $request->user()
            ? $parentService->resolveBuyerForUser($request->user())
            : $parentService->ensureFamilyBuyer($family);
        $tiers = TicketTier::where('event_id', $family->event_id)->get()->keyBy('code');

        $slotOptions = collect(['FESTIVAL', 'VIP2', 'VIP1'])->map(function (string $code) use ($tiers) {
            /** @var TicketTier|null $t */
            $t = $tiers->get($code);

            return $t ? [
                'code' => $t->code,
                'name' => $t->name,
                'upgrade_price' => $code === 'FESTIVAL' ? 0 : (int) $t->kk_upgrade_price,
                'available_quota' => $t->availableQuota(),
            ] : null;
        })->filter()->values();

        $vvipTier = $tiers->get('VVIP');
        $vvipAvailableSeats = VvipSeat::where('event_id', $family->event_id)->where('status', 'AVAILABLE')->count();

        $tickets = Ticket::where('family_id', $family->id)
            ->orWhere('buyer_id', $buyer->id)
            ->with(['order:id,paid_at,created_at', 'currentTier', 'initialTier:id,name', 'bazarVoucher:id,ticket_id,code,amount,status,used_at', 'upgrades' => fn ($q) => $q->with(['fromTier:id,name', 'toTier:id,name', 'payment'])->latest()])
            ->latest()
            ->get()
            ->map(function (Ticket $ticket) use ($upgradeService) {
                $pendingUpgrade = $ticket->upgrades->firstWhere('status', 'pending_payment');

                return [
                    'id' => $ticket->id,
                    'ticket_code' => $ticket->ticket_code,
                    'qr_token' => $ticket->qr_token,
                    'holder_name' => $ticket->holder_name,
                    'seat_code' => $ticket->seat_code,
                    'channel' => $ticket->channel,
                    'status' => $ticket->status->value,
                    'checked_in_at' => $ticket->checked_in_at?->format('d M Y, H:i'),
                    'purchased_at' => ($ticket->order?->paid_at ?? $ticket->created_at)?->timezone('Asia/Jakarta')->format('d M Y, H:i').' WIB',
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
                    ],
                    'upgrade_targets' => $upgradeService->availableTargets($ticket, false),
                    'pending_upgrade_payment_code' => $pendingUpgrade?->payment?->payment_code,
                    'paid_upgrades' => $ticket->upgrades
                        ->where('status', 'paid')
                        ->values()
                        ->map(fn (TicketUpgrade $u) => [
                            'id' => $u->id,
                            'from_tier' => $u->fromTier?->name,
                            'to_tier' => $u->toTier?->name,
                            'fulfilled_at' => $u->fulfilled_at?->format('d M Y, H:i'),
                        ]),
                ];
            });

        $pendingClaimOrder = TicketOrder::where('family_id', $family->id)
            ->where('status', 'pending_payment')
            ->with('payment')
            ->latest()
            ->first();

        $bazarVouchers = BazarVoucher::where('buyer_id', $buyer->id)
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

        return Inertia::render('parent/Dashboard', [
            'family' => [
                'id' => $family->id,
                'kk_number' => $family->kk_number,
                'access_code' => $family->access_code,
                'parent_name' => $family->parent_name,
                'children' => $family->children ?? [],
                'max_free_tickets' => $family->max_free_tickets,
                'claimed_count' => $family->claimed_count,
                'remaining_quota' => $family->remainingQuota(),
                'portal_token' => $buyer->portal_token,
            ],
            'slotOptions' => $slotOptions,
            'vvipSummary' => [
                'min_price' => $vvipTier?->min_price ?? 1000000,
                'available_seats' => $vvipAvailableSeats,
            ],
            'pendingOrderPaymentCode' => $pendingClaimOrder?->payment?->payment_code,
            'tickets' => $tickets,
            'bazarVouchers' => $bazarVouchers,
            'vipSeatMap' => VipSeat::mapPayloadForEvent($family->event_id),
            'ticketPurchaseStatus' => $family->event?->ticketPurchaseStatusFor(true),
            'feeSettings' => $family->event?->feeSettingsSummary() ?? ['qris_fee_percent' => 0.7, 'fb_runner_fee' => 2000],
        ]);
    }

    public function redeemFestival(Request $request, ParentTicketingService $parentService): RedirectResponse
    {
        $family = $this->currentFamily($request);
        if (! $family) {
            return $this->redirectUnlinkedParent($request);
        }

        $validated = $request->validate([
            'slots' => 'required|array|min:1|max:2',
            'slots.*' => 'required|string|in:FESTIVAL,VIP2,VIP1',
            'seat_codes' => 'sometimes|array|max:2',
            'seat_codes.*' => 'required|string|max:24',
            'payment_method' => 'nullable|string|in:qris,va',
            'payment_channel' => 'nullable|string|max:30',
        ]);

        $actingBuyer = $request->user() ? $parentService->resolveBuyerForUser($request->user()) : null;
        $result = $parentService->redeemSlots(
            $family,
            $validated['slots'],
            $actingBuyer,
            $validated['payment_method'] ?? null,
            $validated['payment_channel'] ?? null,
            $request->exists('seat_codes') ? ($validated['seat_codes'] ?? []) : null
        );

        if ($result['free']) {
            return redirect()->route('parent.dashboard')->with('success', 'Tiket KK gratis Anda berhasil diterbitkan! QR Code siap digunakan.');
        }

        return redirect()->route('payments.show', $result['payment']->payment_code);
    }

    public function vvipSeatMap(Request $request, ParentTicketingService $parentService): Response|RedirectResponse
    {
        $family = $this->currentFamily($request);
        if (! $family) {
            return $this->redirectUnlinkedParent($request);
        }

        app(TicketPurchaseService::class)->releaseExpiredTicketHolds($family->event_id);

        $event = Event::findOrFail($family->event_id);
        $vvipTier = TicketTier::where('event_id', $event->id)->where('code', 'VVIP')->firstOrFail();
        $vip1Tier = TicketTier::where('event_id', $event->id)->where('code', 'VIP1')->first();
        $vip2Tier = TicketTier::where('event_id', $event->id)->where('code', 'VIP2')->first();

        if (VvipSeat::where('event_id', $event->id)->count() === 0 && (int) $vvipTier->quota > 0) {
            VvipSeat::syncForEventQuota($event->id, (int) $vvipTier->quota);
        }

        $seats = VvipSeat::where('event_id', $event->id)
            ->orderBy('row_label')
            ->orderBy('seat_number')
            ->get()
            ->groupBy('row_label')
            ->map(fn ($rowSeats) => [
                'LEFT' => $rowSeats->where('side', 'LEFT')->sortBy('seat_number')->values()->map(fn ($s) => [
                    'id' => $s->id,
                    'seat_code' => $s->seat_code,
                    'seat_number' => $s->seat_number,
                    'status' => $s->status,
                ]),
                'RIGHT' => $rowSeats->where('side', 'RIGHT')->sortBy('seat_number')->values()->map(fn ($s) => [
                    'id' => $s->id,
                    'seat_code' => $s->seat_code,
                    'seat_number' => $s->seat_number,
                    'status' => $s->status,
                ]),
            ]);

        $pendingVvipOrder = TicketOrder::where('family_id', $family->id)
            ->where('channel', 'kk_vvip')
            ->where('status', 'pending_payment')
            ->where('expires_at', '>', now())
            ->with('payment')
            ->latest()
            ->first();

        return Inertia::render('parent/VvipSeatMap', [
            'family' => [
                'id' => $family->id,
                'parent_name' => $family->parent_name,
                'kk_number' => $family->kk_number,
            ],
            'vvipTier' => [
                'id' => $vvipTier->id,
                'name' => $vvipTier->name,
                'min_price' => $vvipTier->min_price,
                'quota' => (int) $vvipTier->quota,
            ],
            'vipZones' => [
                'vip1' => [
                    'quota' => (int) ($vip1Tier?->quota ?? 240),
                    'available' => $vip1Tier ? $vip1Tier->availableQuota() : 240,
                    'occupied' => $vip1Tier ? ((int) $vip1Tier->sold_count + (int) $vip1Tier->reserved_count) : 0,
                ],
                'vip2' => [
                    'quota' => (int) ($vip2Tier?->quota ?? 240),
                    'available' => $vip2Tier ? $vip2Tier->availableQuota() : 240,
                    'occupied' => $vip2Tier ? ((int) $vip2Tier->sold_count + (int) $vip2Tier->reserved_count) : 0,
                ],
            ],
            'rows' => $seats,
            'vipSeatMap' => VipSeat::mapPayloadForEvent($event->id),
            'pendingPaymentCode' => $pendingVvipOrder?->payment?->status === PaymentStatus::PENDING ? $pendingVvipOrder->payment->payment_code : null,
            'feeSettings' => $event->feeSettingsSummary(),
        ]);
    }

    public function holdVvip(Request $request, ParentTicketingService $parentService): RedirectResponse
    {
        $family = $this->currentFamily($request);
        if (! $family) {
            return $this->redirectUnlinkedParent($request);
        }

        $validated = $request->validate([
            'seat_ids' => 'nullable|array',
            'seat_ids.*' => 'integer|exists:vvip_seats,id',
            'donation_amount' => 'required|integer|min:0',
            'payment_method' => 'nullable|string|in:qris,va',
            'payment_channel' => 'nullable|string|max:30',
        ]);

        $actingBuyer = $request->user() ? $parentService->resolveBuyerForUser($request->user()) : null;
        $result = $parentService->holdVvipSeats(
            $family,
            null,
            (int) $validated['donation_amount'],
            $actingBuyer,
            $validated['payment_method'] ?? null,
            $validated['payment_channel'] ?? null
        );

        return redirect()->route('payments.show', $result['payment']->payment_code);
    }

    private function redirectUnlinkedParent(Request $request): RedirectResponse
    {
        $user = $request->user();
        if ($user) {
            $buyer = Buyer::where('email', strtolower((string) $user->email))->first()
                ?? ($user->phone ? Buyer::where('phone', $user->phone)->first() : null);

            if (! $buyer) {
                $buyer = Buyer::create([
                    'name' => $user->name,
                    'phone' => $user->phone ?: '0800'.random_int(10000000, 99999999),
                    'email' => strtolower((string) $user->email),
                    'portal_token' => 'BYR-'.strtoupper(Str::random(12)),
                    'default_hub_id' => Hub::where('is_active', true)->value('id'),
                ]);
            }

            $request->session()->put('buyer_portal_id', $buyer->id);

            return redirect()->route('buyer.portal', ['token' => $buyer->portal_token, 'link_family' => 1]);
        }

        return redirect()->route('login.roles');
    }

    private function currentFamily(?Request $request = null): ?Family
    {
        $request ??= request();
        $activeEventId = Event::where('is_active', true)->value('id');

        $user = $request->user();
        if ($user) {
            $linked = $user->linkedFamilyForEvent($activeEventId);
            if ($linked) {
                $request->session()->put('parent_family_id', $linked->id);

                return $linked;
            }
            if (! $request->session()->get('parent_login_direct')) {
                $request->session()->forget('parent_family_id');

                return null;
            }
        }

        $id = $request->session()->get('parent_family_id');
        if ($id) {
            $sessionFamily = Family::whereKey($id)
                ->where('is_active', true)
                ->when($activeEventId, fn ($q) => $q->where('event_id', $activeEventId))
                ->first();
            if ($sessionFamily) {
                return $sessionFamily;
            }
            $request->session()->forget(['parent_family_id', 'parent_login_direct']);
        }

        return null;
    }
}
