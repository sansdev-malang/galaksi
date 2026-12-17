<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class VvipSeat extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'held_until' => 'datetime',
        ];
    }

    public function event(): BelongsTo
    {
        return $this->belongsTo(Event::class);
    }

    public function heldByOrder(): BelongsTo
    {
        return $this->belongsTo(TicketOrder::class, 'held_by_order_id');
    }

    public function ticket(): BelongsTo
    {
        return $this->belongsTo(Ticket::class);
    }
}
