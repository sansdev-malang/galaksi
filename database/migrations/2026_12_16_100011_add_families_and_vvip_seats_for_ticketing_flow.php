<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('families', function (Blueprint $table) {
            $table->id();
            $table->foreignId('event_id')->constrained('events')->cascadeOnDelete();
            $table->foreignId('buyer_id')->nullable()->constrained('buyers')->nullOnDelete();
            $table->string('kk_number', 32);
            $table->string('access_code', 32);
            $table->string('parent_name', 120);
            $table->string('phone', 30)->nullable();
            $table->string('email', 150)->nullable();
            $table->json('children')->nullable();
            $table->unsignedTinyInteger('max_free_tickets')->default(2);
            $table->unsignedTinyInteger('claimed_count')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->unique(['event_id', 'kk_number']);
            $table->unique(['event_id', 'access_code']);
        });

        Schema::table('ticket_tiers', function (Blueprint $table) {
            $table->unsignedBigInteger('kk_upgrade_price')->default(0)->after('price');
            $table->unsignedBigInteger('public_price')->default(0)->after('kk_upgrade_price');
            $table->boolean('is_public_purchasable')->default(false)->after('is_active');
            $table->unsignedTinyInteger('max_per_order')->default(5)->after('is_public_purchasable');
        });

        Schema::table('ticket_orders', function (Blueprint $table) {
            $table->foreignId('family_id')->nullable()->after('buyer_id')->constrained('families')->nullOnDelete();
            $table->string('channel', 30)->default('public')->after('order_number')->index(); // kk_claim | kk_vvip | public
            $table->unsignedBigInteger('donation_amount')->default(0)->after('total_amount');
        });

        Schema::table('tickets', function (Blueprint $table) {
            $table->foreignId('family_id')->nullable()->after('buyer_id')->constrained('families')->nullOnDelete();
            $table->string('seat_code', 20)->nullable()->after('holder_phone');
            $table->string('channel', 30)->default('public')->after('seat_code');
        });

        Schema::create('vvip_seats', function (Blueprint $table) {
            $table->id();
            $table->foreignId('event_id')->constrained('events')->cascadeOnDelete();
            $table->string('row_label', 5); // A | B
            $table->string('side', 10); // LEFT | RIGHT
            $table->unsignedSmallInteger('seat_number'); // 1..26
            $table->string('seat_code', 20); // A-L01..B-R26
            $table->string('status', 20)->default('AVAILABLE')->index(); // AVAILABLE | HELD | SOLD
            $table->timestamp('held_until')->nullable();
            $table->foreignId('held_by_order_id')->nullable()->constrained('ticket_orders')->nullOnDelete();
            $table->foreignId('ticket_id')->nullable()->constrained('tickets')->nullOnDelete();
            $table->timestamps();

            $table->unique(['event_id', 'seat_code']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('vvip_seats');

        Schema::table('tickets', function (Blueprint $table) {
            $table->dropConstrainedForeignId('family_id');
            $table->dropColumn(['seat_code', 'channel']);
        });

        Schema::table('ticket_orders', function (Blueprint $table) {
            $table->dropConstrainedForeignId('family_id');
            $table->dropColumn(['channel', 'donation_amount']);
        });

        Schema::table('ticket_tiers', function (Blueprint $table) {
            $table->dropColumn(['kk_upgrade_price', 'public_price', 'is_public_purchasable', 'max_per_order']);
        });

        Schema::dropIfExists('families');
    }
};
