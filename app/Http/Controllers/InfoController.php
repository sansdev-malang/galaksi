<?php

namespace App\Http\Controllers;

use App\Models\Event;
use App\Models\Hub;
use App\Models\Tenant;
use App\Models\TicketTier;
use App\Models\VvipSeat;
use App\Services\Settings\SiteSettingService;
use App\Services\Ticketing\ParentTicketingService;
use Inertia\Inertia;
use Inertia\Response;

class InfoController extends Controller
{
    public function index(SiteSettingService $siteSettings): Response
    {
        $event = Event::where('is_active', true)->first();
        $cms = $siteSettings->getCmsContent();
        $infoCards = collect($cms['promo_cards'] ?? [])
            ->filter(fn ($c) => ($c['is_active'] ?? true) === true)
            ->values();

        return Inertia::render('info/Index', [
            'event' => [
                'name' => $event?->name ?? 'GALAKSI 2027',
                'tagline' => $event?->tagline ?? 'Gelaran Aktualisasi Talenta, Seni dan Prestasi',
                'venue_name' => $event?->venue_name ?? 'Graha Cakrawala UM',
                'venue_address' => $event?->venue_address ?? 'Jl. Cakrawala No. 5, Malang',
            ],
            'infoCards' => $infoCards,
            'cms' => $cms,
        ]);
    }

    public function show(string $slug, ParentTicketingService $parentService, SiteSettingService $siteSettings): Response
    {
        $event = Event::where('is_active', true)->first();
        if ($event) {
            $parentService->releaseExpiredVvipHolds($event->id);
        }

        $cms = $siteSettings->getCmsContent();
        $allInfos = collect($cms['promo_cards'] ?? [])
            ->filter(fn ($c) => ($c['is_active'] ?? true) === true)
            ->values();

        $infoItem = $allInfos->firstWhere('slug', $slug);
        if (! $infoItem) {
            abort(404);
        }

        $otherInfos = $allInfos->reject(fn ($c) => ($c['slug'] ?? '') === $slug)->values();

        $tiers = $event
            ? TicketTier::where('event_id', $event->id)
                ->where('is_active', true)
                ->orderBy('level')
                ->get()
                ->map(fn (TicketTier $tier) => [
                    'id' => $tier->id,
                    'code' => $tier->code,
                    'name' => $tier->name,
                    'pricing_type' => $tier->pricing_type,
                    'public_price' => $tier->public_price,
                    'kk_upgrade_price' => $tier->kk_upgrade_price,
                    'min_price' => $tier->min_price,
                    'quota' => $tier->quota,
                    'available_quota' => $tier->availableQuota(),
                    'wristband_color' => $tier->wristband_color,
                    'wristband_label' => $tier->wristband_label,
                    'open_gate_label' => $tier->open_gate_label,
                ])
            : collect();

        $vvipTierQuota = $event
            ? (int) (TicketTier::where('event_id', $event->id)->where('code', 'VVIP')->value('quota') ?? VvipSeat::DEFAULT_TOTAL_SEATS)
            : VvipSeat::DEFAULT_TOTAL_SEATS;
        $vvipStats = $event
            ? [
                'available' => VvipSeat::where('event_id', $event->id)->where('status', 'AVAILABLE')->count(),
                'total' => VvipSeat::where('event_id', $event->id)->count() ?: $vvipTierQuota,
            ]
            : ['available' => VvipSeat::DEFAULT_TOTAL_SEATS, 'total' => VvipSeat::DEFAULT_TOTAL_SEATS];

        $hub = $event
            ? Hub::where('event_id', $event->id)->where('is_active', true)->orderBy('sort_order')->first(['id', 'name', 'zone_note'])
            : null;

        $activeTenantsCount = $event
            ? Tenant::where('event_id', $event->id)->where('is_active', true)->count()
            : 0;

        return Inertia::render('info/Show', [
            'event' => [
                'name' => $event?->name ?? 'GALAKSI 2027',
                'tagline' => $event?->tagline ?? 'Gelaran Aktualisasi Talenta, Seni dan Prestasi',
                'venue_name' => $event?->venue_name ?? 'Graha Cakrawala UM',
                'venue_address' => $event?->venue_address ?? 'Jl. Cakrawala No. 5, Malang',
            ],
            'infoItem' => $infoItem,
            'otherInfos' => $otherInfos,
            'tiers' => $tiers,
            'vvipStats' => $vvipStats,
            'hub' => $hub,
            'activeTenantsCount' => $activeTenantsCount,
            'cms' => $cms,
        ]);
    }
}
