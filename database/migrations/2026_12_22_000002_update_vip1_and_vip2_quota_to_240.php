<?php

use App\Models\TicketTier;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    public function up(): void
    {
        TicketTier::whereIn('code', ['VIP1', 'VIP2'])
            ->where('quota', '<', 240)
            ->update(['quota' => 240]);
    }

    public function down(): void
    {
        // Non-destructive: preserve live tier quotas.
    }
};
