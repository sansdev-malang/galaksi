<?php

namespace App\Http\Controllers;

use App\Enums\FoodOrderStatus;
use App\Enums\PaymentStatus;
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
use App\Models\Hub;
use App\Models\MenuItem;
use App\Models\Payment;
use App\Models\PaymentTest;
use App\Models\Runner;
use App\Models\Sponsor;
use App\Models\SponsorInquiry;
use App\Models\Tenant;
use App\Models\Ticket;
use App\Models\TicketCheckinLog;
use App\Models\TicketOrder;
use App\Models\TicketTier;
use App\Models\TicketUpgrade;
use App\Models\TicketUpgradeRule;
use App\Models\User;
use App\Models\VipSeat;
use App\Models\VvipSeat;
use App\Services\Admin\DataResetService;
use App\Services\Families\FamilyImportService;
use App\Services\Fnb\FoodCheckoutService;
use App\Services\Fnb\FoodOrderWorkflowService;
use App\Services\Notification\FonnteWhatsappService;
use App\Services\Payment\PaymentFulfillmentService;
use App\Services\Payment\WinpayDriver;
use App\Services\Payment\WinpayVaChannels;
use App\Services\Presence\OnlinePresenceService;
use App\Services\Settings\SiteSettingService;
use App\Services\Ticketing\AdminManualTicketingService;
use App\Services\Ticketing\TicketPurchaseService;
use App\Support\PhoneNumber;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class AdminController extends Controller
{
    private function ensureSuperAdmin(Request $request): void
    {
        abort_unless($request->user()?->hasRole(UserRole::SUPER_ADMIN), 403, 'Menu Integrasi & .env khusus untuk Super Admin.');
    }

    public function dashboard(Request $request, ?SiteSettingService $siteSettings = null): Response
    {
        $siteSettings ??= app(SiteSettingService::class);
        $event = Event::where('is_active', true)->first();
        $user = $request->user();
        $isSuperAdmin = (bool) $user?->hasRole(UserRole::SUPER_ADMIN);
        $paymentStatus = $siteSettings->getPaymentModeStatus();

        if (! $event) {
            return Inertia::render('Dashboard', [
                'role' => $user?->role?->value ?? 'admin',
                'activePaymentMode' => $paymentStatus['active_mode'],
                'event' => null,
                'summary' => [
                    'tickets_sold' => 0,
                    'tickets_checked_in' => 0,
                    'ticket_revenue' => 0,
                    'vvip_available' => 0,
                    'vvip_total' => 0,
                    'fb_orders_active' => 0,
                    'fb_gross' => 0,
                    'fb_commission' => 0,
                    'pending_tenants' => 0,
                    'active_tenants' => 0,
                    'online_runners' => 0,
                    'new_sponsor_inquiries' => 0,
                    'active_sponsors' => 0,
                    'active_users' => User::where('is_active', true)->count(),
                ],
                'tiers' => [],
                'integrations' => $isSuperAdmin
                    ? array_merge([
                        'whatsapp_driver' => config('services.fonnte.driver', 'log'),
                        'broadcast_connection' => config('broadcasting.default', 'reverb'),
                    ], $paymentStatus ?? [])
                    : null,
            ]);
        }

        $tiers = TicketTier::where('event_id', $event->id)
            ->orderBy('level')
            ->get()
            ->map(function (TicketTier $t) use ($event) {
                $checkedIn = Ticket::where('event_id', $event->id)
                    ->where('current_tier_id', $t->id)
                    ->where('status', TicketStatus::CHECKED_IN)
                    ->count();

                return [
                    'id' => $t->id,
                    'code' => $t->code,
                    'name' => $t->name,
                    'wristband_color' => $t->wristband_color,
                    'quota' => $t->quota,
                    'sold_count' => $t->sold_count,
                    'reserved_count' => $t->reserved_count,
                    'available_quota' => $t->availableQuota(),
                    'checked_in_count' => $checkedIn,
                ];
            });

        $ticketGross = (int) TicketOrder::where('event_id', $event->id)->where('status', 'paid')->sum('total_amount');
        $upgradeGross = (int) TicketUpgrade::whereHas('ticket', fn ($q) => $q->where('event_id', $event->id))
            ->where('status', 'paid')
            ->sum('total_amount');

        $fbPaidStatuses = [
            FoodOrderStatus::WAITING_TENANT->value,
            FoodOrderStatus::PREPARING->value,
            FoodOrderStatus::READY_FOR_PICKUP->value,
            FoodOrderStatus::CLAIMED_BY_RUNNER->value,
            FoodOrderStatus::ON_DELIVERY->value,
            FoodOrderStatus::ARRIVED_AT_HUB->value,
            FoodOrderStatus::COMPLETED->value,
        ];

        $fbActiveCount = FoodOrder::where('event_id', $event->id)
            ->whereIn('status', [
                FoodOrderStatus::WAITING_TENANT->value,
                FoodOrderStatus::PREPARING->value,
                FoodOrderStatus::READY_FOR_PICKUP->value,
                FoodOrderStatus::CLAIMED_BY_RUNNER->value,
                FoodOrderStatus::ON_DELIVERY->value,
                FoodOrderStatus::ARRIVED_AT_HUB->value,
            ])
            ->count();

        $fbGross = (int) FoodOrder::where('event_id', $event->id)->whereIn('status', $fbPaidStatuses)->sum('subtotal_amount');
        $fbCommission = (int) FoodOrder::where('event_id', $event->id)->whereIn('status', $fbPaidStatuses)->sum('commission_amount');
        $runnerFeeTotal = (int) FoodPaymentBatch::where('event_id', $event->id)->where('status', 'paid')->sum('runner_fee_amount');
        $qrisFeeTotal = (int) Payment::where('status', 'paid')
            ->where('payable_type', '!=', PaymentTest::class)
            ->sum('qris_fee_amount');

        return Inertia::render('Dashboard', [
            'role' => $user?->role?->value ?? 'admin',
            'activePaymentMode' => $paymentStatus['active_mode'],
            'event' => [
                'id' => $event->id,
                'name' => $event->name,
                'venue_name' => $event->venue_name,
                'ticket_sales_open' => $event->ticket_sales_open,
                'fb_sales_open' => $event->fb_sales_open,
            ],
            'summary' => [
                'tickets_sold' => $tiers->sum('sold_count'),
                'tickets_checked_in' => $tiers->sum('checked_in_count'),
                'ticket_revenue' => $ticketGross + $upgradeGross,
                'vvip_available' => VvipSeat::where('event_id', $event->id)->where('status', 'AVAILABLE')->count(),
                'vvip_total' => VvipSeat::where('event_id', $event->id)->count(),
                'fb_orders_active' => $fbActiveCount,
                'fb_gross' => $fbGross,
                'fb_commission' => $fbCommission,
                'pending_tenants' => Tenant::where('event_id', $event->id)->where('is_active', false)->count(),
                'active_tenants' => Tenant::where('event_id', $event->id)->where('is_active', true)->count(),
                'online_runners' => Runner::where('event_id', $event->id)->where('availability_status', '!=', 'offline')->count(),
                'new_sponsor_inquiries' => SponsorInquiry::where('event_id', $event->id)->where('status', 'new')->count(),
                'active_sponsors' => Sponsor::where('event_id', $event->id)->where('is_active', true)->count(),
                'active_users' => User::where('is_active', true)->count(),
            ],
            'tiers' => $tiers,
            'integrations' => $isSuperAdmin
                ? array_merge([
                    'whatsapp_driver' => config('services.fonnte.driver', 'log'),
                    'broadcast_connection' => config('broadcasting.default', 'reverb'),
                ], $paymentStatus ?? [])
                : null,
        ]);
    }

    public function index(Request $request, SiteSettingService $siteSettings, DataResetService $dataResetService): Response
    {
        $isSuperAdmin = (bool) $request->user()?->hasRole(UserRole::SUPER_ADMIN);
        abort_if(
            ! $isSuperAdmin && in_array($request->query('tab'), ['integrations', 'data-reset'], true),
            403,
            'Menu ini khusus untuk Super Admin.'
        );

        $event = Event::where('is_active', true)->firstOrFail();

        app(TicketPurchaseService::class)->releaseExpiredTicketHolds($event->id);
        app(FoodCheckoutService::class)->releaseExpiredFoodHolds($event->id);

        $tiers = TicketTier::where('event_id', $event->id)
            ->with('defaultHub:id,name')
            ->orderBy('level')
            ->get()
            ->map(function (TicketTier $t) use ($event) {
                $checkedIn = Ticket::where('event_id', $event->id)
                    ->where('current_tier_id', $t->id)
                    ->where('status', TicketStatus::CHECKED_IN)
                    ->count();

                return [
                    'id' => $t->id,
                    'code' => $t->code,
                    'name' => $t->name,
                    'level' => $t->level,
                    'pricing_type' => $t->pricing_type,
                    'price' => $t->price,
                    'kk_upgrade_price' => $t->kk_upgrade_price,
                    'public_price' => $t->public_price,
                    'min_price' => $t->min_price,
                    'is_public_purchasable' => $t->is_public_purchasable,
                    'quota' => $t->quota,
                    'sold_count' => $t->sold_count,
                    'reserved_count' => $t->reserved_count,
                    'available_quota' => $t->availableQuota(),
                    'checked_in_count' => $checkedIn,
                    'default_hub_id' => $t->default_hub_id,
                    'wristband_color' => $t->wristband_color,
                    'wristband_label' => $t->wristband_label,
                    'ticket_type_label' => $t->ticket_type_label,
                    'open_gate_label' => $t->open_gate_label,
                    'gate_label' => $t->gate_label,
                    'zone_label' => $t->zone_label,
                    'benefits' => $t->benefits ?? [],
                    'allow_checkin_upgrade' => $t->allow_checkin_upgrade,
                    'is_active' => $t->is_active,
                ];
            });

        $upgradeRules = TicketUpgradeRule::where('event_id', $event->id)
            ->with(['fromTier:id,name,level', 'toTier:id,name,level'])
            ->get()
            ->sortBy(fn ($r) => ($r->fromTier?->level ?? 0) * 10 + ($r->toTier?->level ?? 0))
            ->values()
            ->map(fn (TicketUpgradeRule $r) => [
                'id' => $r->id,
                'from_tier_id' => $r->from_tier_id,
                'to_tier_id' => $r->to_tier_id,
                'from_name' => $r->fromTier?->name,
                'to_name' => $r->toTier?->name,
                'calculation_mode' => $r->calculation_mode,
                'upgrade_fee' => $r->upgrade_fee,
                'fixed_upgrade_price' => $r->fixed_upgrade_price,
                'is_active' => $r->is_active,
            ]);

        $hubs = Hub::where('event_id', $event->id)->orderBy('sort_order')->get();

        $tenants = Tenant::where('event_id', $event->id)
            ->with(['user:id,name,email,phone', 'menuItems' => fn ($q) => $q->orderBy('sort_order')])
            ->orderBy('is_active')
            ->orderBy('name')
            ->get()
            ->map(fn (Tenant $t) => [
                'id' => $t->id,
                'code' => $t->code,
                'name' => $t->name,
                'category' => $t->category,
                'booth_number' => $t->booth_number,
                'logo_path' => $t->logo_path,
                'description' => $t->description,
                'is_open' => $t->is_open,
                'is_active' => $t->is_active,
                'operator_name' => $t->user?->name,
                'operator_phone' => $t->user?->phone,
                'operator_email' => $t->user?->email,
                'created_at' => $t->created_at?->timezone('Asia/Jakarta')->format('d M Y, H:i'),
                'menu_items' => $t->menuItems->map(fn (MenuItem $m) => [
                    'id' => $m->id,
                    'name' => $m->name,
                    'description' => $m->description,
                    'image_path' => $m->image_path,
                    'price' => $m->price,
                    'stock_qty' => $m->stock_qty,
                    'reserved_qty' => (int) ($m->reserved_qty ?? 0),
                    'available_stock' => $m->availableStock(),
                    'is_available' => $m->is_available,
                ]),
            ]);

        $runners = Runner::where('event_id', $event->id)
            ->with('user:id,name,email')
            ->withCount(['foodOrders as completed_deliveries_count' => fn ($q) => $q->whereIn('status', [FoodOrderStatus::ARRIVED_AT_HUB, FoodOrderStatus::COMPLETED])])
            ->orderBy('code')
            ->get()
            ->map(fn (Runner $r) => [
                'id' => $r->id,
                'code' => $r->code,
                'name' => $r->user?->name,
                'email' => $r->user?->email,
                'phone' => $r->phone,
                'zone_note' => $r->zone_note,
                'availability_status' => $r->availability_status,
                'completed_deliveries_count' => $r->completed_deliveries_count,
            ]);

        $liveFoodOrders = FoodOrder::where('event_id', $event->id)
            ->where('status', '!=', FoodOrderStatus::PENDING_PAYMENT->value)
            ->with(['tenant:id,name,booth_number', 'hub:id,name', 'buyer:id,name,phone', 'runner.user:id,name', 'items'])
            ->latest()
            ->limit(40)
            ->get()
            ->map(fn (FoodOrder $o) => [
                'id' => $o->id,
                'order_number' => $o->order_number,
                'status' => $o->status->value,
                'status_label' => $o->status->label(),
                'subtotal_amount' => $o->subtotal_amount,
                'commission_amount' => $o->commission_amount,
                'tenant_net_amount' => $o->tenant_net_amount,
                'tenant_name' => $o->tenant?->name,
                'hub_name' => $o->hub?->name,
                'buyer_name' => $o->buyer?->name,
                'runner_name' => $o->runner?->user?->name,
                'paid_at' => $o->paid_at?->format('H:i'),
                'items_count' => $o->items->sum('qty'),
                'is_delayed' => in_array($o->status, [FoodOrderStatus::WAITING_TENANT, FoodOrderStatus::READY_FOR_PICKUP], true)
                    && ($o->ready_at ?? $o->paid_at)?->lt(now()->subMinutes(5)),
            ]);

        $ticketGross = (int) TicketOrder::where('event_id', $event->id)->where('status', 'paid')->sum('total_amount');
        $upgradeGross = (int) TicketUpgrade::whereHas('ticket', fn ($q) => $q->where('event_id', $event->id))
            ->where('status', 'paid')
            ->sum('total_amount');
        $vvipTierId = $tiers->firstWhere('pricing_type', 'donation')['id'] ?? null;
        $vvipTotal = $vvipTierId
            ? (int) Ticket::where('event_id', $event->id)->where('current_tier_id', $vvipTierId)->whereIn('status', [TicketStatus::ACTIVE, TicketStatus::CHECKED_IN])->sum('total_paid_amount')
            : 0;

        $fbPaidStatuses = [
            FoodOrderStatus::WAITING_TENANT->value,
            FoodOrderStatus::PREPARING->value,
            FoodOrderStatus::READY_FOR_PICKUP->value,
            FoodOrderStatus::CLAIMED_BY_RUNNER->value,
            FoodOrderStatus::ON_DELIVERY->value,
            FoodOrderStatus::ARRIVED_AT_HUB->value,
            FoodOrderStatus::COMPLETED->value,
        ];

        $fbGross = (int) FoodOrder::where('event_id', $event->id)->whereIn('status', $fbPaidStatuses)->sum('subtotal_amount');
        $fbCommission = (int) FoodOrder::where('event_id', $event->id)->whereIn('status', $fbPaidStatuses)->sum('commission_amount');
        $runnerFeeTotal = (int) FoodPaymentBatch::where('event_id', $event->id)->where('status', 'paid')->sum('runner_fee_amount');
        $qrisFeeTotal = (int) Payment::where('status', 'paid')
            ->where('payable_type', '!=', PaymentTest::class)
            ->sum('qris_fee_amount');

        $paymentTests = PaymentTest::with('payment:id,payable_type,payable_id,payment_code,gateway,method,status')
            ->latest()
            ->limit(100)
            ->get()
            ->map(function (PaymentTest $pt) {
                $rawPayload = is_array($pt->raw_payload) ? $pt->raw_payload : [];
                $method = $pt->payment?->method ?? 'qris';
                $vaChannel = WinpayVaChannels::extractChannelFromMethod($method);

                return [
                    'id' => $pt->id,
                    'test_code' => $pt->test_code,
                    'tester_name' => $pt->tester_name,
                    'mode' => $pt->mode,
                    'gateway' => $pt->payment?->gateway ?? ($pt->mode === 'manual_sim' ? 'manual_sim' : 'winpay'),
                    'method' => $method,
                    'method_label' => WinpayVaChannels::formatMethodLabel($method),
                    'is_va' => $vaChannel !== null,
                    'va_channel' => $vaChannel,
                    'va_number' => $rawPayload['va_number'] ?? trim((string) ($rawPayload['virtualAccountData']['virtualAccountNo'] ?? '')) ?: null,
                    'va_name' => $rawPayload['va_name'] ?? ($rawPayload['virtualAccountData']['virtualAccountName'] ?? null),
                    'amount' => (int) $pt->amount,
                    'status' => $pt->status,
                    'external_id' => $pt->external_id,
                    'qr_string' => $pt->qr_string,
                    'payment_url' => $pt->payment_url,
                    'raw_payload' => $pt->raw_payload,
                    'notes' => $pt->notes,
                    'expires_at' => $pt->expires_at?->toIso8601String(),
                    'paid_at' => $pt->paid_at?->timezone('Asia/Jakarta')->format('d M Y, H:i'),
                    'reimbursed_at' => $pt->reimbursed_at?->timezone('Asia/Jakarta')->format('d M Y, H:i'),
                    'reimbursed_note' => $pt->reimbursed_note,
                    'created_at' => $pt->created_at?->timezone('Asia/Jakarta')->format('d M Y, H:i'),
                ];
            });

        $paidTests = $paymentTests->where('status', 'paid');
        $paidTotal = (int) $paidTests->sum('amount');
        $reimbursedTotal = (int) $paidTests->filter(fn ($pt) => $pt['reimbursed_at'] !== null)->sum('amount');
        $unreimbursedTests = $paidTests->filter(fn ($pt) => $pt['reimbursed_at'] === null);
        $paymentTestSummary = [
            'total_tests' => $paymentTests->count(),
            'paid_count' => $paidTests->count(),
            'paid_total' => $paidTotal,
            'reimbursed_total' => $reimbursedTotal,
            'unreimbursed_total' => (int) $unreimbursedTests->sum('amount'),
            'unreimbursed_count' => $unreimbursedTests->count(),
        ];

        $allPaidFoodOrders = FoodOrder::where('event_id', $event->id)
            ->whereIn('status', $fbPaidStatuses)
            ->with(['tenant:id,name,booth_number,category,logo_path', 'hub:id,name', 'buyer:id,name', 'runner.user:id,name', 'items'])
            ->latest('paid_at')
            ->get();

        $ordersByTenant = $allPaidFoodOrders->groupBy('tenant_id');
        $tenantSettlement = $ordersByTenant
            ->map(function ($orders, $tenantId) {
                $first = $orders->first();
                $tenant = $first?->tenant;

                return [
                    'tenant_id' => (int) $tenantId,
                    'tenant_name' => $tenant?->name,
                    'booth_number' => $tenant?->booth_number,
                    'category' => $tenant?->category,
                    'logo_path' => $tenant?->logo_path,
                    'total_orders' => $orders->count(),
                    'gross' => (int) $orders->sum('subtotal_amount'),
                    'commission' => (int) $orders->sum('commission_amount'),
                    'net_payout' => (int) $orders->sum('tenant_net_amount'),
                    'orders' => $orders->map(fn (FoodOrder $o) => [
                        'id' => $o->id,
                        'order_number' => $o->order_number,
                        'status_label' => $o->status->label(),
                        'buyer_name' => $o->buyer?->name ?? '-',
                        'hub_name' => $o->hub?->name ?? '-',
                        'runner_name' => $o->runner?->user?->name,
                        'paid_at' => $o->paid_at?->timezone('Asia/Jakarta')->format('d M, H:i'),
                        'subtotal_amount' => (int) $o->subtotal_amount,
                        'commission_amount' => (int) $o->commission_amount,
                        'tenant_net_amount' => (int) $o->tenant_net_amount,
                        'items' => $o->items->map(fn ($it) => [
                            'name' => $it->item_name_snapshot,
                            'qty' => (int) $it->qty,
                            'line_total' => (int) $it->line_total,
                        ])->values()->all(),
                    ])->values()->all(),
                ];
            })
            ->sortByDesc('gross')
            ->values();

        // Runner Finance: match RunnerPortalController calculation (distinct batches delivered) + per-runner & per-delivery details
        $runnerDeliveredOrders = FoodOrder::where('event_id', $event->id)
            ->whereNotNull('runner_id')
            ->whereIn('status', [FoodOrderStatus::ARRIVED_AT_HUB, FoodOrderStatus::COMPLETED])
            ->with(['tenant:id,name,booth_number', 'hub:id,name', 'buyer:id,name', 'batch:id,batch_number,runner_fee_amount', 'items'])
            ->latest('arrived_at_hub_at')
            ->get()
            ->groupBy('runner_id');

        $runnerActiveCounts = FoodOrder::where('event_id', $event->id)
            ->whereNotNull('runner_id')
            ->whereIn('status', [FoodOrderStatus::CLAIMED_BY_RUNNER, FoodOrderStatus::ON_DELIVERY])
            ->selectRaw('runner_id, COUNT(*) as active_cnt')
            ->groupBy('runner_id')
            ->pluck('active_cnt', 'runner_id');

        $runnerRows = Runner::where('event_id', $event->id)
            ->with('user:id,name,phone')
            ->orderBy('code')
            ->get()
            ->map(function (Runner $r) use ($runnerDeliveredOrders, $runnerActiveCounts) {
                $orders = $runnerDeliveredOrders->get($r->id, collect());
                $batchIds = $orders->pluck('batch_id')->filter()->unique();
                $totalEarnings = $batchIds->isNotEmpty()
                    ? (int) FoodPaymentBatch::whereIn('id', $batchIds)->sum('runner_fee_amount')
                    : 0;

                $seenBatches = [];
                $deliveries = $orders->map(function (FoodOrder $o) use (&$seenBatches) {
                    $batchId = (int) $o->batch_id;
                    $batchFee = (int) ($o->batch?->runner_fee_amount ?? 0);
                    $isFirstInBatch = ! isset($seenBatches[$batchId]);
                    $seenBatches[$batchId] = true;

                    return [
                        'id' => $o->id,
                        'order_number' => $o->order_number,
                        'batch_number' => $o->batch?->batch_number ?? '-',
                        'tenant_name' => $o->tenant?->name ?? '-',
                        'booth_number' => $o->tenant?->booth_number ?? '-',
                        'hub_name' => $o->hub?->name ?? '-',
                        'buyer_name' => $o->buyer?->name ?? '-',
                        'status_label' => $o->status->label(),
                        'arrived_at' => ($o->arrived_at_hub_at ?? $o->updated_at)?->timezone('Asia/Jakarta')->format('d M, H:i'),
                        'fee_counted' => $isFirstInBatch ? $batchFee : 0,
                        'batch_fee_total' => $batchFee,
                        'items_summary' => $o->items->map(fn ($it) => "{$it->qty}x {$it->item_name_snapshot}")->implode(', '),
                    ];
                })->values()->all();

                return [
                    'runner_id' => $r->id,
                    'code' => $r->code,
                    'name' => $r->user?->name ?? $r->code,
                    'phone' => $r->phone,
                    'zone_note' => $r->zone_note,
                    'availability_status' => $r->availability_status,
                    'deliveries_count' => $orders->count(),
                    'active_count' => (int) ($runnerActiveCounts[$r->id] ?? 0),
                    'batches_count' => $batchIds->count(),
                    'total_earnings' => $totalEarnings,
                    'deliveries' => $deliveries,
                ];
            })
            ->sortByDesc('total_earnings')
            ->values();

        $allDeliveredBatchIds = $runnerDeliveredOrders->flatten(1)->pluck('batch_id')->filter()->unique();
        $runnerFinance = [
            'summary' => [
                'total_deliveries' => $runnerDeliveredOrders->flatten(1)->count(),
                'active_deliveries' => (int) $runnerActiveCounts->sum(),
                'completed_batches' => $allDeliveredBatchIds->count(),
                'total_runner_earnings' => $allDeliveredBatchIds->isNotEmpty()
                    ? (int) FoodPaymentBatch::whereIn('id', $allDeliveredBatchIds)->sum('runner_fee_amount')
                    : 0,
                'paid_batch_runner_fee' => $runnerFeeTotal,
                'fee_per_tx' => (int) ($event->fb_runner_fee ?? 0),
            ],
            'by_runner' => $runnerRows,
        ];

        // Ticketing Finance: overall, per-tier accordion detail, and upgrades by path
        $paidTicketOrders = TicketOrder::where('event_id', $event->id)
            ->where('status', 'paid')
            ->with(['buyer:id,name,phone', 'family:id,parent_name', 'tickets.initialTier:id,code,name'])
            ->latest('paid_at')
            ->get();

        $paidUpgrades = TicketUpgrade::whereHas('ticket', fn ($q) => $q->where('event_id', $event->id))
            ->where('status', 'paid')
            ->with(['ticket:id,ticket_code,holder_name,seat_code,buyer_id,family_id', 'ticket.buyer:id,name', 'ticket.family:id,parent_name', 'fromTier:id,code,name', 'toTier:id,code,name'])
            ->latest('paid_at')
            ->get();

        $validTicketStatuses = [TicketStatus::ACTIVE->value, TicketStatus::CHECKED_IN->value];
        $allValidTickets = Ticket::where('event_id', $event->id)
            ->whereIn('status', $validTicketStatuses)
            ->get(['id', 'initial_tier_id', 'current_tier_id', 'channel', 'initial_paid_amount', 'total_paid_amount', 'status']);

        $tierFinanceRows = $tiers->map(function ($tierRow) use ($allValidTickets, $paidTicketOrders, $paidUpgrades) {
            $tierId = (int) $tierRow['id'];
            $currentInTier = $allValidTickets->where('current_tier_id', $tierId);
            $initialInTier = $allValidTickets->where('initial_tier_id', $tierId);

            $freeKkCount = $currentInTier->where('channel', 'kk_claim')->where('total_paid_amount', 0)->count();
            $initialRevenue = (int) $initialInTier->sum('initial_paid_amount');

            $upgradesIntoTier = $paidUpgrades->where('to_tier_id', $tierId);
            $upgradeInRevenue = (int) $upgradesIntoTier->sum('total_amount');

            $orderTx = $paidTicketOrders
                ->filter(fn (TicketOrder $o) => $o->tickets->contains('initial_tier_id', $tierId))
                ->map(function (TicketOrder $o) use ($tierId) {
                    $tierTickets = $o->tickets->where('initial_tier_id', $tierId);
                    $tierAmount = (int) $tierTickets->sum('initial_paid_amount');

                    return [
                        'id' => 'ord-'.$o->id.'-'.$tierId,
                        'ref_number' => $o->order_number,
                        'type' => match ($o->channel) {
                            'kk_vvip' => 'Paket Kursi VVIP',
                            'kk_claim' => 'Klaim & Upgrade KK',
                            'manual' => 'Input Manual Admin',
                            default => 'Pembelian Tiket',
                        },
                        'buyer_name' => $o->family?->parent_name ?? $o->buyer?->name ?? '-',
                        'qty' => $tierTickets->count(),
                        'seat_codes' => $tierTickets->pluck('seat_code')->filter()->implode(', '),
                        'amount' => $tierAmount,
                        'qris_fee_amount' => (int) $o->qris_fee_amount,
                        'paid_at' => $o->paid_at?->timezone('Asia/Jakarta')->format('d M, H:i'),
                    ];
                });

            $upgradeTx = $upgradesIntoTier->map(fn (TicketUpgrade $u) => [
                'id' => 'upg-'.$u->id,
                'ref_number' => $u->upgrade_number,
                'type' => 'Upgrade Kelas ('.($u->fromTier?->name ?? '-').' → '.($u->toTier?->name ?? '-').')',
                'buyer_name' => $u->ticket?->family?->parent_name ?? $u->ticket?->buyer?->name ?? $u->ticket?->holder_name ?? '-',
                'qty' => 1,
                'seat_codes' => $u->ticket?->seat_code ?: '',
                'amount' => (int) $u->total_amount,
                'qris_fee_amount' => (int) $u->qris_fee_amount,
                'paid_at' => $u->paid_at?->timezone('Asia/Jakarta')->format('d M, H:i'),
            ]);

            $transactions = $orderTx->concat($upgradeTx)->values()->all();

            return [
                'tier_id' => $tierId,
                'code' => $tierRow['code'],
                'name' => $tierRow['name'],
                'wristband_color' => $tierRow['wristband_color'],
                'quota' => (int) $tierRow['quota'],
                'sold_count' => (int) $tierRow['sold_count'],
                'reserved_count' => (int) $tierRow['reserved_count'],
                'available_quota' => (int) $tierRow['available_quota'],
                'checked_in_count' => (int) $tierRow['checked_in_count'],
                'free_kk_count' => $freeKkCount,
                'paid_initial_count' => $initialInTier->where('initial_paid_amount', '>', 0)->count(),
                'initial_revenue' => $initialRevenue,
                'upgrade_in_count' => $upgradesIntoTier->count(),
                'upgrade_in_revenue' => $upgradeInRevenue,
                'total_revenue' => $initialRevenue + $upgradeInRevenue,
                'transactions' => $transactions,
            ];
        })->values();

        $upgradesByPath = $paidUpgrades
            ->groupBy(fn (TicketUpgrade $u) => ($u->fromTier?->name ?? '-').' → '.($u->toTier?->name ?? '-'))
            ->map(fn ($group, $path) => [
                'path' => $path,
                'count' => $group->count(),
                'base_diff_total' => (int) $group->sum('base_diff_amount'),
                'upgrade_fee_total' => (int) $group->sum('upgrade_fee_amount'),
                'extra_donation_total' => (int) $group->sum('extra_donation_amount'),
                'qris_fee_total' => (int) $group->sum('qris_fee_amount'),
                'total_amount' => (int) $group->sum('total_amount'),
            ])
            ->values();

        $ticketQrisFeeTotal = (int) $paidTicketOrders->sum('qris_fee_amount') + (int) $paidUpgrades->sum('qris_fee_amount');
        $ticketFinance = [
            'summary' => [
                'ticket_gross' => $ticketGross,
                'upgrade_gross' => $upgradeGross,
                'total_revenue' => $ticketGross + $upgradeGross,
                'vvip_donation_total' => $vvipTotal,
                'qris_fee_total' => $ticketQrisFeeTotal,
                'paid_orders_count' => $paidTicketOrders->count(),
                'active_tickets_count' => $allValidTickets->count(),
                'free_kk_tickets_count' => $allValidTickets->where('channel', 'kk_claim')->where('total_paid_amount', 0)->count(),
                'paid_tickets_count' => $allValidTickets->where('total_paid_amount', '>', 0)->count(),
                'checked_in_count' => $allValidTickets->where('status', TicketStatus::CHECKED_IN->value)->count(),
                'upgrades_count' => $paidUpgrades->count(),
            ],
            'by_tier' => $tierFinanceRows,
            'upgrades_by_path' => $upgradesByPath,
        ];

        $families = Family::where('event_id', $event->id)
            ->orderBy('id', 'desc')
            ->limit(1000)
            ->get()
            ->map(fn (Family $f) => [
                'id' => $f->id,
                'kk_number' => $f->kk_number,
                'access_code' => $f->access_code,
                'parent_name' => $f->parent_name,
                'phone' => $f->phone,
                'children' => $f->children ?? [],
                'max_free_tickets' => $f->max_free_tickets,
                'claimed_count' => $f->claimed_count,
                'is_active' => $f->is_active,
            ]);

        $users = User::orderByRaw("CASE role WHEN 'super_admin' THEN 1 WHEN 'admin' THEN 2 WHEN 'gate_officer' THEN 3 WHEN 'hub_officer' THEN 4 WHEN 'tenant' THEN 5 WHEN 'runner' THEN 6 ELSE 7 END")
            ->with(['families' => fn ($q) => $q->where('families.event_id', $event->id)->where('families.is_active', true)])
            ->orderByDesc('id')
            ->get()
            ->map(function (User $u) {
                $linkedFamily = $u->families->first();
                $isParent = $linkedFamily !== null;
                $familyLabel = null;
                if ($linkedFamily) {
                    $units = collect($linkedFamily->children ?? [])->pluck('unit')->filter()->unique()->implode('·');
                    $familyLabel = "Wali Murid ({$linkedFamily->parent_name}".($units !== '' ? " · {$units}" : '').')';
                }

                $roleLabel = $u->role === UserRole::BUYER
                    ? ($isParent ? 'Wali Murid SAANS' : 'Pengunjung Umum')
                    : ($u->role?->label() ?? 'Pengguna');

                return [
                    'id' => $u->id,
                    'name' => $u->name,
                    'email' => $u->email,
                    'phone' => $u->phone,
                    'role' => $u->role?->value ?? 'buyer',
                    'role_label' => $roleLabel,
                    'is_parent' => $isParent,
                    'linked_family_label' => $familyLabel,
                    'is_active' => (bool) $u->is_active,
                    'created_at' => $u->created_at?->format('d M Y'),
                ];
            });

        $userRoles = collect(UserRole::cases())
            ->map(fn (UserRole $r) => [
                'value' => $r->value,
                'label' => $r->label(),
            ])
            ->values();

        $vvipSeatStats = [
            'available' => VvipSeat::where('event_id', $event->id)->where('status', 'AVAILABLE')->count(),
            'held' => VvipSeat::where('event_id', $event->id)->where('status', 'HELD')->count(),
            'sold' => VvipSeat::where('event_id', $event->id)->where('status', 'SOLD')->count(),
        ];

        $vvipSeats = VvipSeat::where('event_id', $event->id)
            ->with('ticket:id,ticket_code,holder_name')
            ->orderBy('row_label')
            ->orderBy('side')
            ->orderBy('seat_number')
            ->get()
            ->map(fn (VvipSeat $s) => [
                'id' => $s->id,
                'seat_code' => $s->seat_code,
                'row_label' => $s->row_label,
                'seat_number' => $s->seat_number,
                'side' => $s->side,
                'status' => $s->status,
                'ticket_code' => $s->ticket?->ticket_code,
                'holder_name' => $s->ticket?->holder_name,
            ]);

        $ticketOrders = TicketOrder::where('event_id', $event->id)
            ->with([
                'buyer:id,name,phone,email,portal_token',
                'family:id,kk_number,parent_name',
                'payment:id,payable_type,payable_id,payment_code,gateway,status,paid_at',
                'tickets:id,ticket_order_id,initial_tier_id,current_tier_id,ticket_code,holder_name,holder_phone,seat_code,status,checked_in_at,total_paid_amount',
                'tickets.currentTier:id,name,code',
            ])
            ->latest('id')
            ->limit(150)
            ->get()
            ->map(function (TicketOrder $o) {
                $tierSummary = $o->tickets
                    ->groupBy(fn ($t) => $t->currentTier?->name ?? '-')
                    ->map(fn ($group, $tierName) => "{$tierName} ({$group->count()})")
                    ->values()
                    ->implode(', ');

                return [
                    'id' => $o->id,
                    'order_number' => $o->order_number,
                    'channel' => $o->channel,
                    'is_manual' => $o->channel === 'manual',
                    'family_id' => $o->family_id,
                    'buyer_name' => $o->buyer?->name ?? $o->family?->parent_name ?? '-',
                    'buyer_phone' => $o->buyer?->phone ?? '-',
                    'buyer_email' => $o->buyer?->email,
                    'portal_token' => $o->buyer?->portal_token,
                    'kk_number' => $o->family?->kk_number,
                    'tickets_count' => $o->tickets->count(),
                    'tier_summary' => $tierSummary ?: '-',
                    'seat_codes' => $o->tickets->pluck('seat_code')->filter()->values()->all(),
                    'total_amount' => (int) $o->total_amount,
                    'status' => $o->status,
                    'payment_code' => $o->payment?->payment_code,
                    'payment_gateway' => $o->payment?->gateway,
                    'created_at' => $o->created_at?->format('d M Y, H:i'),
                    'paid_at' => $o->paid_at?->format('d M Y, H:i'),
                    'tickets' => $o->tickets->map(fn (Ticket $t) => [
                        'id' => $t->id,
                        'ticket_code' => $t->ticket_code,
                        'holder_name' => $t->holder_name,
                        'holder_phone' => $t->holder_phone,
                        'tier_id' => $t->current_tier_id,
                        'tier_name' => $t->currentTier?->name,
                        'seat_code' => $t->seat_code,
                        'status' => $t->status->value,
                        'checked_in_at' => $t->checked_in_at?->format('d M Y, H:i'),
                        'total_paid_amount' => (int) $t->total_paid_amount,
                    ])->values()->all(),
                ];
            });

        $issuedTickets = Ticket::where('event_id', $event->id)
            ->with([
                'buyer:id,name,phone,portal_token',
                'order:id,order_number,channel,status',
                'currentTier:id,name,code,wristband_color,wristband_label,open_gate_label',
                'initialTier:id,name',
            ])
            ->latest('id')
            ->limit(200)
            ->get()
            ->map(fn (Ticket $t) => [
                'id' => $t->id,
                'ticket_order_id' => $t->ticket_order_id,
                'order_number' => $t->order?->order_number,
                'order_channel' => $t->order?->channel,
                'order_status' => $t->order?->status,
                'ticket_code' => $t->ticket_code,
                'holder_name' => $t->holder_name,
                'holder_phone' => $t->holder_phone ?? $t->buyer?->phone,
                'portal_token' => $t->buyer?->portal_token,
                'channel' => $t->channel,
                'current_tier_id' => $t->current_tier_id,
                'tier_code' => $t->currentTier?->code,
                'tier_name' => $t->currentTier?->name,
                'initial_tier_name' => $t->initialTier?->name,
                'wristband_color' => $t->currentTier?->wristband_color,
                'wristband_label' => $t->currentTier?->wristband_label,
                'seat_code' => $t->seat_code,
                'total_paid_amount' => (int) $t->total_paid_amount,
                'status' => $t->status->value,
                'checked_in_at' => $t->checked_in_at?->format('d M Y, H:i'),
                'created_at' => $t->created_at?->format('d M Y, H:i'),
            ]);

        $ticketUpgrades = TicketUpgrade::whereHas('ticket', fn ($q) => $q->where('event_id', $event->id))
            ->with([
                'ticket:id,ticket_code,holder_name,seat_code',
                'fromTier:id,name',
                'toTier:id,name',
                'payment:id,payable_type,payable_id,payment_code,status',
            ])
            ->latest()
            ->limit(100)
            ->get()
            ->map(fn (TicketUpgrade $u) => [
                'id' => $u->id,
                'upgrade_number' => $u->upgrade_number,
                'ticket_code' => $u->ticket?->ticket_code,
                'holder_name' => $u->ticket?->holder_name,
                'from_tier' => $u->fromTier?->name,
                'to_tier' => $u->toTier?->name,
                'total_amount' => (int) $u->total_amount,
                'status' => $u->status,
                'payment_code' => $u->payment?->payment_code,
                'paid_at' => $u->paid_at?->format('d M Y, H:i'),
                'fulfilled_at' => $u->fulfilled_at?->format('d M Y, H:i'),
            ]);

        $sponsors = Sponsor::where('event_id', $event->id)
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get()
            ->map(fn (Sponsor $s) => [
                'id' => $s->id,
                'name' => $s->name,
                'tier_type' => $s->tier_type,
                'role_label' => $s->role_label,
                'image_path' => $s->image_path,
                'website_url' => $s->website_url,
                'sort_order' => $s->sort_order,
                'is_active' => $s->is_active,
            ]);

        $sponsorInquiries = SponsorInquiry::where('event_id', $event->id)
            ->latest()
            ->limit(100)
            ->get()
            ->map(fn (SponsorInquiry $s) => [
                'id' => $s->id,
                'brand_name' => $s->brand_name,
                'pic_name' => $s->pic_name,
                'contact_info' => $s->contact_info,
                'support_type' => $s->support_type,
                'notes' => $s->notes,
                'status' => $s->status,
                'created_at' => $s->created_at?->format('d M Y, H:i'),
            ]);

        $coverages = Coverage::where('event_id', $event->id)
            ->orderByDesc('is_featured')
            ->orderBy('sort_order')
            ->orderByDesc('id')
            ->get()
            ->map(fn (Coverage $c) => [
                'id' => $c->id,
                'title' => $c->title,
                'media_type' => $c->media_type,
                'category' => $c->category,
                'media_url' => $c->media_url,
                'thumbnail_url' => $c->thumbnail_url,
                'summary' => $c->summary,
                'published_label' => $c->published_label,
                'is_featured' => $c->is_featured,
                'sort_order' => $c->sort_order,
                'is_active' => $c->is_active,
            ]);

        $cms = $siteSettings->getCmsContent();
        $occupiedBoothCodes = $tenants
            ->map(function ($t) {
                if (preg_match('/\b([A-Z]+-\d{2,3})\b/i', (string) ($t['booth_number'] ?? ''), $m)) {
                    return strtoupper($m[1]);
                }

                return null;
            })
            ->filter()
            ->unique()
            ->values()
            ->all();

        $availableBooths = [];
        foreach (array_values($cms['bazar_zones'] ?? []) as $zIdx => $zone) {
            $range = (string) ($zone['booths'] ?? '');
            if (preg_match('/([A-Z]+)-?(\d+)\s*(?:s\/d|sd|-|to)\s*([A-Z]+)-?(\d+)/i', $range, $m)) {
                $prefix = strtoupper($m[1]);
                $start = (int) $m[2];
                $end = (int) $m[4];
                $pad = max(2, strlen($m[2]));
                if ($end >= $start && ($end - $start) <= 50) {
                    for ($i = $start; $i <= $end; $i++) {
                        $code = $prefix.'-'.str_pad((string) $i, $pad, '0', STR_PAD_LEFT);
                        if (! in_array($code, $occupiedBoothCodes, true)) {
                            $availableBooths[] = [
                                'code' => $code,
                                'zone' => $zone['code'] ?? ('Zona '.chr(65 + $zIdx)),
                                'zone_title' => $zone['title'] ?? 'Area Bazar',
                            ];
                        }
                    }
                }
            }
        }

        return Inertia::render('admin/Index', [
            'initialSection' => $request->query('tab', 'overview'),
            'initialFinanceSub' => $request->query('sub', 'bazar'),
            'event' => [
                'id' => $event->id,
                'code' => $event->code,
                'name' => $event->name,
                'edition_year' => $event->edition_year ?? 2027,
                'edition_label' => $event->edition_label ?? ('Edisi '.($event->edition_year ?? 2027)),
                'tagline' => $event->tagline,
                'description' => $event->description,
                'start_at' => $event->start_at?->format('Y-m-d\TH:i'),
                'end_at' => $event->end_at?->format('Y-m-d\TH:i'),
                'venue_name' => $event->venue_name,
                'venue_address' => $event->venue_address,
                'ticket_sales_open' => $event->ticket_sales_open,
                'parent_ticket_sales_start_at' => $event->parent_ticket_sales_start_at?->timezone('Asia/Jakarta')->format('Y-m-d\TH:i'),
                'parent_ticket_sales_end_at' => $event->parent_ticket_sales_end_at?->timezone('Asia/Jakarta')->format('Y-m-d\TH:i'),
                'public_ticket_sales_start_at' => $event->public_ticket_sales_start_at?->timezone('Asia/Jakarta')->format('Y-m-d\TH:i'),
                'public_ticket_sales_end_at' => $event->public_ticket_sales_end_at?->timezone('Asia/Jakarta')->format('Y-m-d\TH:i'),
                'parent_purchase_status' => $event->ticketPurchaseStatusFor(true),
                'public_purchase_status' => $event->ticketPurchaseStatusFor(false),
                'fb_sales_open' => $event->fb_sales_open,
                'fb_require_checkin' => (bool) ($event->fb_require_checkin ?? true),
                'fb_commission_percent' => (float) $event->fb_commission_percent,
                'qris_fee_percent' => (float) ($event->qris_fee_percent ?? 0.7),
                'fb_runner_fee' => (int) ($event->fb_runner_fee ?? 0),
                'fb_runner_dispatch_mode' => $event->fb_runner_dispatch_mode ?: 'open_pool',
                'fb_runner_max_active' => (int) ($event->fb_runner_max_active ?? 2),
                'payment_expiry_minutes' => $event->payment_expiry_minutes,
                'auto_complete_hub_minutes' => $event->auto_complete_hub_minutes,
            ],
            'stats' => [
                'tickets_sold' => $tiers->sum('sold_count'),
                'tickets_checked_in' => $tiers->sum('checked_in_count'),
                'ticket_revenue' => $ticketGross + $upgradeGross,
                'vvip_donation_total' => $vvipTotal,
                'fb_orders_active' => $liveFoodOrders->whereNotIn('status', [FoodOrderStatus::COMPLETED->value, FoodOrderStatus::REJECTED_BY_TENANT->value, FoodOrderStatus::CANCELLED->value])->count(),
                'fb_gross' => $fbGross,
                'fb_commission' => $fbCommission,
                'runner_fee_total' => $runnerFeeTotal,
                'qris_fee_total' => $qrisFeeTotal,
            ],
            'tiers' => $tiers,
            'upgradeRules' => $upgradeRules,
            'families' => $families,
            'users' => $users,
            'userRoles' => $userRoles,
            'currentUserId' => $request->user()?->id,
            'currentUserRole' => $request->user()?->role?->value ?? 'admin',
            'vvipSeatStats' => $vvipSeatStats,
            'vvipSeats' => $vvipSeats,
            'vipSeatMap' => VipSeat::mapPayloadForEvent($event->id),
            'ticketOrders' => $ticketOrders,
            'issuedTickets' => $issuedTickets,
            'ticketUpgrades' => $ticketUpgrades,
            'hubs' => $hubs,
            'tenants' => $tenants,
            'availableBooths' => $availableBooths,
            'runners' => $runners,
            'liveFoodOrders' => $liveFoodOrders,
            'tenantSettlement' => $tenantSettlement,
            'runnerFinance' => $runnerFinance,
            'ticketFinance' => $ticketFinance,
            'sponsors' => $sponsors,
            'sponsorInquiries' => $sponsorInquiries,
            'coverages' => $coverages,
            'cms' => $cms,
            'envSettings' => $isSuperAdmin ? $siteSettings->getEnvValuesForAdmin() : null,
            'loginDemoSettings' => $isSuperAdmin
                ? $siteSettings->getLoginDemoSettings()
                : null,
            'paymentMode' => $siteSettings->getPaymentModeStatus(),
            'paymentChannelSettings' => $siteSettings->getPaymentChannelSettings(),
            'paymentTests' => $paymentTests,
            'paymentTestSummary' => $paymentTestSummary,
            'resetStats' => $isSuperAdmin ? $dataResetService->getStats($event) : null,
            'editions' => Event::orderByDesc('edition_year')
                ->orderByDesc('id')
                ->get()
                ->map(fn (Event $e) => [
                    'id' => $e->id,
                    'code' => $e->code,
                    'name' => $e->name,
                    'edition_year' => $e->edition_year ?? 2027,
                    'edition_label' => $e->edition_label ?? ('Edisi '.($e->edition_year ?? 2027)),
                    'tagline' => $e->tagline,
                    'venue_name' => $e->venue_name,
                    'venue_address' => $e->venue_address,
                    'start_at_label' => $e->start_at?->timezone('Asia/Jakarta')->format('d M Y'),
                    'start_at_input' => $e->start_at?->timezone('Asia/Jakarta')->format('Y-m-d\TH:i'),
                    'end_at_input' => $e->end_at?->timezone('Asia/Jakarta')->format('Y-m-d\TH:i'),
                    'is_active' => (bool) $e->is_active,
                    'families_count' => Family::where('event_id', $e->id)->count(),
                    'tickets_count' => Ticket::where('event_id', $e->id)->where('status', '!=', TicketStatus::CANCELLED->value)->count(),
                    'food_orders_count' => FoodOrder::where('event_id', $e->id)->count(),
                    'sponsors_count' => Sponsor::where('event_id', $e->id)->count(),
                ])
                ->values(),
        ]);
    }

    public function updateEvent(Request $request, ?SiteSettingService $siteSettings = null): RedirectResponse
    {
        $siteSettings ??= app(SiteSettingService::class);
        $event = Event::where('is_active', true)->firstOrFail();

        $validated = $request->validate([
            'name' => 'required|string|max:150',
            'edition_year' => 'nullable|integer|min:2024|max:2099',
            'edition_label' => 'nullable|string|max:60',
            'tagline' => 'nullable|string|max:255',
            'description' => 'nullable|string|max:1000',
            'start_at' => 'nullable|date',
            'end_at' => 'nullable|date',
            'venue_name' => 'nullable|string|max:255',
            'venue_address' => 'nullable|string',
            'ticket_sales_open' => 'boolean',
            'parent_ticket_sales_start_at' => 'nullable|date',
            'parent_ticket_sales_end_at' => 'nullable|date',
            'public_ticket_sales_start_at' => 'nullable|date',
            'public_ticket_sales_end_at' => 'nullable|date',
            'fb_sales_open' => 'boolean',
            'fb_require_checkin' => 'boolean',
            'fb_commission_percent' => 'required|numeric|min:0|max:100',
            'qris_fee_percent' => 'nullable|numeric|min:0|max:20',
            'fb_runner_fee' => 'nullable|integer|min:0|max:500000',
            'fb_runner_dispatch_mode' => 'nullable|string|in:open_pool,auto_assign',
            'fb_runner_max_active' => 'nullable|integer|min:1|max:20',
            'payment_expiry_minutes' => 'required|integer|min:5|max:120',
            'auto_complete_hub_minutes' => 'required|integer|min:5|max:240',
            'flyer_enabled' => 'nullable|boolean',
            'flyer_vvip_whatsapp' => 'nullable|string|max:30',
            'flyer_vvip_contact_name' => 'nullable|string|max:80',
            'flyer_vvip_note' => 'nullable|string|max:400',
        ]);

        if ($request->hasAny(['flyer_enabled', 'flyer_vvip_whatsapp', 'flyer_vvip_contact_name', 'flyer_vvip_note'])) {
            $siteSettings->saveCmsContent([
                'ticket_schedule_flyer' => SiteSettingService::normalizeTicketScheduleFlyer([
                    'enabled' => $validated['flyer_enabled'] ?? true,
                    'vvip_whatsapp' => $validated['flyer_vvip_whatsapp'] ?? '',
                    'vvip_contact_name' => $validated['flyer_vvip_contact_name'] ?? '',
                    'vvip_note' => $validated['flyer_vvip_note'] ?? '',
                ]),
            ], $event->id);
        }

        unset(
            $validated['flyer_enabled'],
            $validated['flyer_vvip_whatsapp'],
            $validated['flyer_vvip_contact_name'],
            $validated['flyer_vvip_note']
        );

        foreach ([
            'parent_ticket_sales_start_at',
            'parent_ticket_sales_end_at',
            'public_ticket_sales_start_at',
            'public_ticket_sales_end_at',
        ] as $scheduleCol) {
            if (! array_key_exists($scheduleCol, $validated)) {
                continue;
            }
            $rawVal = trim((string) ($validated[$scheduleCol] ?? ''));
            if ($rawVal === '') {
                $validated[$scheduleCol] = null;
            } else {
                $hasTz = (bool) preg_match('/(Z|[+-]\d{2}:?\d{2})$/', $rawVal);
                $validated[$scheduleCol] = ($hasTz ? Carbon::parse($rawVal) : Carbon::parse($rawVal, 'Asia/Jakarta'))->utc();
            }
        }

        if (($validated['parent_ticket_sales_start_at'] ?? null) && ($validated['parent_ticket_sales_end_at'] ?? null)) {
            if ($validated['parent_ticket_sales_end_at']->lt($validated['parent_ticket_sales_start_at'])) {
                throw ValidationException::withMessages([
                    'parent_ticket_sales_end_at' => 'Waktu berakhir jadwal Wali Murid harus lebih akhir dari waktu mulai.',
                ]);
            }
        }
        if (($validated['public_ticket_sales_start_at'] ?? null) && ($validated['public_ticket_sales_end_at'] ?? null)) {
            if ($validated['public_ticket_sales_end_at']->lt($validated['public_ticket_sales_start_at'])) {
                throw ValidationException::withMessages([
                    'public_ticket_sales_end_at' => 'Waktu berakhir jadwal Pengunjung Umum harus lebih akhir dari waktu mulai.',
                ]);
            }
        }

        if (! array_key_exists('qris_fee_percent', $validated) || $validated['qris_fee_percent'] === null) {
            unset($validated['qris_fee_percent']);
        }
        if (! array_key_exists('fb_runner_fee', $validated) || $validated['fb_runner_fee'] === null) {
            unset($validated['fb_runner_fee']);
        }
        if (! array_key_exists('fb_runner_dispatch_mode', $validated) || ! $validated['fb_runner_dispatch_mode']) {
            unset($validated['fb_runner_dispatch_mode']);
        }
        if (! array_key_exists('fb_runner_max_active', $validated) || $validated['fb_runner_max_active'] === null) {
            unset($validated['fb_runner_max_active']);
        }

        $event->update($validated);

        if (($event->fb_runner_dispatch_mode ?? 'open_pool') === 'auto_assign') {
            app(FoodOrderWorkflowService::class)->dispatchPendingReadyBatches($event->id);
        }

        return back()->with('success', 'Pengaturan Event GALAKSI tersimpan.');
    }

    public function storeEdition(Request $request, SiteSettingService $siteSettings): RedirectResponse
    {
        $validated = $request->validate([
            'edition_year' => 'required|integer|min:2024|max:2099',
            'edition_label' => 'nullable|string|max:60',
            'name' => 'required|string|max:150',
            'tagline' => 'nullable|string|max:255',
            'venue_name' => 'nullable|string|max:255',
            'venue_address' => 'nullable|string|max:255',
            'start_at' => 'nullable|date',
            'end_at' => 'nullable|date',
            'copy_tiers_and_rules' => 'boolean',
            'copy_hubs_and_tenants' => 'boolean',
            'copy_cms_and_sponsors' => 'boolean',
            'activate_now' => 'boolean',
        ]);

        $year = (int) $validated['edition_year'];
        $baseCode = 'GALAKSI-'.$year;
        $code = $baseCode;
        $suffix = 2;
        while (Event::where('code', $code)->exists()) {
            $code = $baseCode.'-'.$suffix;
            $suffix++;
        }

        $newEvent = DB::transaction(function () use ($validated, $year, $code, $siteSettings, $request) {
            $source = Event::where('is_active', true)->first() ?? Event::orderByDesc('id')->first();

            if ($request->boolean('activate_now')) {
                Event::query()->update(['is_active' => false]);
            }

            $newEvent = Event::create([
                'code' => $code,
                'name' => trim($validated['name']),
                'edition_year' => $year,
                'edition_label' => trim((string) ($validated['edition_label'] ?? '')) ?: "Edisi {$year}",
                'tagline' => trim((string) ($validated['tagline'] ?? '')) ?: ($source?->tagline ?? 'Gelaran Aktualisasi Talenta, Seni, dan Prestasi'),
                'description' => $source?->description,
                'start_at' => $validated['start_at'] ?? "{$year}-01-16 07:00:00",
                'end_at' => $validated['end_at'] ?? "{$year}-01-16 17:00:00",
                'venue_name' => trim((string) ($validated['venue_name'] ?? '')) ?: ($source?->venue_name ?? 'Graha Cakrawala, Universitas Negeri Malang'),
                'venue_address' => trim((string) ($validated['venue_address'] ?? '')) ?: ($source?->venue_address ?? ''),
                'ticket_sales_open' => false,
                'fb_sales_open' => false,
                'fb_require_checkin' => $source?->fb_require_checkin ?? true,
                'fb_commission_percent' => $source?->fb_commission_percent ?? 10.00,
                'qris_fee_percent' => $source?->qris_fee_percent ?? 0.70,
                'fb_runner_fee' => $source?->fb_runner_fee ?? 2000,
                'payment_expiry_minutes' => $source?->payment_expiry_minutes ?? 15,
                'auto_complete_hub_minutes' => $source?->auto_complete_hub_minutes ?? 45,
                'is_active' => $request->boolean('activate_now'),
            ]);

            $targetVvipQuota = $source && $request->boolean('copy_tiers_and_rules', true)
                ? (int) (TicketTier::where('event_id', $source->id)->where('code', 'VVIP')->value('quota') ?: VvipSeat::DEFAULT_TOTAL_SEATS)
                : VvipSeat::DEFAULT_TOTAL_SEATS;

            $targetVip1Quota = $source && $request->boolean('copy_tiers_and_rules', true)
                ? (int) (TicketTier::where('event_id', $source->id)->where('code', 'VIP1')->value('quota') ?: VipSeat::DEFAULT_VIP1_QUOTA)
                : VipSeat::DEFAULT_VIP1_QUOTA;
            $targetVip2Quota = $source && $request->boolean('copy_tiers_and_rules', true)
                ? (int) (TicketTier::where('event_id', $source->id)->where('code', 'VIP2')->value('quota') ?: VipSeat::DEFAULT_VIP2_QUOTA)
                : VipSeat::DEFAULT_VIP2_QUOTA;

            // Seed inverted-triangle VVIP auditorium seats + VIP1/VIP2 seats matching edition quotas
            VvipSeat::seedForEvent($newEvent->id, $targetVvipQuota);
            VipSeat::seedForEvent($newEvent->id, $targetVip1Quota, $targetVip2Quota);

            // Clone Hubs & Tenants if selected, else create default Hub Utama
            $hubMap = [];
            if ($source && $request->boolean('copy_hubs_and_tenants', true)) {
                foreach (Hub::where('event_id', $source->id)->orderBy('sort_order')->get() as $oldHub) {
                    $newHub = Hub::create([
                        'event_id' => $newEvent->id,
                        'code' => $oldHub->code,
                        'name' => $oldHub->name,
                        'zone_note' => $oldHub->zone_note,
                        'pic_user_id' => $oldHub->pic_user_id,
                        'sort_order' => $oldHub->sort_order,
                        'is_active' => $oldHub->is_active,
                    ]);
                    $hubMap[$oldHub->id] = $newHub->id;
                }

                foreach (Tenant::where('event_id', $source->id)->with('menuItems')->get() as $oldTenant) {
                    $newTenant = Tenant::create([
                        'event_id' => $newEvent->id,
                        'code' => $oldTenant->code,
                        'user_id' => $oldTenant->user_id,
                        'name' => $oldTenant->name,
                        'category' => $oldTenant->category,
                        'booth_number' => $oldTenant->booth_number,
                        'description' => $oldTenant->description,
                        'logo_path' => $oldTenant->logo_path,
                        'is_open' => false,
                        'is_active' => $oldTenant->is_active,
                    ]);

                    foreach ($oldTenant->menuItems as $oldMenu) {
                        MenuItem::create([
                            'tenant_id' => $newTenant->id,
                            'name' => $oldMenu->name,
                            'price' => $oldMenu->price,
                            'stock_qty' => $oldMenu->stock_qty,
                            'description' => $oldMenu->description,
                            'image_path' => $oldMenu->image_path,
                            'is_available' => $oldMenu->is_available,
                            'sort_order' => $oldMenu->sort_order,
                        ]);
                    }
                }
            } else {
                Hub::create([
                    'event_id' => $newEvent->id,
                    'code' => 'HUB-UTAMA',
                    'name' => 'Hub Bazar Utama',
                    'zone_note' => 'Lobby Utama',
                    'sort_order' => 1,
                    'is_active' => true,
                ]);
            }

            $defaultHubId = reset($hubMap) ?: Hub::where('event_id', $newEvent->id)->value('id');

            // Clone Ticket Tiers & Upgrade Rules with 0 sold/reserved quotas
            if ($source && $request->boolean('copy_tiers_and_rules', true)) {
                $tierMap = [];
                foreach (TicketTier::where('event_id', $source->id)->orderBy('level')->get() as $oldTier) {
                    $newTier = TicketTier::create([
                        'event_id' => $newEvent->id,
                        'code' => $oldTier->code,
                        'name' => $oldTier->name,
                        'level' => $oldTier->level,
                        'pricing_type' => $oldTier->pricing_type,
                        'price' => $oldTier->price,
                        'kk_upgrade_price' => $oldTier->kk_upgrade_price,
                        'public_price' => $oldTier->public_price,
                        'min_price' => $oldTier->min_price,
                        'quota' => $oldTier->quota,
                        'sold_count' => 0,
                        'reserved_count' => 0,
                        'default_hub_id' => $oldTier->default_hub_id ? ($hubMap[$oldTier->default_hub_id] ?? $defaultHubId) : $defaultHubId,
                        'wristband_color' => $oldTier->wristband_color,
                        'wristband_label' => $oldTier->wristband_label,
                        'ticket_type_label' => $oldTier->ticket_type_label,
                        'open_gate_label' => $oldTier->open_gate_label,
                        'gate_label' => $oldTier->gate_label,
                        'zone_label' => $oldTier->zone_label,
                        'benefits' => $oldTier->benefits,
                        'allow_checkin_upgrade' => $oldTier->allow_checkin_upgrade,
                        'is_active' => $oldTier->is_active,
                        'is_public_purchasable' => $oldTier->is_public_purchasable,
                        'max_per_order' => $oldTier->max_per_order,
                    ]);
                    $tierMap[$oldTier->id] = $newTier->id;
                }

                foreach (TicketUpgradeRule::where('event_id', $source->id)->get() as $oldRule) {
                    $fromId = $tierMap[$oldRule->from_tier_id] ?? null;
                    $toId = $tierMap[$oldRule->to_tier_id] ?? null;
                    if ($fromId && $toId) {
                        TicketUpgradeRule::create([
                            'event_id' => $newEvent->id,
                            'from_tier_id' => $fromId,
                            'to_tier_id' => $toId,
                            'calculation_mode' => $oldRule->calculation_mode,
                            'upgrade_fee' => $oldRule->upgrade_fee,
                            'fixed_upgrade_price' => $oldRule->fixed_upgrade_price,
                            'is_active' => $oldRule->is_active,
                        ]);
                    }
                }
            }

            // Clone CMS settings & sponsors if requested
            if ($source && $request->boolean('copy_cms_and_sponsors', true)) {
                $cmsPayload = $siteSettings->getCmsContent($source->id);
                $cmsPayload['event_date_label'] = "Edisi {$year}";
                $siteSettings->saveCmsContent($cmsPayload, $newEvent->id);

                foreach (Sponsor::where('event_id', $source->id)->orderBy('sort_order')->get() as $oldSponsor) {
                    Sponsor::create([
                        'event_id' => $newEvent->id,
                        'name' => $oldSponsor->name,
                        'tier_type' => $oldSponsor->tier_type,
                        'role_label' => $oldSponsor->role_label,
                        'image_path' => $oldSponsor->image_path,
                        'website_url' => $oldSponsor->website_url,
                        'sort_order' => $oldSponsor->sort_order,
                        'is_active' => $oldSponsor->is_active,
                    ]);
                }
            }

            return $newEvent;
        });

        SiteSettingService::forgetAllCaches();

        $seededSeats = VvipSeat::where('event_id', $newEvent->id)->count();

        return back()->with('success', "Edisi {$newEvent->name} ({$newEvent->edition_label}) siap dengan {$seededSeats} kursi VVIP & data KK siswa bersih siap import manual.");
    }

    public function activateEdition(Event $event): RedirectResponse
    {
        DB::transaction(function () use ($event) {
            Event::query()->update(['is_active' => false]);
            $event->update(['is_active' => true]);
        });

        SiteSettingService::forgetAllCaches();

        return back()->with('success', "Edisi aktif beralih ke {$event->name} ({$event->edition_label}). Data edisi lain tetap tersimpan rapi.");
    }

    public function updateEdition(Request $request, Event $event): RedirectResponse
    {
        $validated = $request->validate([
            'edition_year' => 'required|integer|min:2024|max:2099',
            'edition_label' => 'nullable|string|max:60',
            'name' => 'required|string|max:150',
            'tagline' => 'nullable|string|max:255',
            'venue_name' => 'nullable|string|max:255',
            'venue_address' => 'nullable|string|max:255',
            'start_at' => 'nullable|date',
            'end_at' => 'nullable|date',
        ]);

        $parseWib = static function (?string $raw): ?Carbon {
            $value = trim((string) ($raw ?? ''));
            if ($value === '') {
                return null;
            }
            $hasTz = (bool) preg_match('/(Z|[+-]\d{2}:?\d{2})$/', $value);

            return ($hasTz ? Carbon::parse($value) : Carbon::parse($value, 'Asia/Jakarta'))->utc();
        };

        $startAt = array_key_exists('start_at', $validated)
            ? $parseWib($validated['start_at'])
            : $event->start_at;
        $endAt = array_key_exists('end_at', $validated)
            ? $parseWib($validated['end_at'])
            : $event->end_at;

        if ($startAt && $endAt && $endAt->lt($startAt)) {
            throw ValidationException::withMessages([
                'end_at' => 'Waktu selesai acara harus lebih akhir dari waktu mulai.',
            ]);
        }

        $year = (int) $validated['edition_year'];
        $event->update([
            'edition_year' => $year,
            'edition_label' => trim((string) ($validated['edition_label'] ?? '')) ?: "Edisi {$year}",
            'name' => trim($validated['name']),
            'tagline' => array_key_exists('tagline', $validated)
                ? (trim((string) ($validated['tagline'] ?? '')) ?: null)
                : $event->tagline,
            'venue_name' => trim((string) ($validated['venue_name'] ?? '')) ?: null,
            'venue_address' => trim((string) ($validated['venue_address'] ?? '')) ?: null,
            'start_at' => $startAt,
            'end_at' => $endAt,
        ]);

        SiteSettingService::forgetAllCaches();

        return back()->with('success', "Data edisi {$event->name} ({$event->edition_label}) berhasil diperbarui.");
    }

    public function destroyEdition(Request $request, Event $event): RedirectResponse
    {
        if ($event->is_active) {
            return back()->withErrors([
                'edition' => 'Edisi yang sedang aktif tidak dapat dihapus. Aktifkan edisi lain terlebih dahulu.',
            ]);
        }

        if (Event::count() <= 1) {
            return back()->withErrors([
                'edition' => 'Minimal harus ada 1 edisi acara tersimpan di sistem.',
            ]);
        }

        $hasCoreArchiveData = Family::where('event_id', $event->id)->exists()
            || Ticket::where('event_id', $event->id)->exists()
            || FoodOrder::where('event_id', $event->id)->exists();

        abort_unless(
            $request->user()?->hasRole(UserRole::SUPER_ADMIN) || ! $hasCoreArchiveData,
            403,
            'Hanya Super Admin yang dapat menghapus edisi yang sudah memiliki data KK, tiket, atau transaksi bazar.',
        );

        $deletedLabel = "{$event->name} ({$event->edition_label})";

        DB::transaction(function () use ($event) {
            VipSeat::where('event_id', $event->id)->delete();
            VvipSeat::where('event_id', $event->id)->delete();

            $batchIds = FoodPaymentBatch::where('event_id', $event->id)->pluck('id');
            $foodOrderIds = FoodOrder::where('event_id', $event->id)->pluck('id');
            if ($batchIds->isNotEmpty()) {
                Payment::where('payable_type', FoodPaymentBatch::class)->whereIn('payable_id', $batchIds)->delete();
            }
            if ($foodOrderIds->isNotEmpty()) {
                FoodOrderLog::whereIn('food_order_id', $foodOrderIds)->delete();
                FoodOrderItem::whereIn('food_order_id', $foodOrderIds)->delete();
            }
            FoodOrder::where('event_id', $event->id)->delete();
            FoodPaymentBatch::where('event_id', $event->id)->update(['voucher_id' => null]);
            BazarVoucher::where('event_id', $event->id)->delete();
            FoodPaymentBatch::where('event_id', $event->id)->delete();

            $ticketIds = Ticket::where('event_id', $event->id)->pluck('id');
            $ticketOrderIds = TicketOrder::where('event_id', $event->id)->pluck('id');
            $upgradeIds = $ticketIds->isEmpty() ? collect() : TicketUpgrade::whereIn('ticket_id', $ticketIds)->pluck('id');
            if ($upgradeIds->isNotEmpty()) {
                Payment::where('payable_type', TicketUpgrade::class)->whereIn('payable_id', $upgradeIds)->delete();
            }
            if ($ticketOrderIds->isNotEmpty()) {
                Payment::where('payable_type', TicketOrder::class)->whereIn('payable_id', $ticketOrderIds)->delete();
            }
            if ($ticketIds->isNotEmpty()) {
                TicketCheckinLog::whereIn('ticket_id', $ticketIds)->delete();
                TicketUpgrade::whereIn('ticket_id', $ticketIds)->delete();
            }
            Ticket::where('event_id', $event->id)->delete();
            TicketOrder::where('event_id', $event->id)->delete();
            TicketUpgradeRule::where('event_id', $event->id)->delete();
            TicketTier::where('event_id', $event->id)->delete();

            $tenantIds = Tenant::where('event_id', $event->id)->pluck('id');
            if ($tenantIds->isNotEmpty()) {
                MenuItem::whereIn('tenant_id', $tenantIds)->delete();
            }
            Runner::where('event_id', $event->id)->delete();
            Tenant::where('event_id', $event->id)->delete();
            Hub::where('event_id', $event->id)->delete();

            $familyIds = Family::where('event_id', $event->id)->pluck('id');
            if ($familyIds->isNotEmpty()) {
                DB::table('family_user')->whereIn('family_id', $familyIds)->delete();
            }
            Family::where('event_id', $event->id)->delete();

            SponsorInquiry::where('event_id', $event->id)->delete();
            Sponsor::where('event_id', $event->id)->delete();
            Coverage::where('event_id', $event->id)->delete();
            DB::table('site_settings')->where('event_id', $event->id)->delete();

            $event->delete();
        });

        SiteSettingService::forgetAllCaches();

        return back()->with('success', "Edisi {$deletedLabel} berhasil dihapus permanen.");
    }

    public function updateTier(Request $request, TicketTier $tier): RedirectResponse
    {
        $validated = $request->validate([
            'name' => 'required|string|max:100',
            'price' => 'required|integer|min:0',
            'kk_upgrade_price' => 'nullable|integer|min:0',
            'public_price' => 'nullable|integer|min:0',
            'min_price' => 'required|integer|min:0',
            'quota' => 'required|integer|min:0',
            'default_hub_id' => 'nullable|integer|exists:hubs,id',
            'wristband_color' => 'nullable|string|in:emerald,sky,violet,amber',
            'wristband_label' => 'nullable|string|max:80',
            'ticket_type_label' => 'nullable|string|max:80',
            'open_gate_label' => 'nullable|string|max:80',
            'gate_label' => 'nullable|string|max:120',
            'zone_label' => 'nullable|string|max:150',
            'benefits' => 'nullable|array|max:12',
            'benefits.*' => 'nullable|string|max:180',
            'allow_checkin_upgrade' => 'boolean',
            'is_public_purchasable' => 'boolean',
            'is_active' => 'boolean',
        ]);

        if (! array_key_exists('wristband_color', $validated) || ! $validated['wristband_color']) {
            unset($validated['wristband_color']);
        }
        if (array_key_exists('wristband_label', $validated)) {
            $validated['wristband_label'] = trim((string) ($validated['wristband_label'] ?? '')) ?: null;
        }
        if (array_key_exists('ticket_type_label', $validated)) {
            $validated['ticket_type_label'] = trim((string) ($validated['ticket_type_label'] ?? '')) ?: null;
        }
        if (array_key_exists('open_gate_label', $validated)) {
            $validated['open_gate_label'] = trim((string) ($validated['open_gate_label'] ?? '')) ?: null;
        }
        if (array_key_exists('gate_label', $validated)) {
            $validated['gate_label'] = trim((string) ($validated['gate_label'] ?? '')) ?: null;
        }
        if (array_key_exists('zone_label', $validated)) {
            $validated['zone_label'] = trim((string) ($validated['zone_label'] ?? '')) ?: null;
        }
        if (array_key_exists('benefits', $validated)) {
            $validated['benefits'] = collect($validated['benefits'] ?? [])
                ->map(fn ($item) => trim((string) $item))
                ->filter()
                ->values()
                ->all();
        }

        $occupiedQuota = (int) $tier->sold_count + (int) $tier->reserved_count;
        if ($tier->code === 'VVIP' && (int) $validated['quota'] < $occupiedQuota) {
            throw ValidationException::withMessages([
                'quota' => "Kuota VVIP minimal {$occupiedQuota} sesuai jumlah tiket VVIP yang sudah terjual/dipesan.",
            ]);
        }

        DB::transaction(function () use ($tier, $validated) {
            $tier->update($validated);

            if ($tier->code === 'VVIP') {
                VvipSeat::syncForEventQuota($tier->event_id, (int) $validated['quota']);
            }
            if (in_array($tier->code, ['VVIP', 'VIP1', 'VIP2'], true)) {
                VipSeat::syncForEventQuota($tier->event_id);
            }
        });

        return back()->with('success', "Tier {$tier->name} diperbarui.");
    }

    public function updateUpgradeRule(Request $request, TicketUpgradeRule $rule): RedirectResponse
    {
        $validated = $request->validate([
            'calculation_mode' => 'required|string|in:diff_plus_fee,fixed_amount',
            'upgrade_fee' => 'required|integer|min:0',
            'fixed_upgrade_price' => 'nullable|integer|min:0',
            'is_active' => 'boolean',
        ]);

        $rule->update($validated);

        return back()->with('success', 'Aturan upgrade kelas diperbarui.');
    }

    public function storeHub(Request $request): RedirectResponse
    {
        $event = Event::where('is_active', true)->firstOrFail();

        $validated = $request->validate([
            'code' => 'required|string|max:30',
            'name' => 'required|string|max:120',
            'zone_note' => 'nullable|string|max:255',
        ]);

        Hub::create([
            'event_id' => $event->id,
            'code' => strtoupper(trim($validated['code'])),
            'name' => trim($validated['name']),
            'zone_note' => $validated['zone_note'] ?? null,
            'sort_order' => Hub::where('event_id', $event->id)->count() + 1,
            'is_active' => true,
        ]);

        return back()->with('success', 'Titik Hub baru ditambahkan.');
    }

    public function updateHub(Request $request, Hub $hub): RedirectResponse
    {
        $validated = $request->validate([
            'code' => 'required|string|max:30',
            'name' => 'required|string|max:120',
            'zone_note' => 'nullable|string|max:255',
        ]);

        $hub->update([
            'code' => strtoupper(trim($validated['code'])),
            'name' => trim($validated['name']),
            'zone_note' => trim((string) ($validated['zone_note'] ?? '')) ?: null,
        ]);

        return back()->with('success', "Titik Hub {$hub->name} diperbarui.");
    }

    public function toggleHub(Hub $hub): RedirectResponse
    {
        $hub->update(['is_active' => ! $hub->is_active]);

        return back()->with('success', "Status {$hub->name} diperbarui.");
    }

    public function destroyHub(Hub $hub): RedirectResponse
    {
        $hasOrders = FoodOrder::where('hub_id', $hub->id)->exists()
            || FoodPaymentBatch::where('hub_id', $hub->id)->exists();

        if ($hasOrders) {
            return back()->with('error', "Titik Hub {$hub->name} tidak bisa dihapus karena sudah memiliki riwayat pesanan bazar. Nonaktifkan saja bila tidak digunakan.");
        }

        $name = $hub->name;
        DB::transaction(function () use ($hub) {
            Buyer::where('default_hub_id', $hub->id)->update(['default_hub_id' => null]);
            TicketTier::where('default_hub_id', $hub->id)->update(['default_hub_id' => null]);
            $hub->delete();
        });

        return back()->with('success', "Titik Hub {$name} dihapus.");
    }

    public function storeTenant(Request $request): RedirectResponse
    {
        $event = Event::where('is_active', true)->firstOrFail();

        $validated = $request->validate([
            'name' => 'required|string|max:120',
            'category' => 'nullable|string|max:80',
            'booth_number' => 'required|string|max:40',
            'logo_path' => 'nullable|string|max:255',
            'description' => 'nullable|string|max:500',
            'operator_name' => 'required|string|max:120',
            'operator_email' => 'required|email|max:150|unique:users,email',
            'operator_password' => 'required|string|min:6',
        ]);

        DB::transaction(function () use ($event, $validated) {
            $user = User::create([
                'name' => $validated['operator_name'],
                'email' => strtolower($validated['operator_email']),
                'password' => $validated['password'] ?? $validated['operator_password'],
                'role' => UserRole::TENANT,
                'is_active' => true,
            ]);

            Tenant::create([
                'event_id' => $event->id,
                'user_id' => $user->id,
                'code' => 'TNT-'.strtoupper(Str::random(4)),
                'name' => $validated['name'],
                'category' => $validated['category'] ?: 'Kuliner',
                'booth_number' => $validated['booth_number'],
                'logo_path' => ! empty($validated['logo_path']) ? trim((string) $validated['logo_path']) : null,
                'description' => ! empty($validated['description']) ? trim((string) $validated['description']) : null,
                'is_open' => true,
                'is_active' => true,
            ]);
        });

        return back()->with('success', "Tenant {$validated['name']} beserta akun kasir berhasil didaftarkan.");
    }

    public function updateTenant(Request $request, Tenant $tenant): RedirectResponse
    {
        $validated = $request->validate([
            'name' => 'required|string|max:120',
            'category' => 'nullable|string|max:80',
            'booth_number' => 'nullable|string|max:40',
            'logo_path' => 'nullable|string|max:255',
            'description' => 'nullable|string|max:500',
        ]);

        $tenant->update([
            'name' => trim($validated['name']),
            'category' => ! empty($validated['category']) ? trim((string) $validated['category']) : 'Kuliner',
            'booth_number' => ! empty($validated['booth_number']) ? trim((string) $validated['booth_number']) : $tenant->booth_number,
            'logo_path' => ! empty($validated['logo_path']) ? trim((string) $validated['logo_path']) : null,
            'description' => ! empty($validated['description']) ? trim((string) $validated['description']) : null,
        ]);

        return back()->with('success', "Profil tenant {$tenant->name} diperbarui.");
    }

    public function toggleTenantOpen(Tenant $tenant): RedirectResponse
    {
        if (! $tenant->is_active) {
            return back()->withErrors(['tenant' => "Setujui pendaftaran {$tenant->name} terlebih dahulu sebelum membuka booth."]);
        }

        $tenant->update(['is_open' => ! $tenant->is_open]);

        return back()->with('success', $tenant->is_open ? "Booth {$tenant->name} sekarang BUKA." : "Booth {$tenant->name} ditutup sementara.");
    }

    public function approveTenant(Request $request, Tenant $tenant): RedirectResponse
    {
        $validated = $request->validate([
            'booth_number' => 'nullable|string|max:40',
        ]);

        DB::transaction(function () use ($tenant, $validated) {
            if (! empty($validated['booth_number'])) {
                $boothNumber = trim($validated['booth_number']);
            } elseif ($tenant->booth_number === 'Menunggu Penempatan') {
                $boothNumber = 'Booth '.Str::after($tenant->code, 'TNT-');
            } elseif (preg_match('/^([A-Z]+-\d{2,3})\s*\(Menunggu ACC\)$/i', $tenant->booth_number, $m)) {
                $boothNumber = 'Booth '.strtoupper($m[1]);
            } else {
                $boothNumber = $tenant->booth_number;
            }

            $tenant->update([
                'booth_number' => $boothNumber,
                'is_active' => true,
                'is_open' => true,
            ]);

            $tenant->user?->update(['is_active' => true]);
        });

        return back()->with('success', "Tenant {$tenant->name} disetujui dan diaktifkan.");
    }

    public function rejectTenant(Tenant $tenant): RedirectResponse
    {
        if ($tenant->is_active || $tenant->foodOrders()->exists()) {
            return back()->withErrors(['tenant' => "Tenant {$tenant->name} sudah aktif atau memiliki riwayat pesanan sehingga tidak dapat dihapus."]);
        }

        $name = $tenant->name;
        DB::transaction(function () use ($tenant) {
            $user = $tenant->user;
            $tenant->menuItems()->delete();
            $tenant->delete();
            if ($user && $user->role === UserRole::TENANT && ! $user->is_active && ! $user->tenant()->exists()) {
                $user->delete();
            }
        });

        return back()->with('success', "Pendaftaran tenant {$name} ditolak & dihapus.");
    }

    public function storeMenuItem(Request $request, Tenant $tenant): RedirectResponse
    {
        $validated = $request->validate([
            'name' => 'required|string|max:120',
            'price' => 'required|integer|min:500',
            'stock_qty' => 'nullable|integer|min:0',
            'description' => 'nullable|string|max:255',
            'image_path' => 'nullable|string|max:255',
        ]);

        $stockQty = $validated['stock_qty'] ?? null;
        MenuItem::create([
            'tenant_id' => $tenant->id,
            'name' => $validated['name'],
            'price' => $validated['price'],
            'stock_qty' => $stockQty,
            'description' => $validated['description'] ?? null,
            'image_path' => ! empty($validated['image_path']) ? trim($validated['image_path']) : null,
            'is_available' => $stockQty === null || (int) $stockQty > 0,
            'sort_order' => $tenant->menuItems()->count() + 1,
        ]);

        return back()->with('success', "Menu {$validated['name']} ditambahkan ke {$tenant->name}.");
    }

    public function updateMenuItem(Request $request, MenuItem $menuItem): RedirectResponse
    {
        $validated = $request->validate([
            'name' => 'required|string|max:120',
            'price' => 'required|integer|min:500',
            'stock_qty' => 'nullable|integer|min:0',
            'description' => 'nullable|string|max:255',
            'image_path' => 'nullable|string|max:255',
        ]);

        $stockQty = $validated['stock_qty'];
        $menuItem->update([
            'name' => trim($validated['name']),
            'price' => (int) $validated['price'],
            'stock_qty' => $stockQty,
            'description' => ! empty($validated['description']) ? trim($validated['description']) : null,
            'image_path' => ! empty($validated['image_path']) ? trim($validated['image_path']) : null,
            'is_available' => $stockQty !== null && (int) $stockQty <= 0 ? false : $menuItem->is_available,
        ]);

        return back()->with('success', "Menu {$menuItem->name} berhasil diperbarui.");
    }

    public function toggleMenuItem(MenuItem $menuItem): RedirectResponse
    {
        if (! $menuItem->is_available && $menuItem->stock_qty !== null && $menuItem->availableStock() <= 0) {
            return back()->withErrors(['menu' => "Stok {$menuItem->name} saat ini 0. Tambah jumlah stok terlebih dahulu sebelum menandai Tersedia."]);
        }

        $menuItem->update(['is_available' => ! $menuItem->is_available]);

        return back()->with('success', "Menu {$menuItem->name} diperbarui.");
    }

    public function storeRunner(Request $request): RedirectResponse
    {
        $event = Event::where('is_active', true)->firstOrFail();

        $validated = $request->validate([
            'name' => 'required|string|max:120',
            'email' => 'required|email|max:150|unique:users,email',
            'phone' => 'required|string|max:30',
            'password' => 'required|string|min:6',
            'zone_note' => 'nullable|string|max:120',
        ]);

        DB::transaction(function () use ($event, $validated) {
            $normalizedPhone = PhoneNumber::normalize($validated['phone']) ?: trim($validated['phone']);
            $user = User::create([
                'name' => $validated['name'],
                'email' => strtolower($validated['email']),
                'phone' => $normalizedPhone,
                'password' => $validated['password'],
                'role' => UserRole::RUNNER,
                'is_active' => true,
            ]);

            Runner::create([
                'event_id' => $event->id,
                'user_id' => $user->id,
                'code' => 'RNR-'.str_pad((string) (Runner::where('event_id', $event->id)->count() + 1), 2, '0', STR_PAD_LEFT),
                'phone' => $normalizedPhone,
                'zone_note' => $validated['zone_note'] ?? 'Semua Area',
                'availability_status' => 'offline',
            ]);
        });

        return back()->with('success', "Runner {$validated['name']} berhasil didaftarkan.");
    }

    public function storeFamily(Request $request, FamilyImportService $importer): RedirectResponse
    {
        $event = Event::where('is_active', true)->firstOrFail();

        $validated = $request->validate([
            'family_id' => 'nullable|integer|exists:families,id',
            'kk_number' => 'required|string|max:32',
            'access_code' => 'nullable|string|max:32',
            'parent_name' => 'required|string|max:120',
            'phone' => 'nullable|string|max:30',
            'children_note' => 'nullable|string|max:255',
            'children' => 'nullable|array',
            'children.*.name' => 'required_with:children|string|max:120',
            'children.*.unit' => 'nullable|string|max:30',
            'children.*.class_name' => 'nullable|string|max:80',
            'children.*.nis' => 'nullable|string|max:40',
            'children.*.birth_date' => 'nullable|string|max:30',
            'max_free_tickets' => 'required|integer|min:1|max:10',
        ]);

        $children = [];
        if (! empty($validated['children']) && is_array($validated['children'])) {
            foreach ($validated['children'] as $child) {
                $name = trim((string) ($child['name'] ?? ''));
                if ($name === '') {
                    continue;
                }
                $childRow = [
                    'name' => $name,
                    'unit' => $importer->normalizeUnit((string) ($child['unit'] ?? 'PAUD')),
                    'class_name' => trim((string) ($child['class_name'] ?? '')) ?: '-',
                ];
                $nis = preg_replace('/\s+/', '', ltrim(trim((string) ($child['nis'] ?? '')), "'")) ?? '';
                if ($nis !== '') {
                    $childRow['nis'] = $nis;
                }
                $dob = $importer->normalizeBirthDate((string) ($child['birth_date'] ?? ''));
                if ($dob !== null) {
                    $childRow['birth_date'] = $dob;
                }
                $children[] = $childRow;
            }
        } elseif (! empty($validated['children_note'])) {
            $children[] = [
                'name' => trim($validated['children_note']),
                'unit' => 'PAUD',
                'class_name' => 'Siswa Aktif',
            ];
        }

        $kkNumber = trim((string) $validated['kk_number']);
        $accessCode = strtoupper(trim((string) ($validated['access_code'] ?? '')));
        $parentName = trim((string) $validated['parent_name']);
        $normalizedFamilyPhone = PhoneNumber::normalize($validated['phone'] ?? '');
        $phoneValue = $normalizedFamilyPhone !== '' ? $normalizedFamilyPhone : null;
        $maxFree = (int) $validated['max_free_tickets'];

        $editingFamily = ! empty($validated['family_id'])
            ? Family::where('event_id', $event->id)->find((int) $validated['family_id'])
            : null;

        if ($accessCode === '') {
            if ($editingFamily && trim((string) $editingFamily->access_code) !== '') {
                $accessCode = $editingFamily->access_code;
            } else {
                do {
                    $candidate = 'KK-'.strtoupper(Str::random(6));
                } while (Family::where('event_id', $event->id)->where('access_code', $candidate)->exists());
                $accessCode = $candidate;
            }
        }

        if ($editingFamily) {
            $targetByKk = Family::where('event_id', $event->id)
                ->where('kk_number', $kkNumber)
                ->where('id', '!=', $editingFamily->id)
                ->first();

            // Admin changed KK to match an existing family in the same edition -> smart-merge into target KK
            if ($targetByKk) {
                $mergedCount = DB::transaction(function () use ($editingFamily, $targetByKk, $children, $parentName, $phoneValue, $maxFree, $accessCode): int {
                    $mergedChildren = $this->mergeFamilyChildren($targetByKk->children ?? [], $children);

                    $editingFamily->ticketOrders()->update(['family_id' => $targetByKk->id]);
                    $editingFamily->tickets()->update(['family_id' => $targetByKk->id]);

                    $existingUserIds = DB::table('family_user')
                        ->where('family_id', $targetByKk->id)
                        ->pluck('user_id')
                        ->all();
                    $sourceLinks = DB::table('family_user')->where('family_id', $editingFamily->id)->get();
                    foreach ($sourceLinks as $link) {
                        if (! in_array($link->user_id, $existingUserIds, true)) {
                            DB::table('family_user')->insert([
                                'family_id' => $targetByKk->id,
                                'user_id' => $link->user_id,
                                'relationship_label' => $link->relationship_label,
                                'linked_at' => $link->linked_at,
                                'created_at' => now(),
                                'updated_at' => now(),
                            ]);
                        }
                    }

                    $targetUpdates = [
                        'parent_name' => $parentName !== '' ? $parentName : $targetByKk->parent_name,
                        'phone' => $targetByKk->phone ?: $phoneValue,
                        'buyer_id' => $targetByKk->buyer_id ?: $editingFamily->buyer_id,
                        'children' => $mergedChildren,
                        'max_free_tickets' => max((int) $targetByKk->max_free_tickets, $maxFree),
                        'claimed_count' => (int) $targetByKk->claimed_count + (int) $editingFamily->claimed_count,
                        'is_active' => true,
                    ];

                    // Allow access code update only if it doesn't belong to a third family row
                    $accessCodeConflict = Family::where('event_id', $targetByKk->event_id)
                        ->where('access_code', $accessCode)
                        ->whereNotIn('id', [$targetByKk->id, $editingFamily->id])
                        ->exists();

                    $editingFamily->delete();

                    if (! $accessCodeConflict && $accessCode !== '' && $accessCode !== $editingFamily->access_code) {
                        $targetUpdates['access_code'] = $accessCode;
                    }

                    $targetByKk->update($targetUpdates);

                    return count($mergedChildren);
                });

                return back()->with('success', "Data KK {$kkNumber} berhasil digabung ke KK yang sudah terdaftar ({$mergedCount} siswa).");
            }

            $accessCodeInUse = Family::where('event_id', $event->id)
                ->where('access_code', $accessCode)
                ->where('id', '!=', $editingFamily->id)
                ->exists();

            if ($accessCodeInUse) {
                throw ValidationException::withMessages([
                    'access_code' => "Kode akses {$accessCode} sudah digunakan oleh data KK lain.",
                ]);
            }

            $editingFamily->update([
                'kk_number' => $kkNumber,
                'access_code' => $accessCode,
                'parent_name' => $parentName,
                'phone' => $phoneValue,
                'children' => $children,
                'max_free_tickets' => $maxFree,
                'is_active' => true,
            ]);

            return back()->with('success', "Data KK {$parentName} diperbarui (".count($children).' siswa).');
        }

        $existingByKk = Family::where('event_id', $event->id)->where('kk_number', $kkNumber)->first();
        $accessCodeConflict = Family::where('event_id', $event->id)
            ->where('access_code', $accessCode)
            ->when($existingByKk, fn ($q) => $q->where('id', '!=', $existingByKk->id))
            ->exists();

        if ($accessCodeConflict) {
            throw ValidationException::withMessages([
                'access_code' => "Kode akses {$accessCode} sudah digunakan oleh data KK lain.",
            ]);
        }

        Family::updateOrCreate(
            ['event_id' => $event->id, 'kk_number' => $kkNumber],
            [
                'access_code' => $accessCode,
                'parent_name' => $parentName,
                'phone' => $phoneValue,
                'children' => $children,
                'max_free_tickets' => $maxFree,
                'is_active' => true,
            ]
        );

        return back()->with('success', "Data KK {$parentName} tersimpan (".count($children).' siswa).');
    }

    /**
     * Merge existing and incoming family children without duplicates across PAUD/SD/SMP.
     *
     * @param  array<int, array<string, mixed>>  $existing
     * @param  array<int, array<string, mixed>>  $incoming
     * @return array<int, array<string, mixed>>
     */
    private function mergeFamilyChildren(array $existing, array $incoming): array
    {
        $byKey = [];

        foreach (array_merge($existing, $incoming) as $child) {
            $name = trim((string) ($child['name'] ?? ''));
            if ($name === '') {
                continue;
            }
            $unit = strtoupper(trim((string) ($child['unit'] ?? 'PAUD')));
            $key = $unit.'|'.mb_strtolower($name);

            if (! isset($byKey[$key])) {
                $byKey[$key] = $child;

                continue;
            }

            if (! empty($child['class_name']) && $child['class_name'] !== '-') {
                $byKey[$key]['class_name'] = $child['class_name'];
            }
            if (! empty($child['nis'])) {
                $byKey[$key]['nis'] = $child['nis'];
            }
            if (! empty($child['birth_date'])) {
                $byKey[$key]['birth_date'] = $child['birth_date'];
            }
        }

        return array_values($byKey);
    }

    public function importFamilies(Request $request, FamilyImportService $importer): RedirectResponse
    {
        $event = Event::where('is_active', true)->firstOrFail();

        $validated = $request->validate([
            'file' => 'required|file|max:5120',
            'default_unit' => 'nullable|string|in:AUTO,PAUD,SD,SMP',
            'default_max_free_tickets' => 'nullable|integer|min:1|max:10',
        ]);

        $summary = $importer->import(
            $event,
            $request->file('file'),
            (string) ($validated['default_unit'] ?? 'AUTO'),
            (int) ($validated['default_max_free_tickets'] ?? 2)
        );

        $msg = "Import selesai: {$summary['families_created']} KK baru, {$summary['families_updated']} KK digabung/diperbarui, {$summary['children_added']} siswa ditambahkan.";
        if ($summary['skipped_rows'] > 0) {
            $msg .= " ({$summary['skipped_rows']} baris dilewati)";
        }

        return back()->with('success', $msg)->with('importSummary', $summary);
    }

    public function downloadFamilyTemplate(FamilyImportService $importer): HttpResponse
    {
        return response($importer->templateCsvContent(), 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="template-wali-murid-galaksi.csv"',
        ]);
    }

    public function toggleFamily(Family $family): RedirectResponse
    {
        $family->update(['is_active' => ! $family->is_active]);
        $state = $family->is_active ? 'diaktifkan' : 'dinonaktifkan';

        return back()->with('success', "Data KK {$family->parent_name} berhasil {$state}.");
    }

    public function destroyFamily(Family $family): RedirectResponse
    {
        if ($family->ticketOrders()->exists() || $family->tickets()->exists()) {
            return back()->withErrors(['family' => "Data KK {$family->parent_name} sudah memiliki transaksi/e-Ticket sehingga tidak dapat dihapus (nonaktifkan saja bila perlu)."]);
        }

        $name = $family->parent_name;
        $family->delete();

        return back()->with('success', "Data KK {$name} berhasil dihapus.");
    }

    public function storeUser(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'name' => 'required|string|max:120',
            'email' => 'required|string|email|max:150|unique:users,email',
            'phone' => 'nullable|string|max:30',
            'role' => ['required', 'string', Rule::in(array_map(fn (UserRole $r) => $r->value, UserRole::cases()))],
            'password' => 'required|string|min:6|max:100',
            'is_active' => 'sometimes|boolean',
        ]);

        $this->assertCanManageUser($request->user(), $validated['role']);

        $normalizedPhone = PhoneNumber::normalize($validated['phone'] ?? '');
        $user = User::create([
            'name' => trim($validated['name']),
            'email' => strtolower(trim($validated['email'])),
            'phone' => $normalizedPhone !== '' ? $normalizedPhone : null,
            'role' => $validated['role'],
            'password' => $validated['password'],
            'is_active' => (bool) ($validated['is_active'] ?? true),
            'email_verified_at' => now(),
        ]);

        if ($user->hasRole(UserRole::RUNNER)) {
            $activeEventId = Event::where('is_active', true)->value('id');
            if ($activeEventId) {
                Runner::ensureForUser($activeEventId, $user);
            }
        }

        return back()->with('success', "Akun {$user->name} ({$user->role?->label()}) berhasil dibuat.");
    }

    public function updateLoginDemoSettings(Request $request, SiteSettingService $siteSettings): RedirectResponse
    {
        abort_unless($request->user()?->hasRole(UserRole::SUPER_ADMIN), 403, 'Hanya Super Admin yang dapat mengatur akun demo halaman login.');

        $validated = $request->validate([
            'enabled' => 'required|boolean',
            'selection_mode' => 'required|string|in:auto,custom',
            'demo_user_ids' => 'nullable|array',
            'demo_user_ids.*' => 'integer|exists:users,id',
            'show_parent_demo_families' => 'required|boolean',
            'show_buyer_demo_tickets' => 'required|boolean',
            'demo_password_hint' => 'nullable|string|max:80',
        ]);

        $saved = $siteSettings->saveLoginDemoSettings($validated);
        $state = $saved['enabled'] ? 'diaktifkan' : 'dinonaktifkan';

        return back()->with('success', "Pengaturan akun demo halaman login berhasil {$state}.");
    }

    public function updateUser(Request $request, User $managedUser): RedirectResponse
    {
        $validated = $request->validate([
            'name' => 'required|string|max:120',
            'email' => ['required', 'string', 'email', 'max:150', Rule::unique('users', 'email')->ignore($managedUser->id)],
            'phone' => 'nullable|string|max:30',
            'role' => ['required', 'string', Rule::in(array_map(fn (UserRole $r) => $r->value, UserRole::cases()))],
            'password' => 'nullable|string|min:6|max:100',
            'is_active' => 'sometimes|boolean',
        ]);

        $this->assertCanManageUser($request->user(), $validated['role'], $managedUser);

        $actor = $request->user();
        $isSelf = $actor && $actor->id === $managedUser->id;
        $nextActive = array_key_exists('is_active', $validated) ? (bool) $validated['is_active'] : (bool) $managedUser->is_active;

        if ($isSelf && ! $nextActive) {
            throw ValidationException::withMessages(['user' => 'Anda tidak dapat menonaktifkan akun Anda sendiri.']);
        }

        if ($managedUser->hasRole(UserRole::SUPER_ADMIN) && ($validated['role'] !== UserRole::SUPER_ADMIN->value || ! $nextActive)) {
            $otherSuperAdmins = User::where('role', UserRole::SUPER_ADMIN->value)
                ->where('is_active', true)
                ->where('id', '!=', $managedUser->id)
                ->count();
            if ($otherSuperAdmins === 0) {
                throw ValidationException::withMessages(['user' => 'Minimal harus ada 1 akun Super Admin yang aktif.']);
            }
        }

        $normalizedPhone = PhoneNumber::normalize($validated['phone'] ?? '');
        $updates = [
            'name' => trim($validated['name']),
            'email' => strtolower(trim($validated['email'])),
            'phone' => $normalizedPhone !== '' ? $normalizedPhone : null,
            'role' => $validated['role'],
            'is_active' => $nextActive,
        ];

        if (! empty($validated['password'])) {
            $updates['password'] = $validated['password'];
        }

        $managedUser->update($updates);

        if ($managedUser->hasRole(UserRole::RUNNER)) {
            $activeEventId = Event::where('is_active', true)->value('id');
            if ($activeEventId) {
                Runner::ensureForUser($activeEventId, $managedUser);
            }
        }

        return back()->with('success', "Data akun {$managedUser->name} berhasil diperbarui.");
    }

    public function toggleUser(Request $request, User $managedUser): RedirectResponse
    {
        $this->assertCanManageUser($request->user(), $managedUser->role?->value ?? 'buyer', $managedUser);

        if ($request->user()?->id === $managedUser->id) {
            return back()->withErrors(['user' => 'Anda tidak dapat menonaktifkan akun Anda sendiri.']);
        }

        if ($managedUser->hasRole(UserRole::SUPER_ADMIN) && $managedUser->is_active) {
            $otherSuperAdmins = User::where('role', UserRole::SUPER_ADMIN->value)
                ->where('is_active', true)
                ->where('id', '!=', $managedUser->id)
                ->count();
            if ($otherSuperAdmins === 0) {
                return back()->withErrors(['user' => 'Minimal harus ada 1 akun Super Admin yang aktif.']);
            }
        }

        $managedUser->update(['is_active' => ! $managedUser->is_active]);
        $state = $managedUser->is_active ? 'diaktifkan' : 'dinonaktifkan';

        return back()->with('success', "Akun {$managedUser->name} berhasil {$state}.");
    }

    public function unlinkUserFamily(Request $request, User $managedUser): RedirectResponse
    {
        $this->assertCanManageUser($request->user(), $managedUser->role?->value ?? 'buyer', $managedUser);

        $activeEventId = Event::where('is_active', true)->value('id');
        $detachedCount = 0;

        if ($activeEventId) {
            $familyIds = Family::where('event_id', $activeEventId)->pluck('id');
            if ($familyIds->isNotEmpty()) {
                $detachedCount = $managedUser->families()->detach($familyIds);
            }
        }

        $managedUser->update(['buyer_account_type' => null]);

        return back()->with(
            'success',
            $detachedCount > 0
                ? "Tautan Wali Murid pada akun {$managedUser->name} telah dilepas. Akun dapat memilih ulang jenis akun / verifikasi siswa."
                : "Status tautan akun {$managedUser->name} telah direset."
        );
    }

    public function destroyUser(Request $request, User $managedUser): RedirectResponse
    {
        $this->assertCanManageUser($request->user(), $managedUser->role?->value ?? 'buyer', $managedUser);

        if ($request->user()?->id === $managedUser->id) {
            return back()->withErrors(['user' => 'Anda tidak dapat menghapus akun Anda sendiri yang sedang login.']);
        }

        if ($managedUser->hasRole(UserRole::SUPER_ADMIN)) {
            $otherSuperAdmins = User::where('role', UserRole::SUPER_ADMIN->value)
                ->where('is_active', true)
                ->where('id', '!=', $managedUser->id)
                ->count();
            if ($otherSuperAdmins === 0) {
                return back()->withErrors(['user' => 'Minimal harus ada 1 akun Super Admin yang aktif.']);
            }
        }

        if ($managedUser->tenant()->exists() || $managedUser->runner()->exists()) {
            return back()->withErrors(['user' => "Akun {$managedUser->name} terhubung ke profil Tenant atau Runner aktif. Nonaktifkan akun saja bila sudah tidak bertugas."]);
        }

        $name = $managedUser->name;
        $managedUser->delete();

        return back()->with('success', "Akun {$name} berhasil dihapus.");
    }

    private function assertCanManageUser(?User $actor, string $targetRole, ?User $targetUser = null): void
    {
        if ($actor?->hasRole(UserRole::SUPER_ADMIN)) {
            return;
        }

        if ($targetRole === UserRole::SUPER_ADMIN->value || ($targetUser && $targetUser->hasRole(UserRole::SUPER_ADMIN))) {
            throw ValidationException::withMessages(['role' => 'Hanya Super Admin yang berwenang mengelola akun Super Admin.']);
        }
    }

    public function updateSponsorStatus(Request $request, SponsorInquiry $sponsorInquiry): RedirectResponse
    {
        $validated = $request->validate([
            'status' => 'required|string|in:new,contacted,confirmed,archived',
        ]);

        $sponsorInquiry->update(['status' => $validated['status']]);

        return back()->with('success', "Status kemitraan {$sponsorInquiry->brand_name} diperbarui.");
    }

    public function updateCms(Request $request, SiteSettingService $siteSettings): RedirectResponse
    {
        $validated = $request->validate([
            'organizer_name' => 'nullable|string|max:120',
            'open_gate_label' => 'nullable|string|max:80',
            'event_date_label' => 'nullable|string|max:120',
            'parent_dialog_title' => 'nullable|string|max:100',
            'parent_dialog_body' => 'nullable|string|max:255',
            'parent_dialog_button' => 'nullable|string|max:60',
            'promo_cards' => 'nullable|array|max:8',
            'promo_cards.*.slug' => 'nullable|string|max:120',
            'promo_cards.*.badge' => 'nullable|string|max:80',
            'promo_cards.*.title' => 'required|string|max:120',
            'promo_cards.*.subtitle' => 'nullable|string|max:255',
            'promo_cards.*.detail' => 'nullable|string|max:4000',
            'promo_cards.*.highlights' => 'nullable|array|max:12',
            'promo_cards.*.highlights.*' => 'nullable|string|max:255',
            'promo_cards.*.widget' => 'nullable|string|in:rundown,tiers,bazar_zones,venue_guides,none',
            'promo_cards.*.cta_label' => 'nullable|string|max:80',
            'promo_cards.*.cta_href' => 'nullable|string|max:255',
            'promo_cards.*.secondary_cta_label' => 'nullable|string|max:80',
            'promo_cards.*.secondary_cta_href' => 'nullable|string|max:255',
            'promo_cards.*.href' => 'required|string|max:255',
            'promo_cards.*.image' => 'required|string|max:255',
            'promo_cards.*.is_active' => 'nullable|boolean',
            'promo_cards.*.show_on_home' => 'nullable|boolean',
            'rundown_items' => 'nullable|array|max:15',
            'rundown_items.*.time' => 'required|string|max:50',
            'rundown_items.*.title' => 'required|string|max:150',
            'rundown_items.*.desc' => 'nullable|string|max:300',
            'rundown_items.*.is_active' => 'nullable|boolean',
            'venue_guides' => 'nullable|array|max:6',
            'venue_guides.*.key' => 'nullable|string|max:40',
            'venue_guides.*.title' => 'required|string|max:120',
            'venue_guides.*.desc' => 'nullable|string|max:350',
            'venue_guides.*.badgeClass' => 'nullable|string|max:120',
            'venue_guides.*.is_active' => 'nullable|boolean',
            'tier_notes' => 'nullable|array',
            'bazar_eyebrow' => 'nullable|string|max:100',
            'bazar_heading' => 'nullable|string|max:150',
            'bazar_subheading' => 'nullable|string|max:255',
            'bazar_zones' => 'nullable|array|max:12',
            'bazar_zones.*.code' => 'required|string|max:40',
            'bazar_zones.*.title' => 'required|string|max:100',
            'bazar_zones.*.booths' => 'required|string|max:80',
            'bazar_zones.*.dotClass' => 'nullable|string|max:80',
            'eticket_headline' => 'nullable|string|max:150',
            'eticket_subheadline' => 'nullable|string|max:255',
            'infobooth_headline' => 'nullable|string|max:150',
            'infobooth_subheadline' => 'nullable|string|max:350',
            'liputan_eyebrow' => 'nullable|string|max:100',
            'liputan_headline' => 'nullable|string|max:180',
            'liputan_subheadline' => 'nullable|string|max:400',
            'livestream_enabled' => 'nullable|boolean',
            'livestream_title' => 'nullable|string|max:180',
            'livestream_status' => 'nullable|string|max:180',
            'livestream_url' => 'nullable|string|max:500',
            'livestream_is_live' => 'nullable|boolean',
            'social_links_enabled' => 'nullable|boolean',
            'social_links' => 'nullable|array|max:10',
            'social_links.*.platform' => 'required|string|max:40',
            'social_links.*.label' => 'required|string|max:100',
            'social_links.*.url' => 'required|string|max:500',
            'social_links.*.is_active' => 'nullable|boolean',
            'sponsor_hero_eyebrow' => 'nullable|string|max:100',
            'sponsor_hero_title' => 'nullable|string|max:180',
            'sponsor_hero_desc' => 'nullable|string|max:500',
            'sponsor_impacts' => 'nullable|array|max:6',
            'sponsor_impacts.*.key' => 'nullable|string|max:40',
            'sponsor_impacts.*.title' => 'required|string|max:120',
            'sponsor_impacts.*.desc' => 'nullable|string|max:350',
            'sponsor_impacts.*.badgeClass' => 'nullable|string|max:120',
        ]);

        if (isset($validated['promo_cards'])) {
            $validated['promo_cards'] = SiteSettingService::normalizePromoCards($validated['promo_cards']);
        }
        if (isset($validated['rundown_items'])) {
            $validated['rundown_items'] = SiteSettingService::normalizeActiveItems($validated['rundown_items']);
        }
        if (isset($validated['venue_guides'])) {
            $validated['venue_guides'] = SiteSettingService::normalizeActiveItems($validated['venue_guides']);
        }
        if (isset($validated['social_links'])) {
            $validated['social_links'] = SiteSettingService::normalizeActiveItems($validated['social_links']);
        }

        $siteSettings->saveCmsContent($validated);

        return back()->with('success', 'Konten halaman publik berhasil disimpan dan langsung live.');
    }

    public function updateInfoPages(Request $request, SiteSettingService $siteSettings): RedirectResponse
    {
        $validated = $request->validate([
            'items' => 'required|array|min:1|max:8',
            'items.*.slug' => 'nullable|string|max:120',
            'items.*.badge' => 'nullable|string|max:80',
            'items.*.title' => 'required|string|max:120',
            'items.*.subtitle' => 'nullable|string|max:255',
            'items.*.detail' => 'required|string|max:4000',
            'items.*.highlights' => 'nullable|array|max:12',
            'items.*.highlights.*' => 'nullable|string|max:255',
            'items.*.widget' => 'nullable|string|in:rundown,tiers,bazar_zones,venue_guides,none',
            'items.*.cta_label' => 'nullable|string|max:80',
            'items.*.cta_href' => 'nullable|string|max:255',
            'items.*.secondary_cta_label' => 'nullable|string|max:80',
            'items.*.secondary_cta_href' => 'nullable|string|max:255',
            'items.*.image' => 'required|string|max:255',
            'items.*.is_active' => 'nullable|boolean',
            'items.*.show_on_home' => 'nullable|boolean',
        ]);

        $normalized = SiteSettingService::normalizePromoCards($validated['items']);
        $siteSettings->saveCmsContent(['promo_cards' => $normalized]);

        return back()->with('success', 'Halaman & kartu informasi acara berhasil diperbarui.');
    }

    public function updatePublicVisibility(Request $request, SiteSettingService $siteSettings): RedirectResponse
    {
        $validated = $request->validate([
            'disabled_behavior' => 'required|string|in:redirect_home,coming_soon',
            'ticket_price_mask' => 'nullable|string|in:auto,always,off',
            'pages' => 'required|array',
            'pages.eticket' => 'required|boolean',
            'pages.bazar' => 'required|boolean',
            'pages.info_booth' => 'required|boolean',
            'pages.informasi' => 'required|boolean',
            'pages.sponsor' => 'required|boolean',
            'pages.liputan' => 'required|boolean',
            'pages.parent_portal' => 'required|boolean',
            'home_sections' => 'required|array',
            'home_sections.countdown' => 'required|boolean',
            'home_sections.ticket_lookup' => 'required|boolean',
            'home_sections.parent_banner' => 'required|boolean',
            'home_sections.info_cards' => 'required|boolean',
            'home_sections.rundown' => 'required|boolean',
            'home_sections.tiers' => 'required|boolean',
            'home_sections.venue_guides' => 'required|boolean',
            'home_sections.bazar_showcase' => 'required|boolean',
            'home_sections.sponsors' => 'required|boolean',
        ]);

        $normalized = SiteSettingService::normalizePublicVisibility($validated);
        $siteSettings->saveCmsContent(['public_visibility' => $normalized]);

        return back()->with('success', 'Pengaturan visibilitas menu & halaman publik berhasil disimpan.');
    }

    public function updateTicketPriceMask(Request $request, SiteSettingService $siteSettings): RedirectResponse
    {
        $validated = $request->validate([
            'mode' => 'required|string|in:auto,always,off',
        ]);

        $current = $siteSettings->getCmsContent()['public_visibility'] ?? SiteSettingService::defaultPublicVisibility();
        $current['ticket_price_mask'] = $validated['mode'];
        $normalized = SiteSettingService::normalizePublicVisibility($current);
        $siteSettings->saveCmsContent(['public_visibility' => $normalized]);

        $isMasked = $siteSettings->isTicketPricesMasked($normalized);
        $message = $isMasked
            ? 'Nominal harga tiket di halaman publik kini disembunyikan menjadi Rp ?K.'
            : 'Nominal harga tiket di halaman publik kini ditampilkan sesuai tarif asli.';

        return back()->with('success', $message);
    }

    public function updateNotificationSounds(Request $request, SiteSettingService $siteSettings): RedirectResponse
    {
        $validated = $request->validate([
            'vibrate_pattern' => 'required|string|in:standard,double,gentle,off',
            'library' => 'nullable|array|max:20',
            'library.*.id' => 'nullable|string|max:80',
            'library.*.name' => 'required|string|max:120',
            'library.*.url' => 'required|string|max:255',
            'channels' => 'required|array',
            'channels.*.enabled' => 'required|boolean',
            'channels.*.source' => 'required|string|in:preset,custom',
            'channels.*.preset' => 'required|string|in:galaksi_chime,tenant_cashier,runner_dispatch,hub_bell,crystal_sparkle,urgent_double,soft_chime,voice_galaksi,voice_galaksi_detail',
            'channels.*.custom_url' => 'nullable|string|max:255',
            'channels.*.custom_name' => 'nullable|string|max:120',
            'channels.*.volume' => 'required|numeric|min:0.1|max:1',
        ]);

        $normalized = SiteSettingService::normalizeNotificationSounds($validated);
        $siteSettings->saveCmsContent(['notification_sounds' => $normalized]);

        return back()->with('success', 'Pengaturan suara & peruntukan notifikasi berhasil disimpan.');
    }

    public function uploadNotificationAudio(Request $request): JsonResponse
    {
        $request->validate([
            'file' => 'required|file|extensions:mp3,wav,ogg,m4a,aac,webm|max:5120',
        ]);

        $targetDir = public_path('audio/galaksi/uploads');
        if (! is_dir($targetDir)) {
            mkdir($targetDir, 0755, true);
        }

        $file = $request->file('file');
        $ext = strtolower($file->getClientOriginalExtension() ?: 'mp3');
        $originalName = trim((string) pathinfo($file->getClientOriginalName(), PATHINFO_FILENAME));
        $displayName = Str::limit($originalName !== '' ? $originalName : 'Nada Kustom', 80, '');
        $filename = now()->format('YmdHis').'-'.Str::random(6).'.'.$ext;
        $file->move($targetDir, $filename);

        return response()->json([
            'id' => 'custom-'.now()->format('YmdHis').'-'.Str::lower(Str::random(4)),
            'name' => $displayName.'.'.$ext,
            'url' => "/audio/galaksi/uploads/{$filename}",
        ]);
    }

    public function uploadMedia(Request $request): JsonResponse
    {
        $request->validate([
            'file' => 'required|file|mimes:jpg,jpeg,png,webp,mp4,webm,mov|max:25600',
            'folder' => 'nullable|string|in:cms,sponsors,menus,coverages,tenants',
        ]);

        $folder = $request->input('folder', 'cms');
        $targetDir = public_path("images/galaksi/uploads/{$folder}");
        if (! is_dir($targetDir)) {
            mkdir($targetDir, 0755, true);
        }

        $file = $request->file('file');
        $ext = strtolower($file->getClientOriginalExtension() ?: 'png');
        $filename = now()->format('YmdHis').'-'.Str::random(6).'.'.$ext;
        $file->move($targetDir, $filename);

        return response()->json([
            'url' => "/images/galaksi/uploads/{$folder}/{$filename}",
        ]);
    }

    public function storeSponsor(Request $request): RedirectResponse
    {
        $event = Event::where('is_active', true)->firstOrFail();

        $validated = $request->validate([
            'name' => 'required|string|max:120',
            'tier_type' => 'required|string|in:main,partner',
            'role_label' => 'nullable|string|max:120',
            'image_path' => 'required|string|max:255',
            'website_url' => 'nullable|string|max:255',
            'sort_order' => 'nullable|integer|min:1|max:999',
        ]);

        Sponsor::create([
            'event_id' => $event->id,
            'name' => trim($validated['name']),
            'tier_type' => $validated['tier_type'],
            'role_label' => ! empty($validated['role_label']) ? trim($validated['role_label']) : null,
            'image_path' => trim($validated['image_path']),
            'website_url' => ! empty($validated['website_url']) ? trim($validated['website_url']) : null,
            'sort_order' => $validated['sort_order'] ?? (Sponsor::where('event_id', $event->id)->count() + 1),
            'is_active' => true,
        ]);

        return back()->with('success', "Sponsor {$validated['name']} berhasil ditambahkan.");
    }

    public function updateSponsor(Request $request, Sponsor $sponsor): RedirectResponse
    {
        $validated = $request->validate([
            'name' => 'required|string|max:120',
            'tier_type' => 'required|string|in:main,partner',
            'role_label' => 'nullable|string|max:120',
            'image_path' => 'required|string|max:255',
            'website_url' => 'nullable|string|max:255',
            'sort_order' => 'required|integer|min:1|max:999',
            'is_active' => 'boolean',
        ]);

        $sponsor->update($validated);

        return back()->with('success', "Data sponsor {$sponsor->name} diperbarui.");
    }

    public function destroySponsor(Sponsor $sponsor): RedirectResponse
    {
        $name = $sponsor->name;
        $sponsor->delete();

        return back()->with('success', "Sponsor {$name} dihapus.");
    }

    public function storeCoverage(Request $request): RedirectResponse
    {
        $event = Event::where('is_active', true)->firstOrFail();

        $validated = $request->validate([
            'title' => 'required|string|max:160',
            'media_type' => 'required|string|in:photo,video,article',
            'category' => 'nullable|string|max:80',
            'media_url' => 'nullable|string|max:500',
            'thumbnail_url' => 'nullable|string|max:500',
            'summary' => 'nullable|string|max:2000',
            'published_label' => 'nullable|string|max:60',
            'is_featured' => 'boolean',
            'sort_order' => 'nullable|integer|min:1|max:999',
        ]);

        Coverage::create([
            'event_id' => $event->id,
            'title' => trim($validated['title']),
            'media_type' => $validated['media_type'],
            'category' => ! empty($validated['category']) ? trim($validated['category']) : 'Liputan Acara',
            'media_url' => ! empty($validated['media_url']) ? trim($validated['media_url']) : null,
            'thumbnail_url' => ! empty($validated['thumbnail_url']) ? trim($validated['thumbnail_url']) : null,
            'summary' => ! empty($validated['summary']) ? trim($validated['summary']) : null,
            'published_label' => ! empty($validated['published_label']) ? trim($validated['published_label']) : 'Dokumentasi',
            'is_featured' => (bool) ($validated['is_featured'] ?? false),
            'sort_order' => $validated['sort_order'] ?? (Coverage::where('event_id', $event->id)->count() + 1),
            'is_active' => true,
        ]);

        return back()->with('success', "Item liputan \"{$validated['title']}\" berhasil dipublikasikan.");
    }

    public function updateCoverage(Request $request, Coverage $coverage): RedirectResponse
    {
        $validated = $request->validate([
            'title' => 'required|string|max:160',
            'media_type' => 'required|string|in:photo,video,article',
            'category' => 'nullable|string|max:80',
            'media_url' => 'nullable|string|max:500',
            'thumbnail_url' => 'nullable|string|max:500',
            'summary' => 'nullable|string|max:2000',
            'published_label' => 'nullable|string|max:60',
            'is_featured' => 'boolean',
            'sort_order' => 'required|integer|min:1|max:999',
            'is_active' => 'boolean',
        ]);

        $coverage->update([
            'title' => trim($validated['title']),
            'media_type' => $validated['media_type'],
            'category' => ! empty($validated['category']) ? trim($validated['category']) : 'Liputan Acara',
            'media_url' => ! empty($validated['media_url']) ? trim($validated['media_url']) : null,
            'thumbnail_url' => ! empty($validated['thumbnail_url']) ? trim($validated['thumbnail_url']) : null,
            'summary' => ! empty($validated['summary']) ? trim($validated['summary']) : null,
            'published_label' => ! empty($validated['published_label']) ? trim($validated['published_label']) : null,
            'is_featured' => (bool) ($validated['is_featured'] ?? false),
            'sort_order' => (int) $validated['sort_order'],
            'is_active' => (bool) ($validated['is_active'] ?? true),
        ]);

        return back()->with('success', "Liputan \"{$coverage->title}\" diperbarui.");
    }

    public function destroyCoverage(Coverage $coverage): RedirectResponse
    {
        $title = $coverage->title;
        $coverage->delete();

        return back()->with('success', "Liputan \"{$title}\" dihapus.");
    }

    public function updateEnvSettings(Request $request, SiteSettingService $siteSettings): RedirectResponse
    {
        $this->ensureSuperAdmin($request);

        $validated = $request->validate([
            'app_name' => 'sometimes|required|string|max:80',
            'app_url' => 'sometimes|required|url|max:200',
            'app_locale' => 'sometimes|required|string|in:id,en',
            'app_debug' => 'sometimes|boolean',
            'payment_driver' => 'sometimes|required|string|in:manual_sim,winpay',
            'winpay_env' => 'nullable|string|in:sandbox,production',
            'winpay_base_url' => 'nullable|string|max:255',
            'winpay_merchant_id' => 'nullable|string|max:120',
            'winpay_partner_id' => 'nullable|string|max:120',
            'winpay_channel_id' => 'nullable|string|max:40',
            'winpay_terminal_id' => 'nullable|string|max:40',
            'winpay_sub_merchant_id' => 'nullable|string|max:60',
            'winpay_secret_key' => 'nullable|string|max:255',
            'winpay_private_key' => 'nullable|string|max:6000',
            'winpay_private_key_path' => 'nullable|string|max:255',
            'winpay_public_key' => 'nullable|string|max:4000',
            'winpay_sandbox_base_url' => 'nullable|string|max:255',
            'winpay_sandbox_merchant_id' => 'nullable|string|max:120',
            'winpay_sandbox_partner_id' => 'nullable|string|max:120',
            'winpay_sandbox_private_key' => 'nullable|string|max:6000',
            'winpay_sandbox_public_key' => 'nullable|string|max:4000',
            'winpay_production_base_url' => 'nullable|string|max:255',
            'winpay_production_merchant_id' => 'nullable|string|max:120',
            'winpay_production_partner_id' => 'nullable|string|max:120',
            'winpay_production_private_key' => 'nullable|string|max:6000',
            'winpay_production_public_key' => 'nullable|string|max:4000',
            'qris_fee_percent' => 'sometimes|nullable|numeric|min:0|max:20',
            'whatsapp_driver' => 'sometimes|required|string|in:log,fonnte',
            'fonnte_token' => 'nullable|string|max:255',
            'fonnte_endpoint' => 'nullable|url|max:255',
            'broadcast_connection' => 'sometimes|required|string|in:reverb,log,null',
            'reverb_app_id' => 'nullable|string|max:60',
            'reverb_app_key' => 'nullable|string|max:120',
            'reverb_app_secret' => 'nullable|string|max:120',
            'reverb_host' => 'nullable|string|max:120',
            'reverb_port' => 'nullable|integer|min:1|max:65535',
            'reverb_scheme' => 'nullable|string|in:http,https',
            'vapid_subject' => 'nullable|string|max:180',
            'vapid_public_key' => 'nullable|string|max:255',
            'vapid_private_key' => 'nullable|string|max:255',
            'sync_env_file' => 'sometimes|boolean',
        ]);

        if (array_key_exists('qris_fee_percent', $validated) && $validated['qris_fee_percent'] !== null) {
            $activeEvent = Event::where('is_active', true)->first();
            $activeEvent?->update(['qris_fee_percent' => $validated['qris_fee_percent']]);
        }
        unset($validated['qris_fee_percent']);

        $syncEnv = (bool) ($validated['sync_env_file'] ?? true);
        unset($validated['sync_env_file']);

        $siteSettings->saveEnvSettings($validated, $syncEnv);

        return back()->with('success', 'Pengaturan integrasi & konfigurasi .env berhasil disimpan.');
    }

    public function switchPaymentMode(Request $request, SiteSettingService $siteSettings): RedirectResponse
    {
        $this->ensureSuperAdmin($request);

        $validated = $request->validate([
            'mode' => 'required|string|in:manual_sim,winpay_sandbox,winpay_production',
            'sync_env_file' => 'sometimes|boolean',
        ]);

        $mode = $validated['mode'];
        $status = $siteSettings->getPaymentModeStatus();
        $syncEnv = (bool) ($validated['sync_env_file'] ?? true);

        if ($mode === 'winpay_sandbox' && ! $status['sandbox_ready']) {
            throw ValidationException::withMessages([
                'payment_mode' => 'Mode WINPAY Sandbox belum lengkap ('.implode(', ', $status['sandbox_missing']).'). Lengkapi terlebih dahulu di Integrasi & .env.',
            ]);
        }

        if ($mode === 'winpay_production' && ! $status['production_ready']) {
            throw ValidationException::withMessages([
                'payment_mode' => 'Mode WINPAY Production belum lengkap ('.implode(', ', $status['production_missing']).'). Lengkapi terlebih dahulu di Integrasi & .env.',
            ]);
        }

        $envVals = $siteSettings->getEnvValuesForAdmin();

        if ($mode === 'manual_sim') {
            $payload = [
                'payment_driver' => 'manual_sim',
            ];
            $label = 'Simulasi Lokal';
        } elseif ($mode === 'winpay_sandbox') {
            $payload = [
                'payment_driver' => 'winpay',
                'winpay_env' => 'sandbox',
                'winpay_base_url' => trim((string) ($envVals['winpay_sandbox_base_url'] ?? '')) ?: WinpayDriver::SANDBOX_BASE_URL,
                'winpay_merchant_id' => (string) ($envVals['winpay_sandbox_merchant_id'] ?? ''),
                'winpay_partner_id' => (string) ($envVals['winpay_sandbox_partner_id'] ?? ''),
                'winpay_public_key' => (string) ($envVals['winpay_sandbox_public_key'] ?? ''),
            ];
            $label = 'WINPAY Sandbox (sandbox-snap.winpay.id)';
        } else {
            $payload = [
                'payment_driver' => 'winpay',
                'winpay_env' => 'production',
                'winpay_base_url' => trim((string) ($envVals['winpay_production_base_url'] ?? '')) ?: WinpayDriver::PRODUCTION_BASE_URL,
                'winpay_merchant_id' => (string) ($envVals['winpay_production_merchant_id'] ?? ''),
                'winpay_partner_id' => (string) ($envVals['winpay_production_partner_id'] ?? ''),
                'winpay_public_key' => (string) ($envVals['winpay_production_public_key'] ?? ''),
            ];
            $label = 'WINPAY Production (Live QRIS)';
        }

        $siteSettings->saveEnvSettings($payload, $syncEnv);

        return back()->with('success', "Mode pembayaran aktif berhasil diubah ke {$label}.");
    }

    public function updatePaymentChannels(Request $request, SiteSettingService $siteSettings): RedirectResponse
    {
        $this->ensureSuperAdmin($request);

        $validated = $request->validate([
            'ticketing_mode' => 'required|string|in:qris_only,va_only,both',
            'vvip_ticketing_mode' => 'nullable|string|in:qris_only,va_only,both',
            'bazar_mode' => 'required|string|in:qris_only,va_only,both',
            'enabled_va_channels' => 'nullable|array',
            'enabled_va_channels.*' => ['string', Rule::in(WinpayVaChannels::codes())],
            'va_fee_amount' => 'required|integer|min:0|max:50000',
            'va_fee_charged_to_buyer' => 'required|boolean',
        ], [
            'ticketing_mode.required' => 'Pilih metode pembayaran untuk Tiket Reguler (Festival, VIP 1 & VIP 2).',
            'bazar_mode.required' => 'Pilih metode pembayaran untuk Bazar F&B.',
        ]);

        if (empty($validated['vvip_ticketing_mode'])) {
            $validated['vvip_ticketing_mode'] = 'qris_only';
        }

        $saved = $siteSettings->savePaymentChannelSettings($validated);
        $count = count($saved['enabled_va_channels']);

        return back()->with(
            'success',
            "Pengaturan metode pembayaran (QRIS / VA) diperbarui! Tiket Reguler: {$saved['ticketing_mode']}, VVIP: {$saved['vvip_ticketing_mode']}, Bazar: {$saved['bazar_mode']}, {$count} channel VA aktif."
        );
    }

    public function testWinpayConfig(Request $request, WinpayDriver $winpay): RedirectResponse
    {
        $this->ensureSuperAdmin($request);

        try {
            $result = $winpay->selfTestSignature();
            $modeLabel = strtoupper($result['mode']);
            $partnerBadge = $result['partner_id_present'] ? 'Partner ID terisi' : 'Partner ID masih kosong';
            $pubBadge = $result['public_key_valid'] ? 'Public Key valid' : 'Public Key belum valid';

            return back()->with(
                'success',
                "Uji RSA Signature WINPAY ({$modeLabel}) berhasil! Signature prefix: {$result['sample_signature_prefix']} ({$partnerBadge}, {$pubBadge})."
            );
        } catch (\Throwable $e) {
            return back()->withErrors(['winpay_test' => $e->getMessage()]);
        }
    }

    public function sendTestWhatsapp(Request $request, FonnteWhatsappService $fonnte): RedirectResponse
    {
        $this->ensureSuperAdmin($request);

        $validated = $request->validate([
            'phone' => 'required|string|min:9|max:30',
            'message' => 'nullable|string|max:400',
        ]);

        $msg = trim((string) ($validated['message'] ?? '')) ?: 'Tes notifikasi WhatsApp dari Panel Admin GALAKSI 2027. Koneksi berhasil!';
        $fonnte->send($validated['phone'], $msg, 'admin.test', $request->user(), [], true);

        $driver = config('services.fonnte.driver', 'log');
        $info = $driver === 'fonnte'
            ? "Pesan tes dikirim via Fonnte API ke {$validated['phone']}."
            : "Mode WHATSAPP_DRIVER={$driver}: pesan dicatat di Log Notifikasi (aktifkan driver Fonnte & isi token untuk kirim WA real).";

        return back()->with('success', $info);
    }

    public function storePaymentTest(Request $request, SiteSettingService $siteSettings): RedirectResponse
    {
        $validated = $request->validate([
            'amount' => 'required|integer|min:1|max:50000000',
            'tester_name' => 'required|string|max:120',
            'notes' => 'nullable|string|max:255',
            'expiry_minutes' => 'nullable|integer|min:1|max:1440',
            'payment_method' => 'nullable|string|in:qris,va',
            'payment_channel' => ['nullable', 'string', Rule::in(WinpayVaChannels::codes())],
        ], [
            'amount.required' => 'Nominal uji coba wajib diisi.',
            'amount.min' => 'Nominal uji coba minimal Rp 1.',
            'tester_name.required' => 'Nama penanggung / tester wajib diisi untuk catatan reimburse.',
        ]);

        $chosenMethod = ($validated['payment_method'] ?? 'qris') === 'va' ? 'va' : 'qris';
        $chosenChannel = null;
        if ($chosenMethod === 'va') {
            $chosenChannel = WinpayVaChannels::normalizeCode($validated['payment_channel'] ?? null)
                ?? ($siteSettings->getPaymentChannelSettings()['enabled_va_channels'][0] ?? 'BRI');
        }
        $paymentMethodString = $chosenMethod === 'va'
            ? WinpayVaChannels::methodStringForChannel($chosenChannel)
            : 'qris';
        $methodLabel = WinpayVaChannels::formatMethodLabel($paymentMethodString);

        $modeStatus = $siteSettings->getPaymentModeStatus();
        $activeMode = $modeStatus['active_mode'];
        $gateway = PaymentFulfillmentService::resolveGateway();
        $defaultMinutes = (int) (Event::where('is_active', true)->value('payment_expiry_minutes') ?: 15);
        $expiryMinutes = (int) ($validated['expiry_minutes'] ?? $defaultMinutes);
        $expiresAt = now()->addMinutes(max(1, $expiryMinutes));

        try {
            $test = DB::transaction(function () use ($validated, $activeMode, $gateway, $expiresAt, $request, $paymentMethodString, $methodLabel) {
                $code = 'TST-'.now()->format('ymd').'-'.strtoupper(Str::random(4));
                $test = PaymentTest::create([
                    'test_code' => $code,
                    'created_by' => $request->user()?->id,
                    'tester_name' => trim($validated['tester_name']),
                    'mode' => $activeMode,
                    'amount' => (int) $validated['amount'],
                    'status' => 'pending',
                    'expires_at' => $expiresAt,
                    'notes' => ! empty($validated['notes']) ? trim($validated['notes']) : null,
                ]);

                $payment = Payment::create([
                    'payment_code' => $code,
                    'payable_type' => PaymentTest::class,
                    'payable_id' => $test->id,
                    'gateway' => $gateway->gatewayName(),
                    'method' => $paymentMethodString,
                    'amount' => (int) $validated['amount'],
                    'qris_fee_amount' => 0,
                    'status' => PaymentStatus::PENDING,
                    'expires_at' => $expiresAt,
                ]);

                PaymentFulfillmentService::initializeGatewayCharge($gateway, $payment, [
                    'description' => "Uji Bayar {$methodLabel} ({$code}) - GALAKSI",
                    'customer_name' => trim($validated['tester_name']),
                ]);

                $payment->refresh();

                $test->update([
                    'external_id' => $payment->external_id,
                    'qr_string' => $payment->qr_string,
                    'payment_url' => $payment->payment_url,
                    'raw_payload' => $payment->raw_payload,
                ]);

                return $test;
            });

            return redirect('/admin?tab=payment-tests')->with(
                'success',
                "{$methodLabel} Uji Bayar {$test->test_code} (Rp ".number_format((int) $test->amount, 0, ',', '.').') berhasil dibuat.'
            );
        } catch (\Throwable $e) {
            return back()->withErrors(['payment_test' => $e->getMessage()]);
        }
    }

    public function checkPaymentTestStatus(PaymentTest $paymentTest, PaymentFulfillmentService $fulfillment): RedirectResponse
    {
        if ($paymentTest->status === 'paid') {
            return back()->with('success', "Uji bayar {$paymentTest->test_code} sudah berstatus LUNAS.");
        }

        $payment = $paymentTest->payment;
        if (! $payment) {
            return back()->withErrors(['payment_test' => 'Data payment untuk uji coba ini tidak ditemukan.']);
        }

        if ($payment->gateway === 'winpay') {
            $driver = PaymentFulfillmentService::resolveGateway('winpay');
            $status = method_exists($driver, 'queryPaymentStatus')
                ? $driver->queryPaymentStatus($payment)
                : (method_exists($driver, 'queryQrisStatus') ? $driver->queryQrisStatus($payment) : null);
            if ($status !== null || method_exists($driver, 'queryPaymentStatus')) {
                if ($status && ! empty($status['is_paid'])) {
                    $fulfillment->markPaid($payment, $status['raw_payload'] ?? []);

                    return back()->with('success', "Pembayaran WINPAY {$paymentTest->test_code} terverifikasi LUNAS (00) dan siap dicatat untuk reimburse.");
                }

                if ($status && is_array($status['raw_payload'] ?? null)) {
                    $mergedPayload = array_merge($paymentTest->raw_payload ?? [], ['last_query' => $status['raw_payload']]);
                    $latestCode = (string) ($status['latest_status'] ?? '');
                    $updates = ['raw_payload' => $mergedPayload];

                    if ($latestCode === '02') {
                        $updates['status'] = 'expired';
                        $payment->update([
                            'status' => PaymentStatus::EXPIRED,
                            'raw_payload' => array_merge($payment->raw_payload ?? [], ['last_query' => $status['raw_payload']]),
                        ]);
                    } elseif ($latestCode === '05') {
                        $updates['status'] = 'cancelled';
                        $payment->update([
                            'status' => PaymentStatus::CANCELLED,
                            'raw_payload' => array_merge($payment->raw_payload ?? [], ['last_query' => $status['raw_payload']]),
                        ]);
                    }

                    $paymentTest->update($updates);
                }

                $statusLabel = $status['status_label'] ?? WinpayDriver::describeSnapStatus((string) ($status['latest_status'] ?? 'PENDING'), $status['status_desc'] ?? null);

                return back()->with('success', "Status {$paymentTest->test_code} di WINPAY: {$statusLabel}.");
            }
        }

        if ($paymentTest->expires_at && $paymentTest->expires_at->isPast() && $paymentTest->status === 'pending') {
            $paymentTest->update(['status' => 'expired']);
            $payment->update(['status' => PaymentStatus::EXPIRED]);

            return back()->with('success', "Batas waktu QRIS {$paymentTest->test_code} telah kedaluwarsa.");
        }

        return back()->with('success', "Status {$paymentTest->test_code} masih menunggu pembayaran.");
    }

    public function downloadPaymentTestQrImage(Request $request, PaymentTest $paymentTest, WinpayDriver $winpay): HttpResponse
    {
        $image = $winpay->fetchQrImageBinary($paymentTest->payment_url);
        abort_if($image === null, 404, 'Gambar QRIS uji bayar WINPAY tidak tersedia untuk diunduh.');

        $safeCode = preg_replace('/[^A-Za-z0-9\-_]/', '', $paymentTest->test_code) ?: 'test';
        $disposition = $request->boolean('download') ? 'attachment' : 'inline';

        return response($image['body'], 200, [
            'Content-Type' => $image['mime'],
            'Content-Disposition' => "{$disposition}; filename=\"qris-uji-{$safeCode}.{$image['ext']}\"",
            'Cache-Control' => 'private, max-age=300',
        ]);
    }

    public function cancelPaymentTest(PaymentTest $paymentTest): RedirectResponse
    {
        if ($paymentTest->status === 'paid') {
            return back()->withErrors(['payment_test' => "Transaksi {$paymentTest->test_code} sudah LUNAS dan tidak bisa dibatalkan melalui qr-mpm-cancel."]);
        }

        if ($paymentTest->status === 'cancelled') {
            return back()->with('success', "Uji bayar {$paymentTest->test_code} sudah berstatus dibatalkan.");
        }

        $payment = $paymentTest->payment;
        if ($payment && $payment->gateway === 'winpay') {
            $driver = PaymentFulfillmentService::resolveGateway('winpay');
            $result = method_exists($driver, 'cancelPayment')
                ? $driver->cancelPayment($payment, "Cancelled by admin ({$paymentTest->test_code})")
                : (method_exists($driver, 'cancelQris') ? $driver->cancelQris($payment, "Cancelled by admin ({$paymentTest->test_code})") : null);
            if (is_array($result)) {
                $mergedPayload = array_merge($paymentTest->raw_payload ?? [], [
                    'cancel' => $result['raw_payload'] ?? [],
                ]);
                $paymentTest->update(['raw_payload' => $mergedPayload]);
                $payment->update([
                    'raw_payload' => array_merge($payment->raw_payload ?? [], ['cancel' => $result['raw_payload'] ?? []]),
                ]);

                if (empty($result['success'])) {
                    $codeInfo = ! empty($result['response_code']) ? " ({$result['response_code']})" : '';

                    return back()->withErrors([
                        'payment_test' => "Gagal membatalkan tagihan {$paymentTest->test_code} di WINPAY{$codeInfo}: ".($result['message'] ?? 'Unknown error'),
                    ]);
                }

                $paymentTest->update(['status' => 'cancelled']);
                $payment->update(['status' => PaymentStatus::CANCELLED]);

                return back()->with('success', "Tagihan {$paymentTest->test_code} berhasil dibatalkan di WINPAY.");
            }
        }

        $paymentTest->update(['status' => 'cancelled']);
        $payment?->update(['status' => PaymentStatus::CANCELLED]);

        return back()->with('success', "Uji bayar {$paymentTest->test_code} dibatalkan secara lokal.");
    }

    public function simulatePaymentTestPaid(PaymentTest $paymentTest, PaymentFulfillmentService $fulfillment): RedirectResponse
    {
        $payment = $paymentTest->payment;
        if (! $payment || $payment->gateway !== 'manual_sim') {
            abort(403, 'Simulasi lunas hanya tersedia untuk mode Simulasi Lokal.');
        }

        $fulfillment->markPaid($payment, ['simulated_at' => now()->toIso8601String()]);

        return back()->with('success', "Simulasi uji bayar {$paymentTest->test_code} ditandai LUNAS (terisolasi dari data riil).");
    }

    public function togglePaymentTestReimburse(Request $request, PaymentTest $paymentTest): RedirectResponse
    {
        if ($paymentTest->status !== 'paid') {
            return back()->withErrors(['payment_test' => 'Hanya uji bayar yang sudah LUNAS yang dapat ditandai reimburse.']);
        }

        $validated = $request->validate([
            'reimbursed_note' => 'nullable|string|max:255',
        ]);

        if ($paymentTest->reimbursed_at !== null) {
            $paymentTest->update([
                'reimbursed_at' => null,
                'reimbursed_note' => null,
            ]);

            return back()->with('success', "Status reimburse {$paymentTest->test_code} dikembalikan ke Belum Direimburse.");
        }

        $paymentTest->update([
            'reimbursed_at' => now(),
            'reimbursed_note' => ! empty($validated['reimbursed_note']) ? trim($validated['reimbursed_note']) : 'Sudah diganti bendahara / panitia',
        ]);

        return back()->with('success', "Uji bayar {$paymentTest->test_code} ditandai SUDAH DIREIMBURSE.");
    }

    public function destroyPaymentTest(PaymentTest $paymentTest): RedirectResponse
    {
        $winpayCancelNote = null;
        $payment = $paymentTest->payment;

        if ($paymentTest->status === 'pending' && $payment && $payment->gateway === 'winpay') {
            $driver = PaymentFulfillmentService::resolveGateway('winpay');
            $cancelResult = method_exists($driver, 'cancelPayment')
                ? $driver->cancelPayment($payment, "Deleted pending test ({$paymentTest->test_code})")
                : (method_exists($driver, 'cancelQris') ? $driver->cancelQris($payment, "Deleted pending test ({$paymentTest->test_code})") : null);
            if (is_array($cancelResult)) {
                $channelText = WinpayVaChannels::isVaMethod($payment->method) ? 'VA' : 'QRIS';
                $winpayCancelNote = ! empty($cancelResult['success'])
                    ? " & request pembatalan {$channelText} terkirim ke WINPAY"
                    : ' (WINPAY cancel: '.($cancelResult['message'] ?? 'tidak diproses').')';
            }
        }

        DB::transaction(function () use ($paymentTest) {
            $paymentTest->payment()?->delete();
            $paymentTest->delete();
        });

        return back()->with('success', "Catatan uji bayar {$paymentTest->test_code} dihapus".($winpayCancelNote ?? '').'.');
    }

    public function resetSimulationTransactions(Request $request): RedirectResponse
    {
        $this->ensureSuperAdmin($request);

        $validated = $request->validate([
            'confirm_text' => 'required|string|in:RESET',
        ], [
            'confirm_text.in' => 'Ketik RESET dengan huruf kapital untuk mengonfirmasi pengosongan data transaksi simulasi.',
        ]);

        if ($validated['confirm_text'] === 'RESET') {
            Artisan::call('galaksi:reset-transactions', ['--force' => true]);
        }

        return back()->with('success', 'Seluruh transaksi simulasi riil telah dikosongkan dan kuota tiket/VVIP kembali 100% utuh.');
    }

    public function resetSelectiveData(Request $request, DataResetService $resetService): RedirectResponse
    {
        $this->ensureSuperAdmin($request);

        $event = Event::where('is_active', true)->firstOrFail();

        $validated = $request->validate([
            'targets' => 'required|array|min:1',
            'targets.*' => ['required', 'string', Rule::in(DataResetService::ALLOWED_TARGETS)],
            'family_units' => 'nullable|array',
            'family_units.*' => ['string', Rule::in(FamilyImportService::VALID_UNITS)],
            'confirm_text' => 'required|string|in:RESET',
        ], [
            'targets.required' => 'Pilih minimal satu jenis data yang ingin direset.',
            'targets.min' => 'Pilih minimal satu jenis data yang ingin direset.',
            'confirm_text.required' => 'Ketik RESET dengan huruf kapital untuk mengonfirmasi reset data.',
            'confirm_text.in' => 'Ketik RESET dengan huruf kapital untuk mengonfirmasi reset data.',
        ]);

        $summaryMessages = $resetService->execute(
            $event,
            $validated['targets'],
            $validated['family_units'] ?? [],
            $request->user()?->id
        );

        return back()->with('success', 'Reset data selesai: '.implode(' • ', $summaryMessages).'.');
    }

    public function assignVvipSeat(Request $request, Ticket $ticket): RedirectResponse
    {
        $ticket->loadMissing('currentTier');
        if ($ticket->currentTier?->code !== 'VVIP') {
            return back()->with('error', 'Penetapan kursi VVIP hanya berlaku untuk tiket kelas VVIP.');
        }

        $validated = $request->validate([
            'vvip_seat_id' => 'nullable|integer|exists:vvip_seats,id',
        ]);

        $newSeatId = isset($validated['vvip_seat_id']) && $validated['vvip_seat_id'] ? (int) $validated['vvip_seat_id'] : null;

        DB::transaction(function () use ($ticket, $newSeatId) {
            /** @var Ticket $lockedTicket */
            $lockedTicket = Ticket::whereKey($ticket->id)->lockForUpdate()->firstOrFail();

            $existingSeat = VvipSeat::where('event_id', $lockedTicket->event_id)
                ->where('ticket_id', $lockedTicket->id)
                ->lockForUpdate()
                ->first();

            if ($existingSeat && $existingSeat->id === $newSeatId) {
                return;
            }

            if ($existingSeat) {
                $existingSeat->update([
                    'status' => 'AVAILABLE',
                    'held_until' => null,
                    'held_by_order_id' => null,
                    'ticket_id' => null,
                ]);
            }

            if ($newSeatId === null) {
                $lockedTicket->update(['seat_code' => null]);

                return;
            }

            /** @var VvipSeat $targetSeat */
            $targetSeat = VvipSeat::where('event_id', $lockedTicket->event_id)
                ->whereKey($newSeatId)
                ->lockForUpdate()
                ->firstOrFail();

            if ($targetSeat->status !== 'AVAILABLE') {
                throw ValidationException::withMessages([
                    'vvip_seat_id' => "Kursi {$targetSeat->seat_code} sudah terisi. Silakan pilih kursi lain yang masih tersedia.",
                ]);
            }

            $targetSeat->update([
                'status' => 'SOLD',
                'held_until' => null,
                'held_by_order_id' => $lockedTicket->ticket_order_id,
                'ticket_id' => $lockedTicket->id,
            ]);

            $lockedTicket->update([
                'seat_code' => $targetSeat->seat_code,
            ]);
        });

        return back()->with('success', 'Penempatan kursi VVIP berhasil diperbarui.');
    }

    public function storeManualTicketOrder(Request $request, AdminManualTicketingService $manualService): RedirectResponse
    {
        $event = Event::where('is_active', true)->firstOrFail();

        $validated = $request->validate([
            'family_id' => 'nullable|integer|exists:families,id',
            'buyer_name' => 'required|string|max:120',
            'buyer_phone' => 'required|string|max:30',
            'buyer_email' => 'nullable|email|max:255',
            'tier_id' => 'required|integer|exists:ticket_tiers,id',
            'qty' => 'required|integer|min:1|max:20',
            'total_amount' => 'required|integer|min:0',
            'seat_codes' => 'nullable|array',
            'seat_codes.*' => 'string|max:24',
            'send_notification' => 'boolean',
            'create_account' => 'boolean',
            'account_password' => 'nullable|string|min:6|max:50',
        ]);

        $order = $manualService->createManualOrder($event, $validated);
        $accountInfo = $order->getAttribute('manual_account_info');
        $accountSummary = '';
        if (is_array($accountInfo)) {
            if (! empty($accountInfo['created']) && ! empty($accountInfo['password'])) {
                $accountSummary = " Akun login pengunjung dibuat (Login WA/Email: {$accountInfo['identifier']} · Sandi: {$accountInfo['password']}).";
            } else {
                $accountSummary = ' Akun pengunjung sudah tertaut ke user terdaftar.';
            }
        }

        return back()->with('success', "Tiket manual {$order->order_number} ({$order->tickets->count()} e-Ticket) berhasil dibuat tanpa payment gateway dan langsung aktif.{$accountSummary}");
    }

    public function updateTicketOrder(Request $request, TicketOrder $ticketOrder, AdminManualTicketingService $manualService): RedirectResponse
    {
        $validated = $request->validate([
            'family_id' => 'nullable|integer|exists:families,id',
            'buyer_name' => 'required|string|max:120',
            'buyer_phone' => 'required|string|max:30',
            'buyer_email' => 'nullable|email|max:255',
            'total_amount' => 'nullable|integer|min:0',
            'tickets' => 'nullable|array',
            'tickets.*.id' => 'required|integer',
            'tickets.*.holder_name' => 'required|string|max:120',
            'tickets.*.holder_phone' => 'nullable|string|max:30',
        ]);

        $updated = $manualService->updateOrder($ticketOrder, $validated);

        return back()->with('success', "Data order tiket {$updated->order_number} berhasil diperbarui.");
    }

    public function destroyTicketOrder(TicketOrder $ticketOrder, AdminManualTicketingService $manualService): RedirectResponse
    {
        $orderNumber = $ticketOrder->order_number;
        $manualService->deleteOrder($ticketOrder);

        return back()->with('success', "Order tiket {$orderNumber} berhasil dihapus dan kuota/kursi telah dikembalikan.");
    }

    public function updateTicket(Request $request, Ticket $ticket, AdminManualTicketingService $manualService): RedirectResponse
    {
        $validated = $request->validate([
            'holder_name' => 'required|string|max:120',
            'holder_phone' => 'nullable|string|max:30',
            'tier_id' => 'required|integer|exists:ticket_tiers,id',
            'seat_code' => 'nullable|string|max:24',
            'total_paid_amount' => 'nullable|integer|min:0',
        ]);

        $updated = $manualService->updateTicket($ticket, $validated);

        return back()->with('success', "e-Ticket {$updated->ticket_code} berhasil diperbarui.");
    }

    public function destroyTicket(Ticket $ticket, AdminManualTicketingService $manualService): RedirectResponse
    {
        $ticketCode = $ticket->ticket_code;
        $manualService->deleteTicket($ticket);

        return back()->with('success', "e-Ticket {$ticketCode} berhasil dihapus dan kuota/kursi dikembalikan.");
    }

    public function onlineUsers(OnlinePresenceService $presenceService): Response
    {
        return Inertia::render('admin/OnlineUsers', [
            'snapshot' => $presenceService->snapshot(),
        ]);
    }

    public function onlineUsersFeed(OnlinePresenceService $presenceService): JsonResponse
    {
        return response()->json($presenceService->snapshot());
    }
}
