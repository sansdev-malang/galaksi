<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Buyer extends Model
{
    protected $guarded = ['id'];

    public function defaultHub(): BelongsTo
    {
        return $this->belongsTo(Hub::class, 'default_hub_id');
    }

    public function ticketOrders(): HasMany
    {
        return $this->hasMany(TicketOrder::class);
    }

    public function tickets(): HasMany
    {
        return $this->hasMany(Ticket::class);
    }

    public function foodOrders(): HasMany
    {
        return $this->hasMany(FoodOrder::class);
    }

    public function bazarVouchers(): HasMany
    {
        return $this->hasMany(BazarVoucher::class)->latest();
    }
}
