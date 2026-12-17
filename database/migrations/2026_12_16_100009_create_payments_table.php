<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payments', function (Blueprint $table) {
            $table->id();
            $table->string('payment_code', 50)->unique();
            $table->morphs('payable');
            $table->string('gateway', 30)->default('winpay'); // winpay | manual_sim
            $table->string('method', 40)->nullable(); // qris | va_bca | etc.
            $table->unsignedBigInteger('amount');
            $table->string('status', 30)->default('pending')->index();
            $table->string('external_id', 100)->nullable()->unique();
            $table->text('qr_string')->nullable();
            $table->text('payment_url')->nullable();
            $table->json('raw_payload')->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->timestamp('paid_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payments');
    }
};
