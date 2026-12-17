<?php

namespace App\Services\Fnb;

use App\Enums\FoodOrderStatus;
use App\Enums\PaymentStatus;
use App\Models\BazarVoucher;
use App\Models\Buyer;
use App\Models\Event;
use App\Models\FoodOrder;
use App\Models\FoodOrderItem;
use App\Models\FoodOrderLog;
use App\Models\FoodPaymentBatch;
use App\Models\Hub;
use App\Models\MenuItem;
use App\Models\Payment;
use App\Models\Tenant;
use App\Services\Payment\PaymentFulfillmentService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class FoodCheckoutService
{
    public function createBatchOrder(Event $event, array $data): array
    {
        if (! $event->fb_sales_open) {
            throw ValidationException::withMessages(['items' => 'Pemesanan Bazar F&B saat ini sedang ditutup.']);
        }

        $result = DB::transaction(function () use ($event, $data) {
            $hub = Hub::where('event_id', $event->id)
                ->where('id', $data['hub_id'])
                ->where('is_active', true)
                ->firstOrFail();

            $rawItems = collect($data['items'] ?? [])->filter(fn ($i) => (int) ($i['qty'] ?? 0) > 0);
            if ($rawItems->isEmpty()) {
                throw ValidationException::withMessages(['items' => 'Keranjang belanja F&B masih kosong.']);
            }

            $menuIds = $rawItems->pluck('menu_item_id')->unique()->values();
            $menus = MenuItem::with('tenant')
                ->whereIn('id', $menuIds)
                ->lockForUpdate()
                ->get()
                ->keyBy('id');

            $groupedByTenant = [];
            $grandTotal = 0;

            foreach ($rawItems as $row) {
                $qty = (int) $row['qty'];
                /** @var MenuItem|null $menu */
                $menu = $menus->get((int) $row['menu_item_id']);

                if (! $menu || ! $menu->tenant || ! $menu->tenant->is_active || $menu->tenant->event_id !== $event->id) {
                    throw ValidationException::withMessages(['items' => 'Menu yang dipilih tidak valid.']);
                }
                if (! $menu->tenant->is_open) {
                    throw ValidationException::withMessages(['items' => "Booth {$menu->tenant->name} sedang tutup sementara."]);
                }
                if (! $menu->is_available) {
                    throw ValidationException::withMessages(['items' => "Menu {$menu->name} saat ini sedang habis."]);
                }
                if ($menu->stock_qty !== null && $menu->stock_qty < $qty) {
                    throw ValidationException::withMessages(['items' => "Stok {$menu->name} tersisa {$menu->stock_qty} porsi."]);
                }

                $lineTotal = (int) $menu->price * $qty;
                $grandTotal += $lineTotal;

                $groupedByTenant[$menu->tenant_id][] = [
                    'menu' => $menu,
                    'qty' => $qty,
                    'line_total' => $lineTotal,
                    'notes' => isset($row['notes']) ? trim((string) $row['notes']) : null,
                ];
            }

            $voucher = null;
            $discountAmount = 0;
            $runnerFee = max(0, (int) ($event->fb_runner_fee ?? 0));
            $voucherCode = isset($data['voucher_code']) ? strtoupper(trim((string) $data['voucher_code'])) : '';

            if ($voucherCode !== '') {
                $voucher = BazarVoucher::where('event_id', $event->id)
                    ->where('code', $voucherCode)
                    ->lockForUpdate()
                    ->first();

                if (! $voucher) {
                    throw ValidationException::withMessages(['voucher_code' => 'Kode voucher bazar tidak ditemukan.']);
                }

                if ($voucher->status === 'reserved' && $voucher->used_batch_id) {
                    $prevBatch = FoodPaymentBatch::whereKey($voucher->used_batch_id)->lockForUpdate()->first();
                    if ($prevBatch && $prevBatch->status === 'pending_payment' && $prevBatch->expires_at && $prevBatch->expires_at->isPast()) {
                        $prevBatch->update(['status' => 'expired']);
                        $voucher->update(['status' => 'active', 'used_batch_id' => null]);
                    }
                }

                if ($voucher->status !== 'active') {
                    throw ValidationException::withMessages(['voucher_code' => 'Voucher bazar ini sudah terpakai atau sedang dalam proses pembayaran lain.']);
                }

                $discountAmount = min($grandTotal + $runnerFee, (int) $voucher->amount);
            }

            $basePayable = max(0, $grandTotal + $runnerFee - $discountAmount);
            $qrisFee = $basePayable > 0 ? $event->calculateQrisFee($basePayable) : 0;
            $payableTotal = $basePayable + $qrisFee;

            $buyer = $this->resolveBuyer($data, $hub);
            $expiresAt = now()->addMinutes($event->payment_expiry_minutes ?: 15);

            $batch = FoodPaymentBatch::create([
                'event_id' => $event->id,
                'buyer_id' => $buyer->id,
                'hub_id' => $hub->id,
                'batch_number' => 'FNB-' . now()->format('ymd') . '-' . strtoupper(Str::random(5)),
                'gross_amount' => $grandTotal,
                'voucher_discount_amount' => $discountAmount,
                'runner_fee_amount' => $runnerFee,
                'qris_fee_amount' => $qrisFee,
                'voucher_id' => $voucher?->id,
                'total_amount' => $payableTotal,
                'status' => 'pending_payment',
                'expires_at' => $expiresAt,
            ]);

            if ($voucher) {
                $voucher->update([
                    'status' => $payableTotal === 0 ? 'used' : 'reserved',
                    'used_batch_id' => $batch->id,
                    'used_at' => $payableTotal === 0 ? now() : null,
                ]);
            }

            $commissionPercent = (float) $event->fb_commission_percent;

            foreach ($groupedByTenant as $tenantId => $items) {
                $subtotal = collect($items)->sum('line_total');
                $commissionAmount = (int) round($subtotal * ($commissionPercent / 100));
                $tenantNet = max(0, $subtotal - $commissionAmount);

                $foodOrder = FoodOrder::create([
                    'batch_id' => $batch->id,
                    'event_id' => $event->id,
                    'buyer_id' => $buyer->id,
                    'tenant_id' => $tenantId,
                    'hub_id' => $hub->id,
                    'order_number' => 'ORD-' . strtoupper(Str::random(6)),
                    'pickup_pin' => (string) random_int(1000, 9999),
                    'subtotal_amount' => $subtotal,
                    'commission_percent_snapshot' => $commissionPercent,
                    'commission_amount' => $commissionAmount,
                    'tenant_net_amount' => $tenantNet,
                    'buyer_note' => isset($data['buyer_note']) ? trim((string) $data['buyer_note']) : null,
                    'status' => FoodOrderStatus::PENDING_PAYMENT,
                ]);

                foreach ($items as $entry) {
                    /** @var MenuItem $menu */
                    $menu = $entry['menu'];
                    FoodOrderItem::create([
                        'food_order_id' => $foodOrder->id,
                        'menu_item_id' => $menu->id,
                        'item_name_snapshot' => $menu->name,
                        'unit_price_snapshot' => $menu->price,
                        'qty' => $entry['qty'],
                        'line_total' => $entry['line_total'],
                        'notes' => $entry['notes'],
                    ]);
                }

                FoodOrderLog::create([
                    'food_order_id' => $foodOrder->id,
                    'from_status' => null,
                    'to_status' => FoodOrderStatus::PENDING_PAYMENT->value,
                    'actor_type' => 'buyer',
                    'actor_id' => $buyer->id,
                    'note' => "Order dibuat untuk pengantaran ke {$hub->name}",
                    'created_at' => now(),
                ]);
            }

            $gateway = PaymentFulfillmentService::resolveGateway();
            $payment = Payment::create([
                'payment_code' => 'PAY-' . now()->format('ymd') . '-' . strtoupper(Str::random(6)),
                'payable_type' => FoodPaymentBatch::class,
                'payable_id' => $batch->id,
                'gateway' => $payableTotal === 0 ? 'voucher' : $gateway->gatewayName(),
                'method' => $payableTotal === 0 ? 'voucher' : 'qris',
                'amount' => $payableTotal,
                'qris_fee_amount' => $qrisFee,
                'status' => $payableTotal === 0 ? PaymentStatus::PAID : PaymentStatus::PENDING,
                'paid_at' => $payableTotal === 0 ? now() : null,
                'expires_at' => $expiresAt,
            ]);

            if ($payableTotal > 0) {
                $tenantCount = count($groupedByTenant);
                $charge = $gateway->createQrisCharge($payment, [
                    'description' => "Order Bazar F&B ({$tenantCount} tenant -> {$hub->name}) - GALAKSI",
                ]);

                $payment->update([
                    'external_id' => $charge['external_id'],
                    'qr_string' => $charge['qr_string'],
                    'payment_url' => $charge['payment_url'],
                    'raw_payload' => $charge['raw_payload'],
                ]);
            }

            return [
                'buyer' => $buyer,
                'batch' => $batch,
                'payment' => $payment->fresh(),
                'paid_by_voucher' => $payableTotal === 0,
            ];
        });

        if ($result['paid_by_voucher']) {
            app(FoodOrderWorkflowService::class)->markBatchPaid($result['batch']);
        }

        return $result;
    }

    private function resolveBuyer(array $data, Hub $hub): Buyer
    {
        if (! empty($data['portal_token'])) {
            $buyer = Buyer::where('portal_token', $data['portal_token'])->first();
            if ($buyer) {
                $buyer->update(['default_hub_id' => $hub->id]);

                return $buyer;
            }
        }

        $digits = preg_replace('/\D+/', '', (string) ($data['phone'] ?? '')) ?? '';
        if (str_starts_with($digits, '62')) {
            $digits = '0' . substr($digits, 2);
        }

        $buyer = Buyer::where('phone', $digits)->first();
        if (! $buyer) {
            return Buyer::create([
                'name' => trim((string) $data['name']),
                'phone' => $digits,
                'email' => isset($data['email']) && trim((string) $data['email']) !== '' ? strtolower(trim((string) $data['email'])) : null,
                'portal_token' => bin2hex(random_bytes(24)),
                'default_hub_id' => $hub->id,
            ]);
        }

        $buyer->update([
            'name' => trim((string) $data['name']),
            'default_hub_id' => $hub->id,
        ]);

        return $buyer;
    }
}
