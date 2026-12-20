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
use App\Models\VvipSeat;
use App\Services\Payment\PaymentFulfillmentService;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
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
                $buyer = Buyer::where('phone', $phone)->first();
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

        // Also release expired VVIP seat holds & expired TicketUpgrade holds atomically.
        $releasedOrders += app(ParentTicketingService::class)->releaseExpiredVvipHolds($eventId);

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

    /**
     * Hold selected tickets in Buyer's cart for 5 minutes (before QRIS payment is created).
     *
     * @param  array<int, int>  $quantitiesByTierId
     */
    public function createCartHold(Event $event, array $quantitiesByTierId, Buyer $buyer, array $holderData = []): TicketOrder
    {
        $this->releaseExpiredTicketHolds($event->id);

        if (! $event->ticket_sales_open) {
            throw ValidationException::withMessages(['tiers' => 'Penjualan tiket saat ini sedang ditutup.']);
        }

        $cleanQuantities = collect($quantitiesByTierId)
            ->map(fn ($q) => max(0, (int) $q))
            ->filter(fn ($q) => $q > 0);

        $totalQty = $cleanQuantities->sum();
        if ($totalQty < 1 || $totalQty > 5) {
            throw ValidationException::withMessages(['tiers' => 'Pilih 1 sampai 5 tiket per keranjang.']);
        }

        return DB::transaction(function () use ($event, $cleanQuantities, $buyer, $holderData, $totalQty) {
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
                $unitPrice = (int) ($tier->public_price > 0 ? $tier->public_price : $tier->price);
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

            $ticketCounter = 0;
            foreach ($cleanQuantities as $tierId => $qty) {
                /** @var TicketTier $tier */
                $tier = $tiers->get($tierId);
                $tier->increment('reserved_count', $qty);
                $unitPrice = (int) ($tier->public_price > 0 ? $tier->public_price : $tier->price);

                for ($i = 0; $i < $qty; $i++) {
                    $ticketCounter++;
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

    public function checkoutCartHold(TicketOrder $order): array
    {
        $this->releaseExpiredTicketHolds($order->event_id);

        return DB::transaction(function () use ($order) {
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
                $lockedOrder->update(['status' => 'expired']);
                $lockedOrder->tickets()->update(['status' => TicketStatus::CANCELLED]);

                throw ValidationException::withMessages([
                    'cart' => 'Waktu tahan keranjang (5 menit) sudah habis dan kuota kursi telah dikembalikan.',
                ]);
            }

            $event = $lockedOrder->event;
            $qrisFee = $event->calculateQrisFee((int) $lockedOrder->total_amount);
            $payableTotal = (int) $lockedOrder->total_amount + $qrisFee;
            $paymentExpiresAt = now()->addMinutes($event->payment_expiry_minutes ?: 15);

            $lockedOrder->update([
                'qris_fee_amount' => $qrisFee,
                'status' => 'pending_payment',
                'expires_at' => $paymentExpiresAt,
            ]);

            $gateway = PaymentFulfillmentService::resolveGateway();
            $payment = Payment::create([
                'payment_code' => 'PAY-'.now()->format('ymd').'-'.strtoupper(Str::random(6)),
                'payable_type' => TicketOrder::class,
                'payable_id' => $lockedOrder->id,
                'gateway' => $gateway->gatewayName(),
                'method' => 'qris',
                'amount' => $payableTotal,
                'qris_fee_amount' => $qrisFee,
                'status' => PaymentStatus::PENDING,
                'expires_at' => $paymentExpiresAt,
            ]);

            $qty = $lockedOrder->tickets->count();
            $charge = $gateway->createQrisCharge($payment, [
                'description' => "Tiket Umum ({$qty} tiket) - GALAKSI",
            ]);

            $payment->update([
                'external_id' => $charge['external_id'],
                'qr_string' => $charge['qr_string'],
                'payment_url' => $charge['payment_url'],
                'raw_payload' => $charge['raw_payload'],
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
            $lockedOrder->update(['status' => 'cancelled']);
            $lockedOrder->tickets()->update(['status' => TicketStatus::CANCELLED]);
        });
    }

    private function releaseOrderReservedCounts(TicketOrder $order): void
    {
        $tickets = Ticket::where('ticket_order_id', $order->id)
            ->where('status', '!=', TicketStatus::CANCELLED->value)
            ->get();

        $countsByTier = $tickets->groupBy('current_tier_id')->map->count();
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

        if (! $event->ticket_sales_open) {
            throw ValidationException::withMessages(['tiers' => 'Penjualan tiket saat ini sedang ditutup.']);
        }

        $cleanQuantities = collect($quantitiesByTierId)
            ->map(fn ($q) => max(0, (int) $q))
            ->filter(fn ($q) => $q > 0);

        $totalQty = $cleanQuantities->sum();
        if ($totalQty < 1 || $totalQty > 5) {
            throw ValidationException::withMessages(['tiers' => 'Pilih 1 sampai 5 tiket per transaksi publik.']);
        }

        return DB::transaction(function () use ($event, $cleanQuantities, $buyerData, $totalQty, $existingBuyer) {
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
                $unitPrice = (int) ($tier->public_price > 0 ? $tier->public_price : $tier->price);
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

            $qrisFee = $event->calculateQrisFee($totalAmount);
            $payableTotal = $totalAmount + $qrisFee;

            $expiresAt = now()->addMinutes($event->payment_expiry_minutes ?: 15);
            $order = TicketOrder::create([
                'event_id' => $event->id,
                'buyer_id' => $buyer->id,
                'order_number' => 'TKT-'.now()->format('ymd').'-'.strtoupper(Str::random(5)),
                'channel' => 'public',
                'total_amount' => $totalAmount,
                'qris_fee_amount' => $qrisFee,
                'status' => 'pending_payment',
                'expires_at' => $expiresAt,
            ]);

            $ticketCounter = 0;
            foreach ($cleanQuantities as $tierId => $qty) {
                /** @var TicketTier $tier */
                $tier = $tiers->get($tierId);
                $tier->increment('reserved_count', $qty);
                $unitPrice = (int) ($tier->public_price > 0 ? $tier->public_price : $tier->price);

                for ($i = 0; $i < $qty; $i++) {
                    $ticketCounter++;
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
                'method' => 'qris',
                'amount' => $payableTotal,
                'qris_fee_amount' => $qrisFee,
                'status' => PaymentStatus::PENDING,
                'expires_at' => $expiresAt,
            ]);

            $charge = $gateway->createQrisCharge($payment, [
                'description' => "Tiket Umum ({$totalQty} tiket) - GALAKSI",
            ]);

            $payment->update([
                'external_id' => $charge['external_id'],
                'qr_string' => $charge['qr_string'],
                'payment_url' => $charge['payment_url'],
                'raw_payload' => $charge['raw_payload'],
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

        if (! $event->ticket_sales_open) {
            throw ValidationException::withMessages(['tier_id' => 'Penjualan tiket saat ini sedang ditutup.']);
        }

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

            $tier->increment('reserved_count', $qty);
            $qrisFee = $event->calculateQrisFee($totalAmount);
            $payableTotal = $totalAmount + $qrisFee;

            $expiresAt = now()->addMinutes($event->payment_expiry_minutes ?: 15);
            $order = TicketOrder::create([
                'event_id' => $event->id,
                'buyer_id' => $buyer->id,
                'order_number' => 'TKT-'.now()->format('ymd').'-'.strtoupper(Str::random(5)),
                'channel' => 'public',
                'total_amount' => $totalAmount,
                'qris_fee_amount' => $qrisFee,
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
                'method' => 'qris',
                'amount' => $payableTotal,
                'qris_fee_amount' => $qrisFee,
                'status' => PaymentStatus::PENDING,
                'expires_at' => $expiresAt,
            ]);

            $charge = $gateway->createQrisCharge($payment, [
                'description' => "Tiket {$tier->name} ({$qty}x) - GALAKSI",
            ]);

            $payment->update([
                'external_id' => $charge['external_id'],
                'qr_string' => $charge['qr_string'],
                'payment_url' => $charge['payment_url'],
                'raw_payload' => $charge['raw_payload'],
            ]);

            return [
                'buyer' => $buyer,
                'order' => $order,
                'payment' => $payment->fresh(),
            ];
        });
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
        $digits = preg_replace('/\D+/', '', $raw) ?? '';
        if ($digits === '' || strlen($digits) < 8) {
            return [];
        }

        $candidates = [$digits];

        if (str_starts_with($digits, '62')) {
            $local = substr($digits, 2);
            $candidates[] = '0'.$local;
            $candidates[] = $local;
        } elseif (str_starts_with($digits, '0')) {
            $local = substr($digits, 1);
            $candidates[] = '62'.$local;
            $candidates[] = $local;
        } elseif (str_starts_with($digits, '8')) {
            $candidates[] = '0'.$digits;
            $candidates[] = '62'.$digits;
        }

        return array_values(array_unique(array_filter($candidates)));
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
            ->with(['currentTier:id,code,name,wristband_color', 'order:id,paid_at,created_at', 'bazarVoucher:id,ticket_id,code,amount,status'])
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
        $digits = preg_replace('/\D+/', '', $raw) ?? '';
        if (str_starts_with($digits, '62')) {
            return '0'.substr($digits, 2);
        }

        return $digits;
    }
}
