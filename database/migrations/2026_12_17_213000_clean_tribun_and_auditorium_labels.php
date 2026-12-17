<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('ticket_tiers')) {
            DB::table('ticket_tiers')->where('code', 'FESTIVAL')->where('name', 'Festival (Tribun)')->update(['name' => 'Festival']);
            DB::table('ticket_tiers')->where('code', 'VVIP')->where('name', 'VVIP (Auditorium)')->update(['name' => 'VVIP']);
        }

        if (Schema::hasTable('hubs')) {
            DB::table('hubs')->where('code', 'HUB-BARAT')->where('name', 'Hub Tribun Barat (VIP)')->update(['name' => 'Hub Sayap Barat (VIP)']);
        }

        if (Schema::hasTable('runners')) {
            DB::table('runners')->where('zone_note', 'Area Plaza & Tribun Barat')->update(['zone_note' => 'Area Plaza & Sayap Barat']);
        }

        if (Schema::hasTable('coverages')) {
            DB::table('coverages')
                ->where('title', 'Suasana Auditorium & Tribun Graha Cakrawala UM')
                ->update([
                    'title' => 'Suasana Panggung & Zona Penonton Graha Cakrawala UM',
                    'category' => 'Venue & Panggung',
                    'summary' => 'Tata panggung, kursi VVIP, serta zona penonton VIP 1, VIP 2, dan Festival untuk kenyamanan keluarga GALAKSI 2027.',
                ]);
        }
    }

    public function down(): void
    {
        //
    }
};
