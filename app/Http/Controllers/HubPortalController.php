<?php

namespace App\Http\Controllers;

use App\Enums\FoodOrderStatus;
use App\Models\Event;
use App\Models\FoodOrder;
use App\Models\Hub;
use App\Services\Fnb\FoodOrderWorkflowService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class HubPortalController extends Controller
{
    public function index(Request $request): Response
    {
        $event = Event::where('is_active', true)->firstOrFail();
        $hubs = Hub::where('event_id', $event->id)
            ->where('is_active', true)
            ->orderBy('sort_order')
            ->get(['id', 'code', 'name', 'zone_note']);

        $selectedHubId = $request->integer('hub_id') ?: ($hubs->first()?->id ?? 0);

        $readyForPickup = FoodOrder::where('event_id', $event->id)
            ->when($selectedHubId > 0, fn ($q) => $q->where('hub_id', $selectedHubId))
            ->where('status', FoodOrderStatus::ARRIVED_AT_HUB)
            ->with(['batch:id,batch_number', 'tenant:id,name,booth_number', 'hub:id,name,zone_note', 'buyer:id,name,phone', 'runner.user:id,name', 'items'])
            ->orderBy('arrived_at_hub_at')
            ->get()
            ->map(fn (FoodOrder $o) => $this->formatOrder($o));

        $incomingFromRunners = FoodOrder::where('event_id', $event->id)
            ->when($selectedHubId > 0, fn ($q) => $q->where('hub_id', $selectedHubId))
            ->whereIn('status', [
                FoodOrderStatus::READY_FOR_PICKUP,
                FoodOrderStatus::CLAIMED_BY_RUNNER,
                FoodOrderStatus::ON_DELIVERY,
            ])
            ->with(['batch:id,batch_number', 'tenant:id,name,booth_number', 'hub:id,name,zone_note', 'buyer:id,name,phone', 'runner.user:id,name', 'items'])
            ->latest('ready_at')
            ->limit(40)
            ->get()
            ->map(fn (FoodOrder $o) => $this->formatOrder($o));

        $completedOrders = FoodOrder::where('event_id', $event->id)
            ->when($selectedHubId > 0, fn ($q) => $q->where('hub_id', $selectedHubId))
            ->where('status', FoodOrderStatus::COMPLETED)
            ->with(['batch:id,batch_number', 'tenant:id,name,booth_number', 'hub:id,name,zone_note', 'buyer:id,name,phone', 'runner.user:id,name', 'items'])
            ->latest('completed_at')
            ->limit(30)
            ->get()
            ->map(fn (FoodOrder $o) => $this->formatOrder($o));

        return Inertia::render('hub/Index', [
            'event' => [
                'id' => $event->id,
                'name' => $event->name,
                'auto_complete_hub_minutes' => (int) ($event->auto_complete_hub_minutes ?? 45),
            ],
            'hubs' => $hubs,
            'selectedHubId' => $selectedHubId,
            'readyForPickup' => $readyForPickup,
            'incomingFromRunners' => $incomingFromRunners,
            'completedOrders' => $completedOrders,
        ]);
    }

    public function handover(Request $request, FoodOrder $foodOrder, FoodOrderWorkflowService $workflow): RedirectResponse
    {
        $validated = $request->validate([
            'pickup_pin' => 'nullable|string|max:10',
        ]);

        $workflow->hubHandover(
            $foodOrder,
            $request->user(),
            $validated['pickup_pin'] ?? null
        );

        return back()->with('success', "Pesanan {$foodOrder->order_number} selesai diserahkan ke pembeli ({$foodOrder->buyer?->name}).");
    }

    private function formatOrder(FoodOrder $order): array
    {
        return [
            'id' => $order->id,
            'batch_number' => $order->batch?->batch_number,
            'order_number' => $order->order_number,
            'pickup_pin' => $order->pickup_pin,
            'status' => $order->status->value,
            'status_label' => $order->status->label(),
            'subtotal_amount' => $order->subtotal_amount,
            'tenant_name' => $order->tenant?->name,
            'booth_number' => $order->tenant?->booth_number,
            'hub_name' => $order->hub?->name,
            'buyer_name' => $order->buyer?->name,
            'buyer_phone' => $order->buyer?->phone,
            'buyer_note' => $order->buyer_note,
            'runner_name' => $order->runner?->user?->name,
            'arrived_at' => $order->arrived_at_hub_at?->format('H:i'),
            'completed_at' => $order->completed_at?->format('H:i'),
            'auto_complete_at' => $order->auto_complete_at?->format('H:i'),
            'items' => $order->items->map(fn ($i) => [
                'id' => $i->id,
                'name' => $i->item_name_snapshot,
                'qty' => $i->qty,
            ]),
        ];
    }
}
