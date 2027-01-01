<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('events', function (Blueprint $table) {
            if (! Schema::hasColumn('events', 'fb_runner_dispatch_mode')) {
                $table->string('fb_runner_dispatch_mode', 24)->default('open_pool')->after('fb_runner_fee');
            }
            if (! Schema::hasColumn('events', 'fb_runner_max_active')) {
                $table->unsignedSmallInteger('fb_runner_max_active')->default(2)->after('fb_runner_dispatch_mode');
            }
        });
    }

    public function down(): void
    {
        Schema::table('events', function (Blueprint $table) {
            $cols = array_values(array_filter([
                Schema::hasColumn('events', 'fb_runner_dispatch_mode') ? 'fb_runner_dispatch_mode' : null,
                Schema::hasColumn('events', 'fb_runner_max_active') ? 'fb_runner_max_active' : null,
            ]));
            if ($cols !== []) {
                $table->dropColumn($cols);
            }
        });
    }
};
