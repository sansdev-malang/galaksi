<?php

namespace App\Models;

use App\Services\Settings\SiteSettingService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Event extends Model
{
    protected $guarded = ['id'];

    protected static function booted(): void
    {
        static::saved(fn () => SiteSettingService::forgetAllCaches());
        static::deleted(fn () => SiteSettingService::forgetAllCaches());
    }

    protected function casts(): array
    {
        return [
            'start_at' => 'datetime',
            'end_at' => 'datetime',
            'ticket_sales_open' => 'boolean',
            'fb_sales_open' => 'boolean',
            'fb_commission_percent' => 'decimal:2',
            'qris_fee_percent' => 'decimal:2',
            'fb_runner_fee' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    public function hubs(): HasMany
    {
        return $this->hasMany(Hub::class)->orderBy('sort_order');
    }

    public function families(): HasMany
    {
        return $this->hasMany(Family::class);
    }

    public function sponsors(): HasMany
    {
        return $this->hasMany(Sponsor::class);
    }

    public function ticketTiers(): HasMany
    {
        return $this->hasMany(TicketTier::class)->orderBy('level');
    }

    public function ticketUpgradeRules(): HasMany
    {
        return $this->hasMany(TicketUpgradeRule::class);
    }

    public function tenants(): HasMany
    {
        return $this->hasMany(Tenant::class);
    }

    public function runners(): HasMany
    {
        return $this->hasMany(Runner::class);
    }

    public function calculateQrisFee(int $baseAmount): int
    {
        if ($baseAmount <= 0) {
            return 0;
        }

        $percent = max(0.0, (float) ($this->qris_fee_percent ?? 0));

        return $percent > 0 ? (int) round($baseAmount * ($percent / 100)) : 0;
    }

    /**
     * @return array{qris_fee_percent: float, fb_runner_fee: int}
     */
    public function feeSettingsSummary(): array
    {
        return [
            'qris_fee_percent' => (float) ($this->qris_fee_percent ?? 0.7),
            'fb_runner_fee' => (int) ($this->fb_runner_fee ?? 0),
        ];
    }
}
