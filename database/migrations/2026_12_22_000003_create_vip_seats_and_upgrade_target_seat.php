<?php

use App\Models\Event;
use App\Models\Ticket;
use App\Models\TicketTier;
use App\Models\VipSeat;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('vip_seats', function (Blueprint $table) {
            $table->id();
            $table->foreignId('event_id')->constrained('events')->cascadeOnDelete();
            $table->string('tier_code', 16)->index(); // VIP1 | VIP2
            $table->string('row_label', 5); // A..J (VIP1) | K..P (VIP2)
            $table->string('side', 10); // LEFT | RIGHT
            $table->unsignedSmallInteger('seat_number');
            $table->string('seat_code', 24); // VIP1-A-L01 | VIP2-K-R01
            $table->string('status', 20)->default('AVAILABLE')->index(); // AVAILABLE | HELD | SOLD
            $table->timestamp('held_until')->nullable();
            $table->foreignId('held_by_order_id')->nullable()->constrained('ticket_orders')->nullOnDelete();
            $table->foreignId('held_by_upgrade_id')->nullable()->constrained('ticket_upgrades')->nullOnDelete();
            $table->foreignId('ticket_id')->nullable()->constrained('tickets')->nullOnDelete();
            $table->timestamps();

            $table->unique(['event_id', 'seat_code']);
            $table->index(['event_id', 'tier_code', 'status']);
        });

        Schema::table('ticket_upgrades', function (Blueprint $table) {
            $table->string('target_seat_code', 24)->nullable()->after('to_tier_id');
        });

        foreach (Event::query()->pluck('id') as $eventId) {
            VipSeat::syncForEventQuota((int) $eventId);

            // Sync any existing live VIP1/VIP2 tickets on pre-existing events so occupied seats match.
            $vipTierMap = TicketTier::where('event_id', $eventId)
                ->whereIn('code', ['VIP1', 'VIP2'])
                ->pluck('code', 'id');

            if ($vipTierMap->isEmpty()) {
                continue;
            }

            $existingVipTickets = Ticket::where('event_id', $eventId)
                ->whereIn('current_tier_id', $vipTierMap->keys())
                ->whereIn('status', ['active', 'checked_in', 'pending_payment'])
                ->orderBy('id')
                ->get();

            foreach ($existingVipTickets as $ticket) {
                $tierCode = $vipTierMap->get($ticket->current_tier_id);
                if (! $tierCode) {
                    continue;
                }

                $seat = null;
                if ($ticket->seat_code) {
                    $seat = VipSeat::where('event_id', $eventId)
                        ->where('tier_code', $tierCode)
                        ->where('seat_code', $ticket->seat_code)
                        ->where('status', 'AVAILABLE')
                        ->first();
                }

                if (! $seat) {
                    $seat = VipSeat::where('event_id', $eventId)
                        ->where('tier_code', $tierCode)
                        ->where('status', 'AVAILABLE')
                        ->orderBy('row_label')
                        ->orderBy('seat_number')
                        ->first();
                }

                if ($seat) {
                    $isPending = $ticket->status->value === 'pending_payment';
                    $seat->update([
                        'status' => $isPending ? 'HELD' : 'SOLD',
                        'held_by_order_id' => $isPending ? $ticket->ticket_order_id : null,
                        'ticket_id' => $isPending ? null : $ticket->id,
                    ]);
                    $ticket->update(['seat_code' => $seat->seat_code]);
                }
            }
        }
    }

    public function down(): void
    {
        Schema::table('ticket_upgrades', function (Blueprint $table) {
            $table->dropColumn('target_seat_code');
        });

        Schema::dropIfExists('vip_seats');
    }
};
