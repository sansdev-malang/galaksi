<?php

namespace App\Http\Controllers;

use App\Models\Coverage;
use App\Models\Event;
use App\Services\Settings\SiteSettingService;
use Inertia\Inertia;
use Inertia\Response;

class CoverageController extends Controller
{
    public function index(SiteSettingService $siteSettings): Response
    {
        $event = Event::where('is_active', true)->first();

        $coverages = $event
            ? Coverage::where('event_id', $event->id)
                ->where('is_active', true)
                ->orderByDesc('is_featured')
                ->orderBy('sort_order')
                ->orderByDesc('id')
                ->get([
                    'id',
                    'title',
                    'media_type',
                    'category',
                    'media_url',
                    'thumbnail_url',
                    'summary',
                    'published_label',
                    'is_featured',
                    'sort_order',
                ])
            : collect();

        return Inertia::render('coverage/Index', [
            'event' => [
                'name' => $event?->name ?? 'GALAKSI 2027',
                'tagline' => $event?->tagline ?? 'Gelaran Aktualisasi Talenta, Seni dan Prestasi',
                'venue_name' => $event?->venue_name ?? 'Graha Cakrawala UM',
            ],
            'coverages' => $coverages,
            'cms' => $siteSettings->getCmsContent(),
        ]);
    }
}
