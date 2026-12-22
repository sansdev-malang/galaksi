<?php

namespace App\Services\Fnb;

use App\Enums\FoodOrderStatus;
use App\Models\BazarVoucher;
use App\Models\Buyer;
use App\Models\FoodOrder;
use App\Models\FoodOrderLog;
use App\Models\FoodPaymentBatch;
use App\Models\MenuItem;
use App\Models\Runner;
use App\Models\Tenant;
use App\Models\User;
use App\Services\Notification\OrderNotificationDispatcher;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class FoodOrderWorkflowService
{
    public function __construct(
        private readonly OrderNotificationDispatcher $notifier,
    ) {}

    public function markBatchPaid(FoodPaymentBatch $batch): void
    {
        $ordersToNotify = [];

        DB::transaction(function () use ($batch, &$ordersToNotify) {
            $lockedBatch = FoodPaymentBatch::whereKey($batch->id)->lockForUpdate()->firstOrFail();
            if ($lockedBatch->status === 'paid') {
                return;
            }

            $wasPendingReservation = $lockedBatch->status === 'pending_payment';

            $lockedBatch->update([
                'status' => 'paid',
                'paid_at' => now(),
            ]);

            if ($lockedBatch->voucher_id) {
                BazarVoucher::whereKey($lockedBatch->voucher_id)
                    ->where('status', '!=', 'used')
                    ->update([
                        'status' => 'used',
                        'used_at' => now(),
                    ]);
            }

            $orders = FoodOrder::where('batch_id', $lockedBatch->id)->with('items')->orderBy('id')->lockForUpdate()->get();
            $targetMenuIds = $orders
                ->flatMap(fn (FoodOrder $o) => $o->items->pluck('menu_item_id'))
                ->unique()
                ->sort()
                ->values();

            $lockedMenus = $targetMenuIds->isNotEmpty()
                ? MenuItem::whereIn('id', $targetMenuIds)->orderBy('id')->lockForUpdate()->get()->keyBy('id')
                : collect();

            foreach ($orders as $order) {
                if (! in_array($order->status, [FoodOrderStatus::PENDING_PAYMENT, FoodOrderStatus::CANCELLED], true)) {
                    continue;
                }

                $previousStatus = $order->status;

                foreach ($order->items as $item) {
                    /** @var MenuItem|null $menu */
                    $menu = $lockedMenus->get($item->menu_item_id);
                    if ($menu && $menu->stock_qty !== null) {
                        $newStock = max(0, (int) $menu->stock_qty - (int) $item->qty);
                        $newReserved = $wasPendingReservation
                            ? max(0, (int) $menu->reserved_qty - (int) $item->qty)
                            : (int) $menu->reserved_qty;

                        $menu->update([
                            'stock_qty' => $newStock,
                            'reserved_qty' => $newReserved,
                            'is_available' => $newStock > 0 ? $menu->is_available : false,
                        ]);
                    }
                }

                $order->update([
                    'status' => FoodOrderStatus::WAITING_TENANT,
                    'paid_at' => now(),
                ]);

                $this->logTransition($order, $previousStatus->value, FoodOrderStatus::WAITING_TENANT->value, 'system', null, 'Pembayaran lunas, diteruskan ke tenant');
                $ordersToNotify[] = $order->fresh();
            }
        });

        foreach ($ordersToNotify as $order) {
            $this->notifier->notifyTenantNewOrder($order);
        }
    }

    public function tenantConfirm(FoodOrder $order, Tenant $tenant): FoodOrder
    {
        $updated = DB::transaction(function () use ($order, $tenant) {
            $locked = FoodOrder::whereKey($order->id)->where('tenant_id', $tenant->id)->lockForUpdate()->firstOrFail();
            if ($locked->status !== FoodOrderStatus::WAITING_TENANT) {
                throw ValidationException::withMessages(['status' => 'Order tidak dalam status menunggu konfirmasi tenant.']);
            }

            $locked->update([
                'status' => FoodOrderStatus::PREPARING,
                'confirmed_at' => now(),
            ]);

            $this->logTransition($locked, FoodOrderStatus::WAITING_TENANT->value, FoodOrderStatus::PREPARING->value, 'tenant', $tenant->user_id, 'Tenant konfirmasi pesanan dan mulai membuat');

            return $locked->fresh();
        });

        $this->notifier->broadcastOrder($updated);

        return $updated;
    }

    public function tenantReject(FoodOrder $order, Tenant $tenant, string $reason): FoodOrder
    {
        $updated = DB::transaction(function () use ($order, $tenant, $reason) {
            $locked = FoodOrder::whereKey($order->id)->where('tenant_id', $tenant->id)->with('items')->lockForUpdate()->firstOrFail();
            if ($locked->status !== FoodOrderStatus::WAITING_TENANT) {
                throw ValidationException::withMessages(['status' => 'Hanya order baru yang dapat ditolak.']);
            }

            foreach ($locked->items as $item) {
                $menu = MenuItem::whereKey($item->menu_item_id)->lockForUpdate()->first();
                if ($menu && $menu->stock_qty !== null) {
                    $menu->update([
                        'stock_qty' => (int) $menu->stock_qty + (int) $item->qty,
                        'is_available' => true,
                    ]);
                }
            }

            $locked->update([
                'status' => FoodOrderStatus::REJECTED_BY_TENANT,
                'rejection_reason' => trim($reason),
                'rejected_at' => now(),
            ]);

            $this->logTransition($locked, FoodOrderStatus::WAITING_TENANT->value, FoodOrderStatus::REJECTED_BY_TENANT->value, 'tenant', $tenant->user_id, "Ditolak tenant: {$reason}");

            return $locked->fresh();
        });

        $this->notifier->notifyBuyerRejected($updated);

        return $updated;
    }

    public function tenantMarkReady(FoodOrder $order, Tenant $tenant): FoodOrder
    {
        $updated = DB::transaction(function () use ($order, $tenant) {
            $locked = FoodOrder::whereKey($order->id)->where('tenant_id', $tenant->id)->lockForUpdate()->firstOrFail();
            if ($locked->status !== FoodOrderStatus::PREPARING) {
                throw ValidationException::withMessages(['status' => 'Order harus berstatus Sedang Dibuat sebelum siap dikirim.']);
            }

            $locked->update([
                'status' => FoodOrderStatus::READY_FOR_PICKUP,
                'ready_at' => now(),
            ]);

            $this->logTransition($locked, FoodOrderStatus::PREPARING->value, FoodOrderStatus::READY_FOR_PICKUP->value, 'tenant', $tenant->user_id, 'Pesanan siap diambil oleh Runner');

            return $locked->fresh();
        });

        $this->notifier->notifyRunnersReady($updated);

        return $updated;
    }

    public function runnerClaim(FoodOrder $order, Runner $runner): FoodOrder
    {
        $updated = DB::transaction(function () use ($order, $runner) {
            // Atomic claim prevents two runners grabbing the same order simultaneously.
            $locked = FoodOrder::whereKey($order->id)
                ->where('status', FoodOrderStatus::READY_FOR_PICKUP)
                ->whereNull('runner_id')
                ->lockForUpdate()
                ->first();

            if (! $locked) {
                throw ValidationException::withMessages(['order' => 'Maaf, pesanan ini sudah diambil runner lain.']);
            }

            $locked->update([
                'runner_id' => $runner->id,
                'status' => FoodOrderStatus::CLAIMED_BY_RUNNER,
                'claimed_at' => now(),
            ]);

            $runner->update([
                'availability_status' => 'busy',
                'last_seen_at' => now(),
            ]);

            $this->logTransition($locked, FoodOrderStatus::READY_FOR_PICKUP->value, FoodOrderStatus::CLAIMED_BY_RUNNER->value, 'runner', $runner->user_id, "Diambil oleh runner {$runner->code}");

            return $locked->fresh();
        });

        $this->notifier->broadcastOrder($updated);

        return $updated;
    }

    public function runnerPickedUp(FoodOrder $order, Runner $runner): FoodOrder
    {
        $updated = DB::transaction(function () use ($order, $runner) {
            $locked = FoodOrder::whereKey($order->id)->where('runner_id', $runner->id)->lockForUpdate()->firstOrFail();
            if ($locked->status !== FoodOrderStatus::CLAIMED_BY_RUNNER) {
                throw ValidationException::withMessages(['status' => 'Order belum di-claim oleh runner ini.']);
            }

            $locked->update([
                'status' => FoodOrderStatus::ON_DELIVERY,
                'picked_up_at' => now(),
            ]);

            $this->logTransition($locked, FoodOrderStatus::CLAIMED_BY_RUNNER->value, FoodOrderStatus::ON_DELIVERY->value, 'runner', $runner->user_id, 'Runner sudah mengambil makanan di booth & menuju Hub');

            return $locked->fresh();
        });

        $this->notifier->broadcastOrder($updated);

        return $updated;
    }

    public function runnerArrivedAtHub(FoodOrder $order, Runner $runner): FoodOrder
    {
        $updated = DB::transaction(function () use ($order, $runner) {
            $locked = FoodOrder::whereKey($order->id)
                ->where('runner_id', $runner->id)
                ->with('event')
                ->lockForUpdate()
                ->firstOrFail();

            if (! in_array($locked->status, [FoodOrderStatus::CLAIMED_BY_RUNNER, FoodOrderStatus::ON_DELIVERY], true)) {
                throw ValidationException::withMessages(['status' => 'Order tidak sedang dalam pengantaran runner.']);
            }

            $fromStatus = $locked->status->value;
            $autoMinutes = (int) ($locked->event?->auto_complete_hub_minutes ?: 45);

            $locked->update([
                'status' => FoodOrderStatus::ARRIVED_AT_HUB,
                'picked_up_at' => $locked->picked_up_at ?: now(),
                'arrived_at_hub_at' => now(),
                'auto_complete_at' => now()->addMinutes($autoMinutes),
            ]);

            $stillBusy = FoodOrder::where('runner_id', $runner->id)
                ->whereIn('status', [FoodOrderStatus::CLAIMED_BY_RUNNER, FoodOrderStatus::ON_DELIVERY])
                ->exists();

            if (! $stillBusy) {
                $runner->update([
                    'availability_status' => 'online',
                    'last_seen_at' => now(),
                ]);
            }

            $this->logTransition($locked, $fromStatus, FoodOrderStatus::ARRIVED_AT_HUB->value, 'runner', $runner->user_id, 'Runner tiba di Hub dan menyelesaikan pengantaran');

            return $locked->fresh();
        });

        $this->notifier->notifyBuyerArrivedAtHub($updated);

        return $updated;
    }

    public function buyerComplete(FoodOrder $order, Buyer $buyer): FoodOrder
    {
        $updated = DB::transaction(function () use ($order, $buyer) {
            $locked = FoodOrder::whereKey($order->id)->where('buyer_id', $buyer->id)->lockForUpdate()->firstOrFail();
            if ($locked->status === FoodOrderStatus::COMPLETED) {
                return $locked;
            }
            if ($locked->status !== FoodOrderStatus::ARRIVED_AT_HUB) {
                throw ValidationException::withMessages(['status' => 'Pesanan hanya bisa dikonfirmasi selesai setelah tiba di Hub.']);
            }

            $locked->update([
                'status' => FoodOrderStatus::COMPLETED,
                'completed_at' => now(),
            ]);

            $this->logTransition($locked, FoodOrderStatus::ARRIVED_AT_HUB->value, FoodOrderStatus::COMPLETED->value, 'buyer', $buyer->id, 'Pembeli mengonfirmasi pesanan diterima & selesai');

            return $locked->fresh();
        });

        $this->notifier->broadcastOrder($updated);

        return $updated;
    }

    public function hubHandover(FoodOrder $order, User $officer, ?string $pickupPin = null): FoodOrder
    {
        $updated = DB::transaction(function () use ($order, $officer, $pickupPin) {
            $locked = FoodOrder::whereKey($order->id)->lockForUpdate()->firstOrFail();
            if ($locked->status === FoodOrderStatus::COMPLETED) {
                return $locked;
            }
            if ($locked->status !== FoodOrderStatus::ARRIVED_AT_HUB) {
                throw ValidationException::withMessages(['status' => 'Pesanan hanya dapat diserahterimakan di Hub setelah berstatus Tiba di Hub.']);
            }

            if ($pickupPin !== null && trim($pickupPin) !== '' && trim($pickupPin) !== (string) $locked->pickup_pin) {
                throw ValidationException::withMessages(['pickup_pin' => 'PIN pengambilan tidak sesuai dengan pesanan ini.']);
            }

            $locked->update([
                'status' => FoodOrderStatus::COMPLETED,
                'completed_at' => now(),
            ]);

            $this->logTransition(
                $locked,
                FoodOrderStatus::ARRIVED_AT_HUB->value,
                FoodOrderStatus::COMPLETED->value,
                'hub_officer',
                $officer->id,
                "Diserahkan ke pembeli di Hub oleh {$officer->name}"
            );

            return $locked->fresh();
        });

        $this->notifier->broadcastOrder($updated);

        return $updated;
    }

    public function autoCompleteExpired(): int
    {
        $dueOrders = FoodOrder::where('status', FoodOrderStatus::ARRIVED_AT_HUB)
            ->whereNotNull('auto_complete_at')
            ->where('auto_complete_at', '<=', now())
            ->get();

        $count = 0;
        foreach ($dueOrders as $order) {
            DB::transaction(function () use ($order, &$count) {
                $locked = FoodOrder::whereKey($order->id)->lockForUpdate()->first();
                if (! $locked || $locked->status !== FoodOrderStatus::ARRIVED_AT_HUB) {
                    return;
                }
                $locked->update([
                    'status' => FoodOrderStatus::COMPLETED,
                    'completed_at' => now(),
                ]);
                $this->logTransition($locked, FoodOrderStatus::ARRIVED_AT_HUB->value, FoodOrderStatus::COMPLETED->value, 'system', null, 'Auto-complete otomatis oleh sistem setelah batas waktu hub');
                $count++;
            });
            $this->notifier->broadcastOrder($order->fresh());
        }

        return $count;
    }

    private function logTransition(FoodOrder $order, ?string $from, string $to, string $actorType, ?int $actorId, string $note): void
    {
        FoodOrderLog::create([
            'food_order_id' => $order->id,
            'from_status' => $from,
            'to_status' => $to,
            'actor_type' => $actorType,
            'actor_id' => $actorId,
            'note' => $note,
            'created_at' => now(),
        ]);
    }
}
