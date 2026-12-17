<?php

namespace App\Events;

use App\Models\Ticket;
use App\Models\TicketUpgrade;
use Illuminate\Broadcasting\Channel;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class TicketUpgraded implements ShouldBroadcastNow
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    public function __construct(
        public Ticket $ticket,
        public TicketUpgrade $upgrade,
    ) {}

    public function broadcastOn(): array
    {
        $token = $this->ticket->buyer?->portal_token;

        return $token ? [new Channel("buyer.{$token}")] : [];
    }

    public function broadcastAs(): string
    {
        return 'ticket.upgraded';
    }

    public function broadcastWith(): array
    {
        return [
            'ticket_id' => $this->ticket->id,
            'ticket_code' => $this->ticket->ticket_code,
            'to_tier_name' => $this->upgrade->toTier?->name,
        ];
    }
}
