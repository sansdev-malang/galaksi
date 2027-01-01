<?php

namespace App\Services\Payment;

use App\Enums\PaymentStatus;
use App\Enums\TicketStatus;
use App\Events\GateCheckInUpdated;
use App\Events\PaymentConfirmed;
use App\Events\TicketUpgraded;
use App\Models\BazarVoucher;
use App\Models\Family;
use App\Models\FoodPaymentBatch;
use App\Models\Payment;
use App\Models\PaymentTest;
use App\Models\Ticket;
use App\Models\TicketOrder;
use App\Models\TicketTier;
use App\Models\TicketUpgrade;
use App\Models\VipSeat;
use App\Models\VvipSeat;
use App\Services\Fnb\FoodOrderWorkflowService;
use App\Services\Notification\OrderNotificationDispatcher;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class PaymentFulfillmentService
{
    public static function resolveGateway(?string $driverName = null): PaymentGatewayInterface
    {
        $driver = $driverName ?: config('services.winpay.driver', 'manual_sim');

        return match ($driver) {
            'winpay' => app(WinpayDriver::class),
            default => app(LocalSimulatorDriver::class),
        };
    }

    public static function initializeGatewayCharge(PaymentGatewayInterface $gateway, Payment $payment, array $meta = []): Payment
    {
        $charge = method_exists($gateway, 'createCharge')
            ? $gateway->createCharge($payment, $meta)
            : $gateway->createQrisCharge($payment, $meta);

        $payment->update([
            'external_id' => $charge['external_id'],
            'qr_string' => $charge['qr_string'],
            'payment_url' => $charge['payment_url'],
            'raw_payload' => $charge['raw_payload'],
        ]);

        return $payment;
    }

    public function markPaid(Payment $payment, array $webhookPayload = []): Payment
    {
        $dispatchedEvents = [];
        $paidFoodBatch = null;

        $updated = DB::transaction(function () use ($payment, $webhookPayload, &$dispatchedEvents, &$paidFoodBatch) {
            /** @var Payment $lockedPayment */
            $lockedPayment = Payment::whereKey($payment->id)->lockForUpdate()->firstOrFail();

            if ($lockedPayment->status === PaymentStatus::PAID) {
                return $lockedPayment;
            }

            $lockedPayment->update([
                'status' => PaymentStatus::PAID,
                'paid_at' => now(),
                'raw_payload' => array_merge($lockedPayment->raw_payload ?? [], ['settlement' => $webhookPayload]),
            ]);

            $payable = $lockedPayment->payable;

            if ($payable instanceof TicketOrder) {
                $this->fulfillTicketOrder($payable);
                $dispatchedEvents[] = new GateCheckInUpdated(
                    eventId: (int) $payable->event_id,
                    ticketId: 0,
                    ticketCode: (string) $payable->order_number,
                    action: 'ticket_issued',
                );
            } elseif ($payable instanceof TicketUpgrade) {
                $ticket = $this->fulfillTicketUpgrade($payable);
                $dispatchedEvents[] = new TicketUpgraded($ticket, $payable->fresh(['toTier']));
                $dispatchedEvents[] = new GateCheckInUpdated(
                    eventId: (int) $ticket->event_id,
                    ticketId: (int) $ticket->id,
                    ticketCode: (string) $ticket->ticket_code,
                    action: 'ticket_upgraded',
                );
            } elseif ($payable instanceof FoodPaymentBatch) {
                $paidFoodBatch = $payable;
            } elseif ($payable instanceof PaymentTest) {
                $payable->update([
                    'status' => 'paid',
                    'paid_at' => now(),
                    'raw_payload' => array_merge($payable->raw_payload ?? [], ['settlement' => $webhookPayload]),
                ]);
            }

            $dispatchedEvents[] = new PaymentConfirmed($lockedPayment->fresh());

            return $lockedPayment->fresh();
        });

        $payable = $updated->payable;
        if ($paidFoodBatch instanceof FoodPaymentBatch) {
            app(FoodOrderWorkflowService::class)->markBatchPaid($paidFoodBatch);
        } elseif (! ($payable instanceof PaymentTest)) {
            app(OrderNotificationDispatcher::class)->notifyBuyerTicketPaid($updated);
        }

        foreach ($dispatchedEvents as $event) {
            try {
                broadcast($event);
            } catch (\Throwable) {
                // Keep fulfillment resilient even if Reverb daemon is temporarily offline.
            }
        }

        return $updated;
    }

    private function fulfillTicketOrder(TicketOrder $order): void
    {
        /** @var TicketOrder $lockedOrder */
        $lockedOrder = TicketOrder::whereKey($order->id)->lockForUpdate()->firstOrFail();
        if ($lockedOrder->status === 'paid') {
            return;
        }

        $wasReserved = in_array($lockedOrder->status, ['in_cart', 'pending_payment'], true);

        $lockedOrder->update([
            'status' => 'paid',
            'paid_at' => now(),
        ]);

        $tickets = Ticket::where('ticket_order_id', $lockedOrder->id)
            ->with('currentTier')
            ->lockForUpdate()
            ->get();
        $tierCounts = $tickets
            ->filter(fn (Ticket $ticket) => $ticket->consumesQuotaForTier($ticket->currentTier))
            ->groupBy('current_tier_id')
            ->map->count();
        $tierIds = $tierCounts->keys()->sort()->values();

        foreach ($tierIds as $tierId) {
            $qty = (int) $tierCounts->get($tierId);
            /** @var TicketTier $tier */
            $tier = TicketTier::whereKey($tierId)->lockForUpdate()->firstOrFail();
            $tier->update([
                'reserved_count' => $wasReserved
                    ? max(0, (int) $tier->reserved_count - $qty)
                    : (int) $tier->reserved_count,
                'sold_count' => (int) $tier->sold_count + $qty,
            ]);
        }

        Ticket::where('ticket_order_id', $lockedOrder->id)->update([
            'status' => TicketStatus::ACTIVE->value,
        ]);

        if ($lockedOrder->channel === 'kk_claim' && $lockedOrder->family_id) {
            $family = Family::whereKey($lockedOrder->family_id)->lockForUpdate()->first();
            if ($family) {
                $family->increment('claimed_count', $tickets->count());
            }
        }

        // Finalize held VVIP & VIP seats (or recover if late webhook arrived after expiry) & issue Bazar Vouchers.
        $heldSeats = VvipSeat::where('held_by_order_id', $lockedOrder->id)->orderBy('id')->lockForUpdate()->get();
        if ($heldSeats->isNotEmpty()) {
            foreach ($heldSeats as $seat) {
                $matchedTicket = $tickets->firstWhere('seat_code', $seat->seat_code);
                $seat->update([
                    'status' => 'SOLD',
                    'held_until' => null,
                    'ticket_id' => $matchedTicket?->id,
                ]);
            }
        } else {
            foreach ($tickets as $ticket) {
                if (! $ticket->seat_code) {
                    continue;
                }
                $seat = VvipSeat::where('event_id', $ticket->event_id)
                    ->where('seat_code', $ticket->seat_code)
                    ->where('status', 'AVAILABLE')
                    ->lockForUpdate()
                    ->first();
                if ($seat) {
                    $seat->update([
                        'status' => 'SOLD',
                        'held_until' => null,
                        'held_by_order_id' => $lockedOrder->id,
                        'ticket_id' => $ticket->id,
                    ]);
                }
            }
        }

        $heldVipSeats = VipSeat::where('held_by_order_id', $lockedOrder->id)->orderBy('id')->lockForUpdate()->get();
        $tickets->loadMissing('currentTier');
        if ($heldVipSeats->isNotEmpty()) {
            foreach ($heldVipSeats as $vipSeat) {
                $matchedTicket = $tickets->firstWhere('seat_code', $vipSeat->seat_code);
                $vipSeat->update([
                    'status' => 'SOLD',
                    'held_until' => null,
                    'held_by_upgrade_id' => null,
                    'ticket_id' => $matchedTicket?->id,
                ]);
            }
        } else {
            foreach ($tickets as $ticket) {
                $tierCode = $ticket->currentTier?->code;
                if (! in_array($tierCode, ['VIP1', 'VIP2'], true)) {
                    continue;
                }
                $vipSeat = $ticket->seat_code
                    ? VipSeat::where('event_id', $ticket->event_id)
                        ->where('tier_code', $tierCode)
                        ->where('seat_code', $ticket->seat_code)
                        ->where('status', 'AVAILABLE')
                        ->lockForUpdate()
                        ->first()
                    : null;

                if (! $vipSeat) {
                    $vipSeat = VipSeat::where('event_id', $ticket->event_id)
                        ->where('tier_code', $tierCode)
                        ->where('status', 'AVAILABLE')
                        ->orderBy('row_label')
                        ->orderBy('seat_number')
                        ->lockForUpdate()
                        ->first();
                }

                if ($vipSeat) {
                    $vipSeat->update([
                        'status' => 'SOLD',
                        'held_until' => null,
                        'held_by_order_id' => $lockedOrder->id,
                        'ticket_id' => $ticket->id,
                    ]);
                    if ($ticket->seat_code !== $vipSeat->seat_code) {
                        $ticket->update(['seat_code' => $vipSeat->seat_code]);
                    }
                }
            }
        }

        $tickets->loadMissing('currentTier');
        foreach ($tickets as $ticket) {
            if ($ticket->currentTier?->code === 'VVIP') {
                BazarVoucher::firstOrCreate(
                    ['ticket_id' => $ticket->id],
                    [
                        'event_id' => $ticket->event_id,
                        'buyer_id' => $ticket->buyer_id,
                        'code' => 'VCR-'.strtoupper(Str::random(6)),
                        'amount' => BazarVoucher::DEFAULT_VVIP_AMOUNT,
                        'status' => 'active',
                    ]
                );
            }
        }
    }

    private function fulfillTicketUpgrade(TicketUpgrade $upgrade): Ticket
    {
        /** @var TicketUpgrade $lockedUpgrade */
        $lockedUpgrade = TicketUpgrade::whereKey($upgrade->id)->lockForUpdate()->firstOrFail();
        /** @var Ticket $ticket */
        $ticket = Ticket::whereKey($lockedUpgrade->ticket_id)->lockForUpdate()->firstOrFail();

        if ($lockedUpgrade->status === 'paid') {
            return $ticket;
        }

        $wasPending = $lockedUpgrade->status === 'pending_payment';

        $lockedUpgrade->update([
            'status' => 'paid',
            'paid_at' => now(),
        ]);

        // Release old seat (both before and after check-in) and finalize new tier seat.
        $tierIds = collect([$lockedUpgrade->from_tier_id, $lockedUpgrade->to_tier_id])->sort()->values();
        $tiers = TicketTier::whereIn('id', $tierIds)->orderBy('id')->lockForUpdate()->get()->keyBy('id');

        /** @var TicketTier|null $fromTier */
        $fromTier = $tiers->get($lockedUpgrade->from_tier_id);
        /** @var TicketTier|null $toTier */
        $toTier = $tiers->get($lockedUpgrade->to_tier_id);

        if ($fromTier && Ticket::countsAgainstTierQuota($ticket->channel, $fromTier->code)) {
            $fromTier->update([
                'sold_count' => max(0, (int) $fromTier->sold_count - 1),
            ]);
        }

        if ($toTier && Ticket::countsAgainstTierQuota($ticket->channel, $toTier->code)) {
            $toTier->update([
                'reserved_count' => $wasPending
                    ? max(0, (int) $toTier->reserved_count - 1)
                    : (int) $toTier->reserved_count,
                'sold_count' => (int) $toTier->sold_count + 1,
            ]);
        }

        // Release any previous VIP seat held by this ticket (e.g. upgrading VIP 2 -> VIP 1)
        VipSeat::where('event_id', $ticket->event_id)
            ->where('ticket_id', $ticket->id)
            ->update([
                'status' => 'AVAILABLE',
                'held_until' => null,
                'held_by_order_id' => null,
                'held_by_upgrade_id' => null,
                'ticket_id' => null,
            ]);
        VipSeat::forgetSeatMapCache($ticket->event_id);

        $assignedSeatCode = $ticket->seat_code;
        if ($toTier && in_array($toTier->code, ['VIP1', 'VIP2'], true)) {
            $vipSeat = VipSeat::where('event_id', $ticket->event_id)
                ->where('held_by_upgrade_id', $lockedUpgrade->id)
                ->lockForUpdate()
                ->first();

            if (! $vipSeat && $lockedUpgrade->target_seat_code) {
                $vipSeat = VipSeat::where('event_id', $ticket->event_id)
                    ->where('tier_code', $toTier->code)
                    ->where('seat_code', $lockedUpgrade->target_seat_code)
                    ->where('status', 'AVAILABLE')
                    ->lockForUpdate()
                    ->first();
            }

            if (! $vipSeat) {
                $vipSeat = VipSeat::where('event_id', $ticket->event_id)
                    ->where('tier_code', $toTier->code)
                    ->where('status', 'AVAILABLE')
                    ->orderBy('row_label')
                    ->orderBy('seat_number')
                    ->lockForUpdate()
                    ->first();
            }

            if ($vipSeat) {
                $vipSeat->update([
                    'status' => 'SOLD',
                    'held_until' => null,
                    'held_by_order_id' => null,
                    'held_by_upgrade_id' => null,
                    'ticket_id' => $ticket->id,
                ]);
                $assignedSeatCode = $vipSeat->seat_code;
            } else {
                $assignedSeatCode = null;
            }
        } elseif ($toTier && $toTier->code === 'VVIP' && ! $assignedSeatCode) {
            $freeVvipSeat = VvipSeat::where('event_id', $ticket->event_id)
                ->where('status', 'AVAILABLE')
                ->orderBy('row_label')
                ->orderBy('seat_number')
                ->lockForUpdate()
                ->first();
            if ($freeVvipSeat) {
                $freeVvipSeat->update([
                    'status' => 'SOLD',
                    'ticket_id' => $ticket->id,
                ]);
                $assignedSeatCode = $freeVvipSeat->seat_code;
            }
        }

        $ticket->update([
            'current_tier_id' => $lockedUpgrade->to_tier_id,
            'seat_code' => $assignedSeatCode,
            'total_paid_amount' => (int) $ticket->total_paid_amount + (int) $lockedUpgrade->total_amount,
        ]);

        return $ticket->fresh(['buyer', 'currentTier']);
    }
}
