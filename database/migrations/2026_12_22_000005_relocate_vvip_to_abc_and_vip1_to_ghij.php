<?php

use App\Models\Event;
use App\Models\VipSeat;
use App\Models\VvipSeat;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    public function up(): void
    {
        Event::query()->pluck('id')->each(function (int $eventId): void {
            VvipSeat::syncForEventQuota($eventId);
            VipSeat::syncForEventQuota($eventId);
        });
    }

    public function down(): void
    {
        // Seat layout sync is idempotent and non-destructive for held/sold seats.
    }
};
