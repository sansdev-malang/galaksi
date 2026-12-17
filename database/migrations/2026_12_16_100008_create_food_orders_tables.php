<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('food_payment_batches', function (Blueprint $table) {
            $table->id();
            $table->foreignId('event_id')->constrained('events')->cascadeOnDelete();
            $table->foreignId('buyer_id')->constrained('buyers')->cascadeOnDelete();
            $table->foreignId('hub_id')->constrained('hubs');
            $table->string('batch_number', 40)->unique();
            $table->unsignedBigInteger('total_amount')->default(0);
            $table->string('status', 30)->default('pending_payment')->index();
            $table->timestamp('expires_at')->nullable();
            $table->timestamp('paid_at')->nullable();
            $table->timestamps();
        });

        Schema::create('food_orders', function (Blueprint $table) {
            $table->id();
            $table->foreignId('batch_id')->constrained('food_payment_batches')->cascadeOnDelete();
            $table->foreignId('event_id')->constrained('events')->cascadeOnDelete();
            $table->foreignId('buyer_id')->constrained('buyers')->cascadeOnDelete();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->foreignId('hub_id')->constrained('hubs');
            $table->foreignId('runner_id')->nullable()->constrained('runners')->nullOnDelete();
            $table->string('order_number', 32)->unique();
            $table->char('pickup_pin', 4);
            $table->unsignedBigInteger('subtotal_amount')->default(0);
            $table->decimal('commission_percent_snapshot', 5, 2)->default(0.00);
            $table->unsignedBigInteger('commission_amount')->default(0);
            $table->unsignedBigInteger('tenant_net_amount')->default(0);
            $table->text('buyer_note')->nullable();
            $table->string('status', 30)->default('pending_payment')->index();
            $table->string('rejection_reason')->nullable();
            $table->timestamp('paid_at')->nullable();
            $table->timestamp('confirmed_at')->nullable();
            $table->timestamp('ready_at')->nullable();
            $table->timestamp('claimed_at')->nullable();
            $table->timestamp('picked_up_at')->nullable();
            $table->timestamp('arrived_at_hub_at')->nullable();
            $table->timestamp('auto_complete_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamp('rejected_at')->nullable();
            $table->timestamps();

            $table->index(['tenant_id', 'status']);
            $table->index(['runner_id', 'status']);
        });

        Schema::create('food_order_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('food_order_id')->constrained('food_orders')->cascadeOnDelete();
            $table->foreignId('menu_item_id')->constrained('menu_items');
            $table->string('item_name_snapshot', 120);
            $table->unsignedBigInteger('unit_price_snapshot');
            $table->unsignedSmallInteger('qty');
            $table->unsignedBigInteger('line_total');
            $table->string('notes')->nullable();
            $table->timestamps();
        });

        Schema::create('food_order_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('food_order_id')->constrained('food_orders')->cascadeOnDelete();
            $table->string('from_status', 30)->nullable();
            $table->string('to_status', 30);
            $table->string('actor_type', 20); // system | buyer | tenant | runner | admin
            $table->unsignedBigInteger('actor_id')->nullable();
            $table->string('note')->nullable();
            $table->timestamp('created_at')->useCurrent();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('food_order_logs');
        Schema::dropIfExists('food_order_items');
        Schema::dropIfExists('food_orders');
        Schema::dropIfExists('food_payment_batches');
    }
};
