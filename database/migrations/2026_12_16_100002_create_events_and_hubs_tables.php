<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('events', function (Blueprint $table) {
            $table->id();
            $table->string('code', 50)->unique();
            $table->string('name', 150);
            $table->string('tagline')->nullable();
            $table->text('description')->nullable();
            $table->timestamp('start_at')->nullable();
            $table->timestamp('end_at')->nullable();
            $table->string('venue_name')->nullable();
            $table->text('venue_address')->nullable();
            $table->string('venue_map_url')->nullable();
            $table->string('banner_path')->nullable();
            $table->boolean('ticket_sales_open')->default(true);
            $table->boolean('fb_sales_open')->default(true);
            $table->decimal('fb_commission_percent', 5, 2)->default(10.00);
            $table->unsignedSmallInteger('payment_expiry_minutes')->default(15);
            $table->unsignedSmallInteger('auto_complete_hub_minutes')->default(45);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('hubs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('event_id')->constrained('events')->cascadeOnDelete();
            $table->string('code', 30);
            $table->string('name', 120);
            $table->string('zone_note')->nullable();
            $table->foreignId('pic_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->boolean('is_active')->default(true);
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();

            $table->unique(['event_id', 'code']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('hubs');
        Schema::dropIfExists('events');
    }
};
