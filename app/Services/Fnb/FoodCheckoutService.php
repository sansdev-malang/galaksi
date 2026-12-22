<?php

namespace App\Services\Fnb;

use App\Enums\FoodOrderStatus;
use App\Enums\PaymentStatus;
use App\Enums\TicketStatus;
use App\Models\BazarVoucher;
use App\Models\Buyer;
use App\Models\Event;
use App\Models\Family;
use App\Models\FoodOrder;
use App\Models\FoodOrderItem;
use App\Models\FoodOrderLog;
use App\Models\FoodPaymentBatch;
use App\Models\Hub;
use App\Models\MenuItem;
use App\Models\Payment;
use App\Models\Tenant;
use App\Models\Ticket;
use App\Models\User;
use App\Services\Payment\PaymentFulfillmentService;
use App\Services\Settings\SiteSettingService;
use App\Support\PhoneNumber;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class FoodCheckoutService
{
    public function releaseExpiredFoodHolds(int $eventId): int
    {
        $expiredIds = FoodPaymentBatch::where('event_id', $eventId)
            ->where('status', 'pending_payment')
            ->whereNotNull('expires_at')
            ->where('expires_at', '<=', now())
            ->pluck('id');

        $released = 0;
        foreach ($expiredIds as $batchId) {
            if ($this->cancelBatchById((int) $batchId, 'expired', 'Pembayaran melewati batas waktu — stok menu dikembalikan otomatis.')) {
                $released++;
            }
        }

        return $released;
    }

    public function cancelBatch(FoodPaymentBatch $batch, string $batchStatus = 'cancelled', string $reason = 'Pembayaran dibatalkan — stok menu dikembalikan.'): void
    {
        $this->cancelBatchById($batch->id, $batchStatus, $reason);
    }

    private function cancelBatchById(int $batchId, string $batchStatus, string $reason): bool
    {
        return DB::transaction(function () use ($batchId, $batchStatus, $reason) {
            /** @var FoodPaymentBatch|null $lockedBatch */
            $lockedBatch = FoodPaymentBatch::whereKey($batchId)->lockForUpdate()->first();
            if (! $lockedBatch || $lockedBatch->status !== 'pending_payment') {
                return false;
            }

            if ($lockedBatch->voucher_id) {
                BazarVoucher::whereKey($lockedBatch->voucher_id)
                    ->where('status', 'reserved')
                    ->update([
                        'status' => 'active',
                        'used_batch_id' => null,
                    ]);
            }

            Payment::where('payable_type', FoodPaymentBatch::class)
                ->where('payable_id', $lockedBatch->id)
                ->where('status', PaymentStatus::PENDING->value)
                ->update([
                    'status' => $batchStatus === 'expired'
                        ? PaymentStatus::EXPIRED->value
                        : PaymentStatus::CANCELLED->value,
                ]);

            $orders = FoodOrder::where('batch_id', $lockedBatch->id)
                ->with('items')
                ->orderBy('id')
                ->lockForUpdate()
                ->get();

            $qtyToRelease = [];
            foreach ($orders as $order) {
                if ($order->status !== FoodOrderStatus::PENDING_PAYMENT) {
                    continue;
                }
                foreach ($order->items as $item) {
                    $qtyToRelease[$item->menu_item_id] = ($qtyToRelease[$item->menu_item_id] ?? 0) + (int) $item->qty;
                }
            }

            if ($qtyToRelease !== []) {
                $menuIds = collect(array_keys($qtyToRelease))->sort()->values();
                $lockedMenus = MenuItem::whereIn('id', $menuIds)
                    ->orderBy('id')
                    ->lockForUpdate()
                    ->get()
                    ->keyBy('id');

                foreach ($qtyToRelease as $menuId => $qty) {
                    /** @var MenuItem|null $menu */
                    $menu = $lockedMenus->get($menuId);
                    if ($menu && $menu->stock_qty !== null) {
                        $menu->update([
                            'reserved_qty' => max(0, (int) $menu->reserved_qty - (int) $qty),
                        ]);
                    }
                }
            }

            foreach ($orders as $order) {
                if ($order->status !== FoodOrderStatus::PENDING_PAYMENT) {
                    continue;
                }
                $order->update(['status' => FoodOrderStatus::CANCELLED]);
                FoodOrderLog::create([
                    'food_order_id' => $order->id,
                    'from_status' => FoodOrderStatus::PENDING_PAYMENT->value,
                    'to_status' => FoodOrderStatus::CANCELLED->value,
                    'actor_type' => 'system',
                    'actor_id' => null,
                    'note' => $reason,
                    'created_at' => now(),
                ]);
            }

            $lockedBatch->update(['status' => $batchStatus]);

            return true;
        });
    }

    /**
     * Evaluate whether a visitor can place Bazar F&B orders right now.
     *
     * @return array{
     *     can_order: bool,
     *     require_checkin: bool,
     *     sales_open: bool,
     *     has_ticket: bool,
     *     has_checked_in: bool,
     *     reason: 'open'|'sales_closed'|'guest'|'no_ticket'|'not_checked_in',
     *     message: string
     * }
     */
    public function resolveOrderEligibility(
        Event $event,
        ?User $user = null,
        ?Buyer $buyer = null,
        ?Family $family = null
    ): array {
        $requireCheckin = (bool) ($event->fb_require_checkin ?? true);

        if (! $event->fb_sales_open) {
            return [
                'can_order' => false,
                'require_checkin' => $requireCheckin,
                'sales_open' => false,
                'has_ticket' => false,
                'has_checked_in' => false,
                'reason' => 'sales_closed',
                'message' => 'Pemesanan Bazar F&B saat ini sedang ditutup oleh panitia.',
            ];
        }

        if (! $requireCheckin) {
            return [
                'can_order' => true,
                'require_checkin' => false,
                'sales_open' => true,
                'has_ticket' => false,
                'has_checked_in' => false,
                'reason' => 'open',
                'message' => '',
            ];
        }

        if ($user && ! $family) {
            $family = $user->linkedFamilyForEvent($event->id);
        }

        if ($user && ! $buyer) {
            $email = strtolower(trim((string) $user->email));
            $phone = PhoneNumber::normalize($user->phone);
            $buyer = ($email !== '' ? Buyer::where('email', $email)->first() : null)
                ?? ($phone !== '' ? Buyer::whereIn('phone', PhoneNumber::candidates($phone))->first() : null);
        }

        if (! $buyer && $family) {
            if ($family->buyer_id) {
                $buyer = Buyer::find($family->buyer_id);
            }
            if (! $buyer && $family->phone) {
                $buyer = Buyer::whereIn('phone', PhoneNumber::candidates($family->phone))->first();
            }
        }

        if (! $user && ! $buyer && ! $family) {
            return [
                'can_order' => false,
                'require_checkin' => true,
                'sales_open' => true,
                'has_ticket' => false,
                'has_checked_in' => false,
                'reason' => 'guest',
                'message' => 'Masuk ke akun Anda dan selesaikan check-in e-Ticket di gerbang acara untuk memesan menu Bazar F&B.',
            ];
        }

        $ticketQuery = Ticket::where('event_id', $event->id)
            ->where(function ($q) use ($buyer, $family) {
                $hasCondition = false;
                if ($buyer) {
                    $q->orWhere('buyer_id', $buyer->id);
                    $hasCondition = true;
                }
                if ($family) {
                    $q->orWhere('family_id', $family->id);
                    $hasCondition = true;
                }
                if (! $hasCondition) {
                    $q->whereRaw('1 = 0');
                }
            });

        $hasCheckedIn = (clone $ticketQuery)
            ->where('status', TicketStatus::CHECKED_IN->value)
            ->exists();

        if ($hasCheckedIn) {
            return [
                'can_order' => true,
                'require_checkin' => true,
                'sales_open' => true,
                'has_ticket' => true,
                'has_checked_in' => true,
                'reason' => 'open',
                'message' => '',
            ];
        }

        $hasTicket = (clone $ticketQuery)
            ->whereIn('status', [TicketStatus::ACTIVE->value, TicketStatus::CHECKED_IN->value])
            ->exists();

        if ($hasTicket) {
            return [
                'can_order' => false,
                'require_checkin' => true,
                'sales_open' => true,
                'has_ticket' => true,
                'has_checked_in' => false,
                'reason' => 'not_checked_in',
                'message' => 'Pemesanan Bazar F&B dibuka setelah e-Ticket Anda berstatus Check-in di gerbang masuk acara.',
            ];
        }

        return [
            'can_order' => false,
            'require_checkin' => true,
            'sales_open' => true,
            'has_ticket' => false,
            'has_checked_in' => false,
            'reason' => 'no_ticket',
            'message' => 'Khusus peserta yang sudah check-in. Pesan atau klaim e-Ticket terlebih dahulu lalu lakukan check-in di lokasi acara.',
        ];
    }

    public function createBatchOrder(Event $event, array $data): array
    {
        if (! $event->fb_sales_open) {
            throw ValidationException::withMessages(['items' => 'Pemesanan Bazar F&B saat ini sedang ditutup.']);
        }

        // Release any stale pending checkouts first so their stock returns cleanly.
        $this->releaseExpiredFoodHolds($event->id);

        $result = DB::transaction(function () use ($event, $data) {
            $hub = Hub::where('event_id', $event->id)
                ->where('id', $data['hub_id'])
                ->where('is_active', true)
                ->firstOrFail();

            $rawItems = collect($data['items'] ?? [])->filter(fn ($i) => (int) ($i['qty'] ?? 0) > 0);
            if ($rawItems->isEmpty()) {
                throw ValidationException::withMessages(['items' => 'Keranjang belanja F&B masih kosong.']);
            }

            $menuIds = $rawItems->pluck('menu_item_id')->map(fn ($id) => (int) $id)->unique()->sort()->values();
            $menus = MenuItem::whereIn('id', $menuIds)
                ->orderBy('id')
                ->lockForUpdate()
                ->get()
                ->keyBy('id');

            $tenantIds = $menus->pluck('tenant_id')->filter()->unique()->sort()->values();
            $lockedTenants = Tenant::whereIn('id', $tenantIds)
                ->orderBy('id')
                ->lockForUpdate()
                ->get()
                ->keyBy('id');

            // Aggregate quantities per menu_item_id so split duplicate lines cannot bypass stock checks.
            $requestedQtyByMenu = [];
            foreach ($rawItems as $row) {
                $mid = (int) $row['menu_item_id'];
                $requestedQtyByMenu[$mid] = ($requestedQtyByMenu[$mid] ?? 0) + (int) $row['qty'];
            }

            foreach ($requestedQtyByMenu as $mid => $totalQty) {
                /** @var MenuItem|null $menu */
                $menu = $menus->get($mid);
                /** @var Tenant|null $tenant */
                $tenant = $menu ? $lockedTenants->get($menu->tenant_id) : null;

                if (! $menu || ! $tenant || ! $tenant->is_active || $tenant->event_id !== $event->id) {
                    throw ValidationException::withMessages(['items' => 'Menu yang dipilih tidak valid.']);
                }
                if (! $tenant->is_open) {
                    throw ValidationException::withMessages(['items' => "Booth {$tenant->name} sedang tutup sementara."]);
                }
                if (! $menu->is_available) {
                    throw ValidationException::withMessages(['items' => "Menu {$menu->name} saat ini sedang habis."]);
                }

                $available = $menu->availableStock();
                if ($available !== null && $available <= 0) {
                    throw ValidationException::withMessages(['items' => "Stok {$menu->name} sudah habis atau sedang diproses pada checkout pembeli lain."]);
                }
                if ($available !== null && $available < $totalQty) {
                    throw ValidationException::withMessages(['items' => "Stok {$menu->name} tersisa {$available} porsi."]);
                }
            }

            // Atomically reserve stock before payment creation to prevent overselling under concurrent requests.
            foreach ($requestedQtyByMenu as $mid => $totalQty) {
                /** @var MenuItem $menu */
                $menu = $menus->get($mid);
                if ($menu->stock_qty !== null) {
                    $menu->increment('reserved_qty', $totalQty);
                }
            }

            $groupedByTenant = [];
            $grandTotal = 0;

            foreach ($rawItems as $row) {
                $qty = (int) $row['qty'];
                /** @var MenuItem $menu */
                $menu = $menus->get((int) $row['menu_item_id']);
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
            $siteSettings = app(SiteSettingService::class);
            $selection = $basePayable > 0
                ? $siteSettings->resolvePaymentSelection('bazar', $data['payment_method'] ?? null, $data['payment_channel'] ?? null)
                : ['method_type' => 'voucher', 'method' => 'voucher', 'channel' => null, 'channel_label' => 'Voucher'];
            $serviceFee = $basePayable > 0
                ? $siteSettings->calculateServiceFee($event, $basePayable, $selection['method_type'])
                : 0;
            $payableTotal = $basePayable + $serviceFee;

            $buyer = $this->resolveBuyer($data, $hub);

            $activePendingBatches = FoodPaymentBatch::where('event_id', $event->id)
                ->where('buyer_id', $buyer->id)
                ->where('status', 'pending_payment')
                ->where(fn ($q) => $q->whereNull('expires_at')->orWhere('expires_at', '>', now()))
                ->count();

            if ($activePendingBatches >= 3) {
                throw ValidationException::withMessages([
                    'items' => 'Anda masih memiliki 3 pesanan bazar yang menunggu pembayaran. Selesaikan pembayaran yang aktif terlebih dahulu.',
                ]);
            }

            $expiresAt = now()->addMinutes($event->payment_expiry_minutes ?: 15);

            $batch = FoodPaymentBatch::create([
                'event_id' => $event->id,
                'buyer_id' => $buyer->id,
                'hub_id' => $hub->id,
                'batch_number' => 'FNB-'.now()->format('ymd').'-'.strtoupper(Str::random(5)),
                'gross_amount' => $grandTotal,
                'voucher_discount_amount' => $discountAmount,
                'runner_fee_amount' => $runnerFee,
                'qris_fee_amount' => $serviceFee,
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
                    'order_number' => 'ORD-'.strtoupper(Str::random(6)),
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
                'payment_code' => 'PAY-'.now()->format('ymd').'-'.strtoupper(Str::random(6)),
                'payable_type' => FoodPaymentBatch::class,
                'payable_id' => $batch->id,
                'gateway' => $payableTotal === 0 ? 'voucher' : $gateway->gatewayName(),
                'method' => $payableTotal === 0 ? 'voucher' : $selection['method'],
                'amount' => $payableTotal,
                'qris_fee_amount' => $serviceFee,
                'status' => $payableTotal === 0 ? PaymentStatus::PAID : PaymentStatus::PENDING,
                'paid_at' => $payableTotal === 0 ? now() : null,
                'expires_at' => $expiresAt,
            ]);

            if ($payableTotal > 0) {
                $tenantCount = count($groupedByTenant);
                PaymentFulfillmentService::initializeGatewayCharge($gateway, $payment, [
                    'description' => "Order Bazar F&B ({$tenantCount} tenant -> {$hub->name}) - GALAKSI",
                    'customer_name' => $buyer->name,
                    'customer_phone' => $buyer->phone,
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

        $digits = PhoneNumber::normalize((string) ($data['phone'] ?? ''));

        $buyer = Buyer::whereIn('phone', PhoneNumber::candidates($digits))->first();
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
