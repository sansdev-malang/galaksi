<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Family extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'children' => 'array',
            'is_active' => 'boolean',
        ];
    }

    public function event(): BelongsTo
    {
        return $this->belongsTo(Event::class);
    }

    public function buyer(): BelongsTo
    {
        return $this->belongsTo(Buyer::class);
    }

    public function users(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'family_user')
            ->withPivot(['relationship_label', 'linked_at'])
            ->withTimestamps();
    }

    public function tickets(): HasMany
    {
        return $this->hasMany(Ticket::class);
    }

    public function ticketOrders(): HasMany
    {
        return $this->hasMany(TicketOrder::class);
    }

    public function pendingClaimCount(): int
    {
        return Ticket::where('family_id', $this->id)
            ->where('channel', 'kk_claim')
            ->whereHas('order', fn ($q) => $q->where('status', 'pending_payment')
                ->where(fn ($eq) => $eq->whereNull('expires_at')->orWhere('expires_at', '>', now())))
            ->count();
    }

    public function remainingQuota(): int
    {
        return max(0, (int) $this->max_free_tickets - (int) $this->claimed_count - $this->pendingClaimCount());
    }
}
