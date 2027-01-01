<?php

namespace App\Models;

use App\Services\Settings\SiteSettingService;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Validation\ValidationException;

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
            'parent_ticket_sales_start_at' => 'datetime',
            'parent_ticket_sales_end_at' => 'datetime',
            'public_ticket_sales_start_at' => 'datetime',
            'public_ticket_sales_end_at' => 'datetime',
            'fb_sales_open' => 'boolean',
            'fb_require_checkin' => 'boolean',
            'fb_commission_percent' => 'decimal:2',
            'qris_fee_percent' => 'decimal:2',
            'fb_runner_fee' => 'integer',
            'fb_runner_dispatch_mode' => 'string',
            'fb_runner_max_active' => 'integer',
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
     * Evaluate whether paid ticket purchases & VIP upgrades are currently open for
     * the given audience (`parent` = Wali Murid, `public` = Pengunjung Umum).
     * Note: Free Festival KK claims and VVIP orders remain open anytime without schedule limits.
     *
     * @return array{
     *     is_open: bool,
     *     reason: 'open'|'closed_by_admin'|'upcoming'|'ended',
     *     audience: 'parent'|'public',
     *     audience_label: string,
     *     starts_at: ?string,
     *     ends_at: ?string,
     *     starts_at_label: ?string,
     *     ends_at_label: ?string,
     *     message: string
     * }
     */
    public function ticketPurchaseStatusFor(bool $isParent, ?CarbonInterface $at = null): array
    {
        $now = $at ?? now();
        $audience = $isParent ? 'parent' : 'public';
        $audienceLabel = $isParent ? 'Wali Murid' : 'Pengunjung Umum';

        $startsAt = $isParent ? $this->parent_ticket_sales_start_at : $this->public_ticket_sales_start_at;
        $endsAt = $isParent ? $this->parent_ticket_sales_end_at : $this->public_ticket_sales_end_at;

        $startsAtLabel = $startsAt ? $startsAt->timezone('Asia/Jakarta')->format('d M Y, H:i').' WIB' : null;
        $endsAtLabel = $endsAt ? $endsAt->timezone('Asia/Jakarta')->format('d M Y, H:i').' WIB' : null;

        $base = [
            'audience' => $audience,
            'audience_label' => $audienceLabel,
            'starts_at' => $startsAt?->toIso8601String(),
            'ends_at' => $endsAt?->toIso8601String(),
            'starts_at_label' => $startsAtLabel,
            'ends_at_label' => $endsAtLabel,
        ];

        if (! $this->ticket_sales_open) {
            return [
                ...$base,
                'is_open' => false,
                'reason' => 'closed_by_admin',
                'message' => 'Pembelian dan upgrade tiket saat ini sedang ditutup oleh panitia.',
            ];
        }

        if ($startsAt && $now->lt($startsAt)) {
            return [
                ...$base,
                'is_open' => false,
                'reason' => 'upcoming',
                'message' => "Pembelian & upgrade tiket untuk {$audienceLabel} dibuka pada {$startsAtLabel}.",
            ];
        }

        if ($endsAt && $now->gt($endsAt)) {
            return [
                ...$base,
                'is_open' => false,
                'reason' => 'ended',
                'message' => "Periode pembelian & upgrade tiket untuk {$audienceLabel} sudah berakhir pada {$endsAtLabel}.",
            ];
        }

        return [
            ...$base,
            'is_open' => true,
            'reason' => 'open',
            'message' => $endsAtLabel
                ? "Pembelian & upgrade tiket untuk {$audienceLabel} dibuka hingga {$endsAtLabel}."
                : "Pembelian & upgrade tiket untuk {$audienceLabel} sedang dibuka.",
        ];
    }

    public function isTicketPurchaseOpenFor(bool $isParent, ?CarbonInterface $at = null): bool
    {
        return $this->ticketPurchaseStatusFor($isParent, $at)['is_open'];
    }

    public function assertTicketPurchaseOpenFor(bool $isParent, string $errorKey = 'tiers', ?CarbonInterface $at = null): void
    {
        $status = $this->ticketPurchaseStatusFor($isParent, $at);
        if (! $status['is_open']) {
            throw ValidationException::withMessages([
                $errorKey => $status['message'],
            ]);
        }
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
