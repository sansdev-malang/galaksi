<?php

namespace App\Services\Ticketing;

use App\Enums\PaymentStatus;
use App\Enums\TicketStatus;
use App\Models\Buyer;
use App\Models\Event;
use App\Models\Family;
use App\Models\Payment;
use App\Models\Ticket;
use App\Models\TicketOrder;
use App\Models\TicketTier;
use App\Models\VvipSeat;
use App\Services\Payment\PaymentFulfillmentService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class ParentTicketingService
{
    public function ensureFamilyBuyer(Family $family, ?int $defaultHubId = null): Buyer
    {
        if ($family->buyer_id && $family->buyer) {
            return $family->buyer;
        }

        $phone = $this->normalizePhone((string) $family->phone);
        $buyer = $phone !== '' ? Buyer::where('phone', $phone)->first() : null;

        if (! $buyer) {
            $buyer = Buyer::create([
                'name' => $family->parent_name,
                'phone' => $phone ?: ('0800' . str_pad((string) $family->id, 6, '0', STR_PAD_LEFT)),
                'email' => $family->email,
                'portal_token' => bin2hex(random_bytes(24)),
                'default_hub_id' => $defaultHubId,
            ]);
        }

        $family->update(['buyer_id' => $buyer->id]);

        return $buyer;
    }

    /**
     * Redeem remaining KK slots as FESTIVAL (free) or upgraded sat-unit VIP 2 / VIP 1.
     *
     * @param  array<int, string>  $slotCodes
     */
    public function redeemSlots(Family $family, array $slotCodes): array
    {
        $slotCodes = array_values(array_filter(array_map(fn ($s) => strtoupper(trim((string) $s)), $slotCodes)));
        if (empty($slotCodes)) {
            throw ValidationException::withMessages(['slots' => 'Pilih minimal 1 tiket untuk diklaim.']);
        }

        return DB::transaction(function () use ($family, $slotCodes) {
            /** @var Family $lockedFamily */
            $lockedFamily = Family::whereKey($family->id)->with('event')->lockForUpdate()->firstOrFail();
            $event = $lockedFamily->event;

            if (! $event->ticket_sales_open) {
                throw ValidationException::withMessages(['slots' => 'Klaim & penjualan tiket saat ini sedang ditutup.']);
            }

            if ($lockedFamily->remainingQuota() < count($slotCodes)) {
                throw ValidationException::withMessages([
                    'slots' => "Sisa hak tiket KK Anda tinggal {$lockedFamily->remainingQuota()} tiket.",
                ]);
            }

            $tiersByCode = TicketTier::where('event_id', $event->id)
                ->whereIn('code', ['FESTIVAL', 'VIP2', 'VIP1'])
                ->where('is_active', true)
                ->lockForUpdate()
                ->get()
                ->keyBy('code');

            $slotCounts = array_count_values($slotCodes);
            $totalAmount = 0;

            foreach ($slotCounts as $code => $needed) {
                /** @var TicketTier|null $tier */
                $tier = $tiersByCode->get($code);
                if (! $tier) {
                    throw ValidationException::withMessages(['slots' => "Kategori tiket {$code} tidak tersedia."]);
                }
                if ($tier->availableQuota() < $needed) {
                    throw ValidationException::withMessages([
                        'slots' => "Sisa kuota {$tier->name} tinggal {$tier->availableQuota()} kursi.",
                    ]);
                }
                $unitPrice = $code === 'FESTIVAL' ? 0 : (int) $tier->kk_upgrade_price;
                $totalAmount += $unitPrice * $needed;
            }

            $buyer = $this->ensureFamilyBuyer($lockedFamily, $tiersByCode->get('FESTIVAL')?->default_hub_id);
            $isFree = $totalAmount === 0;
            $expiresAt = $isFree ? null : now()->addMinutes($event->payment_expiry_minutes ?: 15);
            $qrisFee = $isFree ? 0 : $event->calculateQrisFee($totalAmount);
            $payableTotal = $totalAmount + $qrisFee;

            $order = TicketOrder::create([
                'event_id' => $event->id,
                'buyer_id' => $buyer->id,
                'family_id' => $lockedFamily->id,
                'order_number' => 'TKT-' . now()->format('ymd') . '-' . strtoupper(Str::random(5)),
                'channel' => 'kk_claim',
                'total_amount' => $totalAmount,
                'qris_fee_amount' => $qrisFee,
                'status' => $isFree ? 'paid' : 'pending_payment',
                'expires_at' => $expiresAt,
                'paid_at' => $isFree ? now() : null,
            ]);

            foreach ($slotCodes as $idx => $code) {
                /** @var TicketTier $tier */
                $tier = $tiersByCode->get($code);
                $unitPrice = $code === 'FESTIVAL' ? 0 : (int) $tier->kk_upgrade_price;

                if ($isFree) {
                    $tier->increment('sold_count');
                } else {
                    $tier->increment('reserved_count');
                }

                Ticket::create([
                    'event_id' => $event->id,
                    'ticket_order_id' => $order->id,
                    'buyer_id' => $buyer->id,
                    'family_id' => $lockedFamily->id,
                    'initial_tier_id' => $tier->id,
                    'current_tier_id' => $tier->id,
                    'ticket_code' => 'GLK-' . strtoupper(Str::random(6)),
                    'qr_token' => bin2hex(random_bytes(24)),
                    'holder_name' => $lockedFamily->parent_name . ' (#' . ($idx + 1) . ')',
                    'holder_phone' => $buyer->phone,
                    'channel' => 'kk_claim',
                    'initial_paid_amount' => $unitPrice,
                    'total_paid_amount' => $unitPrice,
                    'status' => $isFree ? TicketStatus::ACTIVE : TicketStatus::PENDING_PAYMENT,
                ]);
            }

            if ($isFree) {
                $lockedFamily->increment('claimed_count', count($slotCodes));

                return [
                    'free' => true,
                    'buyer' => $buyer,
                    'order' => $order,
                    'payment' => null,
                ];
            }

            $gateway = PaymentFulfillmentService::resolveGateway();
            $payment = Payment::create([
                'payment_code' => 'PAY-' . now()->format('ymd') . '-' . strtoupper(Str::random(6)),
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
                'description' => "Klaim Tiket KK {$lockedFamily->kk_number} - GALAKSI",
            ]);

            $payment->update([
                'external_id' => $charge['external_id'],
                'qr_string' => $charge['qr_string'],
                'payment_url' => $charge['payment_url'],
                'raw_payload' => $charge['raw_payload'],
            ]);

            return [
                'free' => false,
                'buyer' => $buyer,
                'order' => $order,
                'payment' => $payment->fresh(),
            ];
        });
    }

    /**
     * Hold 2 VVIP Cinema Seats for 10 minutes + create VVIP payment.
     *
     * @param  array<int, int|string>  $seatIds
     */
    public function holdVvipSeats(Family $family, array $seatIds, int $donationAmount): array
    {
        $seatIds = array_values(array_unique(array_map('intval', $seatIds)));
        if (count($seatIds) !== 2) {
            throw ValidationException::withMessages(['seat_ids' => 'Wajib memilih tepat 2 kursi VVIP di Seat Map.']);
        }

        $this->releaseExpiredVvipHolds($family->event_id);

        return DB::transaction(function () use ($family, $seatIds, $donationAmount) {
            /** @var Family $lockedFamily */
            $lockedFamily = Family::whereKey($family->id)->with('event')->lockForUpdate()->firstOrFail();
            $event = $lockedFamily->event;

            if (! $event->ticket_sales_open) {
                throw ValidationException::withMessages(['seat_ids' => 'Penjualan tiket sedang ditutup.']);
            }

            /** @var TicketTier $vvipTier */
            $vvipTier = TicketTier::where('event_id', $event->id)
                ->where('code', 'VVIP')
                ->where('is_active', true)
                ->lockForUpdate()
                ->firstOrFail();

            if ($donationAmount < (int) $vvipTier->min_price) {
                throw ValidationException::withMessages([
                    'donation_amount' => 'Nominal minimal VVIP adalah Rp ' . number_format($vvipTier->min_price, 0, ',', '.'),
                ]);
            }

            $seats = VvipSeat::where('event_id', $event->id)
                ->whereIn('id', $seatIds)
                ->orderBy('id')
                ->lockForUpdate()
                ->get();

            if ($seats->count() !== 2 || $seats->contains(fn (VvipSeat $s) => $s->status !== 'AVAILABLE')) {
                throw ValidationException::withMessages([
                    'seat_ids' => 'Maaf, salah satu kursi baru saja dikunci/dibeli orang lain. Silakan pilih kursi hijau lainnya.',
                ]);
            }

            $buyer = $this->ensureFamilyBuyer($lockedFamily, $vvipTier->default_hub_id);
            $holdUntil = now()->addMinutes(10);
            $qrisFee = $event->calculateQrisFee($donationAmount);
            $payableTotal = $donationAmount + $qrisFee;

            $order = TicketOrder::create([
                'event_id' => $event->id,
                'buyer_id' => $buyer->id,
                'family_id' => $lockedFamily->id,
                'order_number' => 'VVIP-' . now()->format('ymd') . '-' . strtoupper(Str::random(5)),
                'channel' => 'kk_vvip',
                'total_amount' => $donationAmount,
                'qris_fee_amount' => $qrisFee,
                'donation_amount' => $donationAmount,
                'status' => 'pending_payment',
                'expires_at' => $holdUntil,
            ]);

            $vvipTier->increment('reserved_count', 2);

            $perSeatAmount = intdiv($donationAmount, 2);
            $remainder = $donationAmount - ($perSeatAmount * 2);

            foreach ($seats as $idx => $seat) {
                $seat->update([
                    'status' => 'HELD',
                    'held_until' => $holdUntil,
                    'held_by_order_id' => $order->id,
                ]);

                Ticket::create([
                    'event_id' => $event->id,
                    'ticket_order_id' => $order->id,
                    'buyer_id' => $buyer->id,
                    'family_id' => $lockedFamily->id,
                    'initial_tier_id' => $vvipTier->id,
                    'current_tier_id' => $vvipTier->id,
                    'ticket_code' => 'GLK-' . strtoupper(Str::random(6)),
                    'qr_token' => bin2hex(random_bytes(24)),
                    'holder_name' => $lockedFamily->parent_name . " ({$seat->seat_code})",
                    'holder_phone' => $buyer->phone,
                    'seat_code' => $seat->seat_code,
                    'channel' => 'kk_vvip',
                    'initial_paid_amount' => $perSeatAmount + ($idx === 0 ? $remainder : 0),
                    'total_paid_amount' => $perSeatAmount + ($idx === 0 ? $remainder : 0),
                    'status' => TicketStatus::PENDING_PAYMENT,
                ]);
            }

            $gateway = PaymentFulfillmentService::resolveGateway();
            $payment = Payment::create([
                'payment_code' => 'PAY-' . now()->format('ymd') . '-' . strtoupper(Str::random(6)),
                'payable_type' => TicketOrder::class,
                'payable_id' => $order->id,
                'gateway' => $gateway->gatewayName(),
                'method' => 'qris',
                'amount' => $payableTotal,
                'qris_fee_amount' => $qrisFee,
                'status' => PaymentStatus::PENDING,
                'expires_at' => $holdUntil,
            ]);

            $seatCodesText = $seats->pluck('seat_code')->implode(' & ');
            $charge = $gateway->createQrisCharge($payment, [
                'description' => "War Ticket VVIP ({$seatCodesText}) - GALAKSI",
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
                'seats' => $seats->pluck('seat_code')->values()->all(),
            ];
        });
    }

    public function releaseExpiredVvipHolds(int $eventId): int
    {
        $expiredSeats = VvipSeat::where('event_id', $eventId)
            ->where('status', 'HELD')
            ->where('held_until', '<=', now())
            ->get();

        if ($expiredSeats->isEmpty()) {
            return 0;
        }

        $released = 0;
        DB::transaction(function () use ($eventId, $expiredSeats, &$released) {
            $orderIds = $expiredSeats->pluck('held_by_order_id')->filter()->unique();
            $vvipTier = TicketTier::where('event_id', $eventId)->where('code', 'VVIP')->lockForUpdate()->first();

            foreach ($expiredSeats as $seat) {
                $lockedSeat = VvipSeat::whereKey($seat->id)->where('status', 'HELD')->lockForUpdate()->first();
                if ($lockedSeat) {
                    $lockedSeat->update([
                        'status' => 'AVAILABLE',
                        'held_until' => null,
                        'held_by_order_id' => null,
                    ]);
                    $released++;
                }
            }

            if ($vvipTier && $released > 0) {
                $vvipTier->update(['reserved_count' => max(0, (int) $vvipTier->reserved_count - $released)]);
            }

            foreach ($orderIds as $orderId) {
                $order = TicketOrder::whereKey($orderId)->where('status', 'pending_payment')->lockForUpdate()->first();
                if ($order) {
                    $order->update(['status' => 'expired']);
                    $order->tickets()->update(['status' => TicketStatus::CANCELLED]);
                    $order->payment()->where('status', PaymentStatus::PENDING)->update(['status' => PaymentStatus::EXPIRED]);
                }
            }
        });

        return $released;
    }

    private function normalizePhone(string $raw): string
    {
        $digits = preg_replace('/\D+/', '', $raw) ?? '';
        if (str_starts_with($digits, '62')) {
            return '0' . substr($digits, 2);
        }

        return $digits;
    }
}
