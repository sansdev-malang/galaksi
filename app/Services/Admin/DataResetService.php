<?php

namespace App\Services\Admin;

use App\Enums\TicketStatus;
use App\Enums\UserRole;
use App\Models\BazarVoucher;
use App\Models\Buyer;
use App\Models\Coverage;
use App\Models\Event;
use App\Models\Family;
use App\Models\FoodOrder;
use App\Models\FoodOrderItem;
use App\Models\FoodOrderLog;
use App\Models\FoodPaymentBatch;
use App\Models\MenuItem;
use App\Models\NotificationLog;
use App\Models\Payment;
use App\Models\PaymentTest;
use App\Models\PushSubscription;
use App\Models\Runner;
use App\Models\Sponsor;
use App\Models\SponsorInquiry;
use App\Models\Tenant;
use App\Models\Ticket;
use App\Models\TicketCheckinLog;
use App\Models\TicketOrder;
use App\Models\TicketTier;
use App\Models\TicketUpgrade;
use App\Models\User;
use App\Models\VipSeat;
use App\Models\VvipSeat;
use App\Services\Families\FamilyImportService;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class DataResetService
{
    public const ALLOWED_TARGETS = [
        'tickets_all',
        'ticket_pending',
        'ticket_upgrades',
        'vvip_seats',
        'ticket_checkins',
        'family_links',
        'family_claimed_quota',
        'family_records',
        'food_orders',
        'bazar_vouchers_reset',
        'bazar_vouchers_delete',
        'menu_stock_restore',
        'tenants_and_menus',
        'runners',
        'buyer_accounts',
        'operator_accounts',
        'sponsor_inquiries',
        'sponsors',
        'coverages',
        'notification_logs',
        'payment_tests_pending',
        'payment_tests_all',
    ];

    /**
     * Collect live record counts for every granular reset option on the given active event.
     *
     * @return array<string, mixed>
     */
    public function getStats(Event $event): array
    {
        $ticketIds = Ticket::where('event_id', $event->id)->pluck('id');
        $tenantIds = Tenant::where('event_id', $event->id)->pluck('id');
        $families = Family::where('event_id', $event->id)->get(['id', 'children', 'claimed_count']);

        $unitStudents = ['PAUD' => 0, 'SD' => 0, 'SMP' => 0];
        $unitFamilies = ['PAUD' => 0, 'SD' => 0, 'SMP' => 0];
        $familyImport = app(FamilyImportService::class);

        foreach ($families as $fam) {
            $seen = [];
            foreach ($fam->children ?? [] as $child) {
                $unit = $familyImport->normalizeUnit((string) ($child['unit'] ?? 'PAUD'));
                if (! isset($unitStudents[$unit])) {
                    continue;
                }
                $unitStudents[$unit]++;
                $seen[$unit] = true;
            }
            foreach (array_keys($seen) as $u) {
                $unitFamilies[$u]++;
            }
        }

        return [
            'ticketing' => [
                'tickets_all' => Ticket::where('event_id', $event->id)->count(),
                'ticket_orders' => TicketOrder::where('event_id', $event->id)->count(),
                'ticket_pending' => TicketOrder::where('event_id', $event->id)
                    ->whereIn('status', ['in_cart', 'pending_payment', 'expired', 'cancelled'])
                    ->count()
                    + TicketUpgrade::whereIn('ticket_id', $ticketIds)->where('status', 'pending_payment')->count(),
                'ticket_upgrades' => TicketUpgrade::whereIn('ticket_id', $ticketIds)->count(),
                'vvip_seats_occupied' => VvipSeat::where('event_id', $event->id)->where('status', '!=', 'AVAILABLE')->count(),
                'ticket_checkins' => Ticket::where('event_id', $event->id)->where('status', TicketStatus::CHECKED_IN)->count(),
            ],
            'families' => [
                'total_families' => $families->count(),
                'claimed_families' => $families->where('claimed_count', '>', 0)->count(),
                'linked_accounts' => $families->isEmpty() ? 0 : DB::table('family_user')->whereIn('family_id', $families->pluck('id'))->count(),
                'unit_students' => $unitStudents,
                'unit_families' => $unitFamilies,
            ],
            'bazar' => [
                'food_orders' => FoodOrder::where('event_id', $event->id)->count(),
                'food_batches' => FoodPaymentBatch::where('event_id', $event->id)->count(),
                'bazar_vouchers_used' => BazarVoucher::where('event_id', $event->id)->where('status', '!=', 'active')->count(),
                'bazar_vouchers_all' => BazarVoucher::where('event_id', $event->id)->count(),
                'menu_unavailable_or_reserved' => $tenantIds->isEmpty()
                    ? 0
                    : MenuItem::whereIn('tenant_id', $tenantIds)->where(fn ($q) => $q->where('is_available', false)->orWhere('reserved_qty', '>', 0))->count(),
                'tenants' => $tenantIds->count(),
                'menu_items' => $tenantIds->isEmpty() ? 0 : MenuItem::whereIn('tenant_id', $tenantIds)->count(),
                'runners' => Runner::where('event_id', $event->id)->count(),
            ],
            'users' => [
                'buyer_accounts' => User::where('role', UserRole::BUYER)->count(),
                'operator_accounts' => User::whereIn('role', [
                    UserRole::GATE_OFFICER,
                    UserRole::HUB_OFFICER,
                    UserRole::TENANT,
                    UserRole::RUNNER,
                ])->count(),
            ],
            'content' => [
                'sponsor_inquiries' => SponsorInquiry::where('event_id', $event->id)->count(),
                'sponsors' => Sponsor::where('event_id', $event->id)->count(),
                'coverages' => Coverage::where('event_id', $event->id)->count(),
            ],
            'logs_and_tests' => [
                'notification_logs' => NotificationLog::count(),
                'payment_tests_pending' => PaymentTest::where('status', '!=', 'paid')->count(),
                'payment_tests_all' => PaymentTest::count(),
            ],
        ];
    }

    /**
     * Execute selective data reset inside a single database transaction.
     *
     * @param  array<int, string>  $targets
     * @param  array<int, string>  $familyUnits
     * @return array<int, string> Human-readable summary lines of performed resets
     */
    public function execute(Event $event, array $targets, array $familyUnits = [], ?int $actingUserId = null): array
    {
        $selected = array_values(array_unique(array_intersect($targets, self::ALLOWED_TARGETS)));
        if (empty($selected)) {
            throw ValidationException::withMessages([
                'targets' => 'Pilih minimal satu jenis data yang ingin direset.',
            ]);
        }

        $targetSet = array_flip($selected);
        $normalizedUnits = array_values(array_unique(array_intersect(
            array_map(fn ($u) => strtoupper(trim((string) $u)), $familyUnits),
            FamilyImportService::VALID_UNITS
        )));

        $messages = [];

        DB::transaction(function () use ($event, $targetSet, $normalizedUnits, $actingUserId, &$messages) {
            // 1. TICKETING, KURSI & CHECK-IN
            if (isset($targetSet['tickets_all'])) {
                $orderIds = TicketOrder::where('event_id', $event->id)->pluck('id');
                $ticketIds = Ticket::where('event_id', $event->id)->pluck('id');
                $upgradeIds = $ticketIds->isEmpty() ? collect() : TicketUpgrade::whereIn('ticket_id', $ticketIds)->pluck('id');

                if ($orderIds->isNotEmpty()) {
                    Payment::where('payable_type', TicketOrder::class)->whereIn('payable_id', $orderIds)->delete();
                }
                if ($upgradeIds->isNotEmpty()) {
                    Payment::where('payable_type', TicketUpgrade::class)->whereIn('payable_id', $upgradeIds)->delete();
                }

                $checkinLogsDeleted = $ticketIds->isEmpty() ? 0 : TicketCheckinLog::whereIn('ticket_id', $ticketIds)->delete();
                $upgradesDeleted = $ticketIds->isEmpty() ? 0 : TicketUpgrade::whereIn('ticket_id', $ticketIds)->delete();

                VvipSeat::where('event_id', $event->id)->update([
                    'status' => 'AVAILABLE',
                    'held_until' => null,
                    'held_by_order_id' => null,
                    'ticket_id' => null,
                ]);

                VipSeat::where('event_id', $event->id)->update([
                    'status' => 'AVAILABLE',
                    'held_until' => null,
                    'held_by_order_id' => null,
                    'held_by_upgrade_id' => null,
                    'ticket_id' => null,
                ]);

                if ($ticketIds->isNotEmpty()) {
                    $voucherIds = BazarVoucher::whereIn('ticket_id', $ticketIds)->pluck('id');
                    if ($voucherIds->isNotEmpty()) {
                        FoodPaymentBatch::where('event_id', $event->id)
                            ->whereIn('voucher_id', $voucherIds)
                            ->update(['voucher_id' => null]);
                        BazarVoucher::whereIn('id', $voucherIds)->delete();
                    }
                }

                $ticketsDeleted = Ticket::where('event_id', $event->id)->delete();
                $ordersDeleted = TicketOrder::where('event_id', $event->id)->delete();

                TicketTier::where('event_id', $event->id)->update([
                    'reserved_count' => 0,
                    'sold_count' => 0,
                ]);
                Family::where('event_id', $event->id)->update(['claimed_count' => 0]);

                $messages[] = "Ticketing penuh direset ({$ordersDeleted} order, {$ticketsDeleted} tiket, {$upgradesDeleted} upgrade, {$checkinLogsDeleted} log gate; kuota & VVIP kembali utuh)";
            } else {
                if (isset($targetSet['ticket_pending'])) {
                    $pendingOrderIds = TicketOrder::where('event_id', $event->id)
                        ->whereIn('status', ['in_cart', 'pending_payment', 'expired', 'cancelled'])
                        ->pluck('id');

                    $eventTicketIds = Ticket::where('event_id', $event->id)->pluck('id');
                    $pendingUpgradeIds = $eventTicketIds->isEmpty()
                        ? collect()
                        : TicketUpgrade::whereIn('ticket_id', $eventTicketIds)
                            ->whereIn('status', ['pending_payment', 'expired', 'cancelled'])
                            ->pluck('id');

                    if ($pendingOrderIds->isNotEmpty()) {
                        VvipSeat::where('event_id', $event->id)
                            ->whereIn('held_by_order_id', $pendingOrderIds)
                            ->update([
                                'status' => 'AVAILABLE',
                                'held_until' => null,
                                'held_by_order_id' => null,
                            ]);
                        VipSeat::where('event_id', $event->id)
                            ->whereIn('held_by_order_id', $pendingOrderIds)
                            ->update([
                                'status' => 'AVAILABLE',
                                'held_until' => null,
                                'held_by_order_id' => null,
                                'held_by_upgrade_id' => null,
                            ]);
                        Payment::where('payable_type', TicketOrder::class)->whereIn('payable_id', $pendingOrderIds)->delete();
                        Ticket::whereIn('ticket_order_id', $pendingOrderIds)->delete();
                        TicketOrder::whereIn('id', $pendingOrderIds)->delete();
                    }

                    if ($pendingUpgradeIds->isNotEmpty()) {
                        VipSeat::where('event_id', $event->id)
                            ->whereIn('held_by_upgrade_id', $pendingUpgradeIds)
                            ->update([
                                'status' => 'AVAILABLE',
                                'held_until' => null,
                                'held_by_upgrade_id' => null,
                            ]);
                        Payment::where('payable_type', TicketUpgrade::class)->whereIn('payable_id', $pendingUpgradeIds)->delete();
                        TicketUpgrade::whereIn('id', $pendingUpgradeIds)->delete();
                    }

                    $this->recalculateEventTicketCounters($event->id);
                    $messages[] = "Order & upgrade pending/kedaluwarsa dibersihkan ({$pendingOrderIds->count()} order, {$pendingUpgradeIds->count()} upgrade)";
                }

                if (isset($targetSet['ticket_upgrades'])) {
                    $eventTickets = Ticket::where('event_id', $event->id)->get();
                    $eventTicketIds = $eventTickets->pluck('id');
                    $upgradeIds = $eventTicketIds->isEmpty() ? collect() : TicketUpgrade::whereIn('ticket_id', $eventTicketIds)->pluck('id');

                    if ($upgradeIds->isNotEmpty()) {
                        Payment::where('payable_type', TicketUpgrade::class)->whereIn('payable_id', $upgradeIds)->delete();
                    }

                    foreach ($eventTickets as $ticket) {
                        if ((int) $ticket->current_tier_id !== (int) $ticket->initial_tier_id || $ticket->upgraded_at !== null) {
                            $wasVvipChannel = $ticket->channel === 'kk_vvip';
                            if (! $wasVvipChannel) {
                                VvipSeat::where('event_id', $event->id)
                                    ->where('ticket_id', $ticket->id)
                                    ->update([
                                        'status' => 'AVAILABLE',
                                        'held_until' => null,
                                        'held_by_order_id' => null,
                                        'ticket_id' => null,
                                    ]);
                                VipSeat::where('event_id', $event->id)
                                    ->where('ticket_id', $ticket->id)
                                    ->update([
                                        'status' => 'AVAILABLE',
                                        'held_until' => null,
                                        'held_by_order_id' => null,
                                        'held_by_upgrade_id' => null,
                                        'ticket_id' => null,
                                    ]);
                            }

                            $ticket->update([
                                'current_tier_id' => $ticket->initial_tier_id,
                                'total_paid_amount' => $ticket->initial_paid_amount,
                                'upgraded_at' => null,
                                'seat_code' => $wasVvipChannel ? $ticket->seat_code : null,
                            ]);
                        }
                    }

                    if ($eventTicketIds->isNotEmpty()) {
                        $allUpgradeIds = TicketUpgrade::whereIn('ticket_id', $eventTicketIds)->pluck('id');
                        if ($allUpgradeIds->isNotEmpty()) {
                            VipSeat::where('event_id', $event->id)
                                ->whereIn('held_by_upgrade_id', $allUpgradeIds)
                                ->update([
                                    'status' => 'AVAILABLE',
                                    'held_until' => null,
                                    'held_by_upgrade_id' => null,
                                ]);
                        }
                    }

                    $deletedUpgrades = $eventTicketIds->isEmpty() ? 0 : TicketUpgrade::whereIn('ticket_id', $eventTicketIds)->delete();
                    $this->recalculateEventTicketCounters($event->id);
                    $messages[] = "Riwayat upgrade tiket direset ({$deletedUpgrades} transaksi upgrade dikembalikan ke tier awal)";
                }

                if (isset($targetSet['vvip_seats'])) {
                    $seatReset = VvipSeat::where('event_id', $event->id)
                        ->where('status', '!=', 'AVAILABLE')
                        ->update([
                            'status' => 'AVAILABLE',
                            'held_until' => null,
                            'held_by_order_id' => null,
                            'ticket_id' => null,
                        ]);
                    $vipSeatReset = VipSeat::where('event_id', $event->id)
                        ->where('status', '!=', 'AVAILABLE')
                        ->update([
                            'status' => 'AVAILABLE',
                            'held_until' => null,
                            'held_by_order_id' => null,
                            'held_by_upgrade_id' => null,
                            'ticket_id' => null,
                        ]);
                    Ticket::where('event_id', $event->id)->whereNotNull('seat_code')->update(['seat_code' => null]);
                    $messages[] = 'Kursi VVIP & VIP direset menjadi AVAILABLE ('.($seatReset + $vipSeatReset).' kursi dibebaskan)';
                }

                if (isset($targetSet['ticket_checkins'])) {
                    $ticketIds = Ticket::where('event_id', $event->id)->pluck('id');
                    $logsCount = $ticketIds->isEmpty() ? 0 : TicketCheckinLog::whereIn('ticket_id', $ticketIds)->delete();
                    $ticketsReverted = Ticket::where('event_id', $event->id)
                        ->where('status', TicketStatus::CHECKED_IN)
                        ->update([
                            'status' => TicketStatus::ACTIVE,
                            'checked_in_at' => null,
                            'checked_in_by' => null,
                        ]);
                    $messages[] = "Status check-in gate direset ({$ticketsReverted} tiket kembali ACTIVE, {$logsCount} log scan dihapus)";
                }
            }

            // 2. DATA WALI MURID / KK (PER UNIT ATAU SELURUH UNIT)
            $hasFamilyAction = isset($targetSet['family_links']) || isset($targetSet['family_claimed_quota']) || isset($targetSet['family_records']);
            if ($hasFamilyAction) {
                $familyImport = app(FamilyImportService::class);
                $allFamilies = Family::where('event_id', $event->id)->get();
                $allUnitsSelected = empty($normalizedUnits) || count($normalizedUnits) === count(FamilyImportService::VALID_UNITS);
                $unitLabel = $allUnitsSelected ? 'semua unit' : implode(', ', $normalizedUnits);

                $matchingFamilyIds = [];
                foreach ($allFamilies as $fam) {
                    if ($allUnitsSelected) {
                        $matchingFamilyIds[] = $fam->id;

                        continue;
                    }
                    foreach ($fam->children ?? [] as $child) {
                        $u = $familyImport->normalizeUnit((string) ($child['unit'] ?? 'PAUD'));
                        if (in_array($u, $normalizedUnits, true)) {
                            $matchingFamilyIds[] = $fam->id;
                            break;
                        }
                    }
                }

                if (isset($targetSet['family_links']) && ! empty($matchingFamilyIds)) {
                    $detached = DB::table('family_user')->whereIn('family_id', $matchingFamilyIds)->delete();
                    $messages[] = "Tautan akun wali murid dilepas untuk {$unitLabel} ({$detached} tautan)";
                }

                if (isset($targetSet['family_claimed_quota']) && ! empty($matchingFamilyIds)) {
                    $quotaReset = Family::whereIn('id', $matchingFamilyIds)->update(['claimed_count' => 0]);
                    $messages[] = "Kuota klaim wali murid direset ke 0 untuk {$unitLabel} ({$quotaReset} KK)";
                }

                if (isset($targetSet['family_records'])) {
                    if ($allUnitsSelected) {
                        $deletedFamilies = Family::where('event_id', $event->id)->delete();
                        $messages[] = "Seluruh data wali murid KK dihapus ({$deletedFamilies} KK)";
                    } else {
                        $removedChildren = 0;
                        $deletedFamilies = 0;
                        $updatedFamilies = 0;

                        foreach ($allFamilies as $fam) {
                            $children = is_array($fam->children) ? $fam->children : [];
                            $kept = [];
                            $removedInRow = 0;
                            foreach ($children as $child) {
                                $u = $familyImport->normalizeUnit((string) ($child['unit'] ?? 'PAUD'));
                                if (in_array($u, $normalizedUnits, true)) {
                                    $removedInRow++;
                                } else {
                                    $kept[] = $child;
                                }
                            }

                            if ($removedInRow === 0) {
                                continue;
                            }

                            $removedChildren += $removedInRow;
                            if (empty($kept)) {
                                $fam->delete();
                                $deletedFamilies++;
                            } else {
                                $fam->update(['children' => array_values($kept)]);
                                $updatedFamilies++;
                            }
                        }

                        $messages[] = "Data siswa wali murid unit {$unitLabel} dihapus ({$removedChildren} siswa dihapus, {$deletedFamilies} KK dihapus utuh, {$updatedFamilies} KK lintas unit dipertahankan dengan sisa anaknya)";
                    }
                }

                if (isset($targetSet['family_links']) || isset($targetSet['family_records'])) {
                    User::where('role', UserRole::BUYER)
                        ->where('buyer_account_type', 'parent')
                        ->whereNotExists(fn ($q) => $q->select(DB::raw(1))->from('family_user')->whereColumn('family_user.user_id', 'users.id'))
                        ->update(['buyer_account_type' => null]);
                }
            }

            // 3. BAZAR F&B, TENANT, RUNNER & VOUCHER
            if (isset($targetSet['tenants_and_menus']) || isset($targetSet['food_orders'])) {
                $batchIds = FoodPaymentBatch::where('event_id', $event->id)->pluck('id');
                if ($batchIds->isNotEmpty()) {
                    Payment::where('payable_type', FoodPaymentBatch::class)->whereIn('payable_id', $batchIds)->delete();
                    BazarVoucher::where('event_id', $event->id)
                        ->whereIn('used_batch_id', $batchIds)
                        ->update(['used_batch_id' => null]);
                }

                $orderIds = FoodOrder::where('event_id', $event->id)->pluck('id');
                if ($orderIds->isNotEmpty()) {
                    FoodOrderLog::whereIn('food_order_id', $orderIds)->delete();
                    FoodOrderItem::whereIn('food_order_id', $orderIds)->delete();
                }

                $ordersDeleted = FoodOrder::where('event_id', $event->id)->delete();
                $batchesDeleted = FoodPaymentBatch::where('event_id', $event->id)->delete();

                $tenantIds = Tenant::where('event_id', $event->id)->pluck('id');
                if ($tenantIds->isNotEmpty()) {
                    MenuItem::whereIn('tenant_id', $tenantIds)->update(['reserved_qty' => 0]);
                }

                if (isset($targetSet['tenants_and_menus'])) {
                    $menusDeleted = $tenantIds->isEmpty() ? 0 : MenuItem::whereIn('tenant_id', $tenantIds)->delete();
                    $tenantsDeleted = Tenant::where('event_id', $event->id)->delete();
                    $messages[] = "Tenant, menu & transaksi F&B terkait dihapus ({$tenantsDeleted} tenant, {$menusDeleted} menu, {$ordersDeleted} order)";
                } else {
                    $messages[] = "Transaksi & keuangan bazar F&B dikosongkan ({$ordersDeleted} order, {$batchesDeleted} batch pembayaran; stok hold di-nolkan)";
                }
            }

            if (isset($targetSet['bazar_vouchers_delete'])) {
                FoodPaymentBatch::where('event_id', $event->id)->whereNotNull('voucher_id')->update(['voucher_id' => null]);
                $vouchersDeleted = BazarVoucher::where('event_id', $event->id)->delete();
                $messages[] = "Seluruh voucher bazar VVIP dihapus ({$vouchersDeleted} voucher)";
            } elseif (isset($targetSet['bazar_vouchers_reset'])) {
                FoodPaymentBatch::where('event_id', $event->id)->whereNotNull('voucher_id')->update(['voucher_id' => null]);
                $vouchersRestored = BazarVoucher::where('event_id', $event->id)
                    ->where('status', '!=', 'active')
                    ->update([
                        'status' => 'active',
                        'used_at' => null,
                        'used_batch_id' => null,
                    ]);
                $messages[] = "Voucher bazar terpakai dipulihkan menjadi aktif kembali ({$vouchersRestored} voucher)";
            }

            if (isset($targetSet['menu_stock_restore']) && ! isset($targetSet['tenants_and_menus'])) {
                $tenantIds = Tenant::where('event_id', $event->id)->pluck('id');
                $restored = $tenantIds->isEmpty()
                    ? 0
                    : MenuItem::whereIn('tenant_id', $tenantIds)->update([
                        'is_available' => true,
                        'reserved_qty' => 0,
                    ]);
                $messages[] = "Ketersediaan & reservasi stok menu bazar dipulihkan ({$restored} menu diset tersedia)";
            }

            if (isset($targetSet['runners'])) {
                FoodOrder::where('event_id', $event->id)->whereNotNull('runner_id')->update(['runner_id' => null]);
                $runnersDeleted = Runner::where('event_id', $event->id)->delete();
                $messages[] = "Data runner/kurir bazar dihapus ({$runnersDeleted} runner)";
            }

            // 4. AKUN PENGGUNA & PEMBELI (ADMIN & SUPERADMIN SELALU AMAN)
            if (isset($targetSet['buyer_accounts'])) {
                $buyerUserQuery = User::where('role', UserRole::BUYER);
                if ($actingUserId) {
                    $buyerUserQuery->where('id', '!=', $actingUserId);
                }
                $buyerUserIds = $buyerUserQuery->pluck('id');
                if ($buyerUserIds->isNotEmpty()) {
                    PushSubscription::whereIn('user_id', $buyerUserIds)->delete();
                    DB::table('family_user')->whereIn('user_id', $buyerUserIds)->delete();
                    User::whereIn('id', $buyerUserIds)->delete();
                }

                // Hapus profil Buyer yang sudah tidak punya transaksi aktif/historis agar order tak ikut ter-cascade
                $orphanBuyers = Buyer::doesntHave('ticketOrders')
                    ->doesntHave('tickets')
                    ->doesntHave('foodOrders')
                    ->doesntHave('bazarVouchers')
                    ->delete();

                $messages[] = "Akun pembeli / wali murid dihapus ({$buyerUserIds->count()} user pembeli, {$orphanBuyers} profil pembeli kosong; akun admin tetap aman)";
            }

            if (isset($targetSet['operator_accounts'])) {
                $opQuery = User::whereIn('role', [
                    UserRole::GATE_OFFICER,
                    UserRole::HUB_OFFICER,
                    UserRole::TENANT,
                    UserRole::RUNNER,
                ]);
                if ($actingUserId) {
                    $opQuery->where('id', '!=', $actingUserId);
                }
                $opIds = $opQuery->pluck('id');
                if ($opIds->isNotEmpty()) {
                    PushSubscription::whereIn('user_id', $opIds)->delete();
                    Runner::whereIn('user_id', $opIds)->delete();
                    Tenant::whereIn('user_id', $opIds)->update(['user_id' => null]);
                    User::whereIn('id', $opIds)->delete();
                }
                $messages[] = "Akun petugas lapangan (Gate/Hub/Tenant/Runner) dihapus ({$opIds->count()} akun)";
            }

            // 5. KONTEN, SPONSOR & LIPUTAN
            if (isset($targetSet['sponsor_inquiries'])) {
                $inqDeleted = SponsorInquiry::where('event_id', $event->id)->delete();
                $messages[] = "Pengajuan sponsor masuk dihapus ({$inqDeleted} inquiry)";
            }
            if (isset($targetSet['sponsors'])) {
                $spDeleted = Sponsor::where('event_id', $event->id)->delete();
                $messages[] = "Daftar sponsor resmi dihapus ({$spDeleted} sponsor)";
            }
            if (isset($targetSet['coverages'])) {
                $covDeleted = Coverage::where('event_id', $event->id)->delete();
                $messages[] = "Data liputan acara dihapus ({$covDeleted} item)";
            }

            // 6. LOG SISTEM & LAB UJI BAYAR
            if (isset($targetSet['notification_logs'])) {
                $logsDeleted = NotificationLog::query()->delete();
                $messages[] = "Log notifikasi WhatsApp/Email dikosongkan ({$logsDeleted} baris)";
            }

            if (isset($targetSet['payment_tests_all'])) {
                Payment::where('payable_type', PaymentTest::class)->delete();
                $testsDeleted = PaymentTest::query()->delete();
                $messages[] = "Seluruh daftar Uji Pembayaran & Reimburse dihapus ({$testsDeleted} transaksi uji)";
            } elseif (isset($targetSet['payment_tests_pending'])) {
                $nonPaidIds = PaymentTest::where('status', '!=', 'paid')->pluck('id');
                if ($nonPaidIds->isNotEmpty()) {
                    Payment::where('payable_type', PaymentTest::class)->whereIn('payable_id', $nonPaidIds)->delete();
                    PaymentTest::whereIn('id', $nonPaidIds)->delete();
                }
                $messages[] = "Uji Pembayaran berstatus pending/kedaluwarsa/batal dihapus ({$nonPaidIds->count()} baris; yang lunas/reimburse tetap aman)";
            }
        });

        return $messages;
    }

    private function recalculateEventTicketCounters(int $eventId): void
    {
        $tiers = TicketTier::where('event_id', $eventId)->lockForUpdate()->get();
        foreach ($tiers as $tier) {
            $soldQuery = Ticket::where('event_id', $eventId)
                ->where('current_tier_id', $tier->id)
                ->whereIn('status', [TicketStatus::ACTIVE->value, TicketStatus::CHECKED_IN->value]);

            $pendingTicketQuery = Ticket::where('event_id', $eventId)
                ->where('current_tier_id', $tier->id)
                ->where('status', TicketStatus::PENDING_PAYMENT->value)
                ->whereHas('order', fn ($q) => $q->whereIn('status', ['in_cart', 'pending_payment']));

            if ($tier->code === 'FESTIVAL') {
                $soldQuery->where('channel', '!=', 'kk_claim');
                $pendingTicketQuery->where('channel', '!=', 'kk_claim');
            }

            $soldCount = $soldQuery->count();
            $pendingTicketReserved = $pendingTicketQuery->count();

            $pendingUpgradeReserved = TicketUpgrade::where('to_tier_id', $tier->id)
                ->where('status', 'pending_payment')
                ->whereHas('ticket', fn ($q) => $q->where('event_id', $eventId))
                ->count();

            $tier->update([
                'sold_count' => $soldCount,
                'reserved_count' => $pendingTicketReserved + $pendingUpgradeReserved,
            ]);
        }

        // Recompute claimed_count for families on this event from active/pending KK claim tickets
        $claimedByFamily = Ticket::where('event_id', $eventId)
            ->whereNotNull('family_id')
            ->where('channel', 'kk_claim')
            ->whereIn('status', [TicketStatus::ACTIVE->value, TicketStatus::CHECKED_IN->value, TicketStatus::PENDING_PAYMENT->value])
            ->selectRaw('family_id, COUNT(*) as cnt')
            ->groupBy('family_id')
            ->pluck('cnt', 'family_id');

        Family::where('event_id', $eventId)->update(['claimed_count' => 0]);
        foreach ($claimedByFamily as $famId => $cnt) {
            Family::where('id', $famId)->update(['claimed_count' => (int) $cnt]);
        }
    }
}
