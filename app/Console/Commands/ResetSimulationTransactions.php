<?php

namespace App\Console\Commands;

use App\Models\BazarVoucher;
use App\Models\Family;
use App\Models\FoodOrder;
use App\Models\FoodOrderItem;
use App\Models\FoodOrderLog;
use App\Models\FoodPaymentBatch;
use App\Models\MenuItem;
use App\Models\NotificationLog;
use App\Models\Payment;
use App\Models\PaymentTest;
use App\Models\Ticket;
use App\Models\TicketCheckinLog;
use App\Models\TicketOrder;
use App\Models\TicketTier;
use App\Models\TicketUpgrade;
use App\Models\VipSeat;
use App\Models\VvipSeat;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class ResetSimulationTransactions extends Command
{
    protected $signature = 'galaksi:reset-transactions
                            {--force : Jalankan langsung tanpa konfirmasi interaktif}
                            {--include-tests : Hapus juga riwayat Lab Uji Bayar (payment_tests)}';

    protected $description = 'Kosongkan semua data transaksi simulasi (tiket, order, F&B, pembayaran) dan reset kuota terjual tanpa menghapus master data & konfigurasi.';

    public function handle(): int
    {
        $includeTests = (bool) $this->option('include-tests');

        if (! $this->option('force')) {
            $msg = $includeTests
                ? 'Hapus SEMUA transaksi riil (tiket, order, F&B, pembayaran) BESERTA riwayat payment_tests, lalu reset kuota tier & kursi VVIP?'
                : 'Hapus semua transaksi simulasi (tiket, order, F&B, pembayaran riil) dan reset kuota tier & kursi VVIP? (Master data, user, tenant, KK, & config WINPAY tetap aman)';

            if (! $this->confirm($msg)) {
                $this->info('Dibatalkan.');

                return self::SUCCESS;
            }
        }

        $summary = [];

        DB::transaction(function () use ($includeTests, &$summary) {
            $summary['notification_logs'] = NotificationLog::query()->delete();
            $summary['ticket_checkin_logs'] = TicketCheckinLog::query()->delete();
            $summary['ticket_upgrades'] = TicketUpgrade::query()->delete();
            $summary['bazar_vouchers'] = BazarVoucher::query()->delete();

            VvipSeat::query()->update([
                'status' => 'AVAILABLE',
                'held_until' => null,
                'held_by_order_id' => null,
                'ticket_id' => null,
            ]);

            VipSeat::query()->update([
                'status' => 'AVAILABLE',
                'held_until' => null,
                'held_by_order_id' => null,
                'held_by_upgrade_id' => null,
                'ticket_id' => null,
            ]);

            $summary['tickets'] = Ticket::query()->delete();
            $summary['ticket_orders'] = TicketOrder::query()->delete();
            $summary['food_order_logs'] = FoodOrderLog::query()->delete();
            $summary['food_order_items'] = FoodOrderItem::query()->delete();
            $summary['food_orders'] = FoodOrder::query()->delete();
            $summary['food_payment_batches'] = FoodPaymentBatch::query()->delete();
            MenuItem::query()->update(['reserved_qty' => 0]);

            if ($includeTests) {
                $summary['payments'] = Payment::query()->delete();
                $summary['payment_tests'] = PaymentTest::query()->delete();
            } else {
                $summary['payments'] = Payment::query()
                    ->where('payable_type', '!=', PaymentTest::class)
                    ->delete();
            }

            TicketTier::query()->update([
                'reserved_count' => 0,
                'sold_count' => 0,
            ]);

            Family::query()->update([
                'claimed_count' => 0,
            ]);
        });

        $this->info('Reset transaksi berhasil:');
        foreach ($summary as $table => $count) {
            $this->line(" - {$table}: {$count} baris dihapus");
        }
        $this->line(' - ticket_tiers reserved_count & sold_count di-reset ke 0');
        $this->line(' - vvip_seats & vip_seats di-reset ke AVAILABLE');
        $this->line(' - families claimed_count di-reset ke 0');

        return self::SUCCESS;
    }
}
