<?php

namespace App\Services\Ticketing;

use App\Enums\TicketStatus;
use App\Events\GateCheckInUpdated;
use App\Models\Ticket;
use App\Models\TicketCheckinLog;
use App\Models\TicketUpgrade;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class GateCheckInService
{
    public function inspectTicket(Ticket $ticket, string $mode = 'main_desk', ?int $requiredMinLevel = null): array
    {
        $ticket->load([
            'currentTier',
            'initialTier',
            'buyer',
            'family:id,parent_name,kk_number',
            'checkedInBy:id,name',
            'upgrades' => fn ($q) => $q->with(['fromTier:id,name', 'toTier:id,name'])->where('status', 'paid')->latest('paid_at'),
            'checkinLogs' => fn ($q) => $q->with(['tierAtScan:id,name', 'scannedBy:id,name'])->limit(5),
        ]);

        $unfulfilledUpgrade = $ticket->upgrades->first(fn (TicketUpgrade $u) => $u->fulfilled_at === null);

        $state = 'invalid';
        $headline = 'Tiket Tidak Valid';
        $message = 'Tiket belum dibayar atau sudah dibatalkan.';
        $canConfirm = false;
        $actionType = null;

        if ($ticket->status === TicketStatus::ACTIVE) {
            if ($mode === 'zone_usher') {
                $allowed = ! $requiredMinLevel || $ticket->currentTier->level >= $requiredMinLevel;
                $state = $allowed ? 'zone_allowed' : 'zone_denied';
                $headline = $allowed ? 'AKSES ZONA DIIZINKAN (Belum Check-in Meja Utama)' : 'AKSES ZONA DITOLAK';
                $message = $allowed
                    ? 'Arahkan pengunjung check-in di Meja Resepsionis terlebih dahulu untuk mengambil gelang.'
                    : "Tier tiket saat ini ({$ticket->currentTier->name}) belum memenuhi syarat zona.";
                $canConfirm = $allowed;
                $actionType = $allowed ? 'zone_verify' : null;
            } else {
                $state = 'valid_checkin';
                $headline = 'SIAP CHECK-IN';
                $message = "Serahkan {$ticket->currentTier->resolvedWristbandLabel()} ({$ticket->currentTier->name}).";
                $canConfirm = true;
                $actionType = 'main_checkin';
            }
        } elseif ($ticket->status === TicketStatus::CHECKED_IN) {
            if ($mode === 'zone_usher') {
                $allowed = ! $requiredMinLevel || $ticket->currentTier->level >= $requiredMinLevel;
                $state = $allowed ? 'zone_allowed' : 'zone_denied';
                $headline = $allowed ? "AKSES ZONA {$ticket->currentTier->name} DIIZINKAN" : 'AKSES ZONA DITOLAK';
                $message = $allowed
                    ? 'Pengunjung valid berada di zona ini.'
                    : "Tiket hanya untuk kelas {$ticket->currentTier->name}. Pengunjung dapat upgrade dari HP.";
                $canConfirm = $allowed;
                $actionType = $allowed ? 'zone_verify' : null;
            } elseif ($unfulfilledUpgrade) {
                $state = 'upgrade_exchange_pending';
                $headline = "UPGRADE TERDETEKSI ({$unfulfilledUpgrade->fromTier?->name} → {$unfulfilledUpgrade->toTier?->name})";
                $message = "Pengunjung sudah upgrade setelah check-in. Tukar gelang lama ke {$ticket->currentTier->resolvedWristbandLabel()} ({$ticket->currentTier->name}).";
                $canConfirm = true;
                $actionType = 'upgrade_exchange';
            } else {
                $state = 'already_checked_in';
                $checkedAt = $ticket->checked_in_at?->format('H:i:s d M Y') ?? '-';
                $officer = $ticket->checkedInBy?->name ?? 'Petugas';
                $headline = 'SUDAH CHECK-IN SEBELUMNYA';
                $message = "Tiket ini sudah masuk pada {$checkedAt} oleh {$officer}.";
                $canConfirm = false;
            }
        }

        return [
            'id' => $ticket->id,
            'ticket_code' => $ticket->ticket_code,
            'holder_name' => $ticket->holder_name,
            'holder_phone' => $ticket->holder_phone,
            'seat_code' => $ticket->seat_code,
            'channel' => $ticket->channel,
            'family_name' => $ticket->family?->parent_name,
            'buyer_name' => $ticket->buyer?->name,
            'status' => $ticket->status->value,
            'tier' => [
                'id' => $ticket->currentTier->id,
                'name' => $ticket->currentTier->name,
                'code' => $ticket->currentTier->code,
                'level' => $ticket->currentTier->level,
                'wristband_color' => $ticket->currentTier->wristband_color,
                'wristband_label' => $ticket->currentTier->resolvedWristbandLabel(),
                'open_gate_label' => $ticket->currentTier->open_gate_label,
                'benefits' => $ticket->currentTier->benefits ?? [],
            ],
            'initial_tier_name' => $ticket->initialTier?->name,
            'total_paid_amount' => $ticket->total_paid_amount,
            'checked_in_at' => $ticket->checked_in_at?->format('H:i:s d M Y'),
            'checked_in_by' => $ticket->checkedInBy?->name,
            'unfulfilled_upgrade' => $unfulfilledUpgrade ? [
                'id' => $unfulfilledUpgrade->id,
                'upgrade_number' => $unfulfilledUpgrade->upgrade_number,
                'from_tier' => $unfulfilledUpgrade->fromTier?->name,
                'to_tier' => $unfulfilledUpgrade->toTier?->name,
                'paid_at' => $unfulfilledUpgrade->paid_at?->format('H:i:s'),
            ] : null,
            'verification' => [
                'state' => $state,
                'headline' => $headline,
                'message' => $message,
                'can_confirm' => $canConfirm,
                'action_type' => $actionType,
            ],
            'recent_logs' => $ticket->checkinLogs->map(fn (TicketCheckinLog $log) => [
                'action' => $log->action,
                'tier' => $log->tierAtScan?->name,
                'gate_label' => $log->gate_label,
                'scanned_by' => $log->scannedBy?->name,
                'scanned_at' => $log->scanned_at?->format('H:i:s'),
            ]),
        ];
    }

    public function confirm(Ticket $ticket, User $officer, string $action, string $gateLabel = 'Meja Resepsionis Utama'): array
    {
        $result = DB::transaction(function () use ($ticket, $officer, $action, $gateLabel) {
            /** @var Ticket $locked */
            $locked = Ticket::whereKey($ticket->id)->with('currentTier')->lockForUpdate()->firstOrFail();

            if ($action === 'main_checkin') {
                if ($locked->status === TicketStatus::CHECKED_IN) {
                    TicketCheckinLog::create([
                        'ticket_id' => $locked->id,
                        'action' => 'duplicate_blocked',
                        'tier_id_at_scan' => $locked->current_tier_id,
                        'gate_label' => $gateLabel,
                        'scanned_by' => $officer->id,
                        'scanned_at' => now(),
                    ]);

                    return ['ok' => false, 'message' => 'Tiket sudah pernah check-in sebelumnya.', 'ticket' => $this->inspectTicket($locked)];
                }

                if ($locked->status !== TicketStatus::ACTIVE) {
                    return ['ok' => false, 'message' => 'Status tiket belum aktif / belum dibayar.', 'ticket' => $this->inspectTicket($locked)];
                }

                $locked->update([
                    'status' => TicketStatus::CHECKED_IN,
                    'checked_in_at' => now(),
                    'checked_in_by' => $officer->id,
                ]);

                // If buyer upgraded before first check-in, mark all paid upgrades fulfilled with this wristband handover.
                TicketUpgrade::where('ticket_id', $locked->id)
                    ->where('status', 'paid')
                    ->whereNull('fulfilled_at')
                    ->update([
                        'fulfilled_at' => now(),
                        'fulfilled_by' => $officer->id,
                    ]);

                TicketCheckinLog::create([
                    'ticket_id' => $locked->id,
                    'action' => 'main_checkin',
                    'tier_id_at_scan' => $locked->current_tier_id,
                    'gate_label' => $gateLabel,
                    'scanned_by' => $officer->id,
                    'scanned_at' => now(),
                ]);

                return ['ok' => true, 'message' => "Check-in berhasil ({$locked->currentTier->name}).", 'ticket' => $this->inspectTicket($locked)];
            }

            if ($action === 'upgrade_exchange') {
                $updated = TicketUpgrade::where('ticket_id', $locked->id)
                    ->where('status', 'paid')
                    ->whereNull('fulfilled_at')
                    ->update([
                        'fulfilled_at' => now(),
                        'fulfilled_by' => $officer->id,
                    ]);

                if ($updated === 0) {
                    return ['ok' => false, 'message' => 'Penukaran gelang upgrade ini sudah pernah diproses.', 'ticket' => $this->inspectTicket($locked)];
                }

                TicketCheckinLog::create([
                    'ticket_id' => $locked->id,
                    'action' => 'upgrade_exchange',
                    'tier_id_at_scan' => $locked->current_tier_id,
                    'gate_label' => $gateLabel,
                    'scanned_by' => $officer->id,
                    'scanned_at' => now(),
                ]);

                return ['ok' => true, 'message' => "Penukaran gelang upgrade {$locked->currentTier->name} tercatat.", 'ticket' => $this->inspectTicket($locked)];
            }

            TicketCheckinLog::create([
                'ticket_id' => $locked->id,
                'action' => 'zone_verify',
                'tier_id_at_scan' => $locked->current_tier_id,
                'gate_label' => $gateLabel,
                'scanned_by' => $officer->id,
                'scanned_at' => now(),
            ]);

            return ['ok' => true, 'message' => "Akses zona {$locked->currentTier->name} terverifikasi.", 'ticket' => $this->inspectTicket($locked, 'zone_usher')];
        });

        if ($result['ok']) {
            try {
                broadcast(new GateCheckInUpdated(
                    eventId: (int) $ticket->event_id,
                    ticketId: (int) $ticket->id,
                    ticketCode: (string) $ticket->ticket_code,
                    action: $action,
                    actorId: (int) $officer->id,
                    actorName: $officer->name,
                ));
            } catch (\Throwable) {
                // Keep gate check-in working even if Reverb socket server is offline locally.
            }
        }

        return $result;
    }
}
