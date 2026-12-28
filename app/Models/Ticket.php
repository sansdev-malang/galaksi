<?php

namespace App\Models;

use App\Enums\TicketStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Ticket extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'status' => TicketStatus::class,
            'checked_in_at' => 'datetime',
        ];
    }

    public function event(): BelongsTo
    {
        return $this->belongsTo(Event::class);
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(TicketOrder::class, 'ticket_order_id');
    }

    public function buyer(): BelongsTo
    {
        return $this->belongsTo(Buyer::class);
    }

    public function family(): BelongsTo
    {
        return $this->belongsTo(Family::class);
    }

    public function vvipSeat(): HasOne
    {
        return $this->hasOne(VvipSeat::class);
    }

    public function vipSeat(): HasOne
    {
        return $this->hasOne(VipSeat::class);
    }

    public function initialTier(): BelongsTo
    {
        return $this->belongsTo(TicketTier::class, 'initial_tier_id');
    }

    public function currentTier(): BelongsTo
    {
        return $this->belongsTo(TicketTier::class, 'current_tier_id');
    }

    public function upgrades(): HasMany
    {
        return $this->hasMany(TicketUpgrade::class)->latest();
    }

    public function checkinLogs(): HasMany
    {
        return $this->hasMany(TicketCheckinLog::class)->latest('scanned_at');
    }

    public function checkedInBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'checked_in_by');
    }

    public function bazarVoucher(): HasOne
    {
        return $this->hasOne(BazarVoucher::class);
    }

    /**
     * Free parent-claimed Festival tickets (channel = kk_claim, tier = FESTIVAL)
     * do not consume public Festival stock; public purchases and all paid/upgraded
     * tiers (VIP 2, VIP 1, VVIP) still consume their tier quota.
     */
    public static function countsAgainstTierQuota(?string $channel, ?string $tierCode): bool
    {
        return ! ($channel === 'kk_claim' && strtoupper((string) $tierCode) === 'FESTIVAL');
    }

    public function consumesQuotaForTier(?TicketTier $tier = null): bool
    {
        $tierCode = $tier?->code ?? $this->currentTier?->code;

        return self::countsAgainstTierQuota($this->channel, $tierCode);
    }
}
