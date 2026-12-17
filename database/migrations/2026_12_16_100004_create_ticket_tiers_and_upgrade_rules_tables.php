<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ticket_tiers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('event_id')->constrained('events')->cascadeOnDelete();
            $table->string('code', 20);
            $table->string('name', 100);
            $table->unsignedTinyInteger('level');
            $table->string('pricing_type', 20)->default('fixed'); // fixed | donation
            $table->unsignedBigInteger('price')->default(0);
            $table->unsignedBigInteger('min_price')->default(0);
            $table->unsignedInteger('quota')->default(0);
            $table->unsignedInteger('sold_count')->default(0);
            $table->unsignedInteger('reserved_count')->default(0);
            $table->foreignId('default_hub_id')->nullable()->constrained('hubs')->nullOnDelete();
            $table->string('wristband_color', 40)->nullable();
            $table->json('benefits')->nullable();
            $table->boolean('allow_checkin_upgrade')->default(true);
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->unique(['event_id', 'code']);
            $table->unique(['event_id', 'level']);
        });

        Schema::create('ticket_upgrade_rules', function (Blueprint $table) {
            $table->id();
            $table->foreignId('event_id')->constrained('events')->cascadeOnDelete();
            $table->foreignId('from_tier_id')->constrained('ticket_tiers')->cascadeOnDelete();
            $table->foreignId('to_tier_id')->constrained('ticket_tiers')->cascadeOnDelete();
            $table->string('calculation_mode', 30)->default('diff_plus_fee'); // diff_plus_fee | fixed_amount
            $table->unsignedBigInteger('upgrade_fee')->default(0);
            $table->unsignedBigInteger('fixed_upgrade_price')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->unique(['from_tier_id', 'to_tier_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ticket_upgrade_rules');
        Schema::dropIfExists('ticket_tiers');
    }
};
