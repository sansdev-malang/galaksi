<?php

namespace App\Services\Ticketing;

use App\Enums\TicketStatus;
use App\Enums\UserRole;
use App\Models\BazarVoucher;
use App\Models\Buyer;
use App\Models\Event;
use App\Models\Family;
use App\Models\Hub;
use App\Models\Ticket;
use App\Models\TicketOrder;
use App\Models\TicketTier;
use App\Models\TicketUpgrade;
use App\Models\User;
use App\Models\VipSeat;
use App\Models\VvipSeat;
use App\Services\Notification\OrderNotificationDispatcher;
use App\Support\PhoneNumber;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class AdminManualTicketingService
{
    public const DEFAULT_BUYER_PASSWORD = 'galaksi2027';

    public function __construct(
        private TicketPurchaseService $purchaseService,
        private ParentTicketingService $parentService,
        private OrderNotificationDispatcher $notifier,
    ) {}

    public function createManualOrder(Event $event, array $data): TicketOrder
    {
        $this->purchaseService->releaseExpiredTicketHolds($event->id);

        $qty = max(1, (int) ($data['qty'] ?? 1));
        if ($qty > 20) {
            throw ValidationException::withMessages([
                'qty' => 'Maksimal 20 tiket per satu input transaksi manual.',
            ]);
        }

        $totalAmount = max(0, (int) ($data['total_amount'] ?? 0));
        $sendNotification = (bool) ($data['send_notification'] ?? false);
        $createAccount = array_key_exists('create_account', $data) ? (bool) $data['create_account'] : true;
        $requestedPassword = isset($data['account_password']) && trim((string) $data['account_password']) !== ''
            ? trim((string) $data['account_password'])
            : self::DEFAULT_BUYER_PASSWORD;

        $accountCredentials = null;

        /** @var TicketOrder $order */
        $order = DB::transaction(function () use ($event, $data, $qty, $totalAmount, $createAccount, $requestedPassword, &$accountCredentials) {
            /** @var TicketTier|null $tier */
            $tier = TicketTier::where('event_id', $event->id)
                ->whereKey((int) $data['tier_id'])
                ->where('is_active', true)
                ->lockForUpdate()
                ->first();

            if (! $tier) {
                throw ValidationException::withMessages([
                    'tier_id' => 'Kelas tiket tidak ditemukan atau tidak aktif.',
                ]);
            }

            if ($tier->availableQuota() < $qty) {
                throw ValidationException::withMessages([
                    'qty' => "Sisa kuota {$tier->name} hanya {$tier->availableQuota()} kursi.",
                ]);
            }

            $family = $this->resolveOptionalFamily($event->id, $data['family_id'] ?? null);
            $buyerName = trim((string) ($data['buyer_name'] ?? '')) ?: ($family?->parent_name ?? 'Pembeli Manual');
            $buyerPhone = $this->resolveNormalizedPhone((string) ($data['buyer_phone'] ?? ''), $family?->phone);
            $buyerEmail = $this->normalizeEmail($data['buyer_email'] ?? null) ?? $this->normalizeEmail($family?->email);

            $defaultHubId = $tier->default_hub_id ?: Hub::where('is_active', true)->value('id');
            $buyer = $this->resolveOrCreateBuyer($buyerName, $buyerPhone, $buyerEmail, $family, $defaultHubId);
            $accountCredentials = $this->ensureBuyerUserAccount(
                $buyerName,
                $buyerPhone,
                $buyerEmail,
                $family,
                $requestedPassword,
                $createAccount
            );

            $allocatedSeats = $this->allocateSeatsForManualCreation(
                $event->id,
                $tier->code,
                $qty,
                $data['seat_codes'] ?? null
            );

            $order = TicketOrder::create([
                'event_id' => $event->id,
                'buyer_id' => $buyer->id,
                'family_id' => $family?->id,
                'order_number' => 'MNL-'.now()->format('ymd').'-'.strtoupper(Str::random(5)),
                'channel' => 'manual',
                'total_amount' => $totalAmount,
                'qris_fee_amount' => 0,
                'donation_amount' => $tier->code === 'VVIP' ? $totalAmount : 0,
                'status' => 'paid',
                'expires_at' => null,
                'paid_at' => now(),
            ]);

            $tier->increment('sold_count', $qty);
            $amounts = $this->splitAmount($totalAmount, $qty);

            for ($i = 0; $i < $qty; $i++) {
                $seat = $allocatedSeats[$i] ?? null;
                $ticket = Ticket::create([
                    'event_id' => $event->id,
                    'ticket_order_id' => $order->id,
                    'buyer_id' => $buyer->id,
                    'family_id' => $family?->id,
                    'initial_tier_id' => $tier->id,
                    'current_tier_id' => $tier->id,
                    'ticket_code' => 'GLK-'.strtoupper(Str::random(6)),
                    'qr_token' => bin2hex(random_bytes(24)),
                    'holder_name' => $qty === 1 ? $buyerName : "{$buyerName} #".($i + 1),
                    'holder_phone' => $buyerPhone !== '' ? $buyerPhone : $buyer->phone,
                    'seat_code' => $seat?->seat_code,
                    'channel' => 'manual',
                    'initial_paid_amount' => $amounts[$i],
                    'total_paid_amount' => $amounts[$i],
                    'status' => TicketStatus::ACTIVE,
                ]);

                if ($seat) {
                    $seat->update([
                        'status' => 'SOLD',
                        'held_until' => null,
                        'held_by_order_id' => $order->id,
                        'ticket_id' => $ticket->id,
                    ]);
                }

                if ($tier->code === 'VVIP') {
                    $this->ensureVvipVoucher($ticket);
                }
            }

            return $order->load(['buyer', 'family', 'tickets.currentTier']);
        });

        if ($accountCredentials !== null) {
            $order->setAttribute('manual_account_info', $accountCredentials);
        }

        if ($sendNotification) {
            $this->notifier->notifyManualTicketIssued($order, $accountCredentials);
        }

        return $order;
    }

    public function updateOrder(TicketOrder $order, array $data): TicketOrder
    {
        return DB::transaction(function () use ($order, $data) {
            /** @var TicketOrder $lockedOrder */
            $lockedOrder = TicketOrder::whereKey($order->id)
                ->with(['buyer', 'tickets.currentTier'])
                ->lockForUpdate()
                ->firstOrFail();

            $family = $this->resolveOptionalFamily($lockedOrder->event_id, $data['family_id'] ?? null);
            $buyerName = trim((string) ($data['buyer_name'] ?? '')) ?: ($lockedOrder->buyer?->name ?? 'Pembeli');
            $buyerPhone = $this->resolveNormalizedPhone((string) ($data['buyer_phone'] ?? ''), $family?->phone ?? $lockedOrder->buyer?->phone);
            $buyerEmail = array_key_exists('buyer_email', $data)
                ? $this->normalizeEmail($data['buyer_email'])
                : $lockedOrder->buyer?->email;

            if ($lockedOrder->buyer) {
                $lockedOrder->buyer->update(array_filter([
                    'name' => $buyerName,
                    'phone' => $buyerPhone !== '' ? $buyerPhone : null,
                    'email' => $buyerEmail,
                ], fn ($val, $key) => $key === 'email' || $val !== null, ARRAY_FILTER_USE_BOTH));
            }

            $orderUpdates = [
                'family_id' => $family?->id,
            ];

            $activeTickets = $lockedOrder->tickets
                ->where('status', '!=', TicketStatus::CANCELLED->value)
                ->sortBy('id')
                ->values();

            if ($lockedOrder->channel === 'manual' && array_key_exists('total_amount', $data) && $data['total_amount'] !== null) {
                $newTotal = max(0, (int) $data['total_amount']);
                $orderUpdates['total_amount'] = $newTotal;
                $isVvipOrder = $activeTickets->contains(fn (Ticket $t) => $t->currentTier?->code === 'VVIP');
                if ($isVvipOrder) {
                    $orderUpdates['donation_amount'] = $newTotal;
                }

                if ($activeTickets->isNotEmpty()) {
                    $splits = $this->splitAmount($newTotal, $activeTickets->count());
                    foreach ($activeTickets as $idx => $ticket) {
                        $hasPaidUpgrade = TicketUpgrade::where('ticket_id', $ticket->id)->where('status', 'paid')->exists();
                        if (! $hasPaidUpgrade) {
                            $ticket->update([
                                'initial_paid_amount' => $splits[$idx],
                                'total_paid_amount' => $splits[$idx],
                            ]);
                        }
                    }
                }
            }

            $lockedOrder->update($orderUpdates);

            $lockedOrder->tickets()->update([
                'family_id' => $family?->id,
            ]);

            if ($family) {
                $this->ensureBuyerUserAccount(
                    $buyerName,
                    $buyerPhone,
                    $buyerEmail,
                    $family,
                    self::DEFAULT_BUYER_PASSWORD,
                    false
                );
            }

            if (! empty($data['tickets']) && is_array($data['tickets'])) {
                $ticketsById = $lockedOrder->tickets->keyBy('id');
                foreach ($data['tickets'] as $row) {
                    if (! is_array($row) || empty($row['id'])) {
                        continue;
                    }
                    /** @var Ticket|null $ticket */
                    $ticket = $ticketsById->get((int) $row['id']);
                    if (! $ticket) {
                        continue;
                    }
                    $tUpdates = [];
                    if (isset($row['holder_name']) && trim((string) $row['holder_name']) !== '') {
                        $tUpdates['holder_name'] = trim((string) $row['holder_name']);
                    }
                    if (array_key_exists('holder_phone', $row)) {
                        $tPhone = $row['holder_phone'] !== null ? PhoneNumber::normalize((string) $row['holder_phone']) : '';
                        $tUpdates['holder_phone'] = $tPhone !== '' ? $tPhone : $ticket->holder_phone;
                    }
                    if (! empty($tUpdates)) {
                        $ticket->update($tUpdates);
                    }
                }
            }

            return $lockedOrder->fresh(['buyer', 'family', 'tickets.currentTier']);
        });
    }

    public function updateTicket(Ticket $ticket, array $data): Ticket
    {
        return DB::transaction(function () use ($ticket, $data) {
            /** @var Ticket $lockedTicket */
            $lockedTicket = Ticket::whereKey($ticket->id)
                ->with(['order', 'currentTier'])
                ->lockForUpdate()
                ->firstOrFail();

            if ($lockedTicket->status === TicketStatus::CANCELLED) {
                throw ValidationException::withMessages([
                    'ticket' => 'Tiket yang sudah dibatalkan tidak dapat diubah.',
                ]);
            }

            $holderName = trim((string) ($data['holder_name'] ?? '')) ?: $lockedTicket->holder_name;
            $holderPhone = array_key_exists('holder_phone', $data)
                ? (PhoneNumber::normalize((string) $data['holder_phone']) ?: null)
                : $lockedTicket->holder_phone;

            $targetTierId = isset($data['tier_id']) && $data['tier_id']
                ? (int) $data['tier_id']
                : (int) $lockedTicket->current_tier_id;

            $tierChanged = $targetTierId !== (int) $lockedTicket->current_tier_id;
            $oldTier = $lockedTicket->currentTier;
            $newTier = $oldTier;

            if ($tierChanged) {
                $hasPaidUpgrade = TicketUpgrade::where('ticket_id', $lockedTicket->id)->where('status', 'paid')->exists();
                if ($hasPaidUpgrade) {
                    throw ValidationException::withMessages([
                        'tier_id' => 'Tiket yang sudah memiliki riwayat upgrade berbayar tidak bisa diganti kelasnya.',
                    ]);
                }

                $tierIdsToLock = array_values(array_unique([$lockedTicket->current_tier_id, $targetTierId]));
                sort($tierIdsToLock);
                $lockedTiers = TicketTier::where('event_id', $lockedTicket->event_id)
                    ->whereIn('id', $tierIdsToLock)
                    ->lockForUpdate()
                    ->get()
                    ->keyBy('id');

                $oldTier = $lockedTiers->get($lockedTicket->current_tier_id);
                $newTier = $lockedTiers->get($targetTierId);

                if (! $newTier || ! $newTier->is_active) {
                    throw ValidationException::withMessages([
                        'tier_id' => 'Kelas tiket tujuan tidak ditemukan atau tidak aktif.',
                    ]);
                }

                if ($newTier->availableQuota() < 1) {
                    throw ValidationException::withMessages([
                        'tier_id' => "Kuota kelas {$newTier->name} sudah penuh.",
                    ]);
                }

                if ($oldTier?->code === 'VVIP' && $newTier->code !== 'VVIP') {
                    $usedVoucher = BazarVoucher::where('ticket_id', $lockedTicket->id)->where('status', '!=', 'active')->exists();
                    if ($usedVoucher) {
                        throw ValidationException::withMessages([
                            'tier_id' => 'Voucher bazar VVIP tiket ini sudah digunakan, kelas tidak dapat dipindahkan.',
                        ]);
                    }
                    BazarVoucher::where('ticket_id', $lockedTicket->id)->where('status', 'active')->delete();
                }

                $countField = $lockedTicket->status === TicketStatus::PENDING_PAYMENT ? 'reserved_count' : 'sold_count';
                if ($oldTier && Ticket::countsAgainstTierQuota($lockedTicket->channel, $oldTier->code)) {
                    $oldTier->update([$countField => max(0, (int) $oldTier->{$countField} - 1)]);
                }
                if ($newTier && Ticket::countsAgainstTierQuota($lockedTicket->channel, $newTier->code)) {
                    $newTier->increment($countField);
                }
            }

            $seatCodeProvided = array_key_exists('seat_code', $data);
            $requestedSeatCode = $seatCodeProvided ? strtoupper(trim((string) ($data['seat_code'] ?? ''))) : null;
            $resolvedSeatCode = $this->syncSeatForTicketUpdate(
                $lockedTicket,
                $newTier?->code ?? '',
                $tierChanged,
                $seatCodeProvided,
                $requestedSeatCode
            );

            $ticketUpdates = [
                'holder_name' => $holderName,
                'holder_phone' => $holderPhone,
                'current_tier_id' => $targetTierId,
                'seat_code' => $resolvedSeatCode,
            ];

            if ($tierChanged && (int) $lockedTicket->initial_tier_id === (int) $lockedTicket->current_tier_id) {
                $ticketUpdates['initial_tier_id'] = $targetTierId;
            }

            if ($lockedTicket->order?->channel === 'manual' && array_key_exists('total_paid_amount', $data) && $data['total_paid_amount'] !== null) {
                $newPaid = max(0, (int) $data['total_paid_amount']);
                $ticketUpdates['total_paid_amount'] = $newPaid;
                $ticketUpdates['initial_paid_amount'] = $newPaid;
            }

            $lockedTicket->update($ticketUpdates);

            if ($newTier?->code === 'VVIP') {
                $this->ensureVvipVoucher($lockedTicket);
            }

            if ($lockedTicket->order && $lockedTicket->order->channel === 'manual') {
                $this->recalculateManualOrderTotal($lockedTicket->order);
            }

            return $lockedTicket->fresh(['order', 'currentTier', 'buyer']);
        });
    }

    public function deleteOrder(TicketOrder $order): void
    {
        DB::transaction(function () use ($order) {
            /** @var TicketOrder $lockedOrder */
            $lockedOrder = TicketOrder::whereKey($order->id)
                ->with(['tickets', 'payment'])
                ->lockForUpdate()
                ->firstOrFail();

            if ($lockedOrder->channel !== 'manual' && $lockedOrder->status === 'paid') {
                throw ValidationException::withMessages([
                    'order' => 'Order berbayar melalui payment gateway tidak dapat dihapus demi menjaga rekonsiliasi transaksi.',
                ]);
            }

            $tickets = Ticket::where('ticket_order_id', $lockedOrder->id)
                ->with('currentTier')
                ->lockForUpdate()
                ->get();
            foreach ($tickets as $ticket) {
                $this->assertTicketSafeToDelete($ticket);
            }

            $ticketIds = $tickets->pluck('id')->all();

            // Release VVIP & VIP seats tied to this order or its tickets
            VvipSeat::where('event_id', $lockedOrder->event_id)
                ->where(function ($q) use ($lockedOrder, $ticketIds) {
                    $q->where('held_by_order_id', $lockedOrder->id);
                    if (! empty($ticketIds)) {
                        $q->orWhereIn('ticket_id', $ticketIds);
                    }
                })
                ->lockForUpdate()
                ->update([
                    'status' => 'AVAILABLE',
                    'held_until' => null,
                    'held_by_order_id' => null,
                    'ticket_id' => null,
                ]);

            VipSeat::where('event_id', $lockedOrder->event_id)
                ->where(function ($q) use ($lockedOrder, $ticketIds) {
                    $q->where('held_by_order_id', $lockedOrder->id);
                    if (! empty($ticketIds)) {
                        $q->orWhereIn('ticket_id', $ticketIds);
                    }
                })
                ->lockForUpdate()
                ->update([
                    'status' => 'AVAILABLE',
                    'held_until' => null,
                    'held_by_order_id' => null,
                    'held_by_upgrade_id' => null,
                    'ticket_id' => null,
                ]);

            // Return quota for non-cancelled tickets that consumed tier stock
            $nonCancelled = $tickets->where('status', '!=', TicketStatus::CANCELLED->value);
            $quotaConsumingTickets = $nonCancelled->filter(fn (Ticket $t) => $t->consumesQuotaForTier($t->currentTier));
            if ($quotaConsumingTickets->isNotEmpty()) {
                $countsByTier = $quotaConsumingTickets->groupBy('current_tier_id')->map->count();
                $tierIds = $countsByTier->keys()->sort()->values();
                $countField = $lockedOrder->status === 'paid' ? 'sold_count' : (in_array($lockedOrder->status, ['in_cart', 'pending_payment'], true) ? 'reserved_count' : null);

                if ($countField) {
                    foreach ($tierIds as $tierId) {
                        $qty = (int) $countsByTier->get($tierId);
                        $tier = TicketTier::whereKey($tierId)->lockForUpdate()->first();
                        if ($tier) {
                            $tier->update([$countField => max(0, (int) $tier->{$countField} - $qty)]);
                        }
                    }
                }
            }

            if ($lockedOrder->channel === 'kk_claim' && $lockedOrder->family_id && $lockedOrder->status === 'paid') {
                $family = Family::whereKey($lockedOrder->family_id)->lockForUpdate()->first();
                if ($family) {
                    $family->update(['claimed_count' => max(0, (int) $family->claimed_count - $nonCancelled->count())]);
                }
            }

            if (! empty($ticketIds)) {
                BazarVoucher::whereIn('ticket_id', $ticketIds)->delete();
            }

            if ($lockedOrder->payment) {
                $lockedOrder->payment->delete();
            }

            $lockedOrder->delete();
        });
    }

    public function deleteTicket(Ticket $ticket): void
    {
        DB::transaction(function () use ($ticket) {
            /** @var Ticket $lockedTicket */
            $lockedTicket = Ticket::whereKey($ticket->id)
                ->with(['order.payment', 'currentTier'])
                ->lockForUpdate()
                ->firstOrFail();

            $order = $lockedTicket->order;
            if ($order && $order->channel !== 'manual' && $order->status === 'paid') {
                throw ValidationException::withMessages([
                    'ticket' => 'e-Ticket dari transaksi payment gateway yang sudah lunas tidak dapat dihapus.',
                ]);
            }

            $this->assertTicketSafeToDelete($lockedTicket);
            $this->releaseSeatsForTicket($lockedTicket);

            if ($lockedTicket->status !== TicketStatus::CANCELLED) {
                $tier = TicketTier::whereKey($lockedTicket->current_tier_id)->lockForUpdate()->first();
                if ($tier && $lockedTicket->consumesQuotaForTier($tier)) {
                    $countField = $lockedTicket->status === TicketStatus::PENDING_PAYMENT ? 'reserved_count' : 'sold_count';
                    $tier->update([$countField => max(0, (int) $tier->{$countField} - 1)]);
                }
            }

            BazarVoucher::where('ticket_id', $lockedTicket->id)->delete();
            $lockedTicket->delete();

            if ($order) {
                $remaining = Ticket::where('ticket_order_id', $order->id)->lockForUpdate()->get();
                if ($remaining->isEmpty()) {
                    if ($order->payment) {
                        $order->payment->delete();
                    }
                    $order->delete();
                } elseif ($order->channel === 'manual') {
                    $this->recalculateManualOrderTotal($order);
                }
            }
        });
    }

    private function resolveOptionalFamily(int $eventId, mixed $familyId): ?Family
    {
        if ($familyId === null || $familyId === '') {
            return null;
        }

        $family = Family::where('event_id', $eventId)->whereKey((int) $familyId)->first();
        if (! $family) {
            throw ValidationException::withMessages([
                'family_id' => 'Data KK Wali Murid tidak ditemukan untuk edisi acara aktif.',
            ]);
        }

        return $family;
    }

    private function resolveNormalizedPhone(string $rawPhone, ?string $fallback = null): string
    {
        $trimmed = trim($rawPhone);
        $source = $trimmed !== '' ? $trimmed : (string) $fallback;
        $normalized = PhoneNumber::normalize($source);

        if ($trimmed !== '' && strlen($normalized) < 9) {
            throw ValidationException::withMessages([
                'buyer_phone' => 'Nomor WhatsApp/HP pembeli minimal 9 digit angka.',
            ]);
        }

        if ($normalized === '') {
            throw ValidationException::withMessages([
                'buyer_phone' => 'Nomor WhatsApp/HP pembeli wajib diisi.',
            ]);
        }

        return $normalized;
    }

    private function normalizeEmail(?string $raw): ?string
    {
        $trimmed = strtolower(trim((string) $raw));

        return $trimmed !== '' ? $trimmed : null;
    }

    private function ensureBuyerUserAccount(
        string $name,
        string $phone,
        ?string $email,
        ?Family $family,
        string $plainPassword,
        bool $createIfMissing
    ): ?array {
        $candidates = PhoneNumber::candidates($phone);
        $existingUser = $email ? User::where('email', $email)->first() : null;
        if (! $existingUser && ! empty($candidates)) {
            $existingUser = User::whereIn('phone', $candidates)->first();
        }

        if ($existingUser) {
            if ($existingUser->role === UserRole::BUYER) {
                $updates = [];
                if ($phone !== '' && ! $existingUser->phone) {
                    $updates['phone'] = $phone;
                }
                if ($email && str_ends_with((string) $existingUser->email, '@buyer.galaksi.local')) {
                    if (! User::where('email', $email)->where('id', '!=', $existingUser->id)->exists()) {
                        $updates['email'] = $email;
                    }
                }
                if ($family && $existingUser->buyer_account_type !== 'parent') {
                    $updates['buyer_account_type'] = 'parent';
                }
                if (! empty($updates)) {
                    $existingUser->update($updates);
                }
            }

            if ($family) {
                $family->users()->syncWithoutDetaching([
                    $existingUser->id => [
                        'relationship_label' => 'Wali Murid',
                        'linked_at' => now(),
                    ],
                ]);
            }

            return [
                'created' => false,
                'user_id' => $existingUser->id,
                'identifier' => $existingUser->phone ?: $existingUser->email,
                'password' => null,
            ];
        }

        if (! $createIfMissing) {
            return null;
        }

        $loginEmail = $email;
        if (! $loginEmail || User::where('email', $loginEmail)->exists()) {
            $baseDigits = preg_replace('/\D+/', '', $phone) ?: Str::lower(Str::random(8));
            $loginEmail = "wa.{$baseDigits}@buyer.galaksi.local";
            while (User::where('email', $loginEmail)->exists()) {
                $loginEmail = "wa.{$baseDigits}.".Str::lower(Str::random(4)).'@buyer.galaksi.local';
            }
        }

        $user = User::create([
            'name' => $name,
            'email' => $loginEmail,
            'phone' => $phone,
            'password' => Hash::make($plainPassword),
            'role' => UserRole::BUYER,
            'is_active' => true,
            'buyer_account_type' => $family ? 'parent' : 'general',
        ]);

        if ($family) {
            $family->users()->syncWithoutDetaching([
                $user->id => [
                    'relationship_label' => 'Wali Murid',
                    'linked_at' => now(),
                ],
            ]);
        }

        return [
            'created' => true,
            'user_id' => $user->id,
            'identifier' => $phone !== '' ? $phone : $loginEmail,
            'password' => $plainPassword,
        ];
    }

    private function resolveOrCreateBuyer(string $name, string $phone, ?string $email, ?Family $family, ?int $defaultHubId): Buyer
    {
        if ($family) {
            $buyer = $this->parentService->ensureFamilyBuyer($family, $defaultHubId);
            $updates = [];
            if ($email && ! $buyer->email) {
                $updates['email'] = $email;
            }
            if ($defaultHubId && ! $buyer->default_hub_id) {
                $updates['default_hub_id'] = $defaultHubId;
            }
            if (! empty($updates)) {
                $buyer->update($updates);
            }

            return $buyer;
        }

        $candidates = PhoneNumber::candidates($phone);
        $buyer = ! empty($candidates) ? Buyer::whereIn('phone', $candidates)->first() : null;
        if (! $buyer && $email) {
            $buyer = Buyer::where('email', $email)->first();
        }

        if ($buyer) {
            $updates = [];
            if ($name !== '' && ($buyer->name === '' || $buyer->name === 'Pembeli Manual')) {
                $updates['name'] = $name;
            }
            if ($email && ! $buyer->email) {
                $updates['email'] = $email;
            }
            if ($defaultHubId && ! $buyer->default_hub_id) {
                $updates['default_hub_id'] = $defaultHubId;
            }
            if (! empty($updates)) {
                $buyer->update($updates);
            }

            return $buyer;
        }

        return Buyer::create([
            'name' => $name,
            'phone' => $phone,
            'email' => $email,
            'portal_token' => 'BYR-'.strtoupper(Str::random(12)),
            'default_hub_id' => $defaultHubId,
        ]);
    }

    /**
     * @param  array<int, string>|null  $requestedCodes
     * @return Collection<int, VipSeat|VvipSeat>
     */
    private function allocateSeatsForManualCreation(int $eventId, string $tierCode, int $qty, ?array $requestedCodes): Collection
    {
        $codes = collect($requestedCodes ?? [])
            ->map(fn ($c) => strtoupper(trim((string) $c)))
            ->filter()
            ->values();

        if ($codes->unique()->count() !== $codes->count()) {
            throw ValidationException::withMessages([
                'seat_codes' => 'Nomor kursi yang dipilih tidak boleh ganda.',
            ]);
        }

        if (in_array($tierCode, ['VIP1', 'VIP2'], true)) {
            if (VipSeat::where('event_id', $eventId)->count() === 0) {
                VipSeat::syncForEventQuota($eventId);
            }

            if ($codes->isNotEmpty()) {
                if ($codes->count() !== $qty) {
                    throw ValidationException::withMessages([
                        'seat_codes' => "Jumlah kursi yang dipilih harus tepat {$qty} sesuai jumlah tiket.",
                    ]);
                }

                $seats = VipSeat::where('event_id', $eventId)
                    ->where('tier_code', $tierCode)
                    ->whereIn('seat_code', $codes->all())
                    ->orderBy('id')
                    ->lockForUpdate()
                    ->get()
                    ->keyBy('seat_code');

                $ordered = collect();
                foreach ($codes as $code) {
                    $seat = $seats->get($code);
                    if (! $seat) {
                        throw ValidationException::withMessages([
                            'seat_codes' => "Kursi {$code} tidak termasuk zona {$tierCode}.",
                        ]);
                    }
                    if ($seat->status !== 'AVAILABLE') {
                        throw ValidationException::withMessages([
                            'seat_codes' => "Kursi {$code} sudah terisi atau sedang ditahan pembeli lain.",
                        ]);
                    }
                    $ordered->push($seat);
                }

                return $ordered;
            }

            return VipSeat::where('event_id', $eventId)
                ->where('tier_code', $tierCode)
                ->where('status', 'AVAILABLE')
                ->orderBy('row_label')
                ->orderBy('seat_number')
                ->limit($qty)
                ->lockForUpdate()
                ->get();
        }

        if ($tierCode === 'VVIP' && $codes->isNotEmpty()) {
            if (VvipSeat::where('event_id', $eventId)->count() === 0) {
                VvipSeat::syncForEventQuota($eventId);
            }

            if ($codes->count() > $qty) {
                throw ValidationException::withMessages([
                    'seat_codes' => "Maksimal pilih {$qty} kursi VVIP sesuai jumlah tiket.",
                ]);
            }

            $seats = VvipSeat::where('event_id', $eventId)
                ->whereIn('seat_code', $codes->all())
                ->orderBy('id')
                ->lockForUpdate()
                ->get()
                ->keyBy('seat_code');

            $ordered = collect();
            foreach ($codes as $code) {
                $seat = $seats->get($code);
                if (! $seat) {
                    throw ValidationException::withMessages([
                        'seat_codes' => "Kursi VVIP {$code} tidak valid.",
                    ]);
                }
                if ($seat->status !== 'AVAILABLE') {
                    throw ValidationException::withMessages([
                        'seat_codes' => "Kursi VVIP {$code} sudah terisi.",
                    ]);
                }
                $ordered->push($seat);
            }

            return $ordered;
        }

        return collect();
    }

    private function syncSeatForTicketUpdate(
        Ticket $ticket,
        string $targetTierCode,
        bool $tierChanged,
        bool $seatCodeProvided,
        ?string $requestedSeatCode
    ): ?string {
        $currentSeat = $ticket->seat_code;

        if (! $tierChanged && ! $seatCodeProvided) {
            return $currentSeat;
        }

        if (! $tierChanged && $seatCodeProvided && $requestedSeatCode === (string) $currentSeat) {
            return $currentSeat;
        }

        $this->releaseSeatsForTicket($ticket);

        if ($targetTierCode === 'FESTIVAL') {
            return null;
        }

        $targetSeatStatus = $ticket->status === TicketStatus::PENDING_PAYMENT ? 'HELD' : 'SOLD';
        $heldUntil = $ticket->status === TicketStatus::PENDING_PAYMENT ? $ticket->order?->expires_at : null;

        if (in_array($targetTierCode, ['VIP1', 'VIP2'], true)) {
            if (VipSeat::where('event_id', $ticket->event_id)->count() === 0) {
                VipSeat::syncForEventQuota($ticket->event_id);
            }

            if ($seatCodeProvided && $requestedSeatCode !== '' && $requestedSeatCode !== null) {
                $seat = VipSeat::where('event_id', $ticket->event_id)
                    ->where('tier_code', $targetTierCode)
                    ->where('seat_code', $requestedSeatCode)
                    ->lockForUpdate()
                    ->first();

                if (! $seat || $seat->status !== 'AVAILABLE') {
                    throw ValidationException::withMessages([
                        'seat_code' => "Kursi {$requestedSeatCode} tidak tersedia pada zona {$targetTierCode}.",
                    ]);
                }
            } else {
                $seat = VipSeat::where('event_id', $ticket->event_id)
                    ->where('tier_code', $targetTierCode)
                    ->where('status', 'AVAILABLE')
                    ->orderBy('row_label')
                    ->orderBy('seat_number')
                    ->lockForUpdate()
                    ->first();
            }

            if ($seat) {
                $seat->update([
                    'status' => $targetSeatStatus,
                    'held_until' => $heldUntil,
                    'held_by_order_id' => $ticket->ticket_order_id,
                    'held_by_upgrade_id' => null,
                    'ticket_id' => $targetSeatStatus === 'SOLD' ? $ticket->id : null,
                ]);

                return $seat->seat_code;
            }

            return null;
        }

        if ($targetTierCode === 'VVIP') {
            if (! $seatCodeProvided || $requestedSeatCode === '' || $requestedSeatCode === null) {
                return null;
            }

            if (VvipSeat::where('event_id', $ticket->event_id)->count() === 0) {
                VvipSeat::syncForEventQuota($ticket->event_id);
            }

            $seat = VvipSeat::where('event_id', $ticket->event_id)
                ->where('seat_code', $requestedSeatCode)
                ->lockForUpdate()
                ->first();

            if (! $seat || $seat->status !== 'AVAILABLE') {
                throw ValidationException::withMessages([
                    'seat_code' => "Kursi VVIP {$requestedSeatCode} tidak tersedia.",
                ]);
            }

            $seat->update([
                'status' => $targetSeatStatus,
                'held_until' => $heldUntil,
                'held_by_order_id' => $ticket->ticket_order_id,
                'ticket_id' => $targetSeatStatus === 'SOLD' ? $ticket->id : null,
            ]);

            return $seat->seat_code;
        }

        return null;
    }

    private function releaseSeatsForTicket(Ticket $ticket): void
    {
        $scopeToTicket = function ($q) use ($ticket) {
            $q->where('ticket_id', $ticket->id);
            if ($ticket->seat_code && $ticket->ticket_order_id) {
                $q->orWhere(function ($q2) use ($ticket) {
                    $q2->where('held_by_order_id', $ticket->ticket_order_id)
                        ->where('seat_code', $ticket->seat_code);
                });
            }
        };

        VipSeat::where('event_id', $ticket->event_id)
            ->where($scopeToTicket)
            ->where('status', '!=', 'AVAILABLE')
            ->lockForUpdate()
            ->update([
                'status' => 'AVAILABLE',
                'held_until' => null,
                'held_by_order_id' => null,
                'held_by_upgrade_id' => null,
                'ticket_id' => null,
            ]);

        VvipSeat::where('event_id', $ticket->event_id)
            ->where($scopeToTicket)
            ->where('status', '!=', 'AVAILABLE')
            ->lockForUpdate()
            ->update([
                'status' => 'AVAILABLE',
                'held_until' => null,
                'held_by_order_id' => null,
                'ticket_id' => null,
            ]);
    }

    private function assertTicketSafeToDelete(Ticket $ticket): void
    {
        if ($ticket->status === TicketStatus::CHECKED_IN) {
            throw ValidationException::withMessages([
                'ticket' => "Tiket {$ticket->ticket_code} sudah digunakan check-in di Gate sehingga tidak dapat dihapus.",
            ]);
        }

        $hasPaidUpgrade = TicketUpgrade::where('ticket_id', $ticket->id)->where('status', 'paid')->exists();
        if ($hasPaidUpgrade) {
            throw ValidationException::withMessages([
                'ticket' => "Tiket {$ticket->ticket_code} memiliki transaksi upgrade berbayar sehingga tidak dapat dihapus.",
            ]);
        }

        $hasUsedVoucher = BazarVoucher::where('ticket_id', $ticket->id)->where('status', '!=', 'active')->exists();
        if ($hasUsedVoucher) {
            throw ValidationException::withMessages([
                'ticket' => "Voucher bazar VVIP pada tiket {$ticket->ticket_code} sudah digunakan sehingga tidak dapat dihapus.",
            ]);
        }
    }

    private function recalculateManualOrderTotal(TicketOrder $order): void
    {
        $tickets = Ticket::where('ticket_order_id', $order->id)
            ->where('status', '!=', TicketStatus::CANCELLED->value)
            ->with('currentTier:id,code')
            ->get();

        $total = (int) $tickets->sum('total_paid_amount');
        $hasVvip = $tickets->contains(fn (Ticket $t) => $t->currentTier?->code === 'VVIP');

        $order->update([
            'total_amount' => $total,
            'donation_amount' => $hasVvip ? $total : 0,
        ]);
    }

    private function ensureVvipVoucher(Ticket $ticket): void
    {
        BazarVoucher::firstOrCreate(
            ['ticket_id' => $ticket->id],
            [
                'event_id' => $ticket->event_id,
                'buyer_id' => $ticket->buyer_id,
                'code' => 'VCR-'.strtoupper(Str::random(6)),
                'amount' => BazarVoucher::DEFAULT_VVIP_AMOUNT,
                'status' => 'active',
            ]
        );
    }

    /**
     * @return array<int, int>
     */
    private function splitAmount(int $total, int $parts): array
    {
        $base = intdiv($total, $parts);
        $remainder = $total - ($base * $parts);
        $result = [];
        for ($i = 0; $i < $parts; $i++) {
            $result[] = $base + ($i === 0 ? $remainder : 0);
        }

        return $result;
    }
}
