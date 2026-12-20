<?php

namespace App\Services\Ticketing;

use App\Enums\PaymentStatus;
use App\Enums\TicketStatus;
use App\Models\Buyer;
use App\Models\Event;
use App\Models\Family;
use App\Models\Payment;
use App\Models\Ticket;
use App\Models\TicketOrder;
use App\Models\TicketTier;
use App\Models\User;
use App\Models\VvipSeat;
use App\Services\Families\FamilyImportService;
use App\Services\Payment\PaymentFulfillmentService;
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
                'phone' => $phone !== '' ? $phone : ('0800' . str_pad((string) $user->id, 8, '0', STR_PAD_LEFT)),
                'email' => $email !== '' ? $email : null,
                'portal_token' => 'BYR-' . strtoupper(Str::random(12)),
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
                'phone' => $phone ?: ('0800' . str_pad((string) $family->id, 6, '0', STR_PAD_LEFT)),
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
     */
    public function redeemSlots(Family $family, array $slotCodes, ?Buyer $actingBuyer = null): array
    {
        $slotCodes = array_values(array_filter(array_map(fn ($s) => strtoupper(trim((string) $s)), $slotCodes)));
        if (empty($slotCodes)) {
            throw ValidationException::withMessages(['slots' => 'Pilih minimal 1 tiket untuk diklaim.']);
        }

        app(TicketPurchaseService::class)->releaseExpiredTicketHolds($family->event_id);

        return DB::transaction(function () use ($family, $slotCodes, $actingBuyer) {
            /** @var Family $lockedFamily */
            $lockedFamily = Family::whereKey($family->id)->with('event')->lockForUpdate()->firstOrFail();
            $event = $lockedFamily->event;

            if (! $event->ticket_sales_open) {
                throw ValidationException::withMessages(['slots' => 'Klaim & penjualan tiket saat ini sedang ditutup.']);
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

            $slotCounts = array_count_values($slotCodes);
            $totalAmount = 0;

            foreach ($slotCounts as $code => $needed) {
                /** @var TicketTier|null $tier */
                $tier = $tiersByCode->get($code);
                if (! $tier) {
                    throw ValidationException::withMessages(['slots' => "Kategori tiket {$code} tidak tersedia."]);
                }
                if ($tier->availableQuota() < $needed) {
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
            $qrisFee = $isFree ? 0 : $event->calculateQrisFee($totalAmount);
            $payableTotal = $totalAmount + $qrisFee;

            $order = TicketOrder::create([
                'event_id' => $event->id,
                'buyer_id' => $buyer->id,
                'family_id' => $lockedFamily->id,
                'order_number' => 'TKT-' . now()->format('ymd') . '-' . strtoupper(Str::random(5)),
                'channel' => 'kk_claim',
                'total_amount' => $totalAmount,
                'qris_fee_amount' => $qrisFee,
                'status' => $isFree ? 'paid' : 'pending_payment',
                'expires_at' => $expiresAt,
                'paid_at' => $isFree ? now() : null,
            ]);

            foreach ($slotCodes as $idx => $code) {
                /** @var TicketTier $tier */
                $tier = $tiersByCode->get($code);
                $unitPrice = $code === 'FESTIVAL' ? 0 : (int) $tier->kk_upgrade_price;

                if ($isFree) {
                    $tier->increment('sold_count');
                } else {
                    $tier->increment('reserved_count');
                }

                Ticket::create([
                    'event_id' => $event->id,
                    'ticket_order_id' => $order->id,
                    'buyer_id' => $buyer->id,
                    'family_id' => $lockedFamily->id,
                    'initial_tier_id' => $tier->id,
                    'current_tier_id' => $tier->id,
                    'ticket_code' => 'GLK-' . strtoupper(Str::random(6)),
                    'qr_token' => bin2hex(random_bytes(24)),
                    'holder_name' => $holderBaseName . ' (#' . ($idx + 1) . ')',
                    'holder_phone' => $buyer->phone,
                    'channel' => 'kk_claim',
                    'initial_paid_amount' => $unitPrice,
                    'total_paid_amount' => $unitPrice,
                    'status' => $isFree ? TicketStatus::ACTIVE : TicketStatus::PENDING_PAYMENT,
                ]);
            }

            if ($isFree) {
                $lockedFamily->increment('claimed_count', count($slotCodes));

                return [
                    'free' => true,
                    'buyer' => $buyer,
                    'order' => $order,
                    'payment' => null,
                ];
            }

            $gateway = PaymentFulfillmentService::resolveGateway();
            $payment = Payment::create([
                'payment_code' => 'PAY-' . now()->format('ymd') . '-' . strtoupper(Str::random(6)),
                'payable_type' => TicketOrder::class,
                'payable_id' => $order->id,
                'gateway' => $gateway->gatewayName(),
                'method' => 'qris',
                'amount' => $payableTotal,
                'qris_fee_amount' => $qrisFee,
                'status' => PaymentStatus::PENDING,
                'expires_at' => $expiresAt,
            ]);

            $charge = $gateway->createQrisCharge($payment, [
                'description' => "Klaim Tiket KK {$lockedFamily->kk_number} - GALAKSI",
            ]);

            $payment->update([
                'external_id' => $charge['external_id'],
                'qr_string' => $charge['qr_string'],
                'payment_url' => $charge['payment_url'],
                'raw_payload' => $charge['raw_payload'],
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
     *
     * @param  array<int, int|string>  $seatIds
     */
    public function holdVvipSeats(Family $family, array $seatIds, int $donationAmount, ?Buyer $actingBuyer = null): array
    {
        $seatIds = array_values(array_unique(array_map('intval', $seatIds)));
        if (count($seatIds) !== 2) {
            throw ValidationException::withMessages(['seat_ids' => 'Wajib memilih tepat 2 kursi VVIP di Seat Map.']);
        }

        $this->releaseExpiredVvipHolds($family->event_id);

        return DB::transaction(function () use ($family, $seatIds, $donationAmount, $actingBuyer) {
            /** @var Family $lockedFamily */
            $lockedFamily = Family::whereKey($family->id)->with('event')->lockForUpdate()->firstOrFail();
            $event = $lockedFamily->event;

            if (! $event->ticket_sales_open) {
                throw ValidationException::withMessages(['seat_ids' => 'Penjualan tiket sedang ditutup.']);
            }

            $activeVvipHold = TicketOrder::where('event_id', $event->id)
                ->where('family_id', $lockedFamily->id)
                ->where('channel', 'kk_vvip')
                ->where('status', 'pending_payment')
                ->where('expires_at', '>', now())
                ->exists();

            if ($activeVvipHold) {
                throw ValidationException::withMessages([
                    'seat_ids' => 'Keluarga Anda masih memiliki transaksi kursi VVIP yang menunggu pembayaran. Silakan selesaikan pembayaran yang ada terlebih dahulu.',
                ]);
            }

            /** @var TicketTier $vvipTier */
            $vvipTier = TicketTier::where('event_id', $event->id)
                ->where('code', 'VVIP')
                ->where('is_active', true)
                ->lockForUpdate()
                ->firstOrFail();

            if ($donationAmount < (int) $vvipTier->min_price) {
                throw ValidationException::withMessages([
                    'donation_amount' => 'Nominal minimal VVIP adalah Rp ' . number_format($vvipTier->min_price, 0, ',', '.'),
                ]);
            }

            $seats = VvipSeat::where('event_id', $event->id)
                ->whereIn('id', $seatIds)
                ->orderBy('id')
                ->lockForUpdate()
                ->get();

            if ($seats->count() !== 2 || $seats->contains(fn (VvipSeat $s) => $s->status !== 'AVAILABLE')) {
                throw ValidationException::withMessages([
                    'seat_ids' => 'Maaf, salah satu kursi baru saja dikunci/dibeli orang lain. Silakan pilih kursi hijau lainnya.',
                ]);
            }

            $buyer = $actingBuyer
                ? tap($actingBuyer, fn (Buyer $b) => (! $b->default_hub_id && $vvipTier->default_hub_id) ? $b->update(['default_hub_id' => $vvipTier->default_hub_id]) : null)
                : $this->ensureFamilyBuyer($lockedFamily, $vvipTier->default_hub_id);
            $holderBaseName = trim((string) ($actingBuyer?->name ?: $lockedFamily->parent_name));
            $holdUntil = now()->addMinutes(10);
            $qrisFee = $event->calculateQrisFee($donationAmount);
            $payableTotal = $donationAmount + $qrisFee;

            $order = TicketOrder::create([
                'event_id' => $event->id,
                'buyer_id' => $buyer->id,
                'family_id' => $lockedFamily->id,
                'order_number' => 'VVIP-' . now()->format('ymd') . '-' . strtoupper(Str::random(5)),
                'channel' => 'kk_vvip',
                'total_amount' => $donationAmount,
                'qris_fee_amount' => $qrisFee,
                'donation_amount' => $donationAmount,
                'status' => 'pending_payment',
                'expires_at' => $holdUntil,
            ]);

            $vvipTier->increment('reserved_count', 2);

            $perSeatAmount = intdiv($donationAmount, 2);
            $remainder = $donationAmount - ($perSeatAmount * 2);

            foreach ($seats as $idx => $seat) {
                $seat->update([
                    'status' => 'HELD',
                    'held_until' => $holdUntil,
                    'held_by_order_id' => $order->id,
                ]);

                Ticket::create([
                    'event_id' => $event->id,
                    'ticket_order_id' => $order->id,
                    'buyer_id' => $buyer->id,
                    'family_id' => $lockedFamily->id,
                    'initial_tier_id' => $vvipTier->id,
                    'current_tier_id' => $vvipTier->id,
                    'ticket_code' => 'GLK-' . strtoupper(Str::random(6)),
                    'qr_token' => bin2hex(random_bytes(24)),
                    'holder_name' => $holderBaseName . " ({$seat->seat_code})",
                    'holder_phone' => $buyer->phone,
                    'seat_code' => $seat->seat_code,
                    'channel' => 'kk_vvip',
                    'initial_paid_amount' => $perSeatAmount + ($idx === 0 ? $remainder : 0),
                    'total_paid_amount' => $perSeatAmount + ($idx === 0 ? $remainder : 0),
                    'status' => TicketStatus::PENDING_PAYMENT,
                ]);
            }

            $gateway = PaymentFulfillmentService::resolveGateway();
            $payment = Payment::create([
                'payment_code' => 'PAY-' . now()->format('ymd') . '-' . strtoupper(Str::random(6)),
                'payable_type' => TicketOrder::class,
                'payable_id' => $order->id,
                'gateway' => $gateway->gatewayName(),
                'method' => 'qris',
                'amount' => $payableTotal,
                'qris_fee_amount' => $qrisFee,
                'status' => PaymentStatus::PENDING,
                'expires_at' => $holdUntil,
            ]);

            $seatCodesText = $seats->pluck('seat_code')->implode(' & ');
            $charge = $gateway->createQrisCharge($payment, [
                'description' => "War Ticket VVIP ({$seatCodesText}) - GALAKSI",
            ]);

            $payment->update([
                'external_id' => $charge['external_id'],
                'qr_string' => $charge['qr_string'],
                'payment_url' => $charge['payment_url'],
                'raw_payload' => $charge['raw_payload'],
            ]);

            return [
                'buyer' => $buyer,
                'order' => $order,
                'payment' => $payment->fresh(),
                'seats' => $seats->pluck('seat_code')->values()->all(),
            ];
        });
    }

    public function releaseExpiredVvipHolds(int $eventId): int
    {
        $expiredSeats = VvipSeat::where('event_id', $eventId)
            ->where('status', 'HELD')
            ->where('held_until', '<=', now())
            ->get();

        if ($expiredSeats->isEmpty()) {
            return 0;
        }

        $released = 0;
        DB::transaction(function () use ($eventId, $expiredSeats, &$released) {
            $orderIds = $expiredSeats->pluck('held_by_order_id')->filter()->unique();
            $vvipTier = TicketTier::where('event_id', $eventId)->where('code', 'VVIP')->lockForUpdate()->first();

            foreach ($expiredSeats as $seat) {
                $lockedSeat = VvipSeat::whereKey($seat->id)->where('status', 'HELD')->lockForUpdate()->first();
                if ($lockedSeat) {
                    $lockedSeat->update([
                        'status' => 'AVAILABLE',
                        'held_until' => null,
                        'held_by_order_id' => null,
                    ]);
                    $released++;
                }
            }

            if ($vvipTier && $released > 0) {
                $vvipTier->update(['reserved_count' => max(0, (int) $vvipTier->reserved_count - $released)]);
            }

            foreach ($orderIds as $orderId) {
                $order = TicketOrder::whereKey($orderId)->where('status', 'pending_payment')->lockForUpdate()->first();
                if ($order) {
                    $order->update(['status' => 'expired']);
                    $order->tickets()->update(['status' => TicketStatus::CANCELLED]);
                    $order->payment()->where('status', PaymentStatus::PENDING)->update(['status' => PaymentStatus::EXPIRED]);
                }
            }
        });

        return $released;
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
        $digits = preg_replace('/\D+/', '', $raw) ?? '';
        if (str_starts_with($digits, '62')) {
            return '0' . substr($digits, 2);
        }

        return $digits;
    }
}
