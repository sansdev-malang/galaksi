<?php

namespace App\Events;

use App\Models\FoodOrder;
use Illuminate\Broadcasting\Channel;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class FoodOrderUpdated implements ShouldBroadcastNow
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    public function __construct(public FoodOrder $order)
    {
        $this->order->loadMissing(['buyer:id,name,phone,portal_token', 'tenant:id,user_id,name,booth_number', 'hub:id,name', 'runner.user:id,name']);
    }

    public function broadcastOn(): array
    {
        $channels = [
            new Channel("tenant.{$this->order->tenant_id}"),
            new Channel("runners.event.{$this->order->event_id}"),
            new Channel("admin.event.{$this->order->event_id}"),
        ];

        if ($this->order->buyer?->portal_token) {
            $channels[] = new Channel("buyer.{$this->order->buyer->portal_token}");
        }

        return $channels;
    }

    public function broadcastAs(): string
    {
        return 'food-order.updated';
    }

    public function broadcastWith(): array
    {
        return [
            'order_id' => $this->order->id,
            'order_number' => $this->order->order_number,
            'status' => $this->order->status->value,
            'tenant_id' => $this->order->tenant_id,
            'tenant_name' => $this->order->tenant?->name,
            'hub_name' => $this->order->hub?->name,
            'runner_id' => $this->order->runner_id,
            'runner_name' => $this->order->runner?->user?->name,
            'pickup_pin' => $this->order->pickup_pin,
        ];
    }
}
