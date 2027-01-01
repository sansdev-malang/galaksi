<?php

namespace App\Http\Controllers;

use App\Enums\FoodOrderStatus;
use App\Models\Event;
use App\Models\FoodOrder;
use App\Models\FoodPaymentBatch;
use App\Models\Runner;
use App\Services\Fnb\FoodOrderWorkflowService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Inertia\Inertia;
use Inertia\Response;

class RunnerPortalController extends Controller
{
    public function index(Request $request): Response
    {
        $runner = $this->resolveRunner($request);
        $event = Event::where('is_active', true)->firstOrFail();

        $isOffline = ! $runner || $runner->availability_status === 'offline';

        $readyCandidateOrders = $isOffline
            ? collect()
            : FoodOrder::where('event_id', $event->id)
                ->where('status', FoodOrderStatus::READY_FOR_PICKUP)
                ->whereNull('runner_id')
                ->with(['batch:id,batch_number,runner_fee_amount', 'tenant:id,name,booth_number', 'hub:id,name,zone_note', 'buyer:id,name,phone', 'items'])
                ->orderBy('ready_at')
                ->get();

        $availableBatchIds = $readyCandidateOrders->pluck('batch_id')->filter()->unique()->values();
        $availableBatchOrdersByBatch = $availableBatchIds->isNotEmpty()
            ? FoodOrder::whereIn('batch_id', $availableBatchIds)
                ->where('status', '!=', FoodOrderStatus::CANCELLED->value)
                ->with(['batch:id,batch_number,runner_fee_amount', 'tenant:id,name,booth_number', 'hub:id,name,zone_note', 'buyer:id,name,phone', 'items'])
                ->orderBy('id')
                ->get()
                ->groupBy('batch_id')
            : collect();

        $availableBatches = $availableBatchIds
            ->map(function (int $batchId) use ($availableBatchOrdersByBatch) {
                $orders = $availableBatchOrdersByBatch->get($batchId, collect());
                if ($orders->isEmpty()) {
                    return null;
                }
                // Hide if any sibling order was already assigned to a runner
                if ($orders->contains(fn (FoodOrder $o) => $o->runner_id !== null)) {
                    return null;
                }

                return $this->formatBatchGroup($orders);
            })
            ->filter()
            ->values();

        $runnerOrders = $runner
            ? FoodOrder::where('event_id', $event->id)
                ->where('runner_id', $runner->id)
                ->where('status', '!=', FoodOrderStatus::CANCELLED->value)
                ->with(['batch:id,batch_number,runner_fee_amount', 'tenant:id,name,booth_number', 'hub:id,name,zone_note', 'buyer:id,name,phone', 'items'])
                ->orderBy('id')
                ->get()
            : collect();

        $runnerOrdersByBatch = $runnerOrders->groupBy('batch_id');

        $myActiveBatches = collect();
        $historyBatches = collect();
        $completedBatchIds = collect();

        foreach ($runnerOrdersByBatch as $batchId => $orders) {
            $nonRejected = $orders->reject(fn (FoodOrder $o) => $o->status === FoodOrderStatus::REJECTED_BY_TENANT);
            if ($nonRejected->isEmpty()) {
                continue;
            }

            $hasStillOpen = $nonRejected->contains(fn (FoodOrder $o) => in_array($o->status, [
                FoodOrderStatus::WAITING_TENANT,
                FoodOrderStatus::PREPARING,
                FoodOrderStatus::READY_FOR_PICKUP,
                FoodOrderStatus::CLAIMED_BY_RUNNER,
                FoodOrderStatus::ON_DELIVERY,
            ], true));

            if ($hasStillOpen) {
                $myActiveBatches->push($this->formatBatchGroup($orders));
            } else {
                $hasDelivered = $nonRejected->contains(fn (FoodOrder $o) => in_array($o->status, [
                    FoodOrderStatus::ARRIVED_AT_HUB,
                    FoodOrderStatus::COMPLETED,
                ], true));

                if ($hasDelivered) {
                    $completedBatchIds->push($batchId);
                    $historyBatches->push($this->formatBatchGroup($orders));
                }
            }
        }

        $myActiveBatches = $myActiveBatches
            ->sortByDesc(fn (array $b) => $b['claimed_timestamp'] ?? 0)
            ->values();

        $historyBatches = $historyBatches
            ->sortByDesc(fn (array $b) => $b['arrived_timestamp'] ?? 0)
            ->take(25)
            ->values();

        $availableOrders = $readyCandidateOrders->map(fn (FoodOrder $o) => $this->formatOrder($o))->values();
        $myActiveOrders = $runnerOrders
            ->whereIn('status', [FoodOrderStatus::CLAIMED_BY_RUNNER, FoodOrderStatus::ON_DELIVERY])
            ->sortByDesc('claimed_at')
            ->values()
            ->map(fn (FoodOrder $o) => $this->formatOrder($o));
        $historyOrders = $runnerOrders
            ->whereIn('status', [FoodOrderStatus::ARRIVED_AT_HUB, FoodOrderStatus::COMPLETED])
            ->sortByDesc('arrived_at_hub_at')
            ->take(25)
            ->values()
            ->map(fn (FoodOrder $o) => $this->formatOrder($o));

        $estimatedEarnings = $completedBatchIds->isNotEmpty()
            ? (int) FoodPaymentBatch::whereIn('id', $completedBatchIds)->sum('runner_fee_amount')
            : 0;

        $allRunners = $request->user()->isAdmin()
            ? Runner::with('user:id,name')->orderBy('id')->get()->map(fn (Runner $r) => [
                'id' => $r->id,
                'code' => $r->code,
                'name' => $r->user?->name ?? $r->code,
                'availability_status' => $r->availability_status,
            ])
            : collect();

        return Inertia::render('runner/Index', [
            'event' => [
                'id' => $event->id,
                'name' => $event->name,
                'fb_runner_fee' => (int) ($event->fb_runner_fee ?? 0),
                'fb_runner_dispatch_mode' => $event->fb_runner_dispatch_mode ?: 'open_pool',
                'fb_runner_max_active' => (int) ($event->fb_runner_max_active ?? 2),
            ],
            'runner' => $runner ? [
                'id' => $runner->id,
                'code' => $runner->code,
                'name' => $runner->user?->name ?? $request->user()->name,
                'zone_note' => $runner->zone_note,
                'availability_status' => $runner->availability_status,
            ] : null,
            'allRunners' => $allRunners,
            'stats' => [
                'available_count' => $availableBatches->count(),
                'active_count' => $myActiveBatches->count(),
                'completed_count' => $completedBatchIds->count(),
                'estimated_earnings' => $estimatedEarnings,
            ],
            'availableBatches' => $availableBatches,
            'myActiveBatches' => $myActiveBatches,
            'historyBatches' => $historyBatches,
            'availableOrders' => $availableOrders,
            'myActiveOrders' => $myActiveOrders,
            'historyOrders' => $historyOrders,
        ]);
    }

    public function toggleStatus(Request $request, FoodOrderWorkflowService $workflow): RedirectResponse
    {
        $runner = $this->resolveRunner($request, $request->integer('runner_id') ?: null, requireRecord: true);
        $next = $runner->availability_status === 'offline' ? 'online' : 'offline';
        $runner->update([
            'availability_status' => $next,
            'last_seen_at' => now(),
        ]);

        if ($next === 'online') {
            $workflow->dispatchPendingReadyBatches($runner->event_id);
        }

        return back()->with('success', $next === 'online' ? 'Status Runner: ONLINE (Siap Terima Order).' : 'Status Runner: OFFLINE.');
    }

    public function claim(Request $request, FoodOrder $foodOrder, FoodOrderWorkflowService $workflow): RedirectResponse
    {
        $runner = $this->resolveRunner($request, $request->integer('runner_id') ?: null, requireRecord: true);
        $workflow->runnerClaim($foodOrder, $runner);

        $batchNum = $foodOrder->batch?->batch_number ?: $foodOrder->order_number;

        return back()->with('success', "Transaksi {$batchNum} berhasil diambil! Semua booth dalam transaksi ini terkunci untuk Anda.");
    }

    public function pickup(Request $request, FoodOrder $foodOrder, FoodOrderWorkflowService $workflow): RedirectResponse
    {
        $runner = $this->resolveRunner($request, $request->integer('runner_id') ?: null, requireRecord: true);
        $workflow->runnerPickedUp($foodOrder, $runner);

        return back()->with('success', "Order {$foodOrder->order_number} ({$foodOrder->tenant?->name}) sedang diantar ke {$foodOrder->hub?->name}.");
    }

    public function arrive(Request $request, FoodOrder $foodOrder, FoodOrderWorkflowService $workflow): RedirectResponse
    {
        $runner = $this->resolveRunner($request, $request->integer('runner_id') ?: null, requireRecord: true);
        $workflow->runnerArrivedAtHub($foodOrder, $runner);

        return back()->with('success', "Order {$foodOrder->order_number} tiba di Hub! Notifikasi sudah dikirim ke pembeli.");
    }

    public function claimBatch(Request $request, FoodPaymentBatch $foodPaymentBatch, FoodOrderWorkflowService $workflow): RedirectResponse
    {
        $runner = $this->resolveRunner($request, $request->integer('runner_id') ?: null, requireRecord: true);
        $claimed = $workflow->runnerClaimBatch($foodPaymentBatch, $runner);
        $booths = $claimed->map(fn (FoodOrder $o) => $o->tenant?->booth_number ?: $o->tenant?->name)->filter()->unique()->implode(', ');

        return back()->with('success', "Transaksi {$foodPaymentBatch->batch_number} berhasil diambil! Silakan menuju booth ({$booths}).");
    }

    public function pickupBatch(Request $request, FoodPaymentBatch $foodPaymentBatch, FoodOrderWorkflowService $workflow): RedirectResponse
    {
        $runner = $this->resolveRunner($request, $request->integer('runner_id') ?: null, requireRecord: true);
        $workflow->runnerPickupBatch($foodPaymentBatch, $runner);

        return back()->with('success', "Semua booth siap pada transaksi {$foodPaymentBatch->batch_number} sedang diantar ke {$foodPaymentBatch->hub?->name}.");
    }

    public function arriveBatch(Request $request, FoodPaymentBatch $foodPaymentBatch, FoodOrderWorkflowService $workflow): RedirectResponse
    {
        $runner = $this->resolveRunner($request, $request->integer('runner_id') ?: null, requireRecord: true);
        $workflow->runnerArriveBatch($foodPaymentBatch, $runner);

        return back()->with('success', "Transaksi {$foodPaymentBatch->batch_number} tiba di Hub! Notifikasi sudah dikirim ke pembeli.");
    }

    private function resolveRunner(Request $request, ?int $requestedRunnerId = null, bool $requireRecord = false): ?Runner
    {
        $user = $request->user();
        $runner = Runner::with('user:id,name')->where('user_id', $user->id)->first();
        if (! $runner && $user->role?->value === 'runner') {
            $activeEventId = Event::where('is_active', true)->value('id');
            if ($activeEventId) {
                $runner = Runner::ensureForUser($activeEventId, $user)->load('user:id,name');
            }
        }
        if (! $runner && $user->isAdmin()) {
            $id = $requestedRunnerId ?: $request->integer('runner_id');
            $runner = $id
                ? Runner::with('user:id,name')->find($id)
                : Runner::with('user:id,name')->orderBy('id')->first();
        }
        if ($requireRecord && ! $runner) {
            abort(403, 'Akun runner belum terdaftar di event ini.');
        }
        if ($runner) {
            $runner->update(['last_seen_at' => now()]);
        }

        return $runner;
    }

    private function formatOrder(FoodOrder $o): array
    {
        $isDelayed = $o->status === FoodOrderStatus::READY_FOR_PICKUP
            && $o->ready_at !== null
            && $o->ready_at->diffInMinutes(now()) >= 5;

        return [
            'id' => $o->id,
            'batch_id' => $o->batch_id,
            'batch_number' => $o->batch?->batch_number,
            'order_number' => $o->order_number,
            'pickup_pin' => $o->pickup_pin,
            'status' => $o->status->value,
            'status_label' => $o->status->label(),
            'subtotal_amount' => (int) $o->subtotal_amount,
            'tenant_name' => $o->tenant?->name,
            'booth_number' => $o->tenant?->booth_number,
            'hub_name' => $o->hub?->name,
            'hub_zone_note' => $o->hub?->zone_note,
            'buyer_name' => $o->buyer?->name,
            'buyer_phone' => $o->buyer?->phone,
            'buyer_note' => $o->buyer_note,
            'ready_at' => $o->ready_at?->format('H:i'),
            'claimed_at' => $o->claimed_at?->format('H:i'),
            'picked_up_at' => $o->picked_up_at?->format('H:i'),
            'arrived_at' => $o->arrived_at_hub_at?->format('H:i'),
            'is_delayed' => $isDelayed,
            'items' => $o->items->map(fn ($i) => [
                'id' => $i->id,
                'name' => $i->item_name_snapshot,
                'qty' => $i->qty,
                'notes' => $i->notes,
            ]),
        ];
    }

    /**
     * @param  Collection<int, FoodOrder>  $orders
     */
    private function formatBatchGroup(Collection $orders): array
    {
        /** @var FoodOrder $first */
        $first = $orders->first();
        $batch = $first->batch;

        $readyCount = $orders->where('status', FoodOrderStatus::READY_FOR_PICKUP)->count();
        $claimedCount = $orders->where('status', FoodOrderStatus::CLAIMED_BY_RUNNER)->count();
        $onDeliveryCount = $orders->where('status', FoodOrderStatus::ON_DELIVERY)->count();
        $waitingCount = $orders->whereIn('status', [FoodOrderStatus::WAITING_TENANT, FoodOrderStatus::PREPARING])->count();
        $arrivedCount = $orders->whereIn('status', [FoodOrderStatus::ARRIVED_AT_HUB, FoodOrderStatus::COMPLETED])->count();
        $rejectedCount = $orders->where('status', FoodOrderStatus::REJECTED_BY_TENANT)->count();

        $earliestReady = $orders->pluck('ready_at')->filter()->sort()->first();
        $earliestClaimed = $orders->pluck('claimed_at')->filter()->sort()->first();
        $latestArrived = $orders->pluck('arrived_at_hub_at')->filter()->sortDesc()->first();
        $buyerNote = $orders->pluck('buyer_note')->filter()->first();

        $isDelayed = $orders->contains(function (FoodOrder $o) {
            return $o->status === FoodOrderStatus::READY_FOR_PICKUP
                && $o->ready_at !== null
                && $o->ready_at->diffInMinutes(now()) >= 5;
        });

        return [
            'batch_id' => (int) ($first->batch_id ?: $first->id),
            'batch_number' => $batch?->batch_number ?: $first->order_number,
            'runner_fee_amount' => (int) ($batch?->runner_fee_amount ?? 0),
            'hub_name' => $first->hub?->name,
            'hub_zone_note' => $first->hub?->zone_note,
            'buyer_name' => $first->buyer?->name,
            'buyer_phone' => $first->buyer?->phone,
            'buyer_note' => $buyerNote,
            'ready_at' => $earliestReady?->format('H:i'),
            'claimed_at' => $earliestClaimed?->format('H:i'),
            'arrived_at' => $latestArrived?->format('H:i'),
            'claimed_timestamp' => $earliestClaimed?->getTimestamp() ?? 0,
            'arrived_timestamp' => $latestArrived?->getTimestamp() ?? 0,
            'is_delayed' => $isDelayed,
            'total_booths_count' => $orders->count(),
            'ready_count' => $readyCount,
            'claimed_count' => $claimedCount,
            'on_delivery_count' => $onDeliveryCount,
            'waiting_count' => $waitingCount,
            'arrived_count' => $arrivedCount,
            'rejected_count' => $rejectedCount,
            'total_items_qty' => $orders->sum(fn (FoodOrder $o) => $o->items->sum('qty')),
            'orders' => $orders->map(fn (FoodOrder $o) => $this->formatOrder($o))->values()->all(),
        ];
    }
}
