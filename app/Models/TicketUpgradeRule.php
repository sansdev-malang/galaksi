<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TicketUpgradeRule extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
        ];
    }

    public function event(): BelongsTo
    {
        return $this->belongsTo(Event::class);
    }

    public function fromTier(): BelongsTo
    {
        return $this->belongsTo(TicketTier::class, 'from_tier_id');
    }

    public function toTier(): BelongsTo
    {
        return $this->belongsTo(TicketTier::class, 'to_tier_id');
    }

    /**
     * Calculate required payment (or minimum payment for donation target tier).
     *
     * @return array{base_diff: int, upgrade_fee: int, min_total: int}
     */
    public function calculateUpgradeMinimum(int $currentPaidAmount, bool $isFamilyTicket = false): array
    {
        $target = $this->toTier;
        $from = $this->fromTier;
        $fee = (int) $this->upgrade_fee;

        if ($target->isDonation()) {
            $baseDiff = max(0, (int) $target->min_price - $currentPaidAmount);

            return [
                'base_diff' => $baseDiff,
                'upgrade_fee' => $fee,
                'min_total' => $baseDiff + $fee,
            ];
        }

        if ($this->calculation_mode === 'fixed_amount' && $this->fixed_upgrade_price !== null) {
            return [
                'base_diff' => (int) $this->fixed_upgrade_price,
                'upgrade_fee' => 0,
                'min_total' => (int) $this->fixed_upgrade_price,
            ];
        }

        $targetBasePrice = $isFamilyTicket && $from?->code === 'FESTIVAL' && (int) $target->kk_upgrade_price > 0
            ? (int) $target->kk_upgrade_price
            : (int) ($target->public_price > 0 ? $target->public_price : $target->price);

        $baseDiff = max(0, $targetBasePrice - $currentPaidAmount);

        return [
            'base_diff' => $baseDiff,
            'upgrade_fee' => $fee,
            'min_total' => $baseDiff + $fee,
        ];
    }
}
