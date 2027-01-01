<?php

namespace Tests\Feature;

use App\Enums\FoodOrderStatus;
use App\Enums\TicketStatus;
use App\Enums\UserRole;
use App\Models\Buyer;
use App\Models\Event;
use App\Models\FoodOrder;
use App\Models\FoodPaymentBatch;
use App\Models\Hub;
use App\Models\MenuItem;
use App\Models\Payment;
use App\Models\Runner;
use App\Models\SponsorInquiry;
use App\Models\Tenant;
use App\Models\Ticket;
use App\Models\TicketOrder;
use App\Models\TicketTier;
use App\Models\User;
use Database\Seeders\GalaksiSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;
use Tests\TestCase;

class GalaksiBazarAndOperationalTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(GalaksiSeeder::class);
    }

    private function grantCheckedInTicket(string $name, string $phone, ?string $email = null): Ticket
    {
        $event = Event::where('is_active', true)->firstOrFail();
        $festival = TicketTier::where('code', 'FESTIVAL')->firstOrFail();
        $buyer = Buyer::firstOrCreate(
            ['phone' => $phone],
            [
                'name' => $name,
                'email' => $email,
                'portal_token' => 'BYR-'.strtoupper(Str::random(10)),
            ]
        );
        if ($email && ! $buyer->email) {
            $buyer->update(['email' => $email]);
        }

        $order = TicketOrder::create([
            'event_id' => $event->id,
            'buyer_id' => $buyer->id,
            'order_number' => 'TKT-TEST-'.strtoupper(Str::random(6)),
            'buyer_name' => $name,
            'buyer_phone' => $phone,
            'buyer_email' => $email,
            'channel' => 'public',
            'total_amount' => $festival->public_price,
            'status' => 'paid',
            'paid_at' => now(),
        ]);

        return Ticket::create([
            'event_id' => $event->id,
            'ticket_order_id' => $order->id,
            'buyer_id' => $buyer->id,
            'initial_tier_id' => $festival->id,
            'current_tier_id' => $festival->id,
            'ticket_code' => 'GLK-TEST-'.strtoupper(Str::random(6)),
            'qr_token' => (string) Str::uuid(),
            'holder_name' => $name,
            'holder_phone' => $phone,
            'channel' => 'public',
            'status' => TicketStatus::CHECKED_IN,
            'checked_in_at' => now(),
            'total_paid_amount' => $festival->public_price,
        ]);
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
        $this->grantCheckedInTicket($buyerUser->name, $buyerUser->phone, $buyerUser->email);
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

        // Bazar checkout applies Rp 5.000 Runner fee + 1.5% QRIS fee (after gate check-in)
        $this->grantCheckedInTicket('Pembeli Bazar Custom Fee', '081233339999');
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
        $this->grantCheckedInTicket($buyerUser->name, $buyerUser->phone, $buyerUser->email);
        $this->actingAs($buyerUser)->post('/bazar/checkout', [
            'hub_id' => $hub->id,
            'name' => 'Pemesan Hub',
            'phone' => '081266664444',
            'items' => [['menu_item_id' => $newMenu->id, 'qty' => 1]],
        ])->assertRedirect();

        $payment = Payment::latest('id')->firstOrFail();
        $this->post("/payments/{$payment->payment_code}/simulate-paid");
        $order = FoodOrder::latest('id')->firstOrFail();

        // Deleting a menu that has an active order is blocked
        $this->actingAs($tenantUser)
            ->delete("/tenant/menu-items/{$newMenu->id}")
            ->assertSessionHasErrors('menu');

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

        // Tenant portal shows salesHistory & per-menu sales summary, and supports soft-deleting sold menus + hard-deleting unused menus
        $this->actingAs($tenantUser)
            ->get('/tenant')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('tenant/Index')
                ->where('stats.completed_count', 1)
                ->has('salesHistory', 1)
                ->where('menuSales.0.menu_name', 'Matcha Latte Signature')
                ->where('menuSales.0.qty_sold', 1)
            );

        $this->actingAs($tenantUser)
            ->delete("/tenant/menu-items/{$newMenu->id}")
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $this->assertSoftDeleted('menu_items', ['id' => $newMenu->id]);

        $this->actingAs($tenantUser)
            ->post('/tenant/menu-items', [
                'name' => 'Menu Uji Hapus',
                'price' => 10000,
            ])
            ->assertRedirect();

        $unusedMenu = MenuItem::where('name', 'Menu Uji Hapus')->firstOrFail();
        $this->actingAs($tenantUser)
            ->delete("/tenant/menu-items/{$unusedMenu->id}")
            ->assertRedirect();

        $this->assertDatabaseMissing('menu_items', ['id' => $unusedMenu->id]);
    }

    public function test_admin_and_tenant_can_manage_profiles_logos_booth_status_and_pending_rejections(): void
    {
        $admin = User::where('role', UserRole::ADMIN)->firstOrFail();

        // Pending public registration can be seen in Admin & rejected cleanly
        $this->post('/daftar-tenant', [
            'name' => 'Booth Ditolak Sementara',
            'category' => 'Minuman',
            'preferred_booth' => 'D-05',
            'operator_name' => 'Pak Dedi',
            'operator_phone' => '081244445555',
            'operator_email' => 'ditolak@galaksi.test',
            'operator_password' => 'password',
        ])->assertRedirect(route('tenant.register'));

        $pendingTenant = Tenant::where('name', 'Booth Ditolak Sementara')->firstOrFail();
        $this->actingAs($admin)
            ->get('/admin?tab=bazar')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->has('availableBooths')
                ->where('tenants', fn ($list) => collect($list)->contains('id', $pendingTenant->id))
            );

        $this->actingAs($admin)
            ->post("/admin/tenants/{$pendingTenant->id}/reject")
            ->assertRedirect();

        $this->assertDatabaseMissing('tenants', ['id' => $pendingTenant->id]);
        $this->assertDatabaseMissing('users', ['email' => 'ditolak@galaksi.test']);

        // Admin toggles booth open/closed and updates profile/logo
        $tenant = Tenant::where('code', 'TNT-01')->firstOrFail();
        $this->actingAs($admin)->post("/admin/tenants/{$tenant->id}/toggle-open")->assertRedirect();
        $this->assertFalse($tenant->fresh()->is_open);

        $this->actingAs($admin)->post("/admin/tenants/{$tenant->id}/toggle-open")->assertRedirect();
        $this->assertTrue($tenant->fresh()->is_open);

        $tinyPng = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==');
        $fakeLogo = UploadedFile::fake()->createWithContent('booth-logo.png', $tinyPng);

        $tenantUser = User::where('email', 'tenant1@galaksi.test')->firstOrFail();
        $this->actingAs($tenantUser)
            ->post('/tenant/profile', [
                'tenant_id' => $tenant->id,
                'name' => 'Kopi & Matcha Bintang Premium',
                'category' => 'Minuman & Pastry',
                'description' => 'Racikan kopi aren signature SAANS',
                'logo' => $fakeLogo,
            ])
            ->assertRedirect();

        $tenant->refresh();
        $this->assertSame('Kopi & Matcha Bintang Premium', $tenant->name);
        $this->assertNotNull($tenant->logo_path);
        $this->assertFileExists(public_path(ltrim($tenant->logo_path, '/')));
        @unlink(public_path(ltrim($tenant->logo_path, '/')));
    }

    public function test_food_checkout_reserves_stock_atomically_prevents_oversell_and_releases_on_expiry(): void
    {
        $hub = Hub::where('is_active', true)->firstOrFail();
        $tenant = Tenant::where('code', 'TNT-01')->firstOrFail();
        $tenantUser = User::where('email', 'tenant1@galaksi.test')->firstOrFail();
        $menu = MenuItem::where('tenant_id', $tenant->id)->firstOrFail();
        $menu->update(['stock_qty' => 1, 'reserved_qty' => 0, 'is_available' => true]);

        $buyerOne = User::where('email', 'pengunjung@galaksi.test')->firstOrFail();
        $buyerTwo = User::factory()->create([
            'name' => 'Pembeli Kedua Test',
            'email' => 'pembeli2@galaksi.test',
            'phone' => '081288887777',
            'role' => UserRole::BUYER,
            'is_active' => true,
        ]);
        $this->grantCheckedInTicket($buyerOne->name, $buyerOne->phone, $buyerOne->email);
        $this->grantCheckedInTicket($buyerTwo->name, $buyerTwo->phone, $buyerTwo->email);

        // Ordering qty > available stock (2 > 1) is blocked cleanly
        $this->actingAs($buyerOne)
            ->post('/bazar/checkout', [
                'hub_id' => $hub->id,
                'name' => 'Pembeli Pertama',
                'items' => [['menu_item_id' => $menu->id, 'qty' => 2]],
            ])
            ->assertSessionHasErrors('items');

        // Buyer 1 grabs the last 1 stock -> reserved_qty becomes 1, availableStock = 0
        $this->actingAs($buyerOne)
            ->post('/bazar/checkout', [
                'hub_id' => $hub->id,
                'name' => 'Pembeli Pertama',
                'items' => [['menu_item_id' => $menu->id, 'qty' => 1]],
            ])
            ->assertRedirect();

        $menu->refresh();
        $this->assertSame(1, $menu->stock_qty);
        $this->assertSame(1, $menu->reserved_qty);
        $this->assertSame(0, $menu->availableStock());

        // Buyer 2 races to buy the exact same last item while Buyer 1 hasn't paid yet -> blocked!
        $this->actingAs($buyerTwo)
            ->post('/bazar/checkout', [
                'hub_id' => $hub->id,
                'name' => 'Pembeli Kedua',
                'items' => [['menu_item_id' => $menu->id, 'qty' => 1]],
            ])
            ->assertSessionHasErrors('items');

        // Buyer 1 batch expires -> next checkout auto-releases hold and lets Buyer 2 proceed cleanly
        $batchOne = FoodPaymentBatch::latest('id')->firstOrFail();
        $batchOne->update(['expires_at' => now()->subMinutes(1)]);

        $this->actingAs($buyerTwo)
            ->post('/bazar/checkout', [
                'hub_id' => $hub->id,
                'name' => 'Pembeli Kedua',
                'items' => [['menu_item_id' => $menu->id, 'qty' => 1]],
            ])
            ->assertRedirect();

        $this->assertSame('expired', $batchOne->fresh()->status);

        // Buyer 2 completes payment -> stock_qty drops to 0, reserved_qty resets to 0, is_available becomes false
        $paymentTwo = Payment::latest('id')->firstOrFail();
        $this->post("/payments/{$paymentTwo->payment_code}/simulate-paid")->assertRedirect();

        $menu->refresh();
        $this->assertSame(0, $menu->stock_qty);
        $this->assertSame(0, $menu->reserved_qty);
        $this->assertFalse($menu->is_available);

        // If tenant rejects that paid order, stock & availability return automatically
        $paidOrder = FoodOrder::where('batch_id', $paymentTwo->payable_id)->firstOrFail();
        $this->actingAs($tenantUser)
            ->post("/tenant/orders/{$paidOrder->id}/reject", ['reason' => 'Stok dicek ulang'])
            ->assertRedirect();

        $menu->refresh();
        $this->assertSame(1, $menu->stock_qty);
        $this->assertTrue($menu->is_available);
    }

    public function test_bazar_requires_checked_in_ticket_by_default_and_admin_can_toggle_rule(): void
    {
        $admin = User::where('role', UserRole::ADMIN)->firstOrFail();
        $event = Event::where('is_active', true)->firstOrFail();
        $hub = Hub::where('is_active', true)->firstOrFail();
        $menu = MenuItem::where('is_available', true)->firstOrFail();
        $menu->update(['stock_qty' => 20, 'is_available' => true]);

        $buyerUser = User::factory()->create([
            'name' => 'Pengunjung Belum Checkin',
            'email' => 'belumcheckin@galaksi.test',
            'phone' => '081299001122',
            'role' => UserRole::BUYER,
            'is_active' => true,
        ]);

        // 1. User without any ticket can view catalog (/bazar) with can_order = false, but checkout is blocked
        $this->actingAs($buyerUser)
            ->get('/bazar')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('bazar/Index')
                ->where('bazarEligibility.can_order', false)
                ->where('bazarEligibility.reason', 'no_ticket')
                ->has('tenants'));

        $this->actingAs($buyerUser)
            ->post('/bazar/checkout', [
                'hub_id' => $hub->id,
                'items' => [['menu_item_id' => $menu->id, 'qty' => 1]],
            ])
            ->assertSessionHasErrors('items');

        // 2. User has ACTIVE (paid, NOT checked in) ticket -> still blocked with reason = not_checked_in
        $festival = TicketTier::where('code', 'FESTIVAL')->firstOrFail();
        $this->actingAs($buyerUser)->post('/tickets/public/checkout', [
            'quantities' => [$festival->id => 1],
            'name' => $buyerUser->name,
            'phone' => $buyerUser->phone,
            'email' => $buyerUser->email,
        ])->assertRedirect();

        $ticketPay = Payment::latest('id')->firstOrFail();
        $this->post("/payments/{$ticketPay->payment_code}/simulate-paid")->assertRedirect();

        $this->actingAs($buyerUser)
            ->get('/bazar')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('bazarEligibility.can_order', false)
                ->where('bazarEligibility.has_ticket', true)
                ->where('bazarEligibility.has_checked_in', false)
                ->where('bazarEligibility.reason', 'not_checked_in'));

        $this->actingAs($buyerUser)
            ->post('/bazar/checkout', [
                'hub_id' => $hub->id,
                'items' => [['menu_item_id' => $menu->id, 'qty' => 1]],
            ])
            ->assertSessionHasErrors('items');

        // 3. Once ticket is checked in at the gate -> Bazar ordering is unlocked
        Ticket::where('holder_phone', $buyerUser->phone)->update([
            'status' => TicketStatus::CHECKED_IN,
            'checked_in_at' => now(),
        ]);

        $this->actingAs($buyerUser)
            ->get('/bazar')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('bazarEligibility.can_order', true)
                ->where('bazarEligibility.has_checked_in', true)
                ->where('bazarEligibility.reason', 'open'));

        $this->actingAs($buyerUser)
            ->post('/bazar/checkout', [
                'hub_id' => $hub->id,
                'items' => [['menu_item_id' => $menu->id, 'qty' => 1]],
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        // 4. Admin can disable fb_require_checkin so visitors without check-in can order (e.g. trial mode)
        $noTicketUser = User::factory()->create([
            'name' => 'Pengunjung Tanpa Tiket',
            'email' => 'tanpatiket@galaksi.test',
            'phone' => '081299001133',
            'role' => UserRole::BUYER,
            'is_active' => true,
        ]);

        $this->actingAs($admin)
            ->post('/admin/event', [
                'name' => $event->name,
                'fb_sales_open' => true,
                'fb_require_checkin' => false,
                'fb_commission_percent' => 10,
                'payment_expiry_minutes' => 15,
                'auto_complete_hub_minutes' => 45,
            ])
            ->assertRedirect();

        $this->actingAs($noTicketUser)
            ->get('/bazar')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('bazarEligibility.can_order', true)
                ->where('bazarEligibility.require_checkin', false));

        $this->actingAs($noTicketUser)
            ->post('/bazar/checkout', [
                'hub_id' => $hub->id,
                'items' => [['menu_item_id' => $menu->id, 'qty' => 1]],
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();
    }

    public function test_admin_user_management_auto_syncs_runner_profile_when_creating_or_promoting_runner(): void
    {
        $admin = User::where('email', 'admin@galaksi.test')->firstOrFail();

        $this->actingAs($admin)
            ->post('/admin/users', [
                'name' => 'Runner Dari Menu User',
                'email' => 'runner.user@galaksi.test',
                'phone' => '081288887771',
                'role' => UserRole::RUNNER->value,
                'password' => 'password123',
                'is_active' => true,
            ])
            ->assertRedirect();

        $createdUser = User::where('email', 'runner.user@galaksi.test')->firstOrFail();
        $this->assertDatabaseHas('runners', ['user_id' => $createdUser->id]);

        $this->actingAs($createdUser)->get('/runner')->assertOk();

        $promoted = User::factory()->create([
            'name' => 'Calon Runner',
            'email' => 'calon.runner@galaksi.test',
            'phone' => '081288887772',
            'role' => UserRole::BUYER,
            'is_active' => true,
        ]);

        $this->actingAs($admin)
            ->post("/admin/users/{$promoted->id}/update", [
                'name' => $promoted->name,
                'email' => $promoted->email,
                'phone' => $promoted->phone,
                'role' => UserRole::RUNNER->value,
                'is_active' => true,
            ])
            ->assertRedirect();

        $this->assertDatabaseHas('runners', ['user_id' => $promoted->id]);
    }

    public function test_multi_booth_transaction_locks_whole_batch_to_single_runner_and_keeps_single_fee(): void
    {
        $buyerUser = User::where('email', 'pengunjung@galaksi.test')->firstOrFail();
        $this->grantCheckedInTicket($buyerUser->name, $buyerUser->phone, $buyerUser->email);

        $event = Event::where('is_active', true)->firstOrFail();
        $hub = Hub::where('is_active', true)->firstOrFail();
        $tenantUser1 = User::where('email', 'tenant1@galaksi.test')->firstOrFail();
        $tenantUser2 = User::where('email', 'tenant2@galaksi.test')->firstOrFail();
        $runnerUser1 = User::where('email', 'runner1@galaksi.test')->firstOrFail();
        $runner1 = Runner::where('user_id', $runnerUser1->id)->firstOrFail();

        $runnerUser2 = User::create([
            'name' => 'Runner Kedua',
            'email' => 'runner2@galaksi.test',
            'phone' => '081200000022',
            'password' => 'password',
            'role' => UserRole::RUNNER,
            'is_active' => true,
        ]);
        $runner2 = Runner::ensureForUser($event->id, $runnerUser2);
        $this->assertNotNull($runner2);
        $runner2->update(['availability_status' => 'online']);

        $tenant1 = Tenant::where('user_id', $tenantUser1->id)->firstOrFail();
        $tenant2 = Tenant::where('user_id', $tenantUser2->id)->firstOrFail();
        $menu1 = MenuItem::where('tenant_id', $tenant1->id)->firstOrFail();
        $menu2 = MenuItem::where('tenant_id', $tenant2->id)->firstOrFail();
        $menu1->update(['stock_qty' => 20, 'is_available' => true]);
        $menu2->update(['stock_qty' => 20, 'is_available' => true]);

        $this->actingAs($buyerUser)->post('/bazar/checkout', [
            'hub_id' => $hub->id,
            'name' => $buyerUser->name,
            'phone' => $buyerUser->phone,
            'items' => [
                ['menu_item_id' => $menu1->id, 'qty' => 1],
                ['menu_item_id' => $menu2->id, 'qty' => 1],
            ],
        ])->assertRedirect();

        $payment = Payment::latest('id')->firstOrFail();
        $this->post("/payments/{$payment->payment_code}/simulate-paid")
            ->assertRedirect();

        $batch = FoodPaymentBatch::findOrFail($payment->payable_id);
        $order1 = FoodOrder::where('batch_id', $batch->id)->where('tenant_id', $tenant1->id)->firstOrFail();
        $order2 = FoodOrder::where('batch_id', $batch->id)->where('tenant_id', $tenant2->id)->firstOrFail();

        $this->actingAs($tenantUser1)->post("/tenant/orders/{$order1->id}/confirm")->assertRedirect();
        $this->actingAs($tenantUser1)->post("/tenant/orders/{$order1->id}/ready")->assertRedirect();

        $this->actingAs($tenantUser2)->post("/tenant/orders/{$order2->id}/confirm")->assertRedirect();

        $this->actingAs($runnerUser1)
            ->get('/runner')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('stats.available_count', 1)
                ->has('availableBatches', 1)
                ->where('availableBatches.0.batch_id', $batch->id)
                ->where('availableBatches.0.total_booths_count', 2)
                ->where('availableBatches.0.ready_count', 1)
            );

        $this->actingAs($runnerUser1)
            ->post("/runner/batches/{$batch->id}/claim")
            ->assertRedirect();

        $this->assertSame(FoodOrderStatus::CLAIMED_BY_RUNNER, $order1->fresh()->status);
        $this->assertSame($runner1->id, $order1->fresh()->runner_id);
        $this->assertSame(FoodOrderStatus::PREPARING, $order2->fresh()->status);
        $this->assertSame($runner1->id, $order2->fresh()->runner_id);

        $this->actingAs($runnerUser2)
            ->post("/runner/batches/{$batch->id}/claim")
            ->assertSessionHasErrors('order');

        $this->actingAs($runnerUser2)
            ->post("/runner/orders/{$order1->id}/claim")
            ->assertSessionHasErrors('order');

        $this->actingAs($tenantUser2)
            ->post("/tenant/orders/{$order2->id}/ready")
            ->assertRedirect();

        $this->assertSame(FoodOrderStatus::CLAIMED_BY_RUNNER, $order2->fresh()->status);
        $this->assertSame($runner1->id, $order2->fresh()->runner_id);

        $this->actingAs($runnerUser2)
            ->get('/runner')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('stats.available_count', 0)
                ->has('availableBatches', 0)
            );

        $this->actingAs($runnerUser1)
            ->post("/runner/batches/{$batch->id}/pickup")
            ->assertRedirect();

        $this->assertSame(FoodOrderStatus::ON_DELIVERY, $order1->fresh()->status);
        $this->assertSame(FoodOrderStatus::ON_DELIVERY, $order2->fresh()->status);

        $this->actingAs($runnerUser1)
            ->post("/runner/batches/{$batch->id}/arrive")
            ->assertRedirect();

        $this->assertSame(FoodOrderStatus::ARRIVED_AT_HUB, $order1->fresh()->status);
        $this->assertSame(FoodOrderStatus::ARRIVED_AT_HUB, $order2->fresh()->status);
        $this->assertSame('online', $runner1->fresh()->availability_status);

        $this->actingAs($runnerUser1)
            ->get('/runner')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('stats.completed_count', 1)
                ->where('stats.estimated_earnings', (int) $batch->runner_fee_amount)
            );

        $this->actingAs($runnerUser2)
            ->get('/runner')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('stats.completed_count', 0)
                ->where('stats.estimated_earnings', 0)
            );
    }

    public function test_offline_runner_is_blocked_max_active_limit_and_auto_assign_dispatch(): void
    {
        $event = Event::where('is_active', true)->firstOrFail();
        $hub = Hub::where('is_active', true)->firstOrFail();
        $tenantUser = User::where('email', 'tenant1@galaksi.test')->firstOrFail();
        $tenant = Tenant::where('user_id', $tenantUser->id)->firstOrFail();
        $menu = MenuItem::where('tenant_id', $tenant->id)->firstOrFail();
        $menu->update(['stock_qty' => 50, 'is_available' => true]);

        $buyerUser = User::where('email', 'pengunjung@galaksi.test')->firstOrFail();
        $this->grantCheckedInTicket($buyerUser->name, $buyerUser->phone, $buyerUser->email);

        $runnerUser1 = User::where('email', 'runner1@galaksi.test')->firstOrFail();
        $runner1 = Runner::where('user_id', $runnerUser1->id)->firstOrFail();
        $runner1->update(['availability_status' => 'offline']);

        $runnerUser2 = User::create([
            'name' => 'Runner Auto Dua',
            'email' => 'runnerauto2@galaksi.test',
            'phone' => '081200000099',
            'password' => 'password',
            'role' => UserRole::RUNNER,
            'is_active' => true,
        ]);
        $runner2 = Runner::ensureForUser($event->id, $runnerUser2);
        $runner2->update(['availability_status' => 'offline']);

        // Configure open_pool with max 1 active task
        $event->update([
            'fb_runner_dispatch_mode' => 'open_pool',
            'fb_runner_max_active' => 1,
        ]);

        // Create two ready orders
        $createReadyOrder = function () use ($buyerUser, $hub, $menu, $tenantUser): FoodOrder {
            $this->actingAs($buyerUser)->post('/bazar/checkout', [
                'hub_id' => $hub->id,
                'name' => $buyerUser->name,
                'phone' => $buyerUser->phone,
                'items' => [['menu_item_id' => $menu->id, 'qty' => 1]],
            ])->assertRedirect();
            $pay = Payment::latest('id')->firstOrFail();
            $this->post("/payments/{$pay->payment_code}/simulate-paid");
            $ord = FoodOrder::latest('id')->firstOrFail();
            $this->actingAs($tenantUser)->post("/tenant/orders/{$ord->id}/confirm");
            $this->actingAs($tenantUser)->post("/tenant/orders/{$ord->id}/ready");

            return $ord->fresh();
        };

        $orderA = $createReadyOrder();
        $orderB = $createReadyOrder();

        // 1. Offline runner sees 0 available batches & cannot claim
        $this->actingAs($runnerUser1)
            ->get('/runner')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('stats.available_count', 0)
                ->has('availableBatches', 0)
            );

        $this->actingAs($runnerUser1)
            ->post("/runner/batches/{$orderA->batch_id}/claim")
            ->assertSessionHasErrors('order');

        // 2. Toggle online -> sees 2 batches, claims orderA, blocked from claiming orderB due to max active = 1
        $this->actingAs($runnerUser1)->post('/runner/toggle-status')->assertRedirect();
        $this->assertSame('online', $runner1->fresh()->availability_status);

        $this->actingAs($runnerUser1)
            ->post("/runner/batches/{$orderA->batch_id}/claim")
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $this->actingAs($runnerUser1)
            ->post("/runner/batches/{$orderB->batch_id}/claim")
            ->assertSessionHasErrors('order');

        // Complete orderA delivery -> runner1 becomes online & max active allows auto-assign when runner2 also online
        $this->actingAs($runnerUser1)->post("/runner/batches/{$orderA->batch_id}/arrive")->assertRedirect();
        $this->assertSame('online', $runner1->fresh()->availability_status);

        // 3. Switch event to auto_assign (max_active = 2) via Admin -> pending orderB auto-assigns to online runner1
        $admin = User::where('role', UserRole::ADMIN)->firstOrFail();
        $this->actingAs($admin)->post('/admin/event', [
            'name' => $event->name,
            'ticket_sales_open' => $event->ticket_sales_open,
            'fb_sales_open' => true,
            'fb_require_checkin' => (bool) $event->fb_require_checkin,
            'fb_commission_percent' => $event->fb_commission_percent,
            'fb_runner_fee' => $event->fb_runner_fee ?? 2000,
            'fb_runner_dispatch_mode' => 'auto_assign',
            'fb_runner_max_active' => 2,
            'payment_expiry_minutes' => $event->payment_expiry_minutes,
            'auto_complete_hub_minutes' => $event->auto_complete_hub_minutes,
        ])->assertRedirect();

        $this->assertSame($runner1->id, $orderB->fresh()->runner_id);
        $this->assertSame(FoodOrderStatus::CLAIMED_BY_RUNNER, $orderB->fresh()->status);

        // Online runner2 has 0 active & 0 total batches, so next ready orderC is automatically assigned to runner2 (fairness)
        $this->actingAs($runnerUser2)->post('/runner/toggle-status')->assertRedirect();
        $orderC = $createReadyOrder();

        $this->assertSame($runner2->id, $orderC->fresh()->runner_id);
        $this->assertSame(FoodOrderStatus::CLAIMED_BY_RUNNER, $orderC->fresh()->status);
    }
}
