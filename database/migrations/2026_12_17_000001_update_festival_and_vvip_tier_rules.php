<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        if (! DB::getSchemaBuilder()->hasTable('ticket_tiers')) {
            return;
        }

        DB::table('ticket_tiers')
            ->where('code', 'FESTIVAL')
            ->update([
                'price' => DB::raw('CASE WHEN public_price = 0 THEN 50000 ELSE price END'),
                'public_price' => DB::raw('CASE WHEN public_price = 0 THEN 50000 ELSE public_price END'),
                'is_public_purchasable' => true,
                'max_per_order' => 5,
                'benefits' => json_encode([
                    'Bisa Dibeli Umum (Rp50.000/kursi)',
                    'Wali Murid Otomatis Dapat 2 Tiket Gratis (per KK)',
                    'Gelang Hijau Zamrud',
                ]),
                'updated_at' => now(),
            ]);

        DB::table('ticket_tiers')
            ->where('code', 'VVIP')
            ->update([
                'is_public_purchasable' => false,
                'benefits' => json_encode([
                    'Khusus Wali Murid SAANS (Pilih 2 Kursi Seat Map)',
                    'Akses VVIP Lounge & Hub Eksklusif',
                    'Gelang Gold VVIP',
                ]),
                'updated_at' => now(),
            ]);
    }

    public function down(): void
    {
        //
    }
};
