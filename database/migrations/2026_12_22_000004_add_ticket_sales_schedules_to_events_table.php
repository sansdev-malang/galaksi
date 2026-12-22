<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('events', function (Blueprint $table) {
            $table->timestamp('parent_ticket_sales_start_at')->nullable()->after('ticket_sales_open');
            $table->timestamp('parent_ticket_sales_end_at')->nullable()->after('parent_ticket_sales_start_at');
            $table->timestamp('public_ticket_sales_start_at')->nullable()->after('parent_ticket_sales_end_at');
            $table->timestamp('public_ticket_sales_end_at')->nullable()->after('public_ticket_sales_start_at');
        });
    }

    public function down(): void
    {
        Schema::table('events', function (Blueprint $table) {
            $table->dropColumn([
                'parent_ticket_sales_start_at',
                'parent_ticket_sales_end_at',
                'public_ticket_sales_start_at',
                'public_ticket_sales_end_at',
            ]);
        });
    }
};
