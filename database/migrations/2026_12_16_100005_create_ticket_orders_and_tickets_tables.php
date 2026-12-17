<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ticket_orders', function (Blueprint $table) {
            $table->id();
            $table->foreignId('event_id')->constrained('events')->cascadeOnDelete();
            $table->foreignId('buyer_id')->constrained('buyers')->cascadeOnDelete();
            $table->string('order_number', 40)->unique();
            $table->unsignedBigInteger('total_amount')->default(0);
            $table->string('status', 30)->default('pending_payment')->index();
            $table->timestamp('expires_at')->nullable();
            $table->timestamp('paid_at')->nullable();
            $table->timestamps();
        });

        Schema::create('tickets', function (Blueprint $table) {
            $table->id();
            $table->foreignId('event_id')->constrained('events')->cascadeOnDelete();
            $table->foreignId('ticket_order_id')->constrained('ticket_orders')->cascadeOnDelete();
            $table->foreignId('buyer_id')->constrained('buyers')->cascadeOnDelete();
            $table->foreignId('initial_tier_id')->constrained('ticket_tiers');
            $table->foreignId('current_tier_id')->constrained('ticket_tiers');
            $table->string('ticket_code', 32)->unique();
            $table->char('qr_token', 64)->unique();
            $table->string('holder_name', 120);
            $table->string('holder_phone', 30)->nullable();
            $table->unsignedBigInteger('initial_paid_amount')->default(0);
            $table->unsignedBigInteger('total_paid_amount')->default(0);
            $table->string('status', 30)->default('pending_payment')->index();
            $table->timestamp('checked_in_at')->nullable();
            $table->foreignId('checked_in_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('ticket_upgrades', function (Blueprint $table) {
            $table->id();
            $table->foreignId('ticket_id')->constrained('tickets')->cascadeOnDelete();
            $table->foreignId('from_tier_id')->constrained('ticket_tiers');
            $table->foreignId('to_tier_id')->constrained('ticket_tiers');
            $table->string('upgrade_number', 40)->unique();
            $table->unsignedBigInteger('base_diff_amount')->default(0);
            $table->unsignedBigInteger('upgrade_fee_amount')->default(0);
            $table->unsignedBigInteger('extra_donation_amount')->default(0);
            $table->unsignedBigInteger('total_amount')->default(0);
            $table->string('status', 30)->default('pending_payment')->index();
            $table->timestamp('expires_at')->nullable();
            $table->timestamp('paid_at')->nullable();
            $table->timestamp('fulfilled_at')->nullable();
            $table->foreignId('fulfilled_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('ticket_checkin_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('ticket_id')->constrained('tickets')->cascadeOnDelete();
            $table->string('action', 30)->index(); // main_checkin | upgrade_exchange | zone_verify | duplicate_blocked
            $table->foreignId('tier_id_at_scan')->constrained('ticket_tiers');
            $table->string('gate_label', 80)->nullable();
            $table->foreignId('scanned_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('scanned_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ticket_checkin_logs');
        Schema::dropIfExists('ticket_upgrades');
        Schema::dropIfExists('tickets');
        Schema::dropIfExists('ticket_orders');
    }
};
