<?php

namespace App\Http\Controllers;

use App\Enums\TicketStatus;
use App\Models\Event;
use App\Models\Ticket;
use App\Models\TicketCheckinLog;
use App\Models\TicketTier;
use App\Services\Ticketing\GateCheckInService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class GateCheckInController extends Controller
{
    public function index(): Response
    {
        $event = Event::where('is_active', true)->firstOrFail();

        $ticketCounts = Ticket::where('event_id', $event->id)
            ->whereIn('status', [TicketStatus::ACTIVE->value, TicketStatus::CHECKED_IN->value])
            ->selectRaw('current_tier_id, status, COUNT(*) as agg')
            ->groupBy('current_tier_id', 'status')
            ->get();

        $tiers = TicketTier::where('event_id', $event->id)
            ->orderBy('level')
            ->get()
            ->map(function (TicketTier $tier) use ($ticketCounts) {
                $checkedIn = 0;
                $activeCount = 0;
                foreach ($ticketCounts as $row) {
                    if ((int) $row->current_tier_id !== (int) $tier->id) {
                        continue;
                    }
                    $statusVal = $row->status instanceof TicketStatus ? $row->status->value : (string) $row->status;
                    if ($statusVal === TicketStatus::CHECKED_IN->value) {
                        $checkedIn = (int) $row->agg;
                    } elseif ($statusVal === TicketStatus::ACTIVE->value) {
                        $activeCount = (int) $row->agg;
                    }
                }

                return [
                    'id' => $tier->id,
                    'name' => $tier->name,
                    'code' => $tier->code,
                    'level' => $tier->level,
                    'wristband_color' => $tier->wristband_color,
                    'wristband_label' => $tier->resolvedWristbandLabel(),
                    'sold_count' => $checkedIn + $activeCount,
                    'checked_in_count' => $checkedIn,
                ];
            });

        $recentLogs = TicketCheckinLog::whereHas('ticket', fn ($q) => $q->where('event_id', $event->id))
            ->with(['ticket:id,ticket_code,holder_name', 'tierAtScan:id,name,wristband_color,wristband_label', 'scannedBy:id,name'])
            ->latest('scanned_at')
            ->limit(15)
            ->get()
            ->map(fn (TicketCheckinLog $log) => [
                'id' => $log->id,
                'ticket_code' => $log->ticket?->ticket_code,
                'holder_name' => $log->ticket?->holder_name,
                'action' => $log->action,
                'tier' => $log->tierAtScan?->name,
                'wristband_color' => $log->tierAtScan?->wristband_color,
                'wristband_label' => $log->tierAtScan?->resolvedWristbandLabel(),
                'gate_label' => $log->gate_label,
                'scanned_by' => $log->scannedBy?->name,
                'scanned_at' => $log->scanned_at?->timezone('Asia/Jakarta')->format('H:i:s'),
            ]);

        $readyTickets = Ticket::where('event_id', $event->id)
            ->where(function ($q) {
                $q->where('status', TicketStatus::ACTIVE)
                    ->orWhereHas('upgrades', fn ($uq) => $uq->where('status', 'paid')->whereNull('fulfilled_at'));
            })
            ->with(['currentTier:id,name,code,wristband_color,wristband_label'])
            ->latest('id')
            ->limit(30)
            ->get()
            ->map(fn (Ticket $t) => [
                'id' => $t->id,
                'ticket_code' => $t->ticket_code,
                'holder_name' => $t->holder_name,
                'holder_phone' => $t->holder_phone,
                'seat_code' => $t->seat_code,
                'tier_name' => $t->currentTier?->name,
                'wristband_color' => $t->currentTier?->wristband_color,
                'wristband_label' => $t->currentTier?->resolvedWristbandLabel(),
                'status' => $t->status->value,
            ]);

        return Inertia::render('gate/Receptionist', [
            'event' => [
                'id' => $event->id,
                'name' => $event->name,
            ],
            'tiers' => $tiers,
            'readyTickets' => $readyTickets,
            'recentLogs' => $recentLogs,
        ]);
    }

    public function lookup(Request $request, GateCheckInService $gateService): JsonResponse
    {
        $validated = $request->validate([
            'query' => 'required|string|max:120',
            'mode' => 'nullable|string|in:main_desk,zone_usher',
            'required_min_level' => 'nullable|integer|min:1|max:10',
        ]);

        $raw = trim($validated['query']);
        $mode = $validated['mode'] ?? 'main_desk';
        $requiredMinLevel = isset($validated['required_min_level']) ? (int) $validated['required_min_level'] : null;

        // Try exact QR token or exact ticket code first.
        $exactTicket = Ticket::where('qr_token', $raw)
            ->orWhere('ticket_code', strtoupper($raw))
            ->first();

        if ($exactTicket) {
            return response()->json([
                'match_type' => 'exact',
                'ticket' => $gateService->inspectTicket($exactTicket, $mode, $requiredMinLevel),
                'candidates' => [],
            ]);
        }

        // Manual fallback search by name or phone for Receptionist desk.
        $digits = preg_replace('/\D+/', '', $raw) ?? '';
        $candidates = Ticket::with('currentTier:id,name,wristband_color')
            ->where(function ($q) use ($raw, $digits) {
                $q->where('holder_name', 'like', "%{$raw}%")
                    ->orWhere('ticket_code', 'like', '%'.strtoupper($raw).'%');
                if ($digits !== '') {
                    $q->orWhere('holder_phone', 'like', "%{$digits}%");
                }
            })
            ->limit(10)
            ->get()
            ->map(fn (Ticket $t) => [
                'id' => $t->id,
                'ticket_code' => $t->ticket_code,
                'holder_name' => $t->holder_name,
                'holder_phone' => $t->holder_phone,
                'tier_name' => $t->currentTier?->name,
                'wristband_color' => $t->currentTier?->wristband_color,
                'status' => $t->status->value,
            ]);

        if ($candidates->count() === 1) {
            $single = Ticket::find($candidates->first()['id']);

            return response()->json([
                'match_type' => 'exact',
                'ticket' => $gateService->inspectTicket($single, $mode, $requiredMinLevel),
                'candidates' => [],
            ]);
        }

        return response()->json([
            'match_type' => 'list',
            'ticket' => null,
            'candidates' => $candidates,
        ]);
    }

    public function verify(Request $request, GateCheckInService $gateService): JsonResponse
    {
        $validated = $request->validate([
            'ticket_id' => 'required|integer|exists:tickets,id',
            'action' => 'required|string|in:main_checkin,upgrade_exchange,zone_verify',
            'gate_label' => 'nullable|string|max:80',
        ]);

        $ticket = Ticket::findOrFail($validated['ticket_id']);
        $result = $gateService->confirm(
            $ticket,
            $request->user(),
            $validated['action'],
            ($validated['gate_label'] ?? '') ?: 'Meja Resepsionis Utama'
        );

        return response()->json($result, $result['ok'] ? 200 : 422);
    }
}
