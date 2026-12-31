<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ticket_tiers', function (Blueprint $table) {
            $table->string('gate_label', 120)->nullable()->after('open_gate_label');
        });

        $defaultGates = [
            'FESTIVAL' => 'Gate Utama Timur',
            'VIP2' => 'Gate VIP Selatan',
            'VIP1' => 'Gate VIP Selatan',
            'VVIP' => 'Lounge VVIP Selatan',
        ];

        foreach ($defaultGates as $code => $gateLabel) {
            DB::table('ticket_tiers')
                ->where('code', $code)
                ->whereNull('gate_label')
                ->update(['gate_label' => $gateLabel]);
        }
    }

    public function down(): void
    {
        Schema::table('ticket_tiers', function (Blueprint $table) {
            $table->dropColumn('gate_label');
        });
    }
};
