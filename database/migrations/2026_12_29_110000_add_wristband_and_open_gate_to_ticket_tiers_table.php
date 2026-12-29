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
            $table->string('wristband_label', 80)->nullable()->after('wristband_color');
            $table->string('open_gate_label', 80)->nullable()->after('ticket_type_label');
        });

        $defaultLabels = [
            'emerald' => 'Gelang Hijau Zamrud',
            'sky' => 'Gelang Biru Safir',
            'violet' => 'Gelang Merah Marun / VIP 1',
            'amber' => 'Gelang Gold (Emas)',
        ];

        foreach ($defaultLabels as $color => $label) {
            DB::table('ticket_tiers')
                ->where('wristband_color', $color)
                ->whereNull('wristband_label')
                ->update(['wristband_label' => $label]);
        }
    }

    public function down(): void
    {
        Schema::table('ticket_tiers', function (Blueprint $table) {
            $table->dropColumn(['wristband_label', 'open_gate_label']);
        });
    }
};
