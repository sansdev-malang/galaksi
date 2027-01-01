<?php

namespace App\Events;

use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class GateCheckInUpdated implements ShouldBroadcastNow
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    public function __construct(
        public int $eventId,
        public int $ticketId,
        public string $ticketCode,
        public string $action,
        public ?int $actorId = null,
        public ?string $actorName = null,
    ) {}

    public function broadcastOn(): array
    {
        return [
            new PrivateChannel("gate.event.{$this->eventId}"),
        ];
    }

    public function broadcastAs(): string
    {
        return 'gate.updated';
    }

    public function broadcastWith(): array
    {
        return [
            'event_id' => $this->eventId,
            'ticket_id' => $this->ticketId,
            'ticket_code' => $this->ticketCode,
            'action' => $this->action,
            'actor_id' => $this->actorId,
            'actor_name' => $this->actorName,
        ];
    }
}
