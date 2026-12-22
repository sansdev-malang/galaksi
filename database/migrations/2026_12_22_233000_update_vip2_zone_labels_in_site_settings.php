<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $tierNotesRow = DB::table('site_settings')->where('key', 'tier_notes')->first();
        if ($tierNotesRow && is_string($tierNotesRow->value)) {
            $decoded = json_decode($tierNotesRow->value, true);
            if (is_array($decoded) && isset($decoded['VIP2']) && str_contains((string) $decoded['VIP2'], 'Sayap')) {
                $decoded['VIP2'] = 'Zona Baris Belakang VIP · Sudut pandang luas ke panggung utama';
                DB::table('site_settings')->where('id', $tierNotesRow->id)->update([
                    'value' => json_encode($decoded, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                    'updated_at' => now(),
                ]);
            }
        }

        $promoCardsRow = DB::table('site_settings')->where('key', 'promo_cards')->first();
        if ($promoCardsRow && is_string($promoCardsRow->value)) {
            $updatedValue = str_replace(
                [
                    'Zona Sayap VIP 2',
                    'VIP 2: Zona sayap kanan/kiri dengan sudut pandang luas ke panggung',
                ],
                [
                    'Zona Baris Belakang VIP 2',
                    'VIP 2: Baris belakang zona VVIP & VIP 1 dengan sudut pandang luas ke panggung',
                ],
                $promoCardsRow->value,
            );
            if ($updatedValue !== $promoCardsRow->value) {
                DB::table('site_settings')->where('id', $promoCardsRow->id)->update([
                    'value' => $updatedValue,
                    'updated_at' => now(),
                ]);
            }
        }
    }

    public function down(): void
    {
        // Non-destructive label update
    }
};
