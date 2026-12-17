<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('events', function (Blueprint $table) {
            $table->decimal('qris_fee_percent', 5, 2)->default(0.70)->after('fb_commission_percent');
            $table->unsignedBigInteger('fb_runner_fee')->default(2000)->after('qris_fee_percent');
        });

        Schema::table('ticket_orders', function (Blueprint $table) {
            $table->unsignedBigInteger('qris_fee_amount')->default(0)->after('total_amount');
        });

        Schema::table('ticket_upgrades', function (Blueprint $table) {
            $table->unsignedBigInteger('qris_fee_amount')->default(0)->after('extra_donation_amount');
        });

        Schema::table('food_payment_batches', function (Blueprint $table) {
            $table->unsignedBigInteger('runner_fee_amount')->default(0)->after('voucher_discount_amount');
            $table->unsignedBigInteger('qris_fee_amount')->default(0)->after('runner_fee_amount');
        });

        Schema::table('payments', function (Blueprint $table) {
            $table->unsignedBigInteger('qris_fee_amount')->default(0)->after('amount');
        });
    }

    public function down(): void
    {
        Schema::table('events', function (Blueprint $table) {
            $table->dropColumn(['qris_fee_percent', 'fb_runner_fee']);
        });

        Schema::table('ticket_orders', function (Blueprint $table) {
            $table->dropColumn('qris_fee_amount');
        });

        Schema::table('ticket_upgrades', function (Blueprint $table) {
            $table->dropColumn('qris_fee_amount');
        });

        Schema::table('food_payment_batches', function (Blueprint $table) {
            $table->dropColumn(['runner_fee_amount', 'qris_fee_amount']);
        });

        Schema::table('payments', function (Blueprint $table) {
            $table->dropColumn('qris_fee_amount');
        });
    }
};
