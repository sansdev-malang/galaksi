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
            $table->string('ticket_type_label', 80)->nullable()->after('wristband_color');
            $table->string('zone_label', 150)->nullable()->after('ticket_type_label');
        });

        $defaults = [
            'FESTIVAL' => [
                'ticket_type_label' => 'Per Kursi',
                'zone_label' => 'Zona Utama Festival',
            ],
            'VIP2' => [
                'ticket_type_label' => 'Per Kursi',
                'zone_label' => 'Baris Belakang Zona VIP',
            ],
            'VIP1' => [
                'ticket_type_label' => 'Per Kursi',
                'zone_label' => 'Barisan Depan Sayap & Tengah',
            ],
            'VVIP' => [
                'ticket_type_label' => 'Paket 2 Kursi',
                'zone_label' => 'Zona Tengah Depan Panggung (Khusus Wali Murid)',
            ],
        ];

        foreach ($defaults as $code => $values) {
            DB::table('ticket_tiers')
                ->where('code', $code)
                ->whereNull('ticket_type_label')
                ->update(['ticket_type_label' => $values['ticket_type_label']]);

            DB::table('ticket_tiers')
                ->where('code', $code)
                ->whereNull('zone_label')
                ->update(['zone_label' => $values['zone_label']]);
        }
    }

    public function down(): void
    {
        Schema::table('ticket_tiers', function (Blueprint $table) {
            $table->dropColumn(['ticket_type_label', 'zone_label']);
        });
    }
};
