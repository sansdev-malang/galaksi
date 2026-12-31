<?php

namespace App\Http\Middleware;

use App\Models\Buyer;
use App\Models\Event;
use App\Models\Family;
use App\Services\Settings\SiteSettingService;
use Illuminate\Foundation\Inspiring;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    /**
     * The root template that's loaded on the first page visit.
     *
     * @see https://inertiajs.com/server-side-setup#root-template
     *
     * @var string
     */
    protected $rootView = 'app';

    /**
     * Determines the current asset version.
     *
     * @see https://inertiajs.com/asset-versioning
     */
    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * Define the props that are shared by default.
     *
     * @see https://inertiajs.com/shared-data
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        [$message, $author] = str(Inspiring::quotes()->random())->explode('-');

        $user = $request->user();

        return array_merge(parent::share($request), [
            ...parent::share($request),
            'name' => config('app.name'),
            'quote' => ['message' => trim($message), 'author' => trim($author)],
            'auth' => [
                'user' => $user ? array_merge($user->toArray(), [
                    'role_label' => $user->role?->label() ?? 'Panitia',
                ]) : null,
                'parentFamily' => function () use ($request, $user) {
                    try {
                        $activeEventId = app(SiteSettingService::class)->getActiveEventId();
                        $family = null;

                        if ($user) {
                            $family = $user->linkedFamilyForEvent($activeEventId);
                        }

                        if (! $family && (! $user || $request->session()->get('parent_login_direct')) && ($familyId = $request->session()->get('parent_family_id'))) {
                            $family = Family::whereKey($familyId)
                                ->where('is_active', true)
                                ->when($activeEventId, fn ($q) => $q->where('event_id', $activeEventId))
                                ->first(['id', 'parent_name', 'kk_number', 'phone', 'children', 'max_free_tickets', 'claimed_count']);
                        }

                        return $family ? [
                            'id' => $family->id,
                            'parent_name' => $family->parent_name,
                            'kk_number' => $family->kk_number,
                            'phone' => $family->phone,
                            'children' => $family->children ?? [],
                            'remaining_quota' => $family->remainingQuota(),
                        ] : null;
                    } catch (\Throwable) {
                        return null;
                    }
                },
                'buyer' => function () use ($request) {
                    $buyerId = $request->session()->get('buyer_portal_id');
                    if (! $buyerId) {
                        return null;
                    }
                    try {
                        $buyer = Buyer::find($buyerId, ['id', 'name', 'phone', 'email', 'portal_token']);

                        return $buyer ? [
                            'id' => $buyer->id,
                            'name' => $buyer->name,
                            'phone' => $buyer->phone,
                            'portal_token' => $buyer->portal_token,
                        ] : null;
                    } catch (\Throwable) {
                        return null;
                    }
                },
            ],
            'publicShell' => function () {
                try {
                    $siteSettings = app(SiteSettingService::class);
                    $event = $siteSettings->getActiveEventShell();
                    $cms = $siteSettings->getCmsContent();

                    $activeEvent = Event::where('is_active', true)->first();

                    return [
                        'event_name' => $event['name'] ?? 'GALAKSI 2027',
                        'edition_year' => $event['edition_year'] ?? 2027,
                        'edition_label' => $event['edition_label'] ?? 'Edisi 2027',
                        'tagline' => $event['tagline'] ?? 'Gelaran Aktualisasi Talenta, Seni dan Prestasi',
                        'venue_name' => $event['venue_name'] ?? 'Graha Cakrawala, Universitas Negeri Malang',
                        'venue_address' => $event['venue_address'] ?? 'Jl. Ambarawa, Sumbersari, Kec. Lowokwaru, Kota Malang',
                        'organizer_name' => $cms['organizer_name'] ?? 'Sekolah Alam Anak Saleh',
                        'social_links' => collect($cms['social_links'] ?? [])->filter(fn ($s) => ($s['is_active'] ?? true) !== false)->values()->all(),
                        'visibility' => $cms['public_visibility'] ?? SiteSettingService::defaultPublicVisibility(),
                        'mask_ticket_prices' => $siteSettings->isTicketPricesMasked($cms['public_visibility'] ?? null),
                        'notification_sounds' => $cms['notification_sounds'] ?? SiteSettingService::defaultNotificationSounds(),
                        'payment_options' => $siteSettings->getPublicPaymentOptions($activeEvent),
                        'ticket_schedule_flyer' => $siteSettings->getPublicTicketScheduleFlyer($activeEvent, $cms),
                    ];
                } catch (\Throwable) {
                    return [
                        'event_name' => 'GALAKSI 2027',
                        'tagline' => 'Gelaran Aktualisasi Talenta, Seni dan Prestasi',
                        'venue_name' => 'Graha Cakrawala, Universitas Negeri Malang',
                        'venue_address' => 'Jl. Ambarawa, Sumbersari, Kec. Lowokwaru, Kota Malang',
                        'organizer_name' => 'Sekolah Alam Anak Saleh',
                        'social_links' => [],
                        'ticket_schedule_flyer' => null,
                    ];
                }
            },
            'flash' => [
                'success' => fn () => $request->session()->get('success'),
                'error' => fn () => $request->session()->get('error'),
                'importSummary' => fn () => $request->session()->get('importSummary'),
                'id' => fn () => ($request->session()->has('success') || $request->session()->has('error'))
                    ? (string) Str::uuid()
                    : null,
            ],
            'vapidPublicKey' => fn () => config('services.webpush.public_key'),
        ]);
    }
}
