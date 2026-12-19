<?php

namespace Tests\Feature;

use App\Enums\FoodOrderStatus;
use App\Enums\UserRole;
use App\Models\Buyer;
use App\Models\Event;
use App\Models\FoodOrder;
use App\Models\Hub;
use App\Models\MenuItem;
use App\Models\Payment;
use App\Models\SponsorInquiry;
use App\Models\Tenant;
use App\Models\TicketTier;
use App\Models\User;
use Database\Seeders\GalaksiSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

class GalaksiBazarAndOperationalTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(GalaksiSeeder::class);
    }

    public function test_only_single_active_hub_bazar_utama_is_active(): void
    {
        $activeHubs = Hub::where('is_active', true)->get();

        $this->assertCount(1, $activeHubs);
        $this->assertSame('Hub Bazar Utama', $activeHubs->first()->name);
    }

    public function test_tenant_self_registration_requires_admin_approval_before_operation(): void
    {
        $response = $this->post('/daftar-tenant', [
            'name' => 'Warung Sate Berkah',
            'category' => 'Makanan Berat',
            'description' => 'Sate ayam dan lontong hangat.',
            'operator_name' => 'Pak Budi',
            'operator_phone' => '081233334444',
            'operator_email' => 'sate@galaksi.test',
            'operator_password' => 'password',
            'menus' => [
                ['name' => 'Sate Ayam 10 Tusuk', 'price' => 30000, 'description' => 'Dengan bumbu kacang'],
            ],
        ]);

        $response->assertRedirect(route('tenant.register'));

        $tenant = Tenant::where('name', 'Warung Sate Berkah')->firstOrFail();
        $operator = User::where('email', 'sate@galaksi.test')->firstOrFail();

        $this->assertFalse($tenant->is_active);
        $this->assertFalse($tenant->is_open);
        $this->assertFalse($operator->is_active);
        $this->assertSame(1, MenuItem::where('tenant_id', $tenant->id)->count());

        // Unapproved tenant cannot open booth yet
        $this->actingAs($operator)
            ->post('/tenant/toggle-open', ['tenant_id' => $tenant->id])
            ->assertStatus(403);

        // Admin approves & assigns booth
        $admin = User::where('role', UserRole::ADMIN)->firstOrFail();
        $this->actingAs($admin)
            ->post("/admin/tenants/{$tenant->id}/approve", ['booth_number' => 'Booth D-08'])
            ->assertRedirect();

        $tenant->refresh();
        $operator->refresh();

        $this->assertTrue($tenant->is_active);
        $this->assertTrue($tenant->is_open);
        $this->assertTrue($operator->is_active);
        $this->assertSame('Booth D-08', $tenant->booth_number);

        $this->actingAs($operator)
            ->post('/tenant/toggle-open', ['tenant_id' => $tenant->id])
            ->assertRedirect();
    }

    public function test_info_booth_displays_booth_availability_map_and_supports_tenant_registration(): void
    {
        $this->get('/info-booth')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('bazar/InfoBooth')
                ->where('boothSummary.total', 28)
                ->where('boothSummary.occupied', 2)
                ->where('boothSummary.available', 26)
                ->has('boothZones', 4)
                ->has('availableBooths', 26)
            );

        $this->get('/bazar')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('bazar/Index')
                ->has('tenants')
            );

        $this->post('/daftar-tenant', [
            'name' => 'Es Doger Segar',
            'category' => 'Dessert & Camilan',
            'preferred_booth' => 'C-01',
            'redirect_to' => 'info-booth',
            'operator_name' => 'Bu Rina',
            'operator_phone' => '081299998888',
            'operator_email' => 'doger@galaksi.test',
            'operator_password' => 'password',
        ])->assertRedirect(route('bazar.info-booth'));

        $tenant = Tenant::where('name', 'Es Doger Segar')->firstOrFail();
        $this->assertSame('C-01 (Menunggu ACC)', $tenant->booth_number);

        $this->get('/info-booth')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('boothSummary.pending', 1)
                ->where('boothSummary.available', 25)
            );

        // Once approved, tenant can add >5 menus unlimited inside Tenant Portal
        $admin = User::where('role', UserRole::ADMIN)->firstOrFail();
        $this->actingAs($admin)->post("/admin/tenants/{$tenant->id}/approve")->assertRedirect();
        $dogerOp = User::where('email', 'doger@galaksi.test')->firstOrFail();
        for ($i = 1; $i <= 6; $i++) {
            $this->actingAs($dogerOp)->post('/tenant/menu-items', [
                'name' => "Varian Es #{$i}",
                'price' => 15000,
            ])->assertRedirect();
        }
        $this->assertSame(6, MenuItem::where('tenant_id', $tenant->id)->count());
    }

    public function test_end_to_end_bazar_food_order_from_checkout_to_hub_completion(): void
    {
        $hub = Hub::where('is_active', true)->firstOrFail();
        $tenant = Tenant::where('code', 'TNT-01')->firstOrFail();
        $menu = MenuItem::where('tenant_id', $tenant->id)->firstOrFail();
        $menu->update(['stock_qty' => 10]);

        // Unauthenticated guest is redirected to login selector on bazar checkout
        $this->post('/bazar/checkout', [
            'hub_id' => $hub->id,
            'name' => 'Guest Bazar',
            'phone' => '081277776666',
            'items' => [['menu_item_id' => $menu->id, 'qty' => 1]],
        ])->assertRedirect(route('login.roles'));

        $buyerUser = User::where('email', 'pengunjung@galaksi.test')->firstOrFail();
        $checkoutRes = $this->actingAs($buyerUser)->post('/bazar/checkout', [
            'hub_id' => $hub->id,
            'name' => 'Pembeli Bazar',
            'buyer_note' => 'Kurangi es batu',
            'items' => [
                ['menu_item_id' => $menu->id, 'qty' => 2],
            ],
        ]);

        $payment = Payment::latest('id')->firstOrFail();
        $checkoutRes->assertRedirect(route('payments.show', $payment->payment_code));

        $order = FoodOrder::latest('id')->firstOrFail();
        $this->assertSame(FoodOrderStatus::PENDING_PAYMENT, $order->status);
        $this->assertSame($menu->price * 2, $order->subtotal_amount);
        $this->assertSame((int) round($order->subtotal_amount * 0.1), $order->commission_amount);

        // Payment confirmed -> order dispatched to Tenant + stock decremented
        $this->post("/payments/{$payment->payment_code}/simulate-paid");
        $order->refresh();
        $menu->refresh();
        $this->assertSame(FoodOrderStatus::WAITING_TENANT, $order->status);
        $this->assertSame(8, $menu->stock_qty);

        // Tenant confirms & marks ready
        $tenantUser = User::where('email', 'tenant1@galaksi.test')->firstOrFail();
        $this->actingAs($tenantUser)->post("/tenant/orders/{$order->id}/confirm");
        $this->assertSame(FoodOrderStatus::PREPARING, $order->fresh()->status);

        $this->actingAs($tenantUser)->post("/tenant/orders/{$order->id}/ready");
        $this->assertSame(FoodOrderStatus::READY_FOR_PICKUP, $order->fresh()->status);

        // Runner claims, picks up, and delivers to Hub
        $runnerUser = User::where('email', 'runner1@galaksi.test')->firstOrFail();
        $this->actingAs($runnerUser)->post("/runner/orders/{$order->id}/claim");
        $this->assertSame(FoodOrderStatus::CLAIMED_BY_RUNNER, $order->fresh()->status);

        $this->actingAs($runnerUser)->post("/runner/orders/{$order->id}/pickup");
        $this->assertSame(FoodOrderStatus::ON_DELIVERY, $order->fresh()->status);

        $this->actingAs($runnerUser)->post("/runner/orders/{$order->id}/arrive");
        $this->assertSame(FoodOrderStatus::ARRIVED_AT_HUB, $order->fresh()->status);

        // Buyer confirms receipt in Buyer Magic Portal
        $buyer = Buyer::findOrFail($order->buyer_id);
        $this->post("/my/{$buyer->portal_token}/orders/{$order->id}/complete")
            ->assertRedirect(route('buyer.portal', ['token' => $buyer->portal_token, 'tab' => 'orders']));

        $this->assertSame(FoodOrderStatus::COMPLETED, $order->fresh()->status);
    }

    public function test_sponsor_inquiry_can_be_submitted_and_updated_by_admin(): void
    {
        $this->post('/sponsor/inquiries', [
            'brand_name' => 'PT Sinergi Edukasi',
            'pic_name' => 'Ibu Nadia',
            'contact_info' => '081255551111',
            'support_type' => 'Sponsor Utama',
            'notes' => 'Mohon kirimkan deck sponsorship.',
        ])->assertRedirect(route('sponsor.index'));

        $inquiry = SponsorInquiry::firstOrFail();
        $this->assertSame('PT Sinergi Edukasi', $inquiry->brand_name);
        $this->assertSame('new', $inquiry->status);

        $admin = User::where('role', UserRole::ADMIN)->firstOrFail();
        $this->actingAs($admin)
            ->post("/admin/sponsors/inquiries/{$inquiry->id}/status", ['status' => 'confirmed'])
            ->assertRedirect();

        $this->assertSame('confirmed', $inquiry->fresh()->status);
        $this->actingAs($admin)->get('/admin')->assertStatus(200);
        $this->actingAs($admin)->get('/gate')->assertStatus(200);
        $this->actingAs($admin)->get('/tenant')->assertStatus(200);
        $this->actingAs($admin)->get('/runner')->assertStatus(200);
    }

    public function test_admin_can_configure_dynamic_qris_and_runner_fees_and_apply_to_checkouts(): void
    {
        $admin = User::where('role', UserRole::ADMIN)->firstOrFail();
        $event = Event::where('is_active', true)->firstOrFail();

        $this->actingAs($admin)
            ->post('/admin/event', [
                'name' => $event->name,
                'fb_commission_percent' => 10,
                'qris_fee_percent' => 1.5,
                'fb_runner_fee' => 5000,
                'payment_expiry_minutes' => 15,
                'auto_complete_hub_minutes' => 45,
            ])
            ->assertRedirect();

        $event->refresh();
        $this->assertSame(1.5, (float) $event->qris_fee_percent);
        $this->assertSame(5000, (int) $event->fb_runner_fee);

        // Ticket checkout applies custom 1.5% QRIS fee
        $festival = TicketTier::where('code', 'FESTIVAL')->firstOrFail();
        $this->post('/tickets/public/checkout', [
            'quantities' => [$festival->id => 2],
            'name' => 'Pembeli Tarif Custom',
            'phone' => '081211112222',
        ])->assertRedirect();

        $ticketPayment = Payment::latest('id')->firstOrFail();
        $ticketBase = 2 * $festival->public_price; // 100.000
        $expectedTicketQris = (int) round($ticketBase * 0.015); // 1.500
        $this->assertSame($expectedTicketQris, (int) $ticketPayment->qris_fee_amount);
        $this->assertSame($ticketBase + $expectedTicketQris, (int) $ticketPayment->amount);

        // Bazar checkout applies Rp 5.000 Runner fee + 1.5% QRIS fee
        $hub = Hub::where('is_active', true)->firstOrFail();
        $menu = MenuItem::where('price', '>', 0)->firstOrFail();
        $menu->update(['stock_qty' => 20, 'is_available' => true]);

        $this->post('/bazar/checkout', [
            'hub_id' => $hub->id,
            'name' => 'Pembeli Bazar Custom Fee',
            'phone' => '081233339999',
            'items' => [
                ['menu_item_id' => $menu->id, 'qty' => 2],
            ],
        ])->assertRedirect();

        $foodPayment = Payment::latest('id')->firstOrFail();
        $foodBase = ($menu->price * 2) + 5000;
        $expectedFoodQris = (int) round($foodBase * 0.015);
        $this->assertSame($expectedFoodQris, (int) $foodPayment->qris_fee_amount);
        $this->assertSame($foodBase + $expectedFoodQris, (int) $foodPayment->amount);
    }

    public function test_hub_officer_and_tenant_menu_portals_work_end_to_end(): void
    {
        $tenantUser = User::where('email', 'tenant1@galaksi.test')->firstOrFail();
        $runnerUser = User::where('email', 'runner1@galaksi.test')->firstOrFail();
        $hubOfficer = User::where('email', 'hub@galaksi.test')->firstOrFail();

        // Tenant adds a new menu item & edits it in their portal
        $this->actingAs($tenantUser)
            ->post('/tenant/menu-items', [
                'name' => 'Matcha Latte Dingin',
                'description' => 'Susu segar + matcha',
                'price' => 24000,
                'stock_qty' => 15,
            ])
            ->assertRedirect();

        $newMenu = MenuItem::where('name', 'Matcha Latte Dingin')->firstOrFail();
        $this->assertNull($newMenu->image_path);

        $tinyPng = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==');
        $fakePhoto = UploadedFile::fake()->createWithContent('matcha.png', $tinyPng);

        $this->actingAs($tenantUser)
            ->post("/tenant/menu-items/{$newMenu->id}/update", [
                'name' => 'Matcha Latte Signature',
                'price' => 26000,
                'stock_qty' => 12,
                'is_available' => true,
                'image' => $fakePhoto,
            ])
            ->assertRedirect();
        $newMenu->refresh();
        $this->assertSame('Matcha Latte Signature', $newMenu->name);
        $this->assertSame(26000, $newMenu->price);
        $this->assertNotNull($newMenu->image_path);
        $this->assertFileExists(public_path(ltrim($newMenu->image_path, '/')));
        @unlink(public_path(ltrim($newMenu->image_path, '/')));

        $this->actingAs($tenantUser)
            ->post("/tenant/menu-items/{$newMenu->id}/update", [
                'name' => 'Matcha Latte Signature',
                'price' => 26000,
                'stock_qty' => 12,
                'is_available' => true,
                'remove_image' => true,
            ])
            ->assertRedirect();
        $this->assertNull($newMenu->fresh()->image_path);

        // Place order, confirm, mark ready, runner delivers to Hub
        $hub = Hub::where('is_active', true)->firstOrFail();
        $buyerUser = User::where('email', 'pengunjung@galaksi.test')->firstOrFail();
        $this->actingAs($buyerUser)->post('/bazar/checkout', [
            'hub_id' => $hub->id,
            'name' => 'Pemesan Hub',
            'phone' => '081266664444',
            'items' => [['menu_item_id' => $newMenu->id, 'qty' => 1]],
        ])->assertRedirect();

        $payment = Payment::latest('id')->firstOrFail();
        $this->post("/payments/{$payment->payment_code}/simulate-paid");
        $order = FoodOrder::latest('id')->firstOrFail();

        $this->actingAs($tenantUser)->post("/tenant/orders/{$order->id}/confirm");
        $this->actingAs($tenantUser)->post("/tenant/orders/{$order->id}/ready");

        // Runner toggles availability status, claims, picks up, and arrives at hub
        $this->actingAs($runnerUser)->post('/runner/toggle-status')->assertRedirect();
        $this->actingAs($runnerUser)->post('/runner/toggle-status')->assertRedirect();
        $this->actingAs($runnerUser)->post("/runner/orders/{$order->id}/claim");
        $this->actingAs($runnerUser)->post("/runner/orders/{$order->id}/pickup");
        $this->actingAs($runnerUser)->post("/runner/orders/{$order->id}/arrive");

        // Runner portal includes stats and history details
        $this->actingAs($runnerUser)
            ->get('/runner')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('runner/Index')
                ->where('stats.completed_count', 1)
                ->has('historyOrders', 1)
            );

        // Admin can view runner switcher list
        $admin = User::where('role', UserRole::ADMIN)->firstOrFail();
        $this->actingAs($admin)
            ->get('/runner')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('runner/Index')
                ->has('allRunners')
            );

        // Hub officer portal renders & verifies pickup PIN for handover
        $this->actingAs($hubOfficer)
            ->get('/hub')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('hub/Index')
                ->has('readyForPickup', 1)
            );

        // Wrong PIN rejected
        $this->actingAs($hubOfficer)
            ->post("/hub/orders/{$order->id}/handover", ['pickup_pin' => '0000'])
            ->assertSessionHasErrors('pickup_pin');

        // Correct PIN completes handover
        $this->actingAs($hubOfficer)
            ->post("/hub/orders/{$order->id}/handover", ['pickup_pin' => $order->pickup_pin])
            ->assertRedirect();

        $this->assertSame(FoodOrderStatus::COMPLETED, $order->fresh()->status);
    }
}
