<?php

namespace App\Http\Controllers;

use App\Models\Event;
use App\Models\Family;
use App\Models\Hub;
use App\Models\Sponsor;
use App\Models\Tenant;
use App\Models\TicketTier;
use App\Models\VvipSeat;
use App\Services\Settings\SiteSettingService;
use App\Services\Ticketing\TicketPurchaseService;
use Inertia\Inertia;
use Inertia\Response;

class LandingController extends Controller
{
    public function index(TicketPurchaseService $purchaseService, SiteSettingService $siteSettings): Response
    {
        $event = Event::where('is_active', true)->firstOrFail();
        $purchaseService->releaseExpiredTicketHoldsThrottled($event->id);

        $tiers = TicketTier::where('event_id', $event->id)
            ->where('is_active', true)
            ->with('defaultHub:id,name,zone_note')
            ->orderBy('level')
            ->get()
            ->map(fn (TicketTier $tier) => [
                'id' => $tier->id,
                'code' => $tier->code,
                'name' => $tier->name,
                'level' => $tier->level,
                'pricing_type' => $tier->pricing_type,
                'price' => $tier->price,
                'kk_upgrade_price' => $tier->kk_upgrade_price,
                'public_price' => $tier->public_price,
                'min_price' => $tier->min_price,
                'quota' => $tier->quota,
                'available_quota' => $tier->availableQuota(),
                'wristband_color' => $tier->wristband_color,
                'wristband_label' => $tier->wristband_label,
                'open_gate_label' => $tier->open_gate_label,
                'benefits' => $tier->benefits ?? [],
                'is_public_purchasable' => $tier->is_public_purchasable,
                'default_hub' => $tier->defaultHub?->name,
            ]);

        $vvipSeatsTotal = VvipSeat::where('event_id', $event->id)->count();
        $vvipSeatsAvailable = VvipSeat::where('event_id', $event->id)->where('status', 'AVAILABLE')->count();

        $hubs = Hub::where('event_id', $event->id)
            ->where('is_active', true)
            ->orderBy('sort_order')
            ->get(['id', 'code', 'name', 'zone_note']);

        $tenants = Tenant::where('event_id', $event->id)
            ->where('is_active', true)
            ->with(['menuItems' => fn ($q) => $q->where('is_available', true)->orderBy('sort_order')->limit(4)])
            ->orderBy('name')
            ->get()
            ->map(fn (Tenant $t) => [
                'id' => $t->id,
                'name' => $t->name,
                'category' => $t->category,
                'booth_number' => $t->booth_number,
                'description' => $t->description,
                'is_open' => $t->is_open,
                'menu_preview' => $t->menuItems->map(fn ($m) => [
                    'id' => $m->id,
                    'name' => $m->name,
                    'description' => $m->description,
                    'image' => $m->image_path,
                    'price' => $m->price,
                ]),
            ]);

        $sponsors = Sponsor::where('event_id', $event->id)
            ->where('is_active', true)
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get(['id', 'name', 'tier_type', 'role_label', 'image_path', 'website_url']);

        $demoFamilies = app()->environment('local', 'testing')
            ? Family::where('event_id', $event->id)->where('is_active', true)->orderBy('id')->limit(4)->get(['kk_number', 'access_code', 'parent_name', 'children'])
            : collect();

        return Inertia::render('landing/Index', [
            'event' => [
                'id' => $event->id,
                'name' => $event->name,
                'tagline' => $event->tagline,
                'description' => $event->description,
                'start_at' => $event->start_at?->toIso8601String(),
                'end_at' => $event->end_at?->toIso8601String(),
                'venue_name' => $event->venue_name,
                'venue_address' => $event->venue_address,
                'ticket_sales_open' => $event->ticket_sales_open,
                'fb_sales_open' => $event->fb_sales_open,
            ],
            'tiers' => $tiers,
            'vvipStats' => [
                'available' => $vvipSeatsAvailable,
                'total' => $vvipSeatsTotal,
            ],
            'hubs' => $hubs,
            'tenants' => $tenants,
            'sponsors' => [
                'main' => $sponsors->where('tier_type', 'main')->values(),
                'partner' => $sponsors->where('tier_type', '!=', 'main')->values(),
            ],
            'cms' => $siteSettings->getCmsContent(),
            'demoFamilies' => $demoFamilies,
        ]);
    }
}
