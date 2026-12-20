<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('tenants') || ! Schema::hasTable('menu_items')) {
            return;
        }

        $tenantLogos = [
            'Kopi & Matcha Bintang' => '/images/galaksi/tenant-kopi.jpg',
            'Dapur Bakmie Nusantara' => '/images/galaksi/tenant-bakmie.jpg',
        ];

        foreach ($tenantLogos as $name => $path) {
            DB::table('tenants')
                ->where('name', $name)
                ->where(fn ($q) => $q->whereNull('logo_path')->orWhere('logo_path', ''))
                ->update(['logo_path' => $path]);
        }

        $menuImages = [
            'Es Kopi Susu Galaksi' => '/images/galaksi/menu-kopi-susu.jpg',
            'Croissant Cokelat' => '/images/galaksi/menu-croissant.jpg',
            'Rice Bowl Chicken Teriyaki' => '/images/galaksi/menu-ricebowl.jpg',
            'Dimsum Ayam Udang (4 pcs)' => '/images/galaksi/menu-dimsum.jpg',
        ];

        foreach ($menuImages as $name => $path) {
            DB::table('menu_items')
                ->where('name', $name)
                ->where(fn ($q) => $q->whereNull('image_path')->orWhere('image_path', ''))
                ->update(['image_path' => $path]);
        }
    }

    public function down(): void
    {
        // Keep user/seeded media paths intact on rollback.
    }
};
