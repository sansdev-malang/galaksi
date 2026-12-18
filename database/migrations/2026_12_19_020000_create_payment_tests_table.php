<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payment_tests', function (Blueprint $table) {
            $table->id();
            $table->string('test_code', 50)->unique();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('tester_name', 120);
            $table->string('mode', 30)->index(); // manual_sim | winpay_sandbox | winpay_production
            $table->unsignedBigInteger('amount');
            $table->string('status', 30)->default('pending')->index(); // pending | paid | expired | cancelled
            $table->string('external_id', 120)->nullable();
            $table->text('qr_string')->nullable();
            $table->text('payment_url')->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->timestamp('paid_at')->nullable();
            $table->timestamp('reimbursed_at')->nullable()->index();
            $table->string('reimbursed_note', 255)->nullable();
            $table->string('notes', 255)->nullable();
            $table->json('raw_payload')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payment_tests');
    }
};
