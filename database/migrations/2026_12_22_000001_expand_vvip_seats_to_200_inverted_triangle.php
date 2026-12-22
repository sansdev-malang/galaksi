<?php

use App\Models\Event;
use App\Models\TicketTier;
use App\Models\VvipSeat;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    public function up(): void
    {
        foreach (Event::query()->pluck('id') as $eventId) {
            $vvipTier = TicketTier::where('event_id', $eventId)->where('code', 'VVIP')->first();
            $targetQuota = ($vvipTier && (int) $vvipTier->quota === 104)
                ? VvipSeat::DEFAULT_TOTAL_SEATS
                : (int) ($vvipTier?->quota ?? VvipSeat::DEFAULT_TOTAL_SEATS);

            if ($vvipTier && (int) $vvipTier->quota === 104) {
                $vvipTier->update(['quota' => $targetQuota]);
            }

            VvipSeat::syncForEventQuota((int) $eventId, $targetQuota);
        }
    }

    public function down(): void
    {
        // Non-destructive: preserve any live seats/orders.
    }
};
