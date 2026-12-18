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
use Inertia\Inertia;
use Inertia\Response;

class RunnerPortalController extends Controller
{
    public function index(Request $request): Response
    {
        $runner = $this->resolveRunner($request);
        $event = Event::where('is_active', true)->firstOrFail();

        $availableOrders = FoodOrder::where('event_id', $event->id)
            ->where('status', FoodOrderStatus::READY_FOR_PICKUP)
            ->whereNull('runner_id')
            ->with(['tenant:id,name,booth_number', 'hub:id,name,zone_note', 'buyer:id,name,phone', 'items'])
            ->orderBy('ready_at')
            ->get()
            ->map(fn (FoodOrder $o) => $this->formatOrder($o));

        $myActiveOrders = $runner
            ? FoodOrder::where('runner_id', $runner->id)
                ->whereIn('status', [FoodOrderStatus::CLAIMED_BY_RUNNER, FoodOrderStatus::ON_DELIVERY])
                ->with(['tenant:id,name,booth_number', 'hub:id,name,zone_note', 'buyer:id,name,phone', 'items'])
                ->latest('claimed_at')
                ->get()
                ->map(fn (FoodOrder $o) => $this->formatOrder($o))
            : collect();

        $historyOrders = $runner
            ? FoodOrder::where('runner_id', $runner->id)
                ->whereIn('status', [FoodOrderStatus::ARRIVED_AT_HUB, FoodOrderStatus::COMPLETED])
                ->with(['tenant:id,name,booth_number', 'hub:id,name,zone_note', 'buyer:id,name,phone', 'items'])
                ->latest('arrived_at_hub_at')
                ->limit(25)
                ->get()
                ->map(fn (FoodOrder $o) => $this->formatOrder($o))
            : collect();

        $completedBatchIds = $runner
            ? FoodOrder::where('runner_id', $runner->id)
                ->whereIn('status', [FoodOrderStatus::ARRIVED_AT_HUB, FoodOrderStatus::COMPLETED])
                ->distinct()
                ->pluck('batch_id')
            : collect();

        $estimatedEarnings = $completedBatchIds->isNotEmpty()
            ? (int) FoodPaymentBatch::whereIn('id', $completedBatchIds)->sum('runner_fee_amount')
            : 0;

        $completedCount = $runner
            ? FoodOrder::where('runner_id', $runner->id)
                ->whereIn('status', [FoodOrderStatus::ARRIVED_AT_HUB, FoodOrderStatus::COMPLETED])
                ->count()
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
                'available_count' => $availableOrders->count(),
                'active_count' => $myActiveOrders->count(),
                'completed_count' => $completedCount,
                'estimated_earnings' => $estimatedEarnings,
            ],
            'availableOrders' => $availableOrders,
            'myActiveOrders' => $myActiveOrders,
            'historyOrders' => $historyOrders,
        ]);
    }

    public function toggleStatus(Request $request): RedirectResponse
    {
        $runner = $this->resolveRunner($request, $request->integer('runner_id') ?: null, requireRecord: true);
        $next = $runner->availability_status === 'offline' ? 'online' : 'offline';
        $runner->update([
            'availability_status' => $next,
            'last_seen_at' => now(),
        ]);

        return back()->with('success', $next === 'online' ? 'Status Runner: ONLINE (Siap Terima Order).' : 'Status Runner: OFFLINE.');
    }

    public function claim(Request $request, FoodOrder $foodOrder, FoodOrderWorkflowService $workflow): RedirectResponse
    {
        $runner = $this->resolveRunner($request, $request->integer('runner_id') ?: null, requireRecord: true);
        $workflow->runnerClaim($foodOrder, $runner);

        return back()->with('success', "Order {$foodOrder->order_number} berhasil diambil! Segera menuju {$foodOrder->tenant?->booth_number}.");
    }

    public function pickup(Request $request, FoodOrder $foodOrder, FoodOrderWorkflowService $workflow): RedirectResponse
    {
        $runner = $this->resolveRunner($request, $request->integer('runner_id') ?: null, requireRecord: true);
        $workflow->runnerPickedUp($foodOrder, $runner);

        return back()->with('success', "Order {$foodOrder->order_number} sedang diantar ke {$foodOrder->hub?->name}.");
    }

    public function arrive(Request $request, FoodOrder $foodOrder, FoodOrderWorkflowService $workflow): RedirectResponse
    {
        $runner = $this->resolveRunner($request, $request->integer('runner_id') ?: null, requireRecord: true);
        $workflow->runnerArrivedAtHub($foodOrder, $runner);

        return back()->with('success', "Order {$foodOrder->order_number} tiba di Hub! Notifikasi sudah dikirim ke pembeli.");
    }

    private function resolveRunner(Request $request, ?int $requestedRunnerId = null, bool $requireRecord = false): ?Runner
    {
        $user = $request->user();
        $runner = Runner::with('user:id,name')->where('user_id', $user->id)->first();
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
}
