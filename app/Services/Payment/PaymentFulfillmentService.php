<?php

namespace App\Services\Payment;

use App\Enums\PaymentStatus;
use App\Enums\TicketStatus;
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
            } elseif ($payable instanceof TicketUpgrade) {
                $ticket = $this->fulfillTicketUpgrade($payable);
                $dispatchedEvents[] = new TicketUpgraded($ticket, $payable->fresh(['toTier']));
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

        $lockedOrder->update([
            'status' => 'paid',
            'paid_at' => now(),
        ]);

        $tickets = Ticket::where('ticket_order_id', $lockedOrder->id)->lockForUpdate()->get();
        $tierCounts = $tickets->groupBy('current_tier_id')->map->count();

        foreach ($tierCounts as $tierId => $qty) {
            /** @var TicketTier $tier */
            $tier = TicketTier::whereKey($tierId)->lockForUpdate()->firstOrFail();
            $tier->update([
                'reserved_count' => max(0, (int) $tier->reserved_count - $qty),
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

        // Finalize held VVIP seats & issue Rp 25.000 Bazar Vouchers for VVIP tickets.
        $heldSeats = VvipSeat::where('held_by_order_id', $lockedOrder->id)->lockForUpdate()->get();
        foreach ($heldSeats as $seat) {
            $matchedTicket = $tickets->firstWhere('seat_code', $seat->seat_code);
            $seat->update([
                'status' => 'SOLD',
                'held_until' => null,
                'ticket_id' => $matchedTicket?->id,
            ]);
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

        $lockedUpgrade->update([
            'status' => 'paid',
            'paid_at' => now(),
        ]);

        // Release old seat (both before and after check-in) and finalize new tier seat.
        $tierIds = collect([$lockedUpgrade->from_tier_id, $lockedUpgrade->to_tier_id])->sort()->values();
        $tiers = TicketTier::whereIn('id', $tierIds)->lockForUpdate()->get()->keyBy('id');

        /** @var TicketTier $fromTier */
        $fromTier = $tiers->get($lockedUpgrade->from_tier_id);
        /** @var TicketTier $toTier */
        $toTier = $tiers->get($lockedUpgrade->to_tier_id);

        if ($fromTier) {
            $fromTier->update([
                'sold_count' => max(0, (int) $fromTier->sold_count - 1),
            ]);
        }

        if ($toTier) {
            $toTier->update([
                'reserved_count' => max(0, (int) $toTier->reserved_count - 1),
                'sold_count' => (int) $toTier->sold_count + 1,
            ]);
        }

        $assignedSeatCode = $ticket->seat_code;
        if ($toTier && $toTier->code === 'VVIP' && ! $assignedSeatCode) {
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
