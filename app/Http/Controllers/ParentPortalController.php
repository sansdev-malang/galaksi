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
    public function showLogin(Request $request, ParentTicketingService $parentService): RedirectResponse
    {
        if ($family = $this->currentFamily($request)) {
            $buyer = $request->user()
                ? $parentService->resolveBuyerForUser($request->user())
                : $parentService->ensureFamilyBuyer($family);
            session(['buyer_portal_id' => $buyer->id]);

            return redirect()->route('buyer.portal', $buyer->portal_token);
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

        $buyer = $parentService->ensureFamilyBuyer($family);
        session([
            'parent_family_id' => $family->id,
            'parent_login_direct' => true,
            'buyer_portal_id' => $buyer->id,
        ]);

        return redirect()->route('buyer.portal', $buyer->portal_token);
    }

    public function logout(Request $request): RedirectResponse
    {
        app(OnlinePresenceService::class)->markLogout($request);

        $request->session()->forget(['parent_family_id', 'parent_login_direct', 'buyer_portal_id']);

        return redirect()->route('home');
    }

    public function dashboard(Request $request, ParentTicketingService $parentService): RedirectResponse
    {
        $family = $this->currentFamily($request);
        if (! $family) {
            return $this->redirectUnlinkedParent($request);
        }

        $buyer = $request->user()
            ? $parentService->resolveBuyerForUser($request->user())
            : $parentService->ensureFamilyBuyer($family);
        session(['buyer_portal_id' => $buyer->id]);

        return redirect()->route('buyer.portal', $buyer->portal_token);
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
            $buyer = $actingBuyer ?? $parentService->ensureFamilyBuyer($family);
            session(['buyer_portal_id' => $buyer->id]);

            return redirect()->route('buyer.portal', $buyer->portal_token)
                ->with('success', 'Tiket KK gratis Anda berhasil diterbitkan! QR Code siap digunakan.');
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
