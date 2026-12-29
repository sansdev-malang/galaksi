<?php

namespace App\Services\Ticketing;

use App\Enums\PaymentStatus;
use App\Enums\TicketStatus;
use App\Models\Payment;
use App\Models\Ticket;
use App\Models\TicketTier;
use App\Models\TicketUpgrade;
use App\Models\TicketUpgradeRule;
use App\Models\VipSeat;
use App\Services\Payment\PaymentFulfillmentService;
use App\Services\Settings\SiteSettingService;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class TicketUpgradeService
{
    private const ALLOWED_UPGRADE_PATHS = [
        'FESTIVAL' => ['VIP2', 'VIP1'],
        'VIP2' => ['VIP1'],
    ];

    public static function isAllowedUpgradePath(?string $fromCode, ?string $toCode): bool
    {
        if (! $fromCode || ! $toCode) {
            return false;
        }

        return in_array($toCode, self::ALLOWED_UPGRADE_PATHS[$fromCode] ?? [], true);
    }

    public function availableTargets(Ticket $ticket, bool $releaseExpired = true): Collection
    {
        $ticket->loadMissing(['currentTier', 'event']);
        if ($releaseExpired) {
            app(TicketPurchaseService::class)->releaseExpiredTicketHolds($ticket->event_id);
        }
        $current = $ticket->currentTier;

        if (! in_array($ticket->status, [TicketStatus::ACTIVE, TicketStatus::CHECKED_IN], true)) {
            return collect();
        }

        if ($ticket->status === TicketStatus::CHECKED_IN && ! $current->allow_checkin_upgrade) {
            return collect();
        }

        return TicketUpgradeRule::with('toTier')
            ->where('event_id', $ticket->event_id)
            ->where('from_tier_id', $current->id)
            ->where('is_active', true)
            ->get()
            ->filter(fn (TicketUpgradeRule $r) => $r->toTier && $r->toTier->is_active && $r->toTier->level > $current->level && self::isAllowedUpgradePath($current->code, $r->toTier->code))
            ->sortBy(fn (TicketUpgradeRule $r) => $r->toTier->level)
            ->map(function (TicketUpgradeRule $rule) use ($ticket) {
                $calc = $rule->calculateUpgradeMinimum((int) $ticket->total_paid_amount, $ticket->family_id !== null);

                return [
                    'rule_id' => $rule->id,
                    'to_tier_id' => $rule->to_tier_id,
                    'to_tier_name' => $rule->toTier->name,
                    'to_tier_code' => $rule->toTier->code,
                    'to_tier_level' => $rule->toTier->level,
                    'wristband_color' => $rule->toTier->wristband_color,
                    'wristband_label' => $rule->toTier->wristband_label,
                    'open_gate_label' => $rule->toTier->open_gate_label,
                    'is_donation' => $rule->toTier->isDonation(),
                    'available_quota' => $rule->toTier->availableQuota(),
                    'calculation_mode' => $rule->calculation_mode,
                    'base_diff' => $calc['base_diff'],
                    'upgrade_fee' => $calc['upgrade_fee'],
                    'min_total' => $calc['min_total'],
                ];
            })
            ->values();
    }

    public function createUpgradePayment(
        Ticket $ticket,
        int $toTierId,
        ?int $customAmount = null,
        ?string $paymentMethod = null,
        ?string $paymentChannel = null,
        ?string $seatCode = null,
        bool $seatCodeProvided = false,
    ): array {
        app(TicketPurchaseService::class)->releaseExpiredTicketHolds($ticket->event_id);

        return DB::transaction(function () use ($ticket, $toTierId, $customAmount, $paymentMethod, $paymentChannel, $seatCode, $seatCodeProvided) {
            /** @var Ticket $lockedTicket */
            $lockedTicket = Ticket::whereKey($ticket->id)->lockForUpdate()->firstOrFail();
            $lockedTicket->load(['currentTier', 'event', 'buyer']);

            $isParentTicket = $lockedTicket->family_id !== null
                || ($lockedTicket->event && app(TicketPurchaseService::class)->isParentBuyer($lockedTicket->event, $lockedTicket->buyer));
            $lockedTicket->event?->assertTicketPurchaseOpenFor($isParentTicket, 'to_tier_id');

            if (! in_array($lockedTicket->status, [TicketStatus::ACTIVE, TicketStatus::CHECKED_IN], true)) {
                throw ValidationException::withMessages(['to_tier_id' => 'Hanya tiket aktif atau sudah check-in yang dapat di-upgrade.']);
            }

            if ($lockedTicket->status === TicketStatus::CHECKED_IN && ! $lockedTicket->currentTier->allow_checkin_upgrade) {
                throw ValidationException::withMessages(['to_tier_id' => 'Tier saat ini tidak mengizinkan upgrade setelah check-in.']);
            }

            /** @var TicketTier $toTier */
            $toTier = TicketTier::whereKey($toTierId)->where('is_active', true)->lockForUpdate()->firstOrFail();

            if ($toTier->level <= $lockedTicket->currentTier->level) {
                throw ValidationException::withMessages(['to_tier_id' => 'Tujuan upgrade harus lebih tinggi dari kelas tiket saat ini.']);
            }

            if (! self::isAllowedUpgradePath($lockedTicket->currentTier->code, $toTier->code)) {
                throw ValidationException::withMessages(['to_tier_id' => 'Upgrade hanya tersedia dari Festival ke VIP 2 / VIP 1, atau dari VIP 2 ke VIP 1.']);
            }

            /** @var TicketUpgradeRule|null $rule */
            $rule = TicketUpgradeRule::where('event_id', $lockedTicket->event_id)
                ->where('from_tier_id', $lockedTicket->current_tier_id)
                ->where('to_tier_id', $toTier->id)
                ->where('is_active', true)
                ->first();

            if (! $rule) {
                throw ValidationException::withMessages(['to_tier_id' => 'Aturan upgrade ke kelas tujuan belum diaktifkan oleh admin.']);
            }

            $calc = $rule->calculateUpgradeMinimum((int) $lockedTicket->total_paid_amount, $lockedTicket->family_id !== null);
            $minTotal = $calc['min_total'];
            $extraDonation = 0;

            if ($toTier->isDonation()) {
                $finalAmount = $customAmount !== null ? $customAmount : $minTotal;
                if ($finalAmount < $minTotal) {
                    throw ValidationException::withMessages([
                        'custom_amount' => 'Nominal upgrade ke VVIP minimal Rp '.number_format($minTotal, 0, ',', '.'),
                    ]);
                }
                $extraDonation = max(0, $finalAmount - $minTotal);
            } else {
                $finalAmount = $minTotal;
            }

            $siteSettings = app(SiteSettingService::class);
            $paymentScope = ($toTier->isDonation() || $toTier->code === 'VVIP') ? 'vvip_ticketing' : 'ticketing';
            $selection = $siteSettings->resolvePaymentSelection($paymentScope, $paymentMethod, $paymentChannel);
            $needsVipSeat = in_array($toTier->code, ['VIP1', 'VIP2'], true);
            $normalizedSeatCode = $seatCode !== null ? strtoupper(trim($seatCode)) : '';

            if ($needsVipSeat && $seatCodeProvided && $normalizedSeatCode === '') {
                throw ValidationException::withMessages([
                    'seat_code' => "Silakan pilih 1 kursi {$toTier->name} pada denah terlebih dahulu.",
                ]);
            }

            // Reuse pending upgrade ONLY if target tier, amount, seat, and payment method match; otherwise release old hold cleanly.
            $existingPending = TicketUpgrade::where('ticket_id', $lockedTicket->id)
                ->where('status', 'pending_payment')
                ->lockForUpdate()
                ->first();
            if ($existingPending) {
                $existingPayment = $existingPending->payment;
                $seatMatches = ! $seatCodeProvided || strtoupper((string) $existingPending->target_seat_code) === $normalizedSeatCode;
                $sameTarget = (int) $existingPending->to_tier_id === (int) $toTier->id
                    && (int) $existingPending->total_amount === (int) $finalAmount
                    && $seatMatches
                    && (! $existingPayment || $existingPayment->method === $selection['method']);
                if ($sameTarget && $existingPending->expires_at && $existingPending->expires_at->isFuture()) {
                    if ($existingPayment && $existingPayment->status === PaymentStatus::PENDING) {
                        return [
                            'upgrade' => $existingPending,
                            'payment' => $existingPayment,
                            'reused' => true,
                        ];
                    }
                }
                $this->releasePendingUpgrade($existingPending, $toTier);
            }

            $toTier->refresh();
            if ($toTier->availableQuota() < 1) {
                throw ValidationException::withMessages(['to_tier_id' => "Kuota kelas {$toTier->name} saat ini penuh."]);
            }

            $targetVipSeat = null;
            if ($needsVipSeat) {
                if (VipSeat::where('event_id', $lockedTicket->event_id)->count() === 0) {
                    VipSeat::syncForEventQuota($lockedTicket->event_id);
                }

                if ($seatCodeProvided) {
                    /** @var VipSeat|null $targetVipSeat */
                    $targetVipSeat = VipSeat::where('event_id', $lockedTicket->event_id)
                        ->where('tier_code', $toTier->code)
                        ->where('seat_code', $normalizedSeatCode)
                        ->lockForUpdate()
                        ->first();

                    if (! $targetVipSeat) {
                        throw ValidationException::withMessages([
                            'seat_code' => "Nomor kursi {$normalizedSeatCode} tidak valid untuk kelas {$toTier->name}.",
                        ]);
                    }
                    if ($targetVipSeat->status !== 'AVAILABLE') {
                        throw ValidationException::withMessages([
                            'seat_code' => "Kursi {$normalizedSeatCode} baru saja diambil pembeli lain. Silakan pilih kursi lain.",
                        ]);
                    }
                } else {
                    $targetVipSeat = VipSeat::where('event_id', $lockedTicket->event_id)
                        ->where('tier_code', $toTier->code)
                        ->where('status', 'AVAILABLE')
                        ->orderBy('row_label')
                        ->orderBy('seat_number')
                        ->lockForUpdate()
                        ->first();
                }
            }

            $toTier->increment('reserved_count');
            $serviceFee = $lockedTicket->event
                ? $siteSettings->calculateServiceFee($lockedTicket->event, $finalAmount, $selection['method_type'])
                : 0;
            $payableTotal = $finalAmount + $serviceFee;

            $expiresAt = now()->addMinutes($lockedTicket->event->payment_expiry_minutes ?: 15);
            $upgrade = TicketUpgrade::create([
                'ticket_id' => $lockedTicket->id,
                'from_tier_id' => $lockedTicket->current_tier_id,
                'to_tier_id' => $toTier->id,
                'target_seat_code' => $targetVipSeat?->seat_code,
                'upgrade_number' => 'UPG-'.now()->format('ymd').'-'.strtoupper(Str::random(5)),
                'base_diff_amount' => $calc['base_diff'],
                'upgrade_fee_amount' => $calc['upgrade_fee'],
                'extra_donation_amount' => $extraDonation,
                'qris_fee_amount' => $serviceFee,
                'total_amount' => $finalAmount,
                'status' => 'pending_payment',
                'expires_at' => $expiresAt,
            ]);

            if ($targetVipSeat) {
                $targetVipSeat->update([
                    'status' => 'HELD',
                    'held_until' => $expiresAt,
                    'held_by_upgrade_id' => $upgrade->id,
                ]);
            }

            $gateway = PaymentFulfillmentService::resolveGateway();
            $payment = Payment::create([
                'payment_code' => 'PAY-'.now()->format('ymd').'-'.strtoupper(Str::random(6)),
                'payable_type' => TicketUpgrade::class,
                'payable_id' => $upgrade->id,
                'gateway' => $gateway->gatewayName(),
                'method' => $selection['method'],
                'amount' => $payableTotal,
                'qris_fee_amount' => $serviceFee,
                'status' => PaymentStatus::PENDING,
                'expires_at' => $expiresAt,
            ]);

            PaymentFulfillmentService::initializeGatewayCharge($gateway, $payment, [
                'description' => "Upgrade {$lockedTicket->ticket_code}: {$lockedTicket->currentTier->name} -> {$toTier->name}",
                'customer_name' => $lockedTicket->holder_name ?: ($lockedTicket->buyer?->name ?? 'Pengunjung GALAKSI'),
                'customer_phone' => $lockedTicket->holder_phone ?? $lockedTicket->buyer?->phone,
            ]);

            return [
                'upgrade' => $upgrade,
                'payment' => $payment->fresh(),
                'reused' => false,
            ];
        });
    }

    public function cancelUpgrade(TicketUpgrade $upgrade, string $upgradeStatus = 'cancelled'): bool
    {
        return DB::transaction(function () use ($upgrade, $upgradeStatus) {
            /** @var TicketUpgrade|null $locked */
            $locked = TicketUpgrade::whereKey($upgrade->id)
                ->where('status', 'pending_payment')
                ->lockForUpdate()
                ->first();

            if (! $locked) {
                return false;
            }

            $this->releasePendingUpgrade($locked, null, $upgradeStatus);

            return true;
        });
    }

    private function releasePendingUpgrade(TicketUpgrade $upgrade, ?TicketTier $alreadyLockedToTier = null, string $upgradeStatus = 'expired'): void
    {
        VipSeat::where('held_by_upgrade_id', $upgrade->id)
            ->where('status', 'HELD')
            ->update([
                'status' => 'AVAILABLE',
                'held_until' => null,
                'held_by_upgrade_id' => null,
            ]);
        VipSeat::forgetSeatMapCache($upgrade->ticket?->event_id);

        $upgrade->update(['status' => $upgradeStatus]);
        if ($upgrade->payment && $upgrade->payment->status === PaymentStatus::PENDING) {
            $upgrade->payment->update([
                'status' => $upgradeStatus === 'cancelled' ? PaymentStatus::CANCELLED : PaymentStatus::EXPIRED,
            ]);
        }

        if ($alreadyLockedToTier && (int) $alreadyLockedToTier->id === (int) $upgrade->to_tier_id) {
            $alreadyLockedToTier->update(['reserved_count' => max(0, (int) $alreadyLockedToTier->reserved_count - 1)]);

            return;
        }

        $toTier = TicketTier::whereKey($upgrade->to_tier_id)->lockForUpdate()->first();
        if ($toTier) {
            $toTier->update(['reserved_count' => max(0, (int) $toTier->reserved_count - 1)]);
        }
    }
}
