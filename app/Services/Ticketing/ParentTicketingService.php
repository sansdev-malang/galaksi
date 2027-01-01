<?php

namespace App\Services\Ticketing;

use App\Enums\PaymentStatus;
use App\Enums\TicketStatus;
use App\Events\GateCheckInUpdated;
use App\Models\Buyer;
use App\Models\Event;
use App\Models\Family;
use App\Models\Payment;
use App\Models\Ticket;
use App\Models\TicketOrder;
use App\Models\TicketTier;
use App\Models\User;
use App\Models\VipSeat;
use App\Models\VvipSeat;
use App\Services\Families\FamilyImportService;
use App\Services\Payment\PaymentFulfillmentService;
use App\Services\Settings\SiteSettingService;
use App\Support\PhoneNumber;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class ParentTicketingService
{
    public function resolveBuyerForUser(User $user, ?int $defaultHubId = null): Buyer
    {
        $email = strtolower(trim((string) ($user->email ?? '')));
        $phone = $this->normalizePhone((string) ($user->phone ?? ''));

        $buyer = $email !== '' ? Buyer::where('email', $email)->first() : null;
        if (! $buyer && $phone !== '') {
            $buyer = Buyer::where('phone', $phone)->first();
        }

        if (! $buyer) {
            $buyer = Buyer::create([
                'name' => trim((string) $user->name),
                'phone' => $phone !== '' ? $phone : ('0800'.str_pad((string) $user->id, 8, '0', STR_PAD_LEFT)),
                'email' => $email !== '' ? $email : null,
                'portal_token' => 'BYR-'.strtoupper(Str::random(12)),
                'default_hub_id' => $defaultHubId,
            ]);
        } else {
            $updates = [];
            if ($phone !== '' && ($buyer->phone === '' || str_starts_with((string) $buyer->phone, '0800') || strlen((string) $buyer->phone) > 16)) {
                $updates['phone'] = $phone;
            }
            if ($email !== '' && ! $buyer->email) {
                $updates['email'] = $email;
            }
            if ($defaultHubId && ! $buyer->default_hub_id) {
                $updates['default_hub_id'] = $defaultHubId;
            }
            if ($updates !== []) {
                $buyer->update($updates);
            }
        }

        return $buyer;
    }

    public function ensureFamilyBuyer(Family $family, ?int $defaultHubId = null): Buyer
    {
        if ($family->buyer_id && $family->buyer) {
            return $family->buyer;
        }

        $phone = $this->normalizePhone((string) $family->phone);
        $buyer = $phone !== '' ? Buyer::where('phone', $phone)->first() : null;

        if (! $buyer) {
            $buyer = Buyer::create([
                'name' => $family->parent_name,
                'phone' => $phone ?: ('0800'.str_pad((string) $family->id, 6, '0', STR_PAD_LEFT)),
                'email' => $family->email,
                'portal_token' => bin2hex(random_bytes(24)),
                'default_hub_id' => $defaultHubId,
            ]);
        }

        $family->update(['buyer_id' => $buyer->id]);

        return $buyer;
    }

    /**
     * Redeem remaining KK slots as FESTIVAL (free) or upgraded sat-unit VIP 2 / VIP 1.
     *
     * @param  array<int, string>  $slotCodes
     * @param  array<int, string>|null  $vipSeatCodes
     */
    public function redeemSlots(
        Family $family,
        array $slotCodes,
        ?Buyer $actingBuyer = null,
        ?string $paymentMethod = null,
        ?string $paymentChannel = null,
        ?array $vipSeatCodes = null,
    ): array {
        $slotCodes = array_values(array_filter(array_map(fn ($s) => strtoupper(trim((string) $s)), $slotCodes)));
        if (empty($slotCodes)) {
            throw ValidationException::withMessages(['slots' => 'Pilih minimal 1 tiket untuk diklaim.']);
        }

        app(TicketPurchaseService::class)->releaseExpiredTicketHolds($family->event_id);

        return DB::transaction(function () use ($family, $slotCodes, $actingBuyer, $paymentMethod, $paymentChannel, $vipSeatCodes) {
            /** @var Family $lockedFamily */
            $lockedFamily = Family::whereKey($family->id)->with('event')->lockForUpdate()->firstOrFail();
            $event = $lockedFamily->event;

            $slotCounts = array_count_values($slotCodes);
            $hasPaidUpgradeSlot = collect($slotCodes)->contains(fn (string $code) => $code !== 'FESTIVAL');
            if ($hasPaidUpgradeSlot) {
                $event->assertTicketPurchaseOpenFor(true, 'slots');
            }

            if ($lockedFamily->remainingQuota() < count($slotCodes)) {
                throw ValidationException::withMessages([
                    'slots' => "Sisa hak tiket KK Anda tinggal {$lockedFamily->remainingQuota()} tiket.",
                ]);
            }

            $tiersByCode = TicketTier::where('event_id', $event->id)
                ->whereIn('code', ['FESTIVAL', 'VIP2', 'VIP1'])
                ->where('is_active', true)
                ->orderBy('id')
                ->lockForUpdate()
                ->get()
                ->keyBy('code');

            $totalAmount = 0;

            foreach ($slotCounts as $code => $needed) {
                /** @var TicketTier|null $tier */
                $tier = $tiersByCode->get($code);
                if (! $tier) {
                    throw ValidationException::withMessages(['slots' => "Kategori tiket {$code} tidak tersedia."]);
                }
                if (Ticket::countsAgainstTierQuota('kk_claim', $code) && $tier->availableQuota() < $needed) {
                    throw ValidationException::withMessages([
                        'slots' => "Sisa kuota {$tier->name} tinggal {$tier->availableQuota()} kursi.",
                    ]);
                }
                $unitPrice = $code === 'FESTIVAL' ? 0 : (int) $tier->kk_upgrade_price;
                $totalAmount += $unitPrice * $needed;
            }

            $defaultHubId = $tiersByCode->get('FESTIVAL')?->default_hub_id;
            $buyer = $actingBuyer
                ? tap($actingBuyer, fn (Buyer $b) => (! $b->default_hub_id && $defaultHubId) ? $b->update(['default_hub_id' => $defaultHubId]) : null)
                : $this->ensureFamilyBuyer($lockedFamily, $defaultHubId);
            $holderBaseName = trim((string) ($actingBuyer?->name ?: $lockedFamily->parent_name));
            $isFree = $totalAmount === 0;
            $expiresAt = $isFree ? null : now()->addMinutes($event->payment_expiry_minutes ?: 15);
            $siteSettings = app(SiteSettingService::class);
            $selection = $isFree ? null : $siteSettings->resolvePaymentSelection('ticketing', $paymentMethod, $paymentChannel);
            $serviceFee = $isFree ? 0 : $siteSettings->calculateServiceFee($event, $totalAmount, $selection['method_type']);
            $payableTotal = $totalAmount + $serviceFee;

            $neededVip1 = $slotCounts['VIP1'] ?? 0;
            $neededVip2 = $slotCounts['VIP2'] ?? 0;
            $vipSeatsAllocated = ['VIP1' => [], 'VIP2' => []];
            if (($neededVip1 + $neededVip2) > 0) {
                if (VipSeat::where('event_id', $event->id)->count() === 0) {
                    VipSeat::syncForEventQuota($event->id);
                }

                if ($vipSeatCodes !== null) {
                    $requested = collect($vipSeatCodes)
                        ->map(fn ($c) => strtoupper(trim((string) $c)))
                        ->filter()
                        ->values();

                    if ($requested->unique()->count() !== $requested->count() || $requested->count() !== ($neededVip1 + $neededVip2)) {
                        throw ValidationException::withMessages([
                            'seat_codes' => 'Silakan pilih tepat '.($neededVip1 + $neededVip2).' kursi VIP 1 / VIP 2 yang tersedia.',
                        ]);
                    }

                    $lockedSeats = VipSeat::where('event_id', $event->id)
                        ->whereIn('seat_code', $requested->all())
                        ->orderBy('id')
                        ->lockForUpdate()
                        ->get()
                        ->keyBy('seat_code');

                    foreach ($requested as $code) {
                        $seat = $lockedSeats->get($code);
                        if (! $seat || $seat->status !== 'AVAILABLE') {
                            throw ValidationException::withMessages([
                                'seat_codes' => "Kursi {$code} sudah tidak tersedia. Silakan pilih kursi lain.",
                            ]);
                        }
                        $vipSeatsAllocated[$seat->tier_code][] = $seat;
                    }

                    if (count($vipSeatsAllocated['VIP1']) !== $neededVip1 || count($vipSeatsAllocated['VIP2']) !== $neededVip2) {
                        throw ValidationException::withMessages([
                            'seat_codes' => 'Kursi pilihan harus sesuai dengan kelas VIP 1 / VIP 2 pada slot Anda.',
                        ]);
                    }
                } else {
                    foreach (['VIP1' => $neededVip1, 'VIP2' => $neededVip2] as $tCode => $needed) {
                        if ($needed <= 0) {
                            continue;
                        }
                        $vipSeatsAllocated[$tCode] = VipSeat::where('event_id', $event->id)
                            ->where('tier_code', $tCode)
                            ->where('status', 'AVAILABLE')
                            ->orderBy('row_label')
                            ->orderBy('seat_number')
                            ->limit($needed)
                            ->lockForUpdate()
                            ->get()
                            ->all();
                    }
                }
            }

            $order = TicketOrder::create([
                'event_id' => $event->id,
                'buyer_id' => $buyer->id,
                'family_id' => $lockedFamily->id,
                'order_number' => 'TKT-'.now()->format('ymd').'-'.strtoupper(Str::random(5)),
                'channel' => 'kk_claim',
                'total_amount' => $totalAmount,
                'qris_fee_amount' => $serviceFee,
                'status' => $isFree ? 'paid' : 'pending_payment',
                'expires_at' => $expiresAt,
                'paid_at' => $isFree ? now() : null,
            ]);

            foreach ($slotCodes as $idx => $code) {
                /** @var TicketTier $tier */
                $tier = $tiersByCode->get($code);
                $unitPrice = $code === 'FESTIVAL' ? 0 : (int) $tier->kk_upgrade_price;

                if (Ticket::countsAgainstTierQuota('kk_claim', $code)) {
                    if ($isFree) {
                        $tier->increment('sold_count');
                    } else {
                        $tier->increment('reserved_count');
                    }
                }

                /** @var VipSeat|null $vipSeat */
                $vipSeat = isset($vipSeatsAllocated[$code]) ? array_shift($vipSeatsAllocated[$code]) : null;

                $createdTicket = Ticket::create([
                    'event_id' => $event->id,
                    'ticket_order_id' => $order->id,
                    'buyer_id' => $buyer->id,
                    'family_id' => $lockedFamily->id,
                    'initial_tier_id' => $tier->id,
                    'current_tier_id' => $tier->id,
                    'ticket_code' => 'GLK-'.strtoupper(Str::random(6)),
                    'qr_token' => bin2hex(random_bytes(24)),
                    'holder_name' => $holderBaseName.' (#'.($idx + 1).')',
                    'holder_phone' => $buyer->phone,
                    'seat_code' => $vipSeat?->seat_code,
                    'channel' => 'kk_claim',
                    'initial_paid_amount' => $unitPrice,
                    'total_paid_amount' => $unitPrice,
                    'status' => $isFree ? TicketStatus::ACTIVE : TicketStatus::PENDING_PAYMENT,
                ]);

                if ($vipSeat) {
                    $vipSeat->update([
                        'status' => $isFree ? 'SOLD' : 'HELD',
                        'held_until' => $isFree ? null : $expiresAt,
                        'held_by_order_id' => $order->id,
                        'ticket_id' => $isFree ? $createdTicket->id : null,
                    ]);
                }
            }

            if ($isFree) {
                $lockedFamily->increment('claimed_count', count($slotCodes));
                DB::afterCommit(function () use ($event, $order) {
                    try {
                        broadcast(new GateCheckInUpdated(
                            eventId: (int) $event->id,
                            ticketId: 0,
                            ticketCode: (string) $order->order_number,
                            action: 'ticket_issued',
                        ));
                    } catch (\Throwable) {
                        // Safe when socket server is stopped
                    }
                });

                return [
                    'free' => true,
                    'buyer' => $buyer,
                    'order' => $order,
                    'payment' => null,
                ];
            }

            $gateway = PaymentFulfillmentService::resolveGateway();
            $payment = Payment::create([
                'payment_code' => 'PAY-'.now()->format('ymd').'-'.strtoupper(Str::random(6)),
                'payable_type' => TicketOrder::class,
                'payable_id' => $order->id,
                'gateway' => $gateway->gatewayName(),
                'method' => $selection['method'],
                'amount' => $payableTotal,
                'qris_fee_amount' => $serviceFee,
                'status' => PaymentStatus::PENDING,
                'expires_at' => $expiresAt,
            ]);

            PaymentFulfillmentService::initializeGatewayCharge($gateway, $payment, [
                'description' => "Klaim Tiket KK {$lockedFamily->kk_number} - GALAKSI",
                'customer_name' => $holderBaseName,
                'customer_phone' => $buyer->phone,
            ]);

            return [
                'free' => false,
                'buyer' => $buyer,
                'order' => $order,
                'payment' => $payment->fresh(),
            ];
        });
    }

    /**
     * Hold 2 VVIP Cinema Seats for 10 minutes + create VVIP payment.
     * Reserve a 2-ticket VVIP package (positions allocated later by the committee).
     *
     * @param  array<int, int|string>|null  $seatIds
     */
    public function holdVvipSeats(Family $family, ?array $seatIds, int $donationAmount, ?Buyer $actingBuyer = null, ?string $paymentMethod = null, ?string $paymentChannel = null): array
    {
        $this->releaseExpiredVvipHolds($family->event_id);

        return DB::transaction(function () use ($family, $donationAmount, $actingBuyer, $paymentMethod, $paymentChannel) {
            /** @var Family $lockedFamily */
            $lockedFamily = Family::whereKey($family->id)->with('event')->lockForUpdate()->firstOrFail();
            $event = $lockedFamily->event;

            $activeVvipHold = TicketOrder::where('event_id', $event->id)
                ->where('family_id', $lockedFamily->id)
                ->where('channel', 'kk_vvip')
                ->where('status', 'pending_payment')
                ->where('expires_at', '>', now())
                ->exists();

            if ($activeVvipHold) {
                throw ValidationException::withMessages([
                    'donation_amount' => 'Keluarga Anda masih memiliki transaksi VVIP yang menunggu pembayaran. Silakan selesaikan pembayaran yang ada terlebih dahulu.',
                ]);
            }

            /** @var TicketTier $vvipTier */
            $vvipTier = TicketTier::where('event_id', $event->id)
                ->where('code', 'VVIP')
                ->where('is_active', true)
                ->lockForUpdate()
                ->firstOrFail();

            if ($vvipTier->availableQuota() < 2) {
                throw ValidationException::withMessages([
                    'donation_amount' => 'Maaf, kuota Paket Tiket VVIP saat ini sudah penuh.',
                ]);
            }

            if ($donationAmount < (int) $vvipTier->min_price) {
                throw ValidationException::withMessages([
                    'donation_amount' => 'Nominal minimal VVIP adalah Rp '.number_format($vvipTier->min_price, 0, ',', '.'),
                ]);
            }

            $buyer = $actingBuyer
                ? tap($actingBuyer, fn (Buyer $b) => (! $b->default_hub_id && $vvipTier->default_hub_id) ? $b->update(['default_hub_id' => $vvipTier->default_hub_id]) : null)
                : $this->ensureFamilyBuyer($lockedFamily, $vvipTier->default_hub_id);
            $holderBaseName = trim((string) ($actingBuyer?->name ?: $lockedFamily->parent_name));
            $holdUntil = now()->addMinutes(10);
            $siteSettings = app(SiteSettingService::class);
            $selection = $siteSettings->resolvePaymentSelection('vvip_ticketing', $paymentMethod, $paymentChannel);
            $serviceFee = $siteSettings->calculateServiceFee($event, $donationAmount, $selection['method_type']);
            $payableTotal = $donationAmount + $serviceFee;

            $order = TicketOrder::create([
                'event_id' => $event->id,
                'buyer_id' => $buyer->id,
                'family_id' => $lockedFamily->id,
                'order_number' => 'VVIP-'.now()->format('ymd').'-'.strtoupper(Str::random(5)),
                'channel' => 'kk_vvip',
                'total_amount' => $donationAmount,
                'qris_fee_amount' => $serviceFee,
                'donation_amount' => $donationAmount,
                'status' => 'pending_payment',
                'expires_at' => $holdUntil,
            ]);

            $vvipTier->increment('reserved_count', 2);

            $perSeatAmount = intdiv($donationAmount, 2);
            $remainder = $donationAmount - ($perSeatAmount * 2);

            // VVIP seats are allocated later by the committee (panitia), so seat_code starts null.
            for ($idx = 0; $idx < 2; $idx++) {
                Ticket::create([
                    'event_id' => $event->id,
                    'ticket_order_id' => $order->id,
                    'buyer_id' => $buyer->id,
                    'family_id' => $lockedFamily->id,
                    'initial_tier_id' => $vvipTier->id,
                    'current_tier_id' => $vvipTier->id,
                    'ticket_code' => 'GLK-'.strtoupper(Str::random(6)),
                    'qr_token' => bin2hex(random_bytes(24)),
                    'holder_name' => $holderBaseName.' (VVIP #'.($idx + 1).')',
                    'holder_phone' => $buyer->phone,
                    'seat_code' => null,
                    'channel' => 'kk_vvip',
                    'initial_paid_amount' => $perSeatAmount + ($idx === 0 ? $remainder : 0),
                    'total_paid_amount' => $perSeatAmount + ($idx === 0 ? $remainder : 0),
                    'status' => TicketStatus::PENDING_PAYMENT,
                ]);
            }

            $gateway = PaymentFulfillmentService::resolveGateway();
            $payment = Payment::create([
                'payment_code' => 'PAY-'.now()->format('ymd').'-'.strtoupper(Str::random(6)),
                'payable_type' => TicketOrder::class,
                'payable_id' => $order->id,
                'gateway' => $gateway->gatewayName(),
                'method' => $selection['method'],
                'amount' => $payableTotal,
                'qris_fee_amount' => $serviceFee,
                'status' => PaymentStatus::PENDING,
                'expires_at' => $holdUntil,
            ]);

            PaymentFulfillmentService::initializeGatewayCharge($gateway, $payment, [
                'description' => 'Paket 2 Tiket VVIP (Kursi Diatur Panitia) - GALAKSI',
                'customer_name' => $holderBaseName,
                'customer_phone' => $buyer->phone,
            ]);

            return [
                'buyer' => $buyer,
                'order' => $order,
                'payment' => $payment->fresh(),
                'seats' => [],
            ];
        });
    }

    public function releaseExpiredVvipHolds(int $eventId): int
    {
        $releasedOrders = 0;

        $expiredOrderIds = TicketOrder::where('event_id', $eventId)
            ->where('channel', 'kk_vvip')
            ->where('status', 'pending_payment')
            ->whereNotNull('expires_at')
            ->where('expires_at', '<=', now())
            ->pluck('id');

        if ($expiredOrderIds->isNotEmpty()) {
            $purchaseService = app(TicketPurchaseService::class);
            foreach ($expiredOrderIds as $orderId) {
                $order = TicketOrder::find($orderId);
                if ($order && $purchaseService->cancelPendingOrder($order, 'expired')) {
                    $releasedOrders++;
                }
            }
        }

        // Clean up any legacy held seats whose hold window elapsed.
        $expiredSeats = VvipSeat::where('event_id', $eventId)
            ->where('status', 'HELD')
            ->where('held_until', '<=', now())
            ->get();

        if ($expiredSeats->isNotEmpty()) {
            DB::transaction(function () use ($eventId, $expiredSeats, &$releasedOrders) {
                $vvipTier = TicketTier::where('event_id', $eventId)->where('code', 'VVIP')->lockForUpdate()->first();
                $releasedSeats = 0;

                foreach ($expiredSeats as $seat) {
                    $lockedSeat = VvipSeat::whereKey($seat->id)->where('status', 'HELD')->lockForUpdate()->first();
                    if ($lockedSeat) {
                        $lockedSeat->update([
                            'status' => 'AVAILABLE',
                            'held_until' => null,
                            'held_by_order_id' => null,
                        ]);
                        $releasedSeats++;
                    }
                }

                if ($vvipTier && $releasedSeats > 0) {
                    $vvipTier->update(['reserved_count' => max(0, (int) $vvipTier->reserved_count - $releasedSeats)]);
                }

                $releasedOrders += $releasedSeats;
            });
        }

        return $releasedOrders;
    }

    public function findMatchingFamiliesForUser(User $user, ?int $eventId = null): Collection
    {
        $eventId ??= Event::where('is_active', true)->value('id');
        if (! $eventId) {
            return collect();
        }

        $userPhone = $this->normalizePhone((string) $user->phone);
        $userEmail = strtolower(trim((string) $user->email));

        return Family::where('event_id', $eventId)
            ->where('is_active', true)
            ->get()
            ->filter(function (Family $family) use ($userPhone, $userEmail) {
                $familyPhone = $this->normalizePhone((string) $family->phone);
                if ($userPhone !== '' && $familyPhone !== '' && $familyPhone === $userPhone) {
                    return true;
                }
                $familyEmail = strtolower(trim((string) ($family->email ?? '')));

                return $userEmail !== '' && $familyEmail !== '' && $familyEmail === $userEmail;
            })
            ->values();
    }

    public function familyHasChildBirthDates(Family $family): bool
    {
        foreach ($family->children ?? [] as $child) {
            if (trim((string) ($child['birth_date'] ?? '')) !== '') {
                return true;
            }
        }

        return false;
    }

    /**
     * Verify Wali Murid ownership by KK/NIS + child's birth date (or fallback access_code / WA match)
     * and attach user to family_user pivot so multiple parents share the same KK quota.
     *
     * @param  array<string, mixed>  $input
     */
    public function verifyAndLinkFamily(User $user, ?int $eventId = null, array $input = []): Family
    {
        $eventId ??= Event::where('is_active', true)->value('id');
        if (! $eventId) {
            throw ValidationException::withMessages([
                'identifier' => 'Tidak ada edisi acara GALAKSI yang sedang aktif.',
            ]);
        }

        $cleanIdentifier = preg_replace('/\s+/', '', ltrim(trim((string) ($input['identifier'] ?? '')), "'")) ?? '';
        $familyId = isset($input['family_id']) && is_numeric($input['family_id']) ? (int) $input['family_id'] : null;

        /** @var Family|null $family */
        $family = null;
        if ($familyId) {
            $candidate = Family::where('event_id', $eventId)->where('is_active', true)->find($familyId);
            if ($candidate) {
                $userPhone = $this->normalizePhone((string) $user->phone);
                $familyPhone = $this->normalizePhone((string) $candidate->phone);
                $phoneOrEmailMatched = ($userPhone !== '' && $familyPhone === $userPhone)
                    || ($user->email && $candidate->email && strtolower($user->email) === strtolower($candidate->email));
                if ($phoneOrEmailMatched) {
                    $family = $candidate;
                }
            }
        }

        if (! $family) {
            if ($cleanIdentifier === '') {
                throw ValidationException::withMessages([
                    'identifier' => 'Masukkan Nomor KK atau NIS Anak untuk verifikasi Wali Murid.',
                ]);
            }

            $family = Family::where('event_id', $eventId)
                ->where('is_active', true)
                ->where('kk_number', $cleanIdentifier)
                ->first();

            if (! $family) {
                $family = Family::where('event_id', $eventId)
                    ->where('is_active', true)
                    ->get(['id', 'event_id', 'buyer_id', 'parent_name', 'kk_number', 'phone', 'email', 'access_code', 'children', 'max_free_tickets', 'claimed_count', 'is_active'])
                    ->first(function (Family $fam) use ($cleanIdentifier) {
                        foreach ($fam->children ?? [] as $child) {
                            $nis = preg_replace('/\s+/', '', trim((string) ($child['nis'] ?? ''))) ?? '';
                            if ($nis !== '' && strcasecmp($nis, $cleanIdentifier) === 0) {
                                return true;
                            }
                        }

                        return false;
                    });
            }
        }

        if (! $family) {
            throw ValidationException::withMessages([
                'identifier' => 'Nomor KK atau NIS Anak tidak ditemukan pada data siswa edisi acara aktif.',
            ]);
        }

        if ($this->familyHasChildBirthDates($family)) {
            $rawDob = trim((string) ($input['birth_date'] ?? ''));
            $normalizedDob = $rawDob !== '' ? app(FamilyImportService::class)->normalizeBirthDate($rawDob) : null;
            if (! $normalizedDob) {
                throw ValidationException::withMessages([
                    'birth_date' => 'Masukkan tanggal lahir salah satu anak (format YYYY-MM-DD) untuk verifikasi.',
                ]);
            }

            $dobMatched = false;
            foreach ($family->children ?? [] as $child) {
                if (trim((string) ($child['birth_date'] ?? '')) === $normalizedDob) {
                    $dobMatched = true;
                    break;
                }
            }

            if (! $dobMatched) {
                throw ValidationException::withMessages([
                    'birth_date' => 'Tanggal lahir anak tidak cocok dengan data siswa pada keluarga tersebut.',
                ]);
            }
        } else {
            $userPhone = $this->normalizePhone((string) $user->phone);
            $familyPhone = $this->normalizePhone((string) $family->phone);
            $phoneMatched = $userPhone !== '' && $familyPhone === $userPhone;
            $codeInput = strtoupper(trim((string) ($input['access_code'] ?? '')));
            $codeMatched = $codeInput !== '' && $codeInput === strtoupper(trim((string) $family->access_code));

            if (! $phoneMatched && ! $codeMatched) {
                throw ValidationException::withMessages([
                    'access_code' => 'Tanggal lahir siswa belum terisi pada data sekolah. Masukkan Kode Akses KK yang valid untuk verifikasi.',
                ]);
            }
        }

        // Unlink any other family on the same event for this user before attaching
        $sameEventFamilyIds = Family::where('event_id', $eventId)->where('id', '!=', $family->id)->pluck('id');
        if ($sameEventFamilyIds->isNotEmpty()) {
            $user->families()->detach($sameEventFamilyIds);
        }

        $label = trim((string) ($input['relationship_label'] ?? '')) ?: 'Wali Murid';
        $family->users()->syncWithoutDetaching([
            $user->id => [
                'relationship_label' => $label,
                'linked_at' => now(),
            ],
        ]);

        return $family->fresh();
    }

    private function normalizePhone(string $raw): string
    {
        return PhoneNumber::normalize($raw);
    }
}
