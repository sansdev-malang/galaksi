<?php

use App\Enums\TicketStatus;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $tiers = DB::table('ticket_tiers')->get(['id', 'event_id', 'code']);

        foreach ($tiers as $tier) {
            $soldQuery = DB::table('tickets')
                ->where('event_id', $tier->event_id)
                ->where('current_tier_id', $tier->id)
                ->whereIn('status', [TicketStatus::ACTIVE->value, TicketStatus::CHECKED_IN->value]);

            $pendingTicketQuery = DB::table('tickets')
                ->join('ticket_orders', 'ticket_orders.id', '=', 'tickets.ticket_order_id')
                ->where('tickets.event_id', $tier->event_id)
                ->where('tickets.current_tier_id', $tier->id)
                ->where('tickets.status', TicketStatus::PENDING_PAYMENT->value)
                ->whereIn('ticket_orders.status', ['in_cart', 'pending_payment']);

            if ($tier->code === 'FESTIVAL') {
                $soldQuery->where('channel', '!=', 'kk_claim');
                $pendingTicketQuery->where('tickets.channel', '!=', 'kk_claim');
            }

            $pendingUpgradeReserved = DB::table('ticket_upgrades')
                ->join('tickets', 'tickets.id', '=', 'ticket_upgrades.ticket_id')
                ->where('ticket_upgrades.to_tier_id', $tier->id)
                ->where('ticket_upgrades.status', 'pending_payment')
                ->where('tickets.event_id', $tier->event_id)
                ->count();

            DB::table('ticket_tiers')
                ->where('id', $tier->id)
                ->update([
                    'sold_count' => $soldQuery->count(),
                    'reserved_count' => $pendingTicketQuery->count() + $pendingUpgradeReserved,
                ]);
        }
    }

    public function down(): void
    {
        // Non-destructive recalculation; no schema changes to revert.
    }
};
