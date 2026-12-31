<?php

namespace App\Services\Ticketing;

use App\Enums\PaymentStatus;
use App\Enums\TicketStatus;
use App\Enums\UserRole;
use App\Models\Buyer;
use App\Models\Event;
use App\Models\Family;
use App\Models\Hub;
use App\Models\Payment;
use App\Models\Ticket;
use App\Models\TicketOrder;
use App\Models\TicketTier;
use App\Models\TicketUpgrade;
use App\Models\VipSeat;
use App\Models\VvipSeat;
use App\Services\Payment\PaymentFulfillmentService;
use App\Services\Settings\SiteSettingService;
use App\Support\PhoneNumber;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class TicketPurchaseService
{
    public function resolveVisitorBuyer(Request $request, ?string $fallbackPhone = null, ?string $fallbackName = null, ?string $fallbackEmail = null): ?Buyer
    {
        $buyerId = $request->session()->get('buyer_portal_id');
        if ($buyerId) {
            $buyer = Buyer::find($buyerId);
            if ($buyer) {
                return $buyer;
            }
        }

        $familyId = $request->session()->get('parent_family_id');
        if ($familyId) {
            $family = Family::whereKey($familyId)->where('is_active', true)->first();
            if ($family) {
                $buyer = app(ParentTicketingService::class)->ensureFamilyBuyer($family);
                $request->session()->put('buyer_portal_id', $buyer->id);

                return $buyer;
            }
        }

        $user = $request->user();
        if ($user && $user->hasRole(UserRole::BUYER, UserRole::SUPER_ADMIN, UserRole::ADMIN)) {
            $email = strtolower(trim((string) ($user->email ?: $fallbackEmail)));
            $phone = $this->normalizePhone((string) ($user->phone ?: $fallbackPhone));

            $buyer = $email !== '' ? Buyer::where('email', $email)->first() : null;
            if (! $buyer && $phone !== '') {
                $phoneCandidates = PhoneNumber::candidates($phone);
                $buyer = ! empty($phoneCandidates) ? Buyer::whereIn('phone', $phoneCandidates)->first() : null;
            }

            if (! $buyer) {
                $buyer = Buyer::create([
                    'name' => trim((string) ($fallbackName ?: $user->name)),
                    'phone' => $phone !== '' ? $phone : '0800'.random_int(10000000, 99999999),
                    'email' => $email !== '' ? $email : null,
                    'portal_token' => 'BYR-'.strtoupper(Str::random(12)),
                    'default_hub_id' => Hub::where('is_active', true)->value('id'),
                ]);
            }

            $request->session()->put('buyer_portal_id', $buyer->id);

            return $buyer;
        }

        return null;
    }

    public function releaseExpiredTicketHoldsThrottled(int $eventId, int $ttlSeconds = 5): int
    {
        if (! app()->runningUnitTests() && ! Cache::add("galaksi:release_holds_throttle:{$eventId}", 1, $ttlSeconds)) {
            return 0;
        }

        return $this->releaseExpiredTicketHolds($eventId);
    }

    public function releaseExpiredTicketHolds(int $eventId): int
    {
        $releasedOrders = 0;

        $expiredOrderIds = TicketOrder::where('event_id', $eventId)
            ->whereIn('status', ['in_cart', 'pending_payment'])
            ->where('channel', '!=', 'kk_vvip')
            ->whereNotNull('expires_at')
            ->where('expires_at', '<=', now())
            ->pluck('id');

        if ($expiredOrderIds->isNotEmpty()) {
            foreach ($expiredOrderIds as $orderId) {
                $order = TicketOrder::find($orderId);
                if ($order && $this->cancelPendingOrder($order, 'expired')) {
                    $releasedOrders++;
                }
            }
        }

        // Also release expired VVIP & VIP seat holds + expired TicketUpgrade holds atomically.
        $releasedOrders += app(ParentTicketingService::class)->releaseExpiredVvipHolds($eventId);

        $expiredVipSeats = VipSeat::where('event_id', $eventId)
            ->where('status', 'HELD')
            ->whereNotNull('held_until')
            ->where('held_until', '<=', now())
            ->get();

        foreach ($expiredVipSeats as $vipSeat) {
            DB::transaction(function () use ($vipSeat, &$releasedOrders) {
                $locked = VipSeat::whereKey($vipSeat->id)->where('status', 'HELD')->lockForUpdate()->first();
                if ($locked) {
                    $locked->update([
                        'status' => 'AVAILABLE',
                        'held_until' => null,
                        'held_by_order_id' => null,
                        'held_by_upgrade_id' => null,
                    ]);
                    $releasedOrders++;
                }
            });
        }

        $expiredUpgrades = TicketUpgrade::whereHas('ticket', fn ($q) => $q->where('event_id', $eventId))
            ->where('status', 'pending_payment')
            ->whereNotNull('expires_at')
            ->where('expires_at', '<=', now())
            ->get();

        if ($expiredUpgrades->isNotEmpty()) {
            $upgradeService = app(TicketUpgradeService::class);
            foreach ($expiredUpgrades as $upgrade) {
                if ($upgradeService->cancelUpgrade($upgrade, 'expired')) {
                    $releasedOrders++;
                }
            }
        }

        return $releasedOrders;
    }

    public function cancelPendingOrder(TicketOrder $order, string $targetStatus = 'cancelled'): bool
    {
        return DB::transaction(function () use ($order, $targetStatus) {
            /** @var TicketOrder|null $lockedOrder */
            $lockedOrder = TicketOrder::whereKey($order->id)
                ->whereIn('status', ['in_cart', 'pending_payment'])
                ->lockForUpdate()
                ->first();

            if (! $lockedOrder) {
                return false;
            }

            $this->releaseOrderReservedCounts($lockedOrder);

            $heldSeats = VvipSeat::where('held_by_order_id', $lockedOrder->id)
                ->where('status', 'HELD')
                ->orderBy('id')
                ->lockForUpdate()
                ->get();

            foreach ($heldSeats as $seat) {
                $seat->update([
                    'status' => 'AVAILABLE',
                    'held_until' => null,
                    'held_by_order_id' => null,
                ]);
            }

            $heldVipSeats = VipSeat::where('held_by_order_id', $lockedOrder->id)
                ->where('status', 'HELD')
                ->orderBy('id')
                ->lockForUpdate()
                ->get();

            foreach ($heldVipSeats as $vipSeat) {
                $vipSeat->update([
                    'status' => 'AVAILABLE',
                    'held_until' => null,
                    'held_by_order_id' => null,
                    'held_by_upgrade_id' => null,
                ]);
            }

            $lockedOrder->update(['status' => $targetStatus]);
            $lockedOrder->tickets()
                ->where('status', '!=', TicketStatus::CANCELLED->value)
                ->update(['status' => TicketStatus::CANCELLED]);

            $paymentStatus = $targetStatus === 'expired' ? PaymentStatus::EXPIRED : PaymentStatus::CANCELLED;
            $lockedOrder->payment()
                ->where('status', PaymentStatus::PENDING)
                ->update(['status' => $paymentStatus]);

            return true;
        });
    }

    public function isParentBuyer(Event $event, ?Buyer $buyer = null): bool
    {
        $request = request();
        if ($request) {
            if ($request->hasSession() && $request->session()->has('parent_family_id')) {
                $familyId = (int) $request->session()->get('parent_family_id');
                if ($familyId > 0 && Family::whereKey($familyId)->where('event_id', $event->id)->where('is_active', true)->exists()) {
                    return true;
                }
            }

            if ($request->user()?->linkedFamilyForEvent($event->id) !== null) {
                return true;
            }
        }

        if (! $buyer) {
            return false;
        }

        if (Family::where('event_id', $event->id)->where('buyer_id', $buyer->id)->where('is_active', true)->exists()) {
            return true;
        }

        $email = strtolower(trim((string) ($buyer->email ?? '')));
        if ($email !== '' && DB::table('family_user')
            ->join('families', 'families.id', '=', 'family_user.family_id')
            ->join('users', 'users.id', '=', 'family_user.user_id')
            ->where('families.event_id', $event->id)
            ->where('families.is_active', true)
            ->whereRaw('LOWER(users.email) = ?', [$email])
            ->exists()) {
            return true;
        }

        return false;
    }

    private function resolveOrderUnitPrice(TicketTier $tier, bool $isParentBuyer): int
    {
        if ($isParentBuyer && (int) $tier->kk_upgrade_price > 0) {
            return (int) $tier->kk_upgrade_price;
        }

        return (int) ($tier->public_price > 0 ? $tier->public_price : $tier->price);
    }

    /**
     * Hold selected tickets in Buyer's cart for 5 minutes (before QRIS payment is created).
     *
     * @param  array<int, int>  $quantitiesByTierId
     */
    public function createCartHold(Event $event, array $quantitiesByTierId, Buyer $buyer, array $holderData = []): TicketOrder
    {
        $this->releaseExpiredTicketHolds($event->id);

        $isParentBuyer = $this->isParentBuyer($event, $buyer);
        $event->assertTicketPurchaseOpenFor($isParentBuyer, 'tiers');

        $cleanQuantities = collect($quantitiesByTierId)
            ->map(fn ($q) => max(0, (int) $q))
            ->filter(fn ($q) => $q > 0);

        $totalQty = $cleanQuantities->sum();
        if ($totalQty < 1 || $totalQty > 5) {
            throw ValidationException::withMessages(['tiers' => 'Pilih 1 sampai 5 tiket per keranjang.']);
        }

        return DB::transaction(function () use ($event, $cleanQuantities, $buyer, $holderData, $totalQty, $isParentBuyer) {
            $tiers = TicketTier::where('event_id', $event->id)
                ->whereIn('id', $cleanQuantities->keys())
                ->where('is_active', true)
                ->where('is_public_purchasable', true)
                ->orderBy('id')
                ->lockForUpdate()
                ->get()
                ->keyBy('id');

            $totalAmount = 0;
            $defaultHubId = null;

            foreach ($cleanQuantities as $tierId => $qty) {
                /** @var TicketTier|null $tier */
                $tier = $tiers->get($tierId);
                if (! $tier) {
                    throw ValidationException::withMessages(['tiers' => 'Kelas tiket yang dipilih tidak tersedia untuk umum.']);
                }
                if ($tier->availableQuota() < $qty) {
                    throw ValidationException::withMessages(['tiers' => "Sisa kuota {$tier->name} tinggal {$tier->availableQuota()} kursi."]);
                }
                $unitPrice = $this->resolveOrderUnitPrice($tier, $isParentBuyer);
                $totalAmount += $unitPrice * $qty;
                $defaultHubId = $defaultHubId ?: $tier->default_hub_id;
            }

            if (! $buyer->default_hub_id && $defaultHubId) {
                $buyer->update(['default_hub_id' => $defaultHubId]);
            }

            $this->assertBuyerWithinActiveHoldLimit($event, $buyer);

            $qrisFee = $event->calculateQrisFee($totalAmount);
            $expiresAt = now()->addMinutes(5);
            $holderName = trim((string) ($holderData['name'] ?? '')) ?: $buyer->name;
            $holderPhone = $this->normalizePhone((string) ($holderData['phone'] ?? '')) ?: $buyer->phone;

            $order = TicketOrder::create([
                'event_id' => $event->id,
                'buyer_id' => $buyer->id,
                'order_number' => 'CRT-'.now()->format('ymd').'-'.strtoupper(Str::random(5)),
                'channel' => 'public',
                'total_amount' => $totalAmount,
                'qris_fee_amount' => $qrisFee,
                'status' => 'in_cart',
                'expires_at' => $expiresAt,
            ]);

            $seatHoldMap = $this->allocateVipSeatsForOrder($event, $cleanQuantities, $tiers, $holderData);

            $ticketCounter = 0;
            foreach ($cleanQuantities as $tierId => $qty) {
                /** @var TicketTier $tier */
                $tier = $tiers->get($tierId);
                $tier->increment('reserved_count', $qty);
                $unitPrice = $this->resolveOrderUnitPrice($tier, $isParentBuyer);
                $tierSeats = $seatHoldMap[$tier->code] ?? [];

                for ($i = 0; $i < $qty; $i++) {
                    $ticketCounter++;
                    /** @var VipSeat|null $pickedSeat */
                    $pickedSeat = $tierSeats[$i] ?? null;
                    if ($pickedSeat) {
                        $pickedSeat->update([
                            'status' => 'HELD',
                            'held_until' => $expiresAt,
                            'held_by_order_id' => $order->id,
                        ]);
                    }

                    Ticket::create([
                        'event_id' => $event->id,
                        'ticket_order_id' => $order->id,
                        'buyer_id' => $buyer->id,
                        'initial_tier_id' => $tier->id,
                        'current_tier_id' => $tier->id,
                        'ticket_code' => 'GLK-'.strtoupper(Str::random(6)),
                        'qr_token' => bin2hex(random_bytes(24)),
                        'holder_name' => $totalQty === 1 ? $holderName : "{$holderName} #{$ticketCounter}",
                        'holder_phone' => $holderPhone,
                        'seat_code' => $pickedSeat?->seat_code,
                        'channel' => 'public',
                        'initial_paid_amount' => $unitPrice,
                        'total_paid_amount' => $unitPrice,
                        'status' => TicketStatus::PENDING_PAYMENT,
                    ]);
                }
            }

            return $order->load(['tickets.currentTier', 'buyer']);
        });
    }

    public function checkoutCartHold(TicketOrder $order, ?string $paymentMethod = null, ?string $paymentChannel = null): array
    {
        $this->releaseExpiredTicketHolds($order->event_id);

        return DB::transaction(function () use ($order, $paymentMethod, $paymentChannel) {
            /** @var TicketOrder|null $lockedOrder */
            $lockedOrder = TicketOrder::whereKey($order->id)
                ->with(['event', 'buyer', 'tickets.currentTier'])
                ->lockForUpdate()
                ->first();

            if (! $lockedOrder || $lockedOrder->status !== 'in_cart') {
                throw ValidationException::withMessages([
                    'cart' => 'Keranjang tiket sudah melewati batas waktu 5 menit atau telah dibatalkan. Silakan pilih ulang tiket.',
                ]);
            }

            if ($lockedOrder->expires_at && $lockedOrder->expires_at->isPast()) {
                $this->releaseOrderReservedCounts($lockedOrder);
                VipSeat::where('held_by_order_id', $lockedOrder->id)
                    ->where('status', 'HELD')
                    ->update([
                        'status' => 'AVAILABLE',
                        'held_until' => null,
                        'held_by_order_id' => null,
                    ]);
                VipSeat::forgetSeatMapCache($lockedOrder->event_id);
                $lockedOrder->update(['status' => 'expired']);
                $lockedOrder->tickets()->update(['status' => TicketStatus::CANCELLED]);

                throw ValidationException::withMessages([
                    'cart' => 'Waktu tahan keranjang (5 menit) sudah habis dan kuota kursi telah dikembalikan.',
                ]);
            }

            $event = $lockedOrder->event;
            $event->assertTicketPurchaseOpenFor($this->isParentBuyer($event, $lockedOrder->buyer), 'cart');
            $siteSettings = app(SiteSettingService::class);
            $selection = $siteSettings->resolvePaymentSelection('ticketing', $paymentMethod, $paymentChannel);
            $serviceFee = $siteSettings->calculateServiceFee($event, (int) $lockedOrder->total_amount, $selection['method_type']);
            $payableTotal = (int) $lockedOrder->total_amount + $serviceFee;
            $paymentExpiresAt = now()->addMinutes($event->payment_expiry_minutes ?: 15);

            $lockedOrder->update([
                'qris_fee_amount' => $serviceFee,
                'status' => 'pending_payment',
                'expires_at' => $paymentExpiresAt,
            ]);

            VipSeat::where('held_by_order_id', $lockedOrder->id)
                ->where('status', 'HELD')
                ->update(['held_until' => $paymentExpiresAt]);

            $gateway = PaymentFulfillmentService::resolveGateway();
            $payment = Payment::create([
                'payment_code' => 'PAY-'.now()->format('ymd').'-'.strtoupper(Str::random(6)),
                'payable_type' => TicketOrder::class,
                'payable_id' => $lockedOrder->id,
                'gateway' => $gateway->gatewayName(),
                'method' => $selection['method'],
                'amount' => $payableTotal,
                'qris_fee_amount' => $serviceFee,
                'status' => PaymentStatus::PENDING,
                'expires_at' => $paymentExpiresAt,
            ]);

            $qty = $lockedOrder->tickets->count();
            PaymentFulfillmentService::initializeGatewayCharge($gateway, $payment, [
                'description' => "Tiket Umum ({$qty} tiket) - GALAKSI",
                'customer_name' => $lockedOrder->buyer?->name ?? 'Pengunjung GALAKSI',
                'customer_phone' => $lockedOrder->buyer?->phone,
            ]);

            return [
                'buyer' => $lockedOrder->buyer,
                'order' => $lockedOrder->fresh(),
                'payment' => $payment->fresh(),
            ];
        });
    }

    public function cancelCartHold(TicketOrder $order): void
    {
        DB::transaction(function () use ($order) {
            /** @var TicketOrder|null $lockedOrder */
            $lockedOrder = TicketOrder::whereKey($order->id)
                ->where('status', 'in_cart')
                ->lockForUpdate()
                ->first();

            if (! $lockedOrder) {
                return;
            }

            $this->releaseOrderReservedCounts($lockedOrder);
            VipSeat::where('held_by_order_id', $lockedOrder->id)
                ->where('status', 'HELD')
                ->update([
                    'status' => 'AVAILABLE',
                    'held_until' => null,
                    'held_by_order_id' => null,
                ]);
            VipSeat::forgetSeatMapCache($lockedOrder->event_id);
            $lockedOrder->update(['status' => 'cancelled']);
            $lockedOrder->tickets()->update(['status' => TicketStatus::CANCELLED]);
        });
    }

    private function releaseOrderReservedCounts(TicketOrder $order): void
    {
        $tickets = Ticket::where('ticket_order_id', $order->id)
            ->where('status', '!=', TicketStatus::CANCELLED->value)
            ->with('currentTier')
            ->get();

        $countsByTier = $tickets
            ->filter(fn (Ticket $t) => $t->consumesQuotaForTier($t->currentTier))
            ->groupBy('current_tier_id')
            ->map->count();
        $tierIds = $countsByTier->keys()->sort()->values();

        foreach ($tierIds as $tierId) {
            $qty = $countsByTier->get($tierId);
            /** @var TicketTier|null $tier */
            $tier = TicketTier::whereKey($tierId)->lockForUpdate()->first();
            if ($tier) {
                $tier->update([
                    'reserved_count' => max(0, (int) $tier->reserved_count - (int) $qty),
                ]);
            }
        }
    }

    /**
     * Public Guest multi-tier checkout (e.g. VIP 1 + VIP 2 mixed, max 5 tickets per transaction).
     *
     * @param  array<int, int>  $quantitiesByTierId
     */
    public function createPublicMultiOrder(Event $event, array $quantitiesByTierId, array $buyerData, ?Buyer $existingBuyer = null): array
    {
        $this->releaseExpiredTicketHolds($event->id);

        $isParentBuyer = $this->isParentBuyer($event, $existingBuyer);
        $event->assertTicketPurchaseOpenFor($isParentBuyer, 'tiers');

        $cleanQuantities = collect($quantitiesByTierId)
            ->map(fn ($q) => max(0, (int) $q))
            ->filter(fn ($q) => $q > 0);

        $totalQty = $cleanQuantities->sum();
        if ($totalQty < 1 || $totalQty > 5) {
            throw ValidationException::withMessages(['tiers' => 'Pilih 1 sampai 5 tiket per transaksi publik.']);
        }

        return DB::transaction(function () use ($event, $cleanQuantities, $buyerData, $totalQty, $existingBuyer, $isParentBuyer) {
            $tiers = TicketTier::where('event_id', $event->id)
                ->whereIn('id', $cleanQuantities->keys())
                ->where('is_active', true)
                ->where('is_public_purchasable', true)
                ->orderBy('id')
                ->lockForUpdate()
                ->get()
                ->keyBy('id');

            $totalAmount = 0;
            $defaultHubId = null;

            foreach ($cleanQuantities as $tierId => $qty) {
                /** @var TicketTier|null $tier */
                $tier = $tiers->get($tierId);
                if (! $tier) {
                    throw ValidationException::withMessages(['tiers' => 'Kelas tiket yang dipilih tidak tersedia untuk umum.']);
                }
                if ($tier->availableQuota() < $qty) {
                    throw ValidationException::withMessages(['tiers' => "Sisa kuota {$tier->name} tinggal {$tier->availableQuota()} kursi."]);
                }
                $unitPrice = $this->resolveOrderUnitPrice($tier, $isParentBuyer);
                $totalAmount += $unitPrice * $qty;
                $defaultHubId = $defaultHubId ?: $tier->default_hub_id;
            }

            $phone = $this->normalizePhone((string) $buyerData['phone']);
            $email = isset($buyerData['email']) && trim((string) $buyerData['email']) !== '' ? strtolower(trim((string) $buyerData['email'])) : null;
            $holderName = trim((string) $buyerData['name']);

            if ($existingBuyer) {
                $buyer = $existingBuyer;
                $updates = array_filter([
                    'email' => $buyer->email ?: $email,
                    'default_hub_id' => $buyer->default_hub_id ?: $defaultHubId,
                ]);
                if (str_starts_with((string) $buyer->phone, '0800') && $phone !== '') {
                    $updates['phone'] = $phone;
                }
                if (! empty($updates)) {
                    $buyer->update($updates);
                }
            } else {
                $buyer = Buyer::where('phone', $phone)->first();
                if (! $buyer) {
                    $buyer = Buyer::create([
                        'name' => $holderName,
                        'phone' => $phone,
                        'email' => $email,
                        'portal_token' => bin2hex(random_bytes(24)),
                        'default_hub_id' => $defaultHubId,
                    ]);
                } else {
                    $buyer->update([
                        'name' => $holderName,
                        'email' => $email ?: $buyer->email,
                        'default_hub_id' => $buyer->default_hub_id ?: $defaultHubId,
                    ]);
                }
            }

            $this->assertBuyerWithinActiveHoldLimit($event, $buyer);

            $siteSettings = app(SiteSettingService::class);
            $selection = $siteSettings->resolvePaymentSelection(
                'ticketing',
                $buyerData['payment_method'] ?? null,
                $buyerData['payment_channel'] ?? null
            );
            $serviceFee = $siteSettings->calculateServiceFee($event, $totalAmount, $selection['method_type']);
            $payableTotal = $totalAmount + $serviceFee;

            $expiresAt = now()->addMinutes($event->payment_expiry_minutes ?: 15);
            $order = TicketOrder::create([
                'event_id' => $event->id,
                'buyer_id' => $buyer->id,
                'order_number' => 'TKT-'.now()->format('ymd').'-'.strtoupper(Str::random(5)),
                'channel' => 'public',
                'total_amount' => $totalAmount,
                'qris_fee_amount' => $serviceFee,
                'status' => 'pending_payment',
                'expires_at' => $expiresAt,
            ]);

            $seatHoldMap = $this->allocateVipSeatsForOrder($event, $cleanQuantities, $tiers, $buyerData);

            $ticketCounter = 0;
            foreach ($cleanQuantities as $tierId => $qty) {
                /** @var TicketTier $tier */
                $tier = $tiers->get($tierId);
                $tier->increment('reserved_count', $qty);
                $unitPrice = $this->resolveOrderUnitPrice($tier, $isParentBuyer);
                $tierSeats = $seatHoldMap[$tier->code] ?? [];

                for ($i = 0; $i < $qty; $i++) {
                    $ticketCounter++;
                    /** @var VipSeat|null $pickedSeat */
                    $pickedSeat = $tierSeats[$i] ?? null;
                    if ($pickedSeat) {
                        $pickedSeat->update([
                            'status' => 'HELD',
                            'held_until' => $expiresAt,
                            'held_by_order_id' => $order->id,
                        ]);
                    }

                    Ticket::create([
                        'event_id' => $event->id,
                        'ticket_order_id' => $order->id,
                        'buyer_id' => $buyer->id,
                        'initial_tier_id' => $tier->id,
                        'current_tier_id' => $tier->id,
                        'ticket_code' => 'GLK-'.strtoupper(Str::random(6)),
                        'qr_token' => bin2hex(random_bytes(24)),
                        'holder_name' => $totalQty === 1 ? $holderName : "{$holderName} #{$ticketCounter}",
                        'holder_phone' => $phone ?: $buyer->phone,
                        'seat_code' => $pickedSeat?->seat_code,
                        'channel' => 'public',
                        'initial_paid_amount' => $unitPrice,
                        'total_paid_amount' => $unitPrice,
                        'status' => TicketStatus::PENDING_PAYMENT,
                    ]);
                }
            }

            $gateway = PaymentFulfillmentService::resolveGateway();
            $payment = Payment::create([
                'payment_code' => 'PAY-'.now()->format('ymd').'-'.strtoupper(Str::random(6)),
                'payable_type' => TicketOrder::class,
                'payable_id' => $order->id,
                'gateway' => $gateway->gatewayName(),
                'method' => $selection['method'],
                'amount' => $payableTotal,
                'qris_fee_amount' => $serviceFee,
                'status' => PaymentStatus::PENDING,
                'expires_at' => $expiresAt,
            ]);

            PaymentFulfillmentService::initializeGatewayCharge($gateway, $payment, [
                'description' => $isParentBuyer ? "Tiket Wali Murid ({$totalQty} tiket) - GALAKSI" : "Tiket Umum ({$totalQty} tiket) - GALAKSI",
                'customer_name' => $holderName,
                'customer_phone' => $phone ?: $buyer->phone,
            ]);

            return [
                'buyer' => $buyer,
                'order' => $order,
                'payment' => $payment->fresh(),
            ];
        });
    }

    public function createOrder(Event $event, array $data, ?Buyer $existingBuyer = null): array
    {
        $this->releaseExpiredTicketHolds($event->id);

        $event->assertTicketPurchaseOpenFor($this->isParentBuyer($event, $existingBuyer), 'tier_id');

        $qty = max(1, min(10, (int) ($data['qty'] ?? 1)));

        return DB::transaction(function () use ($event, $data, $qty, $existingBuyer) {
            /** @var TicketTier $tier */
            $tier = TicketTier::where('event_id', $event->id)
                ->where('id', $data['tier_id'])
                ->where('is_active', true)
                ->lockForUpdate()
                ->firstOrFail();

            if (! $tier->is_public_purchasable) {
                throw ValidationException::withMessages([
                    'tier_id' => "Tiket {$tier->name} khusus untuk Wali Murid SAANS. Silakan masuk melalui Login Wali Murid.",
                ]);
            }

            if ($tier->availableQuota() < $qty) {
                throw ValidationException::withMessages([
                    'qty' => "Sisa kuota tiket {$tier->name} tinggal {$tier->availableQuota()} kursi.",
                ]);
            }

            if ($tier->isDonation()) {
                $unitAmount = (int) ($data['donation_amount'] ?? 0);
                if ($unitAmount < (int) $tier->min_price) {
                    throw ValidationException::withMessages([
                        'donation_amount' => 'Nominal VVIP minimal Rp '.number_format($tier->min_price, 0, ',', '.'),
                    ]);
                }
            } else {
                $unitAmount = (int) ($tier->public_price > 0 ? $tier->public_price : $tier->price);
            }

            $totalAmount = $unitAmount * $qty;
            $phone = $this->normalizePhone((string) $data['phone']);
            $email = isset($data['email']) && trim((string) $data['email']) !== '' ? strtolower(trim((string) $data['email'])) : null;
            $holderName = trim((string) $data['name']);

            if ($existingBuyer) {
                $buyer = $existingBuyer;
            } else {
                $buyer = Buyer::where('phone', $phone)->first();
                if (! $buyer) {
                    $buyer = Buyer::create([
                        'name' => $holderName,
                        'phone' => $phone,
                        'email' => $email,
                        'portal_token' => bin2hex(random_bytes(24)),
                        'default_hub_id' => $tier->default_hub_id,
                    ]);
                } else {
                    $buyer->update([
                        'name' => $holderName,
                        'email' => $email ?: $buyer->email,
                        'default_hub_id' => $buyer->default_hub_id ?: $tier->default_hub_id,
                    ]);
                }
            }

            $this->assertBuyerWithinActiveHoldLimit($event, $buyer);

            $siteSettings = app(SiteSettingService::class);
            $paymentScope = ($tier->isDonation() || $tier->code === 'VVIP') ? 'vvip_ticketing' : 'ticketing';
            $selection = $siteSettings->resolvePaymentSelection(
                $paymentScope,
                $data['payment_method'] ?? null,
                $data['payment_channel'] ?? null
            );

            $tier->increment('reserved_count', $qty);
            $serviceFee = $siteSettings->calculateServiceFee($event, $totalAmount, $selection['method_type']);
            $payableTotal = $totalAmount + $serviceFee;

            $expiresAt = now()->addMinutes($event->payment_expiry_minutes ?: 15);
            $order = TicketOrder::create([
                'event_id' => $event->id,
                'buyer_id' => $buyer->id,
                'order_number' => 'TKT-'.now()->format('ymd').'-'.strtoupper(Str::random(5)),
                'channel' => 'public',
                'total_amount' => $totalAmount,
                'qris_fee_amount' => $serviceFee,
                'status' => 'pending_payment',
                'expires_at' => $expiresAt,
            ]);

            for ($i = 0; $i < $qty; $i++) {
                Ticket::create([
                    'event_id' => $event->id,
                    'ticket_order_id' => $order->id,
                    'buyer_id' => $buyer->id,
                    'initial_tier_id' => $tier->id,
                    'current_tier_id' => $tier->id,
                    'ticket_code' => 'GLK-'.strtoupper(Str::random(6)),
                    'qr_token' => bin2hex(random_bytes(24)),
                    'holder_name' => $qty === 1 ? $holderName : "{$holderName} #".($i + 1),
                    'holder_phone' => $phone ?: $buyer->phone,
                    'channel' => 'public',
                    'initial_paid_amount' => $unitAmount,
                    'total_paid_amount' => $unitAmount,
                    'status' => TicketStatus::PENDING_PAYMENT,
                ]);
            }

            $gateway = PaymentFulfillmentService::resolveGateway();
            $payment = Payment::create([
                'payment_code' => 'PAY-'.now()->format('ymd').'-'.strtoupper(Str::random(6)),
                'payable_type' => TicketOrder::class,
                'payable_id' => $order->id,
                'gateway' => $gateway->gatewayName(),
                'method' => $selection['method'],
                'amount' => $payableTotal,
                'qris_fee_amount' => $serviceFee,
                'status' => PaymentStatus::PENDING,
                'expires_at' => $expiresAt,
            ]);

            PaymentFulfillmentService::initializeGatewayCharge($gateway, $payment, [
                'description' => "Tiket {$tier->name} ({$qty}x) - GALAKSI",
                'customer_name' => $holderName,
                'customer_phone' => $phone ?: $buyer->phone,
            ]);

            return [
                'buyer' => $buyer,
                'order' => $order,
                'payment' => $payment->fresh(),
            ];
        });
    }

    /**
     * Lock and allocate VIP1/VIP2 seats for an order. When `seat_codes` is explicitly
     * provided, every requested seat must belong to the ordered tier and be AVAILABLE.
     *
     * @param  Collection<int|string, TicketTier>  $tiersById
     * @param  Collection<int|string, int>  $cleanQuantities
     * @return array<string, array<int, VipSeat>>
     */
    private function allocateVipSeatsForOrder(Event $event, Collection $cleanQuantities, Collection $tiersById, array $payload): array
    {
        $neededByTierCode = ['VIP1' => 0, 'VIP2' => 0];
        foreach ($cleanQuantities as $tierId => $qty) {
            /** @var TicketTier|null $tier */
            $tier = $tiersById->get($tierId);
            if ($tier && isset($neededByTierCode[$tier->code])) {
                $neededByTierCode[$tier->code] += (int) $qty;
            }
        }

        $totalNeeded = $neededByTierCode['VIP1'] + $neededByTierCode['VIP2'];
        if ($totalNeeded === 0) {
            return ['VIP1' => [], 'VIP2' => []];
        }

        if (VipSeat::where('event_id', $event->id)->count() === 0) {
            VipSeat::syncForEventQuota($event->id);
        }

        $seatCodesProvided = array_key_exists('seat_codes', $payload) && is_array($payload['seat_codes']);
        $allocated = ['VIP1' => [], 'VIP2' => []];

        if ($seatCodesProvided) {
            $requestedCodes = collect($payload['seat_codes'])
                ->map(fn ($c) => strtoupper(trim((string) $c)))
                ->filter()
                ->values();

            if ($requestedCodes->unique()->count() !== $requestedCodes->count()) {
                throw ValidationException::withMessages([
                    'seat_codes' => 'Nomor kursi yang dipilih tidak boleh ganda.',
                ]);
            }

            if ($requestedCodes->count() !== $totalNeeded) {
                throw ValidationException::withMessages([
                    'seat_codes' => "Silakan pilih tepat {$totalNeeded} kursi untuk tiket VIP 1 / VIP 2 yang Anda pesan.",
                ]);
            }

            $lockedSeats = VipSeat::where('event_id', $event->id)
                ->whereIn('seat_code', $requestedCodes->all())
                ->orderBy('id')
                ->lockForUpdate()
                ->get()
                ->keyBy('seat_code');

            foreach ($requestedCodes as $code) {
                /** @var VipSeat|null $seat */
                $seat = $lockedSeats->get($code);
                if (! $seat) {
                    throw ValidationException::withMessages([
                        'seat_codes' => "Nomor kursi {$code} tidak valid untuk auditorium acara ini.",
                    ]);
                }
                if ($seat->status !== 'AVAILABLE') {
                    throw ValidationException::withMessages([
                        'seat_codes' => "Kursi {$code} baru saja diambil pembeli lain. Silakan pilih kursi lain yang tersedia.",
                    ]);
                }
                $allocated[$seat->tier_code][] = $seat;
            }

            foreach (['VIP1' => 'VIP 1', 'VIP2' => 'VIP 2'] as $code => $label) {
                if (count($allocated[$code]) !== $neededByTierCode[$code]) {
                    throw ValidationException::withMessages([
                        'seat_codes' => "Jumlah kursi pilihan zona {$label} harus tepat {$neededByTierCode[$code]} kursi.",
                    ]);
                }
            }

            return $allocated;
        }

        // Legacy/headless fallback when seat_codes key is omitted: auto-allocate next AVAILABLE seats.
        foreach (['VIP1', 'VIP2'] as $tierCode) {
            $needed = $neededByTierCode[$tierCode];
            if ($needed <= 0) {
                continue;
            }
            $seats = VipSeat::where('event_id', $event->id)
                ->where('tier_code', $tierCode)
                ->where('status', 'AVAILABLE')
                ->orderBy('row_label')
                ->orderBy('seat_number')
                ->limit($needed)
                ->lockForUpdate()
                ->get()
                ->all();
            $allocated[$tierCode] = $seats;
        }

        return $allocated;
    }

    /**
     * @return array<int, string>
     */
    private function assertBuyerWithinActiveHoldLimit(Event $event, Buyer $buyer, int $maxActiveHolds = 3): void
    {
        $activeCount = TicketOrder::where('event_id', $event->id)
            ->where('buyer_id', $buyer->id)
            ->whereIn('status', ['in_cart', 'pending_payment'])
            ->where(fn ($q) => $q->whereNull('expires_at')->orWhere('expires_at', '>', now()))
            ->count();

        if ($activeCount >= $maxActiveHolds) {
            throw ValidationException::withMessages([
                'tiers' => 'Anda masih memiliki beberapa tagihan/keranjang tiket yang belum dibayar. Selesaikan atau batalkan transaksi yang aktif terlebih dahulu.',
            ]);
        }
    }

    public function buildPhoneSearchCandidates(string $raw): array
    {
        return PhoneNumber::candidates($raw, 8);
    }

    /**
     * @return array<int, string>
     */
    public function buildCodeCandidates(string $raw): array
    {
        $trimmed = strtoupper(trim($raw));
        if ($trimmed === '') {
            return [];
        }

        $collapsed = preg_replace('/\s+/', '', $trimmed) ?? $trimmed;
        $candidates = [$trimmed, $collapsed];

        if (preg_match('/^[A-Z0-9]{6}$/', $collapsed)) {
            $candidates[] = 'GLK-'.$collapsed;
        } elseif (preg_match('/^GLK([A-Z0-9]{6})$/', $collapsed, $m)) {
            $candidates[] = 'GLK-'.$m[1];
        }

        return array_values(array_unique(array_filter($candidates)));
    }

    /**
     * @return Collection<int, Ticket>
     */
    public function searchPublicTickets(string $query, int $limit = 10)
    {
        $raw = trim($query);
        if ($raw === '') {
            return collect();
        }

        $lower = strtolower($raw);
        $digits = preg_replace('/\D+/', '', $raw) ?? '';
        $phoneCandidates = $this->buildPhoneSearchCandidates($raw);
        $codeCandidates = $this->buildCodeCandidates($raw);
        $upper = strtoupper($raw);
        $collapsed = preg_replace('/\s+/', '', $upper) ?? $upper;

        return Ticket::query()
            ->where('status', '!=', TicketStatus::CANCELLED->value)
            ->where(fn ($oq) => $oq
                ->whereDoesntHave('order')
                ->orWhereHas('order', fn ($q) => $q->where('status', '!=', 'in_cart')))
            ->where(function ($q) use ($raw, $lower, $digits, $phoneCandidates, $codeCandidates, $upper, $collapsed) {
                $q->whereIn('ticket_code', $codeCandidates)
                    ->orWhere('qr_token', $raw)
                    ->orWhereHas('order', fn ($oq) => $oq
                        ->whereIn('order_number', [$upper, $collapsed])
                        ->orWhereHas('payment', fn ($pq) => $pq->whereIn('payment_code', [$upper, $collapsed])));

                if (! empty($phoneCandidates)) {
                    $q->orWhereIn('holder_phone', $phoneCandidates)
                        ->orWhereHas('buyer', fn ($bq) => $bq->whereIn('phone', $phoneCandidates))
                        ->orWhereHas('family', fn ($fq) => $fq->whereIn('phone', $phoneCandidates));
                }

                if ($digits !== '' && strlen($digits) >= 12) {
                    $q->orWhereHas('family', fn ($fq) => $fq->where('kk_number', $digits));
                }

                if (str_contains($raw, '@')) {
                    $q->orWhereHas('buyer', fn ($bq) => $bq->whereRaw('LOWER(email) = ?', [$lower]));
                }
            })
            ->with(['currentTier:id,code,name,wristband_color,wristband_label,open_gate_label,gate_label', 'order:id,paid_at,created_at', 'bazarVoucher:id,ticket_id,code,amount,status'])
            ->latest()
            ->limit($limit)
            ->get();
    }

    public function resolveBuyerByLookupQuery(string $query): ?Buyer
    {
        $raw = trim($query);
        if ($raw === '') {
            return null;
        }

        $lower = strtolower($raw);
        $digits = preg_replace('/\D+/', '', $raw) ?? '';
        $phoneCandidates = $this->buildPhoneSearchCandidates($raw);
        $codeCandidates = $this->buildCodeCandidates($raw);
        $upper = strtoupper($raw);
        $collapsed = preg_replace('/\s+/', '', $upper) ?? $upper;

        // 1. Prioritise active/non-cancelled ticket matches (ticket code, QR, order, payment, or holder phone)
        $ticket = Ticket::query()
            ->where('status', '!=', TicketStatus::CANCELLED->value)
            ->where(function ($q) use ($raw, $codeCandidates, $upper, $collapsed, $phoneCandidates) {
                $q->whereIn('ticket_code', $codeCandidates)
                    ->orWhere('qr_token', $raw)
                    ->orWhereHas('order', fn ($oq) => $oq
                        ->whereIn('order_number', [$upper, $collapsed])
                        ->orWhereHas('payment', fn ($pq) => $pq->whereIn('payment_code', [$upper, $collapsed])));

                if (! empty($phoneCandidates)) {
                    $q->orWhereIn('holder_phone', $phoneCandidates);
                }
            })
            ->with(['buyer', 'family'])
            ->latest()
            ->first();

        if ($ticket) {
            if ($ticket->buyer) {
                return $ticket->buyer;
            }
            if ($ticket->family) {
                return app(ParentTicketingService::class)->ensureFamilyBuyer($ticket->family);
            }
        }

        // 2. Match Buyer strictly by private identifiers: email, portal token, or normalized phone
        $buyer = Buyer::query()
            ->where(function ($q) use ($raw, $lower, $phoneCandidates, $upper, $collapsed) {
                $hasCondition = false;
                if (str_contains($raw, '@')) {
                    $q->whereRaw('LOWER(email) = ?', [$lower]);
                    $hasCondition = true;
                }
                if (str_starts_with($collapsed, 'BYR-') || strlen($collapsed) >= 16) {
                    $hasCondition
                        ? $q->orWhereIn('portal_token', [$upper, $collapsed])
                        : $q->whereIn('portal_token', [$upper, $collapsed]);
                    $hasCondition = true;
                }
                if (! empty($phoneCandidates)) {
                    $hasCondition
                        ? $q->orWhereIn('phone', $phoneCandidates)
                        : $q->whereIn('phone', $phoneCandidates);
                    $hasCondition = true;
                }
                if (! $hasCondition) {
                    $q->whereRaw('1 = 0');
                }
            })
            ->orderByRaw('(select count(*) from tickets where tickets.buyer_id = buyers.id and tickets.status != ?) desc', [TicketStatus::CANCELLED->value])
            ->latest('id')
            ->first();

        if ($buyer) {
            return $buyer;
        }

        // 3. Match Family strictly by KK or phone
        $family = Family::query()
            ->where('is_active', true)
            ->where(function ($q) use ($digits, $phoneCandidates) {
                $hasCondition = false;
                if ($digits !== '' && strlen($digits) >= 12) {
                    $q->where('kk_number', $digits);
                    $hasCondition = true;
                }
                if (! empty($phoneCandidates)) {
                    $hasCondition ? $q->orWhereIn('phone', $phoneCandidates) : $q->whereIn('phone', $phoneCandidates);
                    $hasCondition = true;
                }
                if (! $hasCondition) {
                    $q->whereRaw('1 = 0');
                }
            })
            ->first();

        if ($family) {
            return app(ParentTicketingService::class)->ensureFamilyBuyer($family);
        }

        // 4. Fallback: even if a searched ticket code was previously expired/cancelled, still open its buyer portal
        $fallbackTicket = Ticket::query()
            ->whereIn('ticket_code', $codeCandidates)
            ->with(['buyer', 'family'])
            ->latest()
            ->first();

        if ($fallbackTicket?->buyer) {
            return $fallbackTicket->buyer;
        }
        if ($fallbackTicket?->family) {
            return app(ParentTicketingService::class)->ensureFamilyBuyer($fallbackTicket->family);
        }

        return null;
    }

    private function normalizePhone(string $raw): string
    {
        return PhoneNumber::normalize($raw);
    }
}
