<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('bazar_vouchers')) {
            Schema::create('bazar_vouchers', function (Blueprint $table) {
                $table->id();
                $table->foreignId('event_id')->constrained('events')->cascadeOnDelete();
                $table->foreignId('buyer_id')->constrained('buyers')->cascadeOnDelete();
                $table->foreignId('ticket_id')->nullable()->unique()->constrained('tickets')->nullOnDelete();
                $table->string('code', 30)->unique();
                $table->unsignedBigInteger('amount')->default(25000);
                $table->string('status', 20)->default('active')->index();
                $table->foreignId('used_batch_id')->nullable()->constrained('food_payment_batches')->nullOnDelete();
                $table->timestamp('used_at')->nullable();
                $table->timestamps();

                $table->index(['buyer_id', 'status']);
            });
        }

        if (Schema::hasTable('food_payment_batches') && ! Schema::hasColumn('food_payment_batches', 'voucher_id')) {
            Schema::table('food_payment_batches', function (Blueprint $table) {
                $table->unsignedBigInteger('gross_amount')->default(0)->after('batch_number');
                $table->unsignedBigInteger('voucher_discount_amount')->default(0)->after('gross_amount');
                $table->foreignId('voucher_id')->nullable()->after('voucher_discount_amount')->constrained('bazar_vouchers')->nullOnDelete();
            });
        }

        if (Schema::hasTable('ticket_tiers')) {
            DB::table('ticket_tiers')
                ->where('code', 'VVIP')
                ->update([
                    'benefits' => json_encode([
                        'Khusus Wali Murid SAANS (Pilih 2 Kursi Seat Map)',
                        'Bonus Voucher Bazar Rp25.000 / tiket',
                        'Akses VVIP Lounge & Gelang Gold VVIP',
                    ]),
                    'updated_at' => now(),
                ]);
        }

        if (Schema::hasTable('tickets') && Schema::hasTable('ticket_tiers')) {
            $vvipTierIds = DB::table('ticket_tiers')->where('code', 'VVIP')->pluck('id');
            if ($vvipTierIds->isNotEmpty()) {
                $vvipTickets = DB::table('tickets')
                    ->whereIn('current_tier_id', $vvipTierIds)
                    ->whereIn('status', ['active', 'checked_in'])
                    ->get(['id', 'event_id', 'buyer_id']);

                foreach ($vvipTickets as $ticket) {
                    $exists = DB::table('bazar_vouchers')->where('ticket_id', $ticket->id)->exists();
                    if (! $exists) {
                        DB::table('bazar_vouchers')->insert([
                            'event_id' => $ticket->event_id,
                            'buyer_id' => $ticket->buyer_id,
                            'ticket_id' => $ticket->id,
                            'code' => 'VCR-' . strtoupper(Str::random(6)),
                            'amount' => 25000,
                            'status' => 'active',
                            'created_at' => now(),
                            'updated_at' => now(),
                        ]);
                    }
                }
            }
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('food_payment_batches') && Schema::hasColumn('food_payment_batches', 'voucher_id')) {
            Schema::table('food_payment_batches', function (Blueprint $table) {
                $table->dropConstrainedForeignId('voucher_id');
                $table->dropColumn(['gross_amount', 'voucher_discount_amount']);
            });
        }

        Schema::dropIfExists('bazar_vouchers');
    }
};
