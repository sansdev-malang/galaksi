<?php

namespace App\Http\Controllers;

use App\Enums\FoodOrderStatus;
use App\Models\Buyer;
use App\Models\Event;
use App\Models\Family;
use App\Models\FoodOrder;
use App\Models\NotificationLog;
use App\Models\TicketOrder;
use App\Models\User;
use App\Services\Settings\SiteSettingService;
use App\Support\PhoneNumber;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class NotificationFeedController extends Controller
{
    public function __invoke(Request $request, SiteSettingService $siteSettings): JsonResponse
    {
        $user = $request->user();
        $sessionBuyerId = $request->session()->get('buyer_portal_id');
        $sessionFamilyId = $request->session()->get('parent_family_id');
        $activeEventId = $siteSettings->getActiveEventId() ?? Event::where('is_active', true)->value('id');

        $buyerIds = collect();
        $primaryBuyer = null;

        if ($sessionBuyerId) {
            $sessionBuyer = Buyer::find($sessionBuyerId);
            if ($sessionBuyer) {
                $primaryBuyer = $sessionBuyer;
                $buyerIds->push($sessionBuyer->id);
            }
        }

        if ($user) {
            $email = strtolower(trim((string) ($user->email ?? '')));
            $phone = PhoneNumber::normalize((string) ($user->phone ?? ''));

            $matchedBuyers = Buyer::query()
                ->when($email !== '' || $phone !== '', function ($q) use ($email, $phone) {
                    $q->where(function ($sub) use ($email, $phone) {
                        if ($email !== '') {
                            $sub->orWhere('email', $email);
                        }
                        if ($phone !== '') {
                            $candidates = PhoneNumber::candidates($phone);
                            if (! empty($candidates)) {
                                $sub->orWhereIn('phone', $candidates);
                            }
                        }
                    });
                }, fn ($q) => $q->whereRaw('1 = 0'))
                ->get(['id', 'portal_token']);

            foreach ($matchedBuyers as $b) {
                $buyerIds->push($b->id);
                $primaryBuyer ??= $b;
            }
        }

        $familyIds = collect();
        $primaryFamily = null;

        if ($user && $activeEventId) {
            $linkedFamily = $user->linkedFamilyForEvent($activeEventId);
            if ($linkedFamily) {
                $primaryFamily = $linkedFamily;
                $familyIds->push($linkedFamily->id);
                if ($linkedFamily->buyer_id) {
                    $buyerIds->push($linkedFamily->buyer_id);
                    $primaryBuyer ??= $linkedFamily->buyer;
                }
            }
        }

        if ($sessionFamilyId) {
            $sessionFamily = Family::whereKey($sessionFamilyId)->where('is_active', true)->first();
            if ($sessionFamily) {
                $primaryFamily ??= $sessionFamily;
                $familyIds->push($sessionFamily->id);
                if ($sessionFamily->buyer_id) {
                    $buyerIds->push($sessionFamily->buyer_id);
                    $primaryBuyer ??= $sessionFamily->buyer;
                }
            }
        }

        $buyerIds = $buyerIds->filter()->unique()->values();
        $familyIds = $familyIds->filter()->unique()->values();

        abort_if(! $user && $buyerIds->isEmpty() && $familyIds->isEmpty(), 401);

        $buyerPortalUrl = $primaryBuyer?->portal_token
            ? route('buyer.portal', $primaryBuyer->portal_token, false)
            : null;
        $parentPortalUrl = $primaryFamily ? '/parent/dashboard' : null;
        $defaultPortalUrl = $buyerPortalUrl
            ?? ($primaryFamily ? '/parent/vvip' : ($user && ! $user->isBuyer() ? '/dashboard' : '/'));
        $defaultTicketUrl = $buyerPortalUrl
            ?? ($user && ! $user->isBuyer() ? '/dashboard' : '/e-ticket?tab=tickets');
        $defaultBazarUrl = $buyerPortalUrl
            ? "{$buyerPortalUrl}#pesanan-bazar-section"
            : '/bazar';

        $logs = NotificationLog::query()
            ->where(function ($q) use ($user, $buyerIds, $familyIds) {
                if ($user) {
                    $q->orWhere(function ($sub) use ($user) {
                        $sub->where('recipient_type', User::class)
                            ->where('recipient_id', $user->id);
                    });
                }
                if ($buyerIds->isNotEmpty()) {
                    $q->orWhere(function ($sub) use ($buyerIds) {
                        $sub->where('recipient_type', Buyer::class)
                            ->whereIn('recipient_id', $buyerIds->all());
                    });
                }
                if ($familyIds->isNotEmpty()) {
                    $q->orWhere(function ($sub) use ($familyIds) {
                        $sub->where('recipient_type', Family::class)
                            ->whereIn('recipient_id', $familyIds->all());
                    });
                }
            })
            ->whereNotIn('event_key', ['password.reset', 'auth.password_reset'])
            ->latest('id')
            ->limit(40)
            ->get();

        $dedupedLogs = [];
        foreach ($logs as $log) {
            $payload = is_array($log->payload) ? $log->payload : [];
            $meta = is_array($payload['meta'] ?? null) ? $payload['meta'] : [];
            $entityRef = $meta['order_id'] ?? $meta['order_number'] ?? $meta['payment_code'] ?? $log->id;
            $dedupKey = "{$log->event_key}|{$entityRef}";

            if (! isset($dedupedLogs[$dedupKey]) || ($dedupedLogs[$dedupKey]->channel !== 'webpush' && $log->channel === 'webpush')) {
                $dedupedLogs[$dedupKey] = $log;
            }
        }

        $seenOrderIds = [];
        $items = collect();

        foreach ($dedupedLogs as $log) {
            $payload = is_array($log->payload) ? $log->payload : [];
            $meta = is_array($payload['meta'] ?? null) ? $payload['meta'] : [];
            if (! empty($meta['order_id'])) {
                $seenOrderIds[(int) $meta['order_id']] = true;
            }

            $timestamp = $log->sent_at ?? $log->created_at ?? now();
            $title = trim((string) ($payload['title'] ?? '')) ?: $this->fallbackTitleForEvent((string) $log->event_key);
            $body = trim((string) ($payload['body'] ?? ''));

            if ($body === '') {
                $body = $this->cleanWhatsappBody((string) ($payload['message'] ?? ''));
            }

            $rawUrl = trim((string) ($payload['url'] ?? ''));
            $url = $this->resolveNotificationUrl(
                $rawUrl,
                (string) $log->event_key,
                $parentPortalUrl,
                $buyerPortalUrl,
                $defaultTicketUrl,
                $defaultBazarUrl,
                $defaultPortalUrl,
            );

            $items->push([
                'id' => 'log-'.$log->id,
                'title' => $title,
                'body' => $body !== '' ? $body : 'Ketuk untuk melihat detail pembaruan.',
                'url' => $url,
                'category' => $this->categoryForEvent((string) $log->event_key),
                'time_label' => $timestamp->timezone('Asia/Jakarta')->format('d M, H:i').' WIB',
                'timestamp' => $timestamp->getTimestamp(),
            ]);
        }

        // Synthesize recent order/ticket activity for buyer/parent portals if no log exists yet (e.g., KK claims or active bazar workflow)
        if ($buyerIds->isNotEmpty() || $familyIds->isNotEmpty()) {
            $recentTicketOrders = TicketOrder::query()
                ->when($activeEventId, fn ($q) => $q->where('event_id', $activeEventId))
                ->where('status', 'paid')
                ->where(function ($q) use ($buyerIds, $familyIds) {
                    if ($buyerIds->isNotEmpty()) {
                        $q->orWhereIn('buyer_id', $buyerIds->all());
                    }
                    if ($familyIds->isNotEmpty()) {
                        $q->orWhereIn('family_id', $familyIds->all());
                    }
                })
                ->withCount('tickets')
                ->latest('paid_at')
                ->limit(4)
                ->get();

            foreach ($recentTicketOrders as $ticketOrder) {
                $alreadyCovered = collect($dedupedLogs)->contains(function (NotificationLog $l) use ($ticketOrder) {
                    $meta = is_array($l->payload['meta'] ?? null) ? $l->payload['meta'] : [];

                    return ($meta['order_number'] ?? null) === $ticketOrder->order_number
                        || str_contains((string) ($l->payload['title'] ?? ''), $ticketOrder->order_number);
                });

                if ($alreadyCovered) {
                    continue;
                }

                $ts = $ticketOrder->paid_at ?? $ticketOrder->created_at ?? now();
                $items->push([
                    'id' => 'tkt-'.$ticketOrder->id,
                    'title' => $ticketOrder->channel === 'kk_claim'
                        ? "Klaim e-Ticket {$ticketOrder->order_number} Aktif"
                        : "e-Ticket {$ticketOrder->order_number} Aktif",
                    'body' => "{$ticketOrder->tickets_count} e-Ticket siap digunakan untuk check-in di Graha Cakrawala.",
                    'url' => $defaultTicketUrl,
                    'category' => 'ticket',
                    'time_label' => $ts->timezone('Asia/Jakarta')->format('d M, H:i').' WIB',
                    'timestamp' => $ts->getTimestamp(),
                ]);
            }

            if ($buyerIds->isNotEmpty()) {
                $recentFoodOrders = FoodOrder::query()
                    ->when($activeEventId, fn ($q) => $q->where('event_id', $activeEventId))
                    ->whereIn('buyer_id', $buyerIds->all())
                    ->where('status', '!=', FoodOrderStatus::PENDING_PAYMENT->value)
                    ->with(['tenant:id,name,booth_number', 'hub:id,name'])
                    ->latest('updated_at')
                    ->limit(6)
                    ->get();

                foreach ($recentFoodOrders as $foodOrder) {
                    if (isset($seenOrderIds[$foodOrder->id]) && ! in_array($foodOrder->status, [FoodOrderStatus::ARRIVED_AT_HUB, FoodOrderStatus::REJECTED_BY_TENANT], true)) {
                        continue;
                    }
                    if (isset($seenOrderIds[$foodOrder->id]) && $foodOrder->status === FoodOrderStatus::ARRIVED_AT_HUB) {
                        continue;
                    }

                    $ts = $foodOrder->updated_at ?? $foodOrder->created_at ?? now();
                    $statusLabel = $foodOrder->status->label();
                    $boothLabel = $foodOrder->tenant?->name ?? 'Tenant Bazar';
                    $pinHint = $foodOrder->pickup_pin ? " · PIN {$foodOrder->pickup_pin}" : '';

                    $items->push([
                        'id' => 'food-'.$foodOrder->id.'-'.$foodOrder->status->value,
                        'title' => "Bazar {$foodOrder->order_number}: {$statusLabel}",
                        'body' => "{$boothLabel}".($foodOrder->hub?->name ? " → {$foodOrder->hub->name}" : '').$pinHint,
                        'url' => $defaultBazarUrl,
                        'category' => 'bazar',
                        'time_label' => $ts->timezone('Asia/Jakarta')->format('d M, H:i').' WIB',
                        'timestamp' => $ts->getTimestamp(),
                    ]);
                }
            }
        }

        $sorted = $items
            ->sortByDesc('timestamp')
            ->take(20)
            ->map(fn (array $item) => [
                'id' => $item['id'],
                'title' => $item['title'],
                'body' => $item['body'],
                'url' => $item['url'],
                'category' => $item['category'],
                'time_label' => $item['time_label'],
            ])
            ->values();

        return response()->json([
            'items' => $sorted,
        ]);
    }

    private function fallbackTitleForEvent(string $eventKey): string
    {
        return match ($eventKey) {
            'ticket_order.paid' => 'Pembayaran e-Ticket Berhasil',
            'ticket_order.manual_issued' => 'e-Ticket Resmi Diterbitkan',
            'ticket.upgraded' => 'Upgrade Kelas Tiket Berhasil',
            'food_order.arrived_at_hub' => 'Pesanan Bazar Tiba di Hub',
            'food_order.rejected' => 'Pesanan Bazar Dibatalkan Tenant',
            'food_order.waiting_tenant' => 'Pesanan Bazar Masuk',
            'food_order.ready_for_pickup', 'food_order.assigned_booth_ready' => 'Pesanan Bazar Siap Diambil',
            default => 'Notifikasi GALAKSI 2027',
        };
    }

    private function resolveNotificationUrl(
        string $rawUrl,
        string $eventKey,
        ?string $parentPortalUrl,
        ?string $buyerPortalUrl,
        string $defaultTicketUrl,
        string $defaultBazarUrl,
        string $defaultPortalUrl,
    ): string {
        if ($rawUrl === '') {
            return match ($eventKey) {
                'food_order.waiting_tenant' => '/tenant',
                'food_order.ready_for_pickup', 'food_order.assigned_booth_ready' => '/runner',
                'food_order.arrived_at_hub', 'food_order.rejected' => $defaultBazarUrl,
                'ticket_order.paid', 'ticket_order.manual_issued', 'ticket.upgraded' => $defaultTicketUrl,
                default => $defaultPortalUrl,
            };
        }

        $parsed = parse_url($rawUrl);
        $path = is_array($parsed) && isset($parsed['path']) ? $parsed['path'] : $rawUrl;
        $query = is_array($parsed) && ! empty($parsed['query']) ? "?{$parsed['query']}" : '';
        $fragment = is_array($parsed) && ! empty($parsed['fragment']) ? "#{$parsed['fragment']}" : '';
        $relative = $path.$query.$fragment;

        if ($parentPortalUrl !== null && ! $buyerPortalUrl && str_starts_with($eventKey, 'ticket') && str_starts_with($path, '/my/')) {
            return $defaultTicketUrl;
        }

        if (in_array($eventKey, ['food_order.arrived_at_hub', 'food_order.rejected'], true) && str_starts_with($path, '/my/') && $fragment === '') {
            return $buyerPortalUrl ? $defaultBazarUrl : $relative;
        }

        return $relative !== '' ? $relative : $defaultPortalUrl;
    }

    private function categoryForEvent(string $eventKey): string
    {
        if (str_starts_with($eventKey, 'food_order')) {
            return 'bazar';
        }
        if (str_starts_with($eventKey, 'ticket')) {
            return 'ticket';
        }

        return 'system';
    }

    private function cleanWhatsappBody(string $raw): string
    {
        $withoutUrls = preg_replace('/https?:\/\/\S+/i', '', $raw) ?? $raw;
        $withoutBold = str_replace('*', '', $withoutUrls);
        $singleLine = trim((string) (preg_replace('/\s+/u', ' ', $withoutBold) ?? $withoutBold));
        $cleaned = trim((string) (preg_replace('/(?:\s+(?:di|ke|melalui))?\s*:?\s*$/iu', '', $singleLine) ?? $singleLine));

        return mb_strimwidth($cleaned, 0, 140, '…');
    }
}
