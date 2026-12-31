<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class TicketTier extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'benefits' => 'array',
            'allow_checkin_upgrade' => 'boolean',
            'is_active' => 'boolean',
            'is_public_purchasable' => 'boolean',
        ];
    }

    public function event(): BelongsTo
    {
        return $this->belongsTo(Event::class);
    }

    public function defaultHub(): BelongsTo
    {
        return $this->belongsTo(Hub::class, 'default_hub_id');
    }

    public function upgradeRulesFrom(): HasMany
    {
        return $this->hasMany(TicketUpgradeRule::class, 'from_tier_id');
    }

    public function isDonation(): bool
    {
        return $this->pricing_type === 'donation';
    }

    public function availableQuota(): int
    {
        return max(0, (int) $this->quota - (int) $this->sold_count - (int) $this->reserved_count);
    }

    public function resolvedWristbandLabel(): string
    {
        $custom = trim((string) ($this->wristband_label ?? ''));
        if ($custom !== '') {
            return $custom;
        }

        return match ($this->wristband_color) {
            'amber' => 'Gelang Gold (Emas)',
            'violet' => 'Gelang Merah Marun / VIP 1',
            'sky' => 'Gelang Biru Safir',
            'emerald' => 'Gelang Hijau Zamrud',
            default => 'Gelang Peserta',
        };
    }

    public function resolvedOpenGateTime(?string $globalCmsOpenGate = null): string
    {
        $custom = trim((string) ($this->open_gate_label ?? ''));
        $raw = $custom !== ''
            ? $custom
            : (trim((string) $globalCmsOpenGate) ?: 'Open Gate 07.30 WIB');

        return preg_replace('/^Open Gate\s*/i', '', $raw) ?: '07.30 WIB';
    }

    public function resolvedGateLabel(): string
    {
        $custom = trim((string) ($this->gate_label ?? ''));
        if ($custom !== '') {
            return $custom;
        }

        return match ($this->code) {
            'VVIP' => 'Lounge VVIP Selatan',
            'VIP1', 'VIP2' => 'Gate VIP Selatan',
            default => 'Gate Utama Timur',
        };
    }
}
