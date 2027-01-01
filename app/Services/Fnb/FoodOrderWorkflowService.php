<?php

namespace App\Services\Fnb;

use App\Enums\FoodOrderStatus;
use App\Models\BazarVoucher;
use App\Models\Buyer;
use App\Models\Event;
use App\Models\FoodOrder;
use App\Models\FoodOrderLog;
use App\Models\FoodPaymentBatch;
use App\Models\MenuItem;
use App\Models\Runner;
use App\Models\Tenant;
use App\Models\User;
use App\Services\Notification\OrderNotificationDispatcher;
use Illuminate\Support\Collection;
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

            if ($locked->runner_id) {
                $this->refreshRunnerAvailabilityIfNotOffline((int) $locked->runner_id);
            }

            $this->logTransition($locked, FoodOrderStatus::WAITING_TENANT->value, FoodOrderStatus::REJECTED_BY_TENANT->value, 'tenant', $tenant->user_id, "Ditolak tenant: {$reason}");

            return $locked->fresh();
        });

        $this->notifier->notifyBuyerRejected($updated);

        return $updated;
    }

    public function tenantMarkReady(FoodOrder $order, Tenant $tenant): FoodOrder
    {
        $assignedRunner = null;

        $updated = DB::transaction(function () use ($order, $tenant, &$assignedRunner) {
            $locked = FoodOrder::whereKey($order->id)->where('tenant_id', $tenant->id)->lockForUpdate()->firstOrFail();
            if ($locked->status !== FoodOrderStatus::PREPARING) {
                throw ValidationException::withMessages(['status' => 'Order harus berstatus Sedang Dibuat sebelum siap dikirim.']);
            }

            $runnerId = $locked->runner_id;
            if (! $runnerId && $locked->batch_id) {
                $runnerId = FoodOrder::where('batch_id', $locked->batch_id)
                    ->whereNotNull('runner_id')
                    ->lockForUpdate()
                    ->value('runner_id');
            }

            if ($runnerId) {
                $assignedRunner = Runner::whereKey($runnerId)->lockForUpdate()->first();
            }

            $autoAssigned = false;
            if (! $assignedRunner) {
                $event = Event::find($locked->event_id);
                if ($event && ($event->fb_runner_dispatch_mode ?? 'open_pool') === 'auto_assign') {
                    $assignedRunner = $this->pickRunnerForAutoAssign($event, $locked->batch_id);
                    $autoAssigned = $assignedRunner !== null;
                }
            }

            if ($assignedRunner) {
                $now = now();
                $locked->update([
                    'runner_id' => $assignedRunner->id,
                    'status' => FoodOrderStatus::CLAIMED_BY_RUNNER,
                    'ready_at' => $now,
                    'claimed_at' => $locked->claimed_at ?: $now,
                ]);

                if ($locked->batch_id && $autoAssigned) {
                    FoodOrder::where('batch_id', $locked->batch_id)
                        ->whereKeyNot($locked->id)
                        ->whereNull('runner_id')
                        ->whereIn('status', [
                            FoodOrderStatus::WAITING_TENANT->value,
                            FoodOrderStatus::PREPARING->value,
                            FoodOrderStatus::READY_FOR_PICKUP->value,
                        ])
                        ->update([
                            'runner_id' => $assignedRunner->id,
                        ]);
                }

                $assignedRunner->update([
                    'availability_status' => 'busy',
                    'last_seen_at' => $now,
                ]);

                $this->logTransition(
                    $locked,
                    FoodOrderStatus::PREPARING->value,
                    FoodOrderStatus::CLAIMED_BY_RUNNER->value,
                    $autoAssigned ? 'system' : 'tenant',
                    $autoAssigned ? null : $tenant->user_id,
                    $autoAssigned
                        ? "Otomatis ditugaskan sistem ke runner {$assignedRunner->code}"
                        : "Pesanan siap & langsung diteruskan ke runner {$assignedRunner->code} (1 transaksi)"
                );

                return $locked->fresh();
            }

            $locked->update([
                'status' => FoodOrderStatus::READY_FOR_PICKUP,
                'ready_at' => now(),
            ]);

            $this->logTransition($locked, FoodOrderStatus::PREPARING->value, FoodOrderStatus::READY_FOR_PICKUP->value, 'tenant', $tenant->user_id, 'Pesanan siap diambil oleh Runner');

            return $locked->fresh();
        });

        if ($assignedRunner) {
            $this->notifier->notifyAssignedRunnerReady($updated, $assignedRunner);
        } else {
            $this->notifier->notifyRunnersReady($updated);
        }

        return $updated;
    }

    public function runnerClaim(FoodOrder $order, Runner $runner): FoodOrder
    {
        if ($order->batch_id) {
            $batch = FoodPaymentBatch::findOrFail($order->batch_id);
            $this->runnerClaimBatch($batch, $runner);

            return $order->fresh();
        }

        $updated = DB::transaction(function () use ($order, $runner) {
            $lockedRunner = Runner::whereKey($runner->id)->lockForUpdate()->firstOrFail();

            $locked = FoodOrder::whereKey($order->id)
                ->where('status', FoodOrderStatus::READY_FOR_PICKUP)
                ->whereNull('runner_id')
                ->lockForUpdate()
                ->first();

            if (! $locked) {
                throw ValidationException::withMessages(['order' => 'Maaf, pesanan ini sudah diambil runner lain.']);
            }

            $this->assertRunnerCanTakeBatch($lockedRunner, $locked->event_id, $locked->batch_id);

            $locked->update([
                'runner_id' => $lockedRunner->id,
                'status' => FoodOrderStatus::CLAIMED_BY_RUNNER,
                'claimed_at' => now(),
            ]);

            $lockedRunner->update([
                'availability_status' => 'busy',
                'last_seen_at' => now(),
            ]);

            $this->logTransition($locked, FoodOrderStatus::READY_FOR_PICKUP->value, FoodOrderStatus::CLAIMED_BY_RUNNER->value, 'runner', $lockedRunner->user_id, "Diambil oleh runner {$lockedRunner->code}");

            return $locked->fresh();
        });

        $this->notifier->broadcastOrder($updated);

        return $updated;
    }

    /**
     * Atomically lock an entire FoodPaymentBatch (including multi-booth sibling orders)
     * to a single runner so 1 transaction = 1 runner & 1x fee.
     *
     * @return Collection<int, FoodOrder>
     */
    public function runnerClaimBatch(FoodPaymentBatch $batch, Runner $runner): Collection
    {
        $updatedOrders = DB::transaction(function () use ($batch, $runner) {
            $lockedRunner = Runner::whereKey($runner->id)->lockForUpdate()->firstOrFail();

            // Lock parent batch row first so simultaneous runner claims serialize cleanly.
            $lockedBatch = FoodPaymentBatch::whereKey($batch->id)->lockForUpdate()->firstOrFail();

            $orders = FoodOrder::where('batch_id', $lockedBatch->id)
                ->orderBy('id')
                ->lockForUpdate()
                ->get();

            $takenByOther = $orders->contains(fn (FoodOrder $o) => $o->runner_id !== null && (int) $o->runner_id !== $lockedRunner->id);
            $readyOrders = $orders->where('status', FoodOrderStatus::READY_FOR_PICKUP);

            if ($takenByOther || $readyOrders->isEmpty()) {
                throw ValidationException::withMessages(['order' => 'Maaf, transaksi pesanan ini sudah diambil runner lain.']);
            }

            $this->assertRunnerCanTakeBatch($lockedRunner, $lockedBatch->event_id, $lockedBatch->id);

            $now = now();
            $changed = collect();

            foreach ($orders as $order) {
                if (in_array($order->status, [
                    FoodOrderStatus::CANCELLED,
                    FoodOrderStatus::REJECTED_BY_TENANT,
                    FoodOrderStatus::ARRIVED_AT_HUB,
                    FoodOrderStatus::COMPLETED,
                ], true)) {
                    continue;
                }

                if ($order->status === FoodOrderStatus::READY_FOR_PICKUP) {
                    $order->update([
                        'runner_id' => $lockedRunner->id,
                        'status' => FoodOrderStatus::CLAIMED_BY_RUNNER,
                        'claimed_at' => $now,
                    ]);
                    $this->logTransition(
                        $order,
                        FoodOrderStatus::READY_FOR_PICKUP->value,
                        FoodOrderStatus::CLAIMED_BY_RUNNER->value,
                        'runner',
                        $lockedRunner->user_id,
                        "Transaksi diambil oleh runner {$lockedRunner->code}"
                    );
                    $changed->push($order->fresh());
                } elseif (in_array($order->status, [FoodOrderStatus::WAITING_TENANT, FoodOrderStatus::PREPARING], true)) {
                    if ((int) $order->runner_id !== $lockedRunner->id) {
                        $order->update(['runner_id' => $lockedRunner->id]);
                        $changed->push($order->fresh());
                    }
                }
            }

            $lockedRunner->update([
                'availability_status' => 'busy',
                'last_seen_at' => $now,
            ]);

            return $changed;
        });

        foreach ($updatedOrders as $updated) {
            $this->notifier->broadcastOrder($updated);
        }

        return $updatedOrders;
    }

    /**
     * @return Collection<int, FoodOrder>
     */
    public function runnerPickupBatch(FoodPaymentBatch $batch, Runner $runner): Collection
    {
        $updatedOrders = DB::transaction(function () use ($batch, $runner) {
            $orders = FoodOrder::where('batch_id', $batch->id)
                ->where('runner_id', $runner->id)
                ->where('status', FoodOrderStatus::CLAIMED_BY_RUNNER)
                ->orderBy('id')
                ->lockForUpdate()
                ->get();

            if ($orders->isEmpty()) {
                throw ValidationException::withMessages(['status' => 'Belum ada booth siap ambil yang diklaim dalam transaksi ini.']);
            }

            $now = now();
            $changed = collect();

            foreach ($orders as $order) {
                $order->update([
                    'status' => FoodOrderStatus::ON_DELIVERY,
                    'picked_up_at' => $now,
                ]);
                $this->logTransition(
                    $order,
                    FoodOrderStatus::CLAIMED_BY_RUNNER->value,
                    FoodOrderStatus::ON_DELIVERY->value,
                    'runner',
                    $runner->user_id,
                    'Runner sudah mengambil makanan di booth & menuju Hub'
                );
                $changed->push($order->fresh());
            }

            return $changed;
        });

        foreach ($updatedOrders as $updated) {
            $this->notifier->broadcastOrder($updated);
        }

        return $updatedOrders;
    }

    /**
     * @return Collection<int, FoodOrder>
     */
    public function runnerArriveBatch(FoodPaymentBatch $batch, Runner $runner): Collection
    {
        $updatedOrders = DB::transaction(function () use ($batch, $runner) {
            $orders = FoodOrder::where('batch_id', $batch->id)
                ->where('runner_id', $runner->id)
                ->whereIn('status', [FoodOrderStatus::CLAIMED_BY_RUNNER, FoodOrderStatus::ON_DELIVERY])
                ->with('event')
                ->orderBy('id')
                ->lockForUpdate()
                ->get();

            if ($orders->isEmpty()) {
                throw ValidationException::withMessages(['status' => 'Tidak ada pengantaran aktif dalam transaksi ini.']);
            }

            $now = now();
            $changed = collect();

            foreach ($orders as $order) {
                $fromStatus = $order->status->value;
                $autoMinutes = (int) ($order->event?->auto_complete_hub_minutes ?: 45);
                $order->update([
                    'status' => FoodOrderStatus::ARRIVED_AT_HUB,
                    'picked_up_at' => $order->picked_up_at ?: $now,
                    'arrived_at_hub_at' => $now,
                    'auto_complete_at' => $now->copy()->addMinutes($autoMinutes),
                ]);
                $this->logTransition(
                    $order,
                    $fromStatus,
                    FoodOrderStatus::ARRIVED_AT_HUB->value,
                    'runner',
                    $runner->user_id,
                    'Runner tiba di Hub dan menyelesaikan pengantaran'
                );
                $changed->push($order->fresh());
            }

            $this->refreshRunnerAvailabilityIfNotOffline($runner->id);

            return $changed;
        });

        foreach ($updatedOrders as $updated) {
            $this->notifier->notifyBuyerArrivedAtHub($updated);
        }

        $this->dispatchPendingReadyBatches($batch->event_id);

        return $updatedOrders;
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

            $this->refreshRunnerAvailabilityIfNotOffline($runner->id);

            $this->logTransition($locked, $fromStatus, FoodOrderStatus::ARRIVED_AT_HUB->value, 'runner', $runner->user_id, 'Runner tiba di Hub dan menyelesaikan pengantaran');

            return $locked->fresh();
        });

        $this->notifier->notifyBuyerArrivedAtHub($updated);
        $this->dispatchPendingReadyBatches($updated->event_id);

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

    public function dispatchPendingReadyBatches(int $eventId): int
    {
        $event = Event::find($eventId);
        if (! $event || ($event->fb_runner_dispatch_mode ?? 'open_pool') !== 'auto_assign') {
            return 0;
        }

        $unassignedReadyBatchIds = FoodOrder::where('event_id', $eventId)
            ->where('status', FoodOrderStatus::READY_FOR_PICKUP)
            ->whereNull('runner_id')
            ->whereNotNull('batch_id')
            ->orderBy('ready_at')
            ->orderBy('id')
            ->pluck('batch_id')
            ->unique()
            ->values();

        $assignedCount = 0;
        foreach ($unassignedReadyBatchIds as $batchId) {
            $notifiedOrders = collect();
            $assignedRunner = null;

            DB::transaction(function () use ($event, $batchId, &$notifiedOrders, &$assignedRunner) {
                $lockedBatch = FoodPaymentBatch::whereKey($batchId)->lockForUpdate()->first();
                if (! $lockedBatch) {
                    return;
                }

                $orders = FoodOrder::where('batch_id', $lockedBatch->id)->orderBy('id')->lockForUpdate()->get();
                $alreadyAssigned = $orders->contains(fn (FoodOrder $o) => $o->runner_id !== null);
                $readyOrders = $orders->where('status', FoodOrderStatus::READY_FOR_PICKUP);

                if ($alreadyAssigned || $readyOrders->isEmpty()) {
                    return;
                }

                $candidate = $this->pickRunnerForAutoAssign($event, $lockedBatch->id);
                if (! $candidate) {
                    return;
                }

                $now = now();
                $assignedRunner = $candidate;

                foreach ($orders as $order) {
                    if (in_array($order->status, [
                        FoodOrderStatus::CANCELLED,
                        FoodOrderStatus::REJECTED_BY_TENANT,
                        FoodOrderStatus::ARRIVED_AT_HUB,
                        FoodOrderStatus::COMPLETED,
                    ], true)) {
                        continue;
                    }

                    if ($order->status === FoodOrderStatus::READY_FOR_PICKUP) {
                        $order->update([
                            'runner_id' => $candidate->id,
                            'status' => FoodOrderStatus::CLAIMED_BY_RUNNER,
                            'claimed_at' => $now,
                        ]);
                        $this->logTransition(
                            $order,
                            FoodOrderStatus::READY_FOR_PICKUP->value,
                            FoodOrderStatus::CLAIMED_BY_RUNNER->value,
                            'system',
                            null,
                            "Otomatis ditugaskan sistem ke runner {$candidate->code}"
                        );
                        $notifiedOrders->push($order->fresh());
                    } elseif (in_array($order->status, [FoodOrderStatus::WAITING_TENANT, FoodOrderStatus::PREPARING], true)) {
                        $order->update(['runner_id' => $candidate->id]);
                    }
                }

                $candidate->update([
                    'availability_status' => 'busy',
                    'last_seen_at' => $now,
                ]);
            });

            if ($assignedRunner && $notifiedOrders->isNotEmpty()) {
                $assignedCount++;
                foreach ($notifiedOrders as $updatedOrder) {
                    $this->notifier->notifyAssignedRunnerReady($updatedOrder, $assignedRunner);
                }
            }
        }

        return $assignedCount;
    }

    public function activeBatchCountForRunner(int $runnerId, ?int $excludeBatchId = null): int
    {
        return (int) FoodOrder::where('runner_id', $runnerId)
            ->whereIn('status', [
                FoodOrderStatus::WAITING_TENANT->value,
                FoodOrderStatus::PREPARING->value,
                FoodOrderStatus::READY_FOR_PICKUP->value,
                FoodOrderStatus::CLAIMED_BY_RUNNER->value,
                FoodOrderStatus::ON_DELIVERY->value,
            ])
            ->when($excludeBatchId !== null, fn ($q) => $q->where('batch_id', '!=', $excludeBatchId))
            ->distinct()
            ->count('batch_id');
    }

    private function assertRunnerCanTakeBatch(Runner $runner, int $eventId, ?int $batchId = null): void
    {
        if ($runner->availability_status === 'offline') {
            throw ValidationException::withMessages([
                'order' => 'Status Anda masih OFFLINE. Aktifkan ONLINE terlebih dahulu untuk mengambil pengantaran.',
            ]);
        }

        $maxActive = (int) (Event::whereKey($eventId)->value('fb_runner_max_active') ?? 2);
        if ($maxActive > 0) {
            $activeCount = $this->activeBatchCountForRunner($runner->id, $batchId);
            if ($activeCount >= $maxActive) {
                throw ValidationException::withMessages([
                    'order' => "Batas maksimal {$maxActive} tugas aktif tercapai. Selesaikan pengantaran terlebih dahulu.",
                ]);
            }
        }
    }

    private function pickRunnerForAutoAssign(Event $event, ?int $batchId = null): ?Runner
    {
        $maxActive = (int) ($event->fb_runner_max_active ?? 2);

        $candidates = Runner::where('event_id', $event->id)
            ->whereIn('availability_status', ['online', 'busy'])
            ->orderBy('id')
            ->lockForUpdate()
            ->get();

        if ($candidates->isEmpty()) {
            return null;
        }

        $scored = $candidates
            ->map(function (Runner $runner) use ($batchId, $maxActive) {
                $activeBatches = $this->activeBatchCountForRunner($runner->id, $batchId);
                if ($maxActive > 0 && $activeBatches >= $maxActive) {
                    return null;
                }

                $totalAssignedBatches = (int) FoodOrder::where('runner_id', $runner->id)
                    ->where('status', '!=', FoodOrderStatus::CANCELLED->value)
                    ->distinct()
                    ->count('batch_id');

                return [
                    'runner' => $runner,
                    'active_batches' => $activeBatches,
                    'total_batches' => $totalAssignedBatches,
                ];
            })
            ->filter()
            ->sort(function (array $a, array $b) {
                if ($a['active_batches'] !== $b['active_batches']) {
                    return $a['active_batches'] <=> $b['active_batches'];
                }
                if ($a['total_batches'] !== $b['total_batches']) {
                    return $a['total_batches'] <=> $b['total_batches'];
                }

                return $a['runner']->id <=> $b['runner']->id;
            })
            ->values();

        return $scored->first()['runner'] ?? null;
    }

    private function refreshRunnerAvailabilityIfNotOffline(int $runnerId): void
    {
        $runner = Runner::whereKey($runnerId)->lockForUpdate()->first();
        if (! $runner || $runner->availability_status === 'offline') {
            return;
        }

        $stillBusy = FoodOrder::where('runner_id', $runner->id)
            ->whereIn('status', [
                FoodOrderStatus::CLAIMED_BY_RUNNER->value,
                FoodOrderStatus::ON_DELIVERY->value,
            ])
            ->exists();

        $runner->update([
            'availability_status' => $stillBusy ? 'busy' : 'online',
            'last_seen_at' => now(),
        ]);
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
