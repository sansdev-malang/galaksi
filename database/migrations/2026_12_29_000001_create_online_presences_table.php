<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('online_presences', function (Blueprint $table) {
            $table->id();
            $table->string('actor_key', 80)->unique();
            $table->string('actor_type', 20)->index();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('family_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('buyer_id')->nullable()->constrained()->nullOnDelete();
            $table->string('name', 120);
            $table->string('role', 40)->index();
            $table->string('role_label', 60);
            $table->string('contact', 120)->nullable();
            $table->string('context_label', 120)->nullable();
            $table->string('current_path', 255)->nullable();
            $table->string('page_label', 80)->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->string('device_label', 80)->nullable();
            $table->timestamp('last_seen_at')->index();
            $table->timestamp('logged_out_at')->nullable()->index();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('online_presences');
    }
};
