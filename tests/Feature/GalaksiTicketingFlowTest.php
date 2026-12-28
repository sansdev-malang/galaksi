<?php

namespace Tests\Feature;

use App\Enums\FoodOrderStatus;
use App\Enums\PaymentStatus;
use App\Enums\TicketStatus;
use App\Enums\UserRole;
use App\Models\BazarVoucher;
use App\Models\Buyer;
use App\Models\Event;
use App\Models\Family;
use App\Models\FoodOrder;
use App\Models\Hub;
use App\Models\MenuItem;
use App\Models\Payment;
use App\Models\Tenant;
use App\Models\Ticket;
use App\Models\TicketOrder;
use App\Models\TicketTier;
use App\Models\TicketUpgrade;
use App\Models\User;
use App\Models\VipSeat;
use App\Models\VvipSeat;
use App\Services\Payment\PaymentFulfillmentService;
use App\Services\Ticketing\TicketPurchaseService;
use App\Services\Ticketing\TicketUpgradeService;
use Database\Seeders\GalaksiSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class GalaksiTicketingFlowTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(GalaksiSeeder::class);
    }

    public function test_public_guest_can_checkout_tickets_and_confirm_payment(): void
    {
        $vip2 = TicketTier::where('code', 'VIP2')->firstOrFail();
        $vip1 = TicketTier::where('code', 'VIP1')->firstOrFail();

        // Unauthenticated visitor must be redirected to login selector before checkout
        $this->post('/tickets/public/checkout', [
            'quantities' => [$vip2->id => 1],
            'name' => 'Guest Belum Login',
            'phone' => '081234567890',
        ])->assertRedirect(route('login.roles'));

        $buyerUser = User::factory()->create(['role' => UserRole::BUYER]);

        $response = $this->actingAs($buyerUser)->post('/tickets/public/checkout', [
            'quantities' => [
                $vip2->id => 2,
                $vip1->id => 1,
            ],
            'name' => 'Pengunjung Umum',
            'phone' => '081234567890',
            'email' => 'umum@example.test',
        ]);

        $payment = Payment::latest('id')->firstOrFail();
        $response->assertRedirect(route('payments.show', $payment->payment_code));
        $baseTotal = 2 * $vip2->public_price + $vip1->public_price;
        $expectedQrisFee = (int) round($baseTotal * 0.007);
        $this->assertEquals($expectedQrisFee, $payment->qris_fee_amount);
        $this->assertEquals($baseTotal + $expectedQrisFee, $payment->amount);

        $vip2->refresh();
        $vip1->refresh();
        $this->assertSame(2, $vip2->reserved_count);
        $this->assertSame(1, $vip1->reserved_count);

        $buyer = Buyer::where('phone', '081234567890')->firstOrFail();

        $this->post("/payments/{$payment->payment_code}/simulate-paid")
            ->assertRedirect(route('buyer.portal', ['token' => $buyer->portal_token]));

        $payment->refresh();
        $vip2->refresh();
        $vip1->refresh();

        $this->assertSame(PaymentStatus::PAID, $payment->status);
        $this->assertSame(0, $vip2->reserved_count);
        $this->assertSame(2, $vip2->sold_count);
        $this->assertSame(0, $vip1->reserved_count);
        $this->assertSame(1, $vip1->sold_count);
        $this->assertSame(3, Ticket::where('status', TicketStatus::ACTIVE)->count());
    }

    public function test_parent_can_login_with_kk_and_redeem_two_free_festival_tickets(): void
    {
        $family = Family::where('kk_number', '3573011205120001')->firstOrFail();

        $this->post('/parent/login', [
            'kk_number' => $family->kk_number,
            'access_code' => $family->access_code,
        ])->assertRedirect(route('parent.dashboard'));

        $this->post('/parent/redeem-festival', [
            'slots' => ['FESTIVAL', 'FESTIVAL'],
        ])->assertRedirect(route('parent.dashboard'));

        $family->refresh();
        $this->assertSame(2, $family->claimed_count);
        $this->assertSame(2, Ticket::where('family_id', $family->id)->where('status', TicketStatus::ACTIVE)->count());
    }

    public function test_parent_can_hold_vvip_seats_with_minimum_amount_and_complete_payment(): void
    {
        $family = Family::where('kk_number', '3573011205120001')->firstOrFail();
        $seats = VvipSeat::where('status', 'AVAILABLE')->orderBy('id')->take(2)->get();

        $this->post('/parent/login', [
            'kk_number' => $family->kk_number,
            'access_code' => $family->access_code,
        ]);

        // Below minimum price (1.000.000) must fail validation
        $this->post('/parent/vvip/hold', [
            'donation_amount' => 500000,
        ])->assertSessionHasErrors('donation_amount');

        // Valid minimum amount reserves 2 VVIP slots without buyer seat picking (allocated later by panitia)
        $response = $this->post('/parent/vvip/hold', [
            'seat_ids' => $seats->pluck('id')->all(), // Even if tampered, buyer cannot self-pick seats
            'donation_amount' => 1100000,
        ]);

        $payment = Payment::latest('id')->firstOrFail();
        $response->assertRedirect(route('payments.show', $payment->payment_code));

        foreach ($seats as $seat) {
            $seat->refresh();
            $this->assertSame('AVAILABLE', $seat->status);
        }

        $vvipTier = TicketTier::where('code', 'VVIP')->firstOrFail();
        $this->assertSame(2, $vvipTier->reserved_count);

        $this->post("/payments/{$payment->payment_code}/simulate-paid");

        $vvipTier->refresh();
        $this->assertSame(0, $vvipTier->reserved_count);
        $this->assertSame(2, $vvipTier->sold_count);

        $vvipTickets = Ticket::where('family_id', $family->id)->whereNull('seat_code')->get();
        $this->assertCount(2, $vvipTickets);

        // Committee/Admin assigns best seats after purchase
        $admin = User::where('role', UserRole::ADMIN)->firstOrFail();
        $this->actingAs($admin)->post("/admin/tickets/{$vvipTickets[0]->id}/assign-vvip-seat", [
            'vvip_seat_id' => $seats[0]->id,
        ])->assertRedirect();

        $this->assertSame($seats[0]->seat_code, $vvipTickets[0]->fresh()->seat_code);
        $this->assertSame('SOLD', $seats[0]->fresh()->status);
    }

    public function test_ticket_can_be_upgraded_after_checkin_and_releases_previous_tier_quota(): void
    {
        $vip2 = TicketTier::where('code', 'VIP2')->firstOrFail();
        $vip1 = TicketTier::where('code', 'VIP1')->firstOrFail();

        $buyerUser = User::factory()->create(['role' => UserRole::BUYER]);
        $this->actingAs($buyerUser)->post('/tickets/public/checkout', [
            'quantities' => [$vip2->id => 1],
            'name' => 'Tamu Upgrade',
            'phone' => '081299998888',
        ]);

        $initialPayment = Payment::latest('id')->firstOrFail();
        $this->post("/payments/{$initialPayment->payment_code}/simulate-paid");

        $ticket = Ticket::latest('id')->firstOrFail();
        $buyer = Buyer::findOrFail($ticket->buyer_id);

        // Officer checks ticket in at Gate
        $gateOfficer = User::where('role', UserRole::GATE_OFFICER)->firstOrFail();
        $this->actingAs($gateOfficer)
            ->post('/gate/verify', [
                'ticket_id' => $ticket->id,
                'action' => 'main_checkin',
                'gate_label' => 'Meja Resepsionis Utama',
            ])
            ->assertOk()
            ->assertJsonPath('ok', true);

        $ticket->refresh();
        $this->assertSame(TicketStatus::CHECKED_IN, $ticket->status);
        $this->assertSame(1, $vip2->fresh()->sold_count);
        $this->assertSame(0, $vip1->fresh()->sold_count);

        // Visitor upgrades on mobile via Buyer Magic Portal while already checked in
        $this->post("/my/{$buyer->portal_token}/tickets/{$ticket->id}/upgrade", [
            'to_tier_id' => $vip1->id,
        ]);

        $upgradePayment = Payment::latest('id')->firstOrFail();
        $this->assertNotSame($initialPayment->id, $upgradePayment->id);

        $this->post("/payments/{$upgradePayment->payment_code}/simulate-paid");

        $ticket->refresh();
        $vip2->refresh();
        $vip1->refresh();

        $this->assertSame($vip1->id, $ticket->current_tier_id);
        $this->assertSame(TicketStatus::CHECKED_IN, $ticket->status);
        $this->assertSame(0, $vip2->sold_count);
        $this->assertSame(1, $vip1->sold_count);

        // Gate officer scans ticket again -> prompted to exchange wristband
        $this->actingAs($gateOfficer)
            ->post('/gate/lookup', [
                'query' => $ticket->ticket_code,
                'mode' => 'main_desk',
            ])
            ->assertOk()
            ->assertJsonPath('ticket.verification.state', 'upgrade_exchange_pending')
            ->assertJsonPath('ticket.verification.action_type', 'upgrade_exchange');

        $this->actingAs($gateOfficer)
            ->post('/gate/verify', [
                'ticket_id' => $ticket->id,
                'action' => 'upgrade_exchange',
                'gate_label' => 'Meja Resepsionis Utama',
            ])
            ->assertOk()
            ->assertJsonPath('ok', true);
    }

    public function test_public_can_purchase_festival_ticket_and_vvip_is_parent_only(): void
    {
        $festival = TicketTier::where('code', 'FESTIVAL')->firstOrFail();
        $vvip = TicketTier::where('code', 'VVIP')->firstOrFail();

        $this->assertTrue($festival->is_public_purchasable);
        $this->assertFalse($vvip->is_public_purchasable);

        $this->get('/e-ticket?tier=FESTIVAL')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('tickets/ETicket')
                ->where('initialTier', 'FESTIVAL')
            );

        // Public guest can purchase FESTIVAL ticket after logging in
        $buyerUser = User::factory()->create(['role' => UserRole::BUYER]);
        $response = $this->actingAs($buyerUser)->post('/tickets/public/checkout', [
            'quantities' => [$festival->id => 2],
            'name' => 'Penonton Festival Umum',
            'phone' => '081377776666',
            'email' => 'festival@example.test',
        ]);

        $payment = Payment::latest('id')->firstOrFail();
        $response->assertRedirect(route('payments.show', $payment->payment_code));
        $festivalBase = 2 * $festival->public_price;
        $this->assertEquals($festivalBase + (int) round($festivalBase * 0.007), $payment->amount);

        // Public guest CANNOT purchase VVIP via public endpoints
        $this->post('/tickets/public/checkout', [
            'quantities' => [$vvip->id => 1],
            'name' => 'Guest Coba VVIP',
            'phone' => '081300001111',
        ])->assertSessionHasErrors('tiers');

        $this->post('/tickets/checkout', [
            'tier_id' => $vvip->id,
            'qty' => 1,
            'donation_amount' => 1000000,
            'name' => 'Guest Coba VVIP',
            'phone' => '081300001111',
        ])->assertSessionHasErrors('tier_id');
    }

    public function test_ticket_upgrades_only_allow_festival_to_vip_and_vip2_to_vip1(): void
    {
        $festival = TicketTier::where('code', 'FESTIVAL')->firstOrFail();
        $vip2 = TicketTier::where('code', 'VIP2')->firstOrFail();
        $vip1 = TicketTier::where('code', 'VIP1')->firstOrFail();
        $vvip = TicketTier::where('code', 'VVIP')->firstOrFail();

        // Buy 1 FESTIVAL & 1 VIP1 ticket
        $buyerUser = User::factory()->create(['role' => UserRole::BUYER]);
        $this->actingAs($buyerUser)->post('/tickets/public/checkout', [
            'quantities' => [$festival->id => 1, $vip1->id => 1],
            'name' => 'Uji Batas Upgrade',
            'phone' => '081255554444',
        ])->assertRedirect();

        $payment = Payment::latest('id')->firstOrFail();
        $this->post("/payments/{$payment->payment_code}/simulate-paid")->assertRedirect();

        $buyer = Buyer::where('phone', '081255554444')->firstOrFail();
        $festivalTicket = Ticket::where('buyer_id', $buyer->id)->where('current_tier_id', $festival->id)->firstOrFail();
        $vip1Ticket = Ticket::where('buyer_id', $buyer->id)->where('current_tier_id', $vip1->id)->firstOrFail();

        $upgradeService = app(TicketUpgradeService::class);

        // FESTIVAL can only upgrade to VIP2 or VIP1 (not VVIP)
        $festivalTargetCodes = $upgradeService->availableTargets($festivalTicket)->pluck('to_tier_code')->all();
        $this->assertSame(['VIP2', 'VIP1'], $festivalTargetCodes);

        // VIP1 has no upgrade targets (cannot upgrade to VVIP)
        $this->assertSame([], $upgradeService->availableTargets($vip1Ticket)->all());

        // Attempting POST upgrade to VVIP from FESTIVAL or VIP1 is rejected
        $this->post("/my/{$buyer->portal_token}/tickets/{$festivalTicket->id}/upgrade", [
            'to_tier_id' => $vvip->id,
        ])->assertSessionHasErrors('to_tier_id');

        $this->post("/my/{$buyer->portal_token}/tickets/{$vip1Ticket->id}/upgrade", [
            'to_tier_id' => $vvip->id,
        ])->assertSessionHasErrors('to_tier_id');

        // Upgrading FESTIVAL -> VIP2 succeeds, and then VIP2 -> VIP1 is the only next target
        $this->post("/my/{$buyer->portal_token}/tickets/{$festivalTicket->id}/upgrade", [
            'to_tier_id' => $vip2->id,
        ])->assertRedirect();

        $upgradePayment = Payment::latest('id')->firstOrFail();
        $this->post("/payments/{$upgradePayment->payment_code}/simulate-paid")->assertRedirect();

        $festivalTicket->refresh();
        $this->assertSame($vip2->id, $festivalTicket->current_tier_id);
        $this->assertSame(['VIP1'], $upgradeService->availableTargets($festivalTicket)->pluck('to_tier_code')->all());
    }

    public function test_vvip_tickets_issue_bazar_vouchers_and_can_be_redeemed_at_food_checkout(): void
    {
        $family = Family::where('kk_number', '3573011205120001')->firstOrFail();

        $this->post('/parent/login', [
            'kk_number' => $family->kk_number,
            'access_code' => $family->access_code,
        ])->assertRedirect(route('parent.dashboard'));

        $this->post('/parent/vvip/hold', [
            'donation_amount' => 1000000,
        ])->assertRedirect();

        $vvipPayment = Payment::latest('id')->firstOrFail();
        $this->post("/payments/{$vvipPayment->payment_code}/simulate-paid")->assertRedirect();

        $buyer = Buyer::where('phone', $family->phone)->firstOrFail();
        $vouchers = BazarVoucher::where('buyer_id', $buyer->id)->orderBy('id')->get();
        $this->assertCount(2, $vouchers);
        $this->assertSame(25000, (int) $vouchers[0]->amount);
        $this->assertSame('active', $vouchers[0]->status);

        // Before gate check-in, VVIP buyer cannot order Bazar F&B even with a voucher
        $hub = Hub::where('is_active', true)->firstOrFail();
        $kopi = MenuItem::where('name', 'Es Kopi Susu Galaksi')->firstOrFail(); // 22.000
        $croissant = MenuItem::where('name', 'Croissant Cokelat')->firstOrFail(); // 25.000

        $this->post('/bazar/checkout', [
            'portal_token' => $buyer->portal_token,
            'hub_id' => $hub->id,
            'voucher_code' => $vouchers[0]->code,
            'items' => [
                ['menu_item_id' => $croissant->id, 'qty' => 2],
            ],
        ])->assertSessionHasErrors('items');

        // Once 1 ticket is checked in at the gate, Bazar ordering & voucher redemption succeed
        Ticket::where('buyer_id', $buyer->id)->firstOrFail()->update([
            'status' => TicketStatus::CHECKED_IN,
            'checked_in_at' => now(),
        ]);

        // Portal renders both active vouchers
        $this->get("/my/{$buyer->portal_token}")
            ->assertOk()
            ->assertInertia(fn ($page) => $page->has('vouchers', 2));

        // 1. Order > Rp 25.000 (2x Croissant = 50.000 - 25.000 = 25.000 via QRIS)
        $this->post('/bazar/checkout', [
            'portal_token' => $buyer->portal_token,
            'hub_id' => $hub->id,
            'voucher_code' => $vouchers[0]->code,
            'items' => [
                ['menu_item_id' => $croissant->id, 'qty' => 2],
            ],
        ])->assertRedirect();

        $foodPayment = Payment::latest('id')->firstOrFail();
        // Menu 50.000 + Runner 2.000 - Voucher 25.000 = 27.000 + QRIS 0.7% (189) = 27.189
        $this->assertSame(27189, (int) $foodPayment->amount);
        $this->assertSame(189, (int) $foodPayment->qris_fee_amount);
        $this->assertSame('reserved', $vouchers[0]->fresh()->status);

        $this->post("/payments/{$foodPayment->payment_code}/simulate-paid")->assertRedirect();
        $this->assertSame('used', $vouchers[0]->fresh()->status);

        // Reusing already-used voucher fails
        $this->post('/bazar/checkout', [
            'portal_token' => $buyer->portal_token,
            'hub_id' => $hub->id,
            'voucher_code' => $vouchers[0]->code,
            'items' => [
                ['menu_item_id' => $kopi->id, 'qty' => 1],
            ],
        ])->assertSessionHasErrors('voucher_code');

        // 2. Order <= Rp 25.000 (1x Es Kopi Susu = 22.000 -> Rp 0, instantly paid & waiting_tenant)
        $this->post('/bazar/checkout', [
            'portal_token' => $buyer->portal_token,
            'hub_id' => $hub->id,
            'voucher_code' => $vouchers[1]->code,
            'items' => [
                ['menu_item_id' => $kopi->id, 'qty' => 1],
            ],
        ])->assertRedirect(route('buyer.portal', ['token' => $buyer->portal_token, 'tab' => 'orders']));

        $this->assertSame('used', $vouchers[1]->fresh()->status);
        $freeFoodOrder = FoodOrder::latest('id')->firstOrFail();
        $this->assertSame(FoodOrderStatus::WAITING_TENANT, $freeFoodOrder->status);
        $this->assertSame(22000, (int) $freeFoodOrder->subtotal_amount);
    }

    public function test_guest_popup_login_and_register_holds_cart_for_5_minutes_and_releases_on_cancel_or_expiry(): void
    {
        $vip1 = TicketTier::where('code', 'VIP1')->firstOrFail();
        $initialAvailable = $vip1->availableQuota();

        // 1. Register with pending_cart (2x VIP1) -> holds quota for 5 min without creating QRIS yet
        $this->post('/register', [
            'name' => 'Pembeli Baru Test',
            'phone' => '081299998888',
            'email' => 'pembelibaru@example.test',
            'password' => 'password123',
            'password_confirmation' => 'password123',
            'pending_cart' => [
                'quantities' => [$vip1->id => 2],
            ],
        ])->assertRedirect();

        $buyer = Buyer::where('email', 'pembelibaru@example.test')->firstOrFail();
        $vip1->refresh();
        $this->assertSame(2, $vip1->reserved_count);
        $this->assertSame($initialAvailable - 2, $vip1->availableQuota());
        $this->assertSame(0, Payment::count());

        $cartOrder = TicketOrder::where('buyer_id', $buyer->id)->where('status', 'in_cart')->firstOrFail();

        // Portal displays the active cart item
        $this->get("/my/{$buyer->portal_token}")
            ->assertOk()
            ->assertInertia(fn ($page) => $page->has('cartOrders', 1));

        // 2. Canceling the cart releases quota immediately
        $this->post("/my/{$buyer->portal_token}/cart/{$cartOrder->id}/cancel")
            ->assertRedirect(route('buyer.portal', $buyer->portal_token));

        $vip1->refresh();
        $this->assertSame(0, $vip1->reserved_count);
        $this->assertSame('cancelled', $cartOrder->fresh()->status);

        // Logout then test Login with pending_cart (3x VIP1) -> 5-minute expiry test
        $this->post('/logout');

        $buyerUser = User::factory()->create([
            'role' => UserRole::BUYER,
            'email' => 'pembelilama@example.test',
        ]);

        $this->post('/login', [
            'email' => $buyerUser->email,
            'password' => 'password',
            'intended_role' => 'buyer',
            'pending_cart' => [
                'quantities' => [$vip1->id => 3],
            ],
        ])->assertRedirect();

        $existingBuyer = Buyer::where('email', 'pembelilama@example.test')->firstOrFail();
        $this->assertSame(3, $vip1->fresh()->reserved_count);

        // After > 5 minutes, visiting /e-ticket or portal releases the hold automatically
        $this->travel(6)->minutes();

        $this->get('/e-ticket')
            ->assertOk();

        $this->assertSame(0, $vip1->fresh()->reserved_count);
        $this->assertSame($initialAvailable, $vip1->fresh()->availableQuota());
        $this->assertSame('expired', TicketOrder::where('buyer_id', $existingBuyer->id)->latest('id')->firstOrFail()->status);

        // Re-adding 3 tickets to cart then checking out to QRIS reuses SAME buyer and surfaces 3 real tickets on /e-ticket?tab=my
        $this->post('/tickets/public/cart', [
            'quantities' => [$vip1->id => 3],
            'name' => 'Keluarga Budi',
            'phone' => '081377776666',
        ])->assertRedirect(route('buyer.portal', $existingBuyer->portal_token));

        $activeCart = TicketOrder::where('buyer_id', $existingBuyer->id)->where('status', 'in_cart')->firstOrFail();

        $this->post("/my/{$existingBuyer->portal_token}/cart/{$activeCart->id}/checkout")
            ->assertRedirect();

        $payment = Payment::latest('id')->firstOrFail();
        $this->post("/payments/{$payment->payment_code}/simulate-paid")
            ->assertRedirect(route('buyer.portal', ['token' => $existingBuyer->portal_token]));

        // Must NOT duplicate Buyer account; phone remains owned or tickets linked to existingBuyer
        $this->assertSame(1, Buyer::where('email', 'pembelilama@example.test')->count());

        $this->get('/e-ticket?tab=my')
            ->assertOk()
            ->assertInertia(fn ($page) => $page->has('myTickets', 3));

        // Mixed tier cart hold (2x Festival + 1x VIP2) works for logged-in buyer
        $festival = TicketTier::where('code', 'FESTIVAL')->firstOrFail();
        $vip2 = TicketTier::where('code', 'VIP2')->firstOrFail();
        $this->post('/tickets/public/cart', [
            'quantities' => [$festival->id => 2, $vip2->id => 1],
        ])->assertRedirect(route('buyer.portal', $existingBuyer->portal_token));

        $mixedCart = TicketOrder::where('buyer_id', $existingBuyer->id)->where('status', 'in_cart')->latest('id')->firstOrFail();
        $this->assertSame(3, $mixedCart->tickets()->count());
        $this->post("/my/{$existingBuyer->portal_token}/cart/{$mixedCart->id}/cancel");

        // Guest can search real ticket by code without logging in
        $firstTicketCode = Ticket::where('buyer_id', $existingBuyer->id)->where('status', TicketStatus::ACTIVE)->firstOrFail()->ticket_code;
        $this->post('/logout');
        $this->get("/e-ticket?tab=my&q={$firstTicketCode}")
            ->assertOk()
            ->assertInertia(fn ($page) => $page->has('searchedTickets', 1)->has('myTickets', 0));

        // Logged-in buyer can view & update /profil
        $this->actingAs($buyerUser)->get('/profil')->assertOk();
        $this->actingAs($buyerUser)->patch('/profil', [
            'name' => 'Pembeli Lama Update',
            'phone' => '081399990000',
            'email' => 'pembelilama@example.test',
        ])->assertRedirect(route('buyer.profile'));

        $this->assertSame('Pembeli Lama Update', $buyerUser->fresh()->name);
        $this->assertSame('081399990000', $existingBuyer->fresh()->phone);
    }

    public function test_public_search_and_portal_lookup_support_code_phone_email_order_and_name(): void
    {
        $festival = TicketTier::where('code', 'FESTIVAL')->firstOrFail();

        $buyerUser = User::factory()->create([
            'name' => 'Rina Kartika',
            'email' => 'rina.kartika@example.test',
            'phone' => '085200112233',
            'role' => UserRole::BUYER,
        ]);

        $this->actingAs($buyerUser)->post('/tickets/public/checkout', [
            'quantities' => [$festival->id => 1],
            'name' => 'Rina Kartika',
            'phone' => '085200112233',
            'email' => 'rina.kartika@example.test',
        ])->assertRedirect();

        $payment = Payment::latest('id')->firstOrFail();
        $this->post("/payments/{$payment->payment_code}/simulate-paid")->assertRedirect();

        $ticket = Ticket::latest('id')->firstOrFail();
        $buyer = $ticket->buyer;
        $orderNumber = $ticket->order->order_number;
        $shortSuffix = str_replace('GLK-', '', $ticket->ticket_code);

        // Logout so searches happen as public visitor
        $this->post('/logout');

        // 1. Home public search (/tickets/lookup) matches code, short suffix, phone variants, email, order, & payment WITHOUT logging in!
        foreach ([
            $ticket->ticket_code,
            strtolower($ticket->ticket_code),
            $shortSuffix,
            '085200112233',
            '6285200112233',
            '85200112233',
            'RINA.KARTIKA@EXAMPLE.TEST',
            $orderNumber,
            $payment->payment_code,
        ] as $query) {
            $this->post('/tickets/lookup', ['query' => $query])
                ->assertRedirect(route('tickets.center', [
                    'tab' => 'my',
                    'q' => $query,
                ]));

            $this->assertNull(session('buyer_portal_id'));
        }

        // Visitor remains unauthenticated after searching from Home
        $this->get('/')->assertOk()->assertInertia(fn ($page) => $page->where('auth.buyer', null));

        // Searching by name alone must NOT leak tickets or auto-login
        $this->from('/')
            ->post('/tickets/lookup', ['query' => 'Rina Kartika'])
            ->assertRedirect('/')
            ->assertSessionHasErrors('query');

        // Unmatched query returns validation error on 'query'
        $this->from('/')
            ->post('/tickets/lookup', ['query' => 'TIDAK-ADA-999'])
            ->assertRedirect('/')
            ->assertSessionHasErrors('query');

        // 2. Public e-Ticket search (/e-ticket?tab=my&q=...) finds tickets without logging in
        foreach ([
            $ticket->ticket_code,
            $shortSuffix,
            '085200112233',
            '85200112233',
            'rina.kartika@example.test',
            $orderNumber,
        ] as $query) {
            $this->get('/e-ticket?tab=my&q='.urlencode($query))
                ->assertOk()
                ->assertInertia(fn ($page) => $page
                    ->where('auth.buyer', null)
                    ->has('searchedTickets', 1)
                    ->where('searchedTickets.0.code', $ticket->ticket_code)
                );
        }

        // Portal login (/portal/lookup) rejects name-only guesses
        $this->from('/buyer/login')
            ->post('/portal/lookup', ['query' => 'Rina Kartika'])
            ->assertRedirect('/buyer/login')
            ->assertSessionHasErrors('query');
    }

    public function test_ticketing_upgrade_kk_pending_holds_and_late_settlement_never_mismatch_quotas(): void
    {
        $event = Event::where('is_active', true)->firstOrFail();
        $festival = TicketTier::where('code', 'FESTIVAL')->firstOrFail();
        $vip2 = TicketTier::where('code', 'VIP2')->firstOrFail();
        $vip1 = TicketTier::where('code', 'VIP1')->firstOrFail();

        // 1. Public purchase 1 FESTIVAL ticket -> active
        $buyerUser = User::where('email', 'pengunjung@galaksi.test')->firstOrFail();
        $this->actingAs($buyerUser)->post('/tickets/public/checkout', [
            'quantities' => [$festival->id => 1],
            'name' => 'Uji Upgrade Aman',
            'phone' => '081399887766',
        ])->assertRedirect();

        $pay1 = Payment::latest('id')->firstOrFail();
        $this->post("/payments/{$pay1->payment_code}/simulate-paid")->assertRedirect();
        $ticket = Ticket::latest('id')->firstOrFail();
        $buyer = Buyer::findOrFail($ticket->buyer_id);

        // Start upgrade to VIP2 (reserves 1 VIP2 slot)
        $this->post("/my/{$buyer->portal_token}/tickets/{$ticket->id}/upgrade", [
            'to_tier_id' => $vip2->id,
        ])->assertRedirect();
        $this->assertSame(1, $vip2->fresh()->reserved_count);

        // Switch target tier from VIP2 -> VIP1 before paying: VIP2 reserve MUST drop to 0, VIP1 becomes 1!
        $this->post("/my/{$buyer->portal_token}/tickets/{$ticket->id}/upgrade", [
            'to_tier_id' => $vip1->id,
        ])->assertRedirect();
        $this->assertSame(0, $vip2->fresh()->reserved_count);
        $this->assertSame(1, $vip1->fresh()->reserved_count);

        // Travel past expiry -> releaseExpiredTicketHolds frees VIP1 reserved_count cleanly
        $upgrade = TicketUpgrade::where('ticket_id', $ticket->id)->where('status', 'pending_payment')->firstOrFail();
        $upgrade->update(['expires_at' => now()->subMinute()]);
        app(TicketPurchaseService::class)->releaseExpiredTicketHolds($event->id);
        $this->assertSame(0, $vip1->fresh()->reserved_count);
        $this->assertSame('expired', $upgrade->fresh()->status);

        // Late settlement on that already-expired upgrade MUST NOT corrupt someone else's VIP1 reservation!
        $vip1->update(['reserved_count' => 1]);
        $latePayment = Payment::where('payable_type', TicketUpgrade::class)->where('payable_id', $upgrade->id)->firstOrFail();
        app(PaymentFulfillmentService::class)->markPaid($latePayment, ['late' => true]);
        $this->assertSame(1, $vip1->fresh()->reserved_count);
        $this->assertSame(1, $vip1->fresh()->sold_count);
        $this->assertSame($vip1->id, $ticket->fresh()->current_tier_id);

        // 2. Shared KK quota prevents double-claiming while 2 upgraded KK slots are pending_payment
        $family = Family::where('event_id', $event->id)->where('is_active', true)->firstOrFail();
        $family->update(['claimed_count' => 0, 'max_free_tickets' => 2]);

        $this->post('/parent/login', [
            'kk_number' => $family->kk_number,
            'access_code' => $family->access_code,
        ])->assertRedirect(route('parent.dashboard'));

        // Pending 2x VIP2 upgrade for KK holds quota -> remainingQuota() drops to 0
        $this->post('/parent/redeem-festival', ['slots' => ['VIP2', 'VIP2']])->assertRedirect();
        $this->assertSame(0, $family->fresh()->remainingQuota());

        // Attempting concurrent free claim while pending payment exists MUST be blocked
        $this->post('/parent/redeem-festival', ['slots' => ['FESTIVAL']])
            ->assertSessionHasErrors('slots');

        // Expiring the pending KK upgrade order frees both VIP2 reserved_count and KK remainingQuota back to 2
        $kkOrder = TicketOrder::where('family_id', $family->id)->where('status', 'pending_payment')->latest('id')->firstOrFail();
        app(TicketPurchaseService::class)->cancelPendingOrder($kkOrder, 'expired');
        $this->assertSame(2, $family->fresh()->remainingQuota());
        $this->assertSame(0, $vip2->fresh()->reserved_count);
    }

    public function test_admin_finance_reports_bazar_tenant_runner_and_ticketing_with_details(): void
    {
        $admin = User::where('role', UserRole::ADMIN)->firstOrFail();
        $festival = TicketTier::where('code', 'FESTIVAL')->firstOrFail();
        $vip1 = TicketTier::where('code', 'VIP1')->firstOrFail();

        // Create 1 paid ticket order & 1 paid upgrade
        $buyerUser = User::where('email', 'pengunjung@galaksi.test')->firstOrFail();
        $this->actingAs($buyerUser)->post('/tickets/public/checkout', [
            'quantities' => [$festival->id => 1],
            'name' => 'Pembeli Finance Tiket',
            'phone' => '081355443322',
        ])->assertRedirect();
        $tPay = Payment::latest('id')->firstOrFail();
        $this->post("/payments/{$tPay->payment_code}/simulate-paid")->assertRedirect();
        $ticket = Ticket::latest('id')->firstOrFail();
        $buyer = Buyer::findOrFail($ticket->buyer_id);

        $this->post("/my/{$buyer->portal_token}/tickets/{$ticket->id}/upgrade", [
            'to_tier_id' => $vip1->id,
        ])->assertRedirect();
        $uPay = Payment::latest('id')->firstOrFail();
        $this->post("/payments/{$uPay->payment_code}/simulate-paid")->assertRedirect();

        // Create 1 completed bazar order delivered by runner1 (requires checked-in ticket)
        $ticket->fresh()->update([
            'status' => TicketStatus::CHECKED_IN,
            'checked_in_at' => now(),
        ]);
        $hub = Hub::where('is_active', true)->firstOrFail();
        $tenant = Tenant::where('code', 'TNT-01')->firstOrFail();
        $menu = MenuItem::where('tenant_id', $tenant->id)->firstOrFail();
        $menu->update(['stock_qty' => 10, 'is_available' => true]);

        $this->actingAs($buyerUser)->post('/bazar/checkout', [
            'hub_id' => $hub->id,
            'name' => 'Pembeli Finance Bazar',
            'items' => [['menu_item_id' => $menu->id, 'qty' => 1]],
        ])->assertRedirect();

        $bPay = Payment::latest('id')->firstOrFail();
        $this->post("/payments/{$bPay->payment_code}/simulate-paid");
        $fOrder = FoodOrder::latest('id')->firstOrFail();

        $tenantUser = User::where('email', 'tenant1@galaksi.test')->firstOrFail();
        $runnerUser = User::where('email', 'runner1@galaksi.test')->firstOrFail();
        $this->actingAs($tenantUser)->post("/tenant/orders/{$fOrder->id}/confirm");
        $this->actingAs($tenantUser)->post("/tenant/orders/{$fOrder->id}/ready");
        $this->actingAs($runnerUser)->post("/runner/orders/{$fOrder->id}/claim");
        $this->actingAs($runnerUser)->post("/runner/orders/{$fOrder->id}/pickup");
        $this->actingAs($runnerUser)->post("/runner/orders/{$fOrder->id}/arrive");

        $this->actingAs($admin)
            ->get('/admin?tab=finance&sub=tickets')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('initialFinanceSub', 'tickets')
                ->where('ticketFinance.summary.paid_orders_count', 1)
                ->where('ticketFinance.summary.upgrades_count', 1)
                ->where('runnerFinance.summary.total_deliveries', 1)
                ->has('tenantSettlement.0.orders', 1)
                ->has('runnerFinance.by_runner.0.deliveries', 1)
                ->has('ticketFinance.upgrades_by_path', 1)
            );
    }

    public function test_buyers_can_select_vip1_and_vip2_seats_during_purchase_and_prevent_double_booking(): void
    {
        $vip1 = TicketTier::where('code', 'VIP1')->firstOrFail();
        $vip2 = TicketTier::where('code', 'VIP2')->firstOrFail();

        $this->assertSame(0, VipSeat::where('tier_code', 'VIP1')->whereIn('row_label', ['A', 'B', 'C'])->count());
        $this->assertSame(44, VipSeat::where('tier_code', 'VIP1')->where('row_label', 'G')->count());
        $this->assertSame(44, VipSeat::where('tier_code', 'VIP1')->where('row_label', 'J')->count());

        $vip1SeatA = VipSeat::where('tier_code', 'VIP1')->where('seat_code', 'VIP1-D-L01')->firstOrFail();
        $vip1SeatB = VipSeat::where('tier_code', 'VIP1')->where('seat_code', 'VIP1-D-L02')->firstOrFail();
        $vip2Seat = VipSeat::where('tier_code', 'VIP2')->where('seat_code', 'VIP2-K-R05')->firstOrFail();

        $buyerOne = User::factory()->create(['role' => UserRole::BUYER]);
        $this->actingAs($buyerOne)->post('/tickets/public/checkout', [
            'quantities' => [
                $vip1->id => 2,
                $vip2->id => 1,
            ],
            'seat_codes' => [$vip1SeatA->seat_code, $vip1SeatB->seat_code, $vip2Seat->seat_code],
            'name' => 'Pembeli Pilih Kursi 1',
            'phone' => '081233330001',
        ])->assertRedirect();

        $this->assertSame('HELD', $vip1SeatA->fresh()->status);
        $this->assertSame('HELD', $vip1SeatB->fresh()->status);
        $this->assertSame('HELD', $vip2Seat->fresh()->status);

        // Concurrent buyer cannot pick an already HELD seat
        $buyerTwo = User::factory()->create(['role' => UserRole::BUYER]);
        $this->actingAs($buyerTwo)->post('/tickets/public/checkout', [
            'quantities' => [$vip1->id => 1],
            'seat_codes' => [$vip1SeatA->seat_code],
            'name' => 'Pembeli Kedua',
            'phone' => '081233330002',
        ])->assertSessionHasErrors('seat_codes');

        // Paying marks all 3 seats SOLD and assigns exact seat_code to tickets
        $payment = Payment::latest('id')->firstOrFail();
        $this->post("/payments/{$payment->payment_code}/simulate-paid")->assertRedirect();

        $this->assertSame('SOLD', $vip1SeatA->fresh()->status);
        $this->assertSame('SOLD', $vip1SeatB->fresh()->status);
        $this->assertSame('SOLD', $vip2Seat->fresh()->status);

        $buyerRecord = Buyer::where('phone', '081233330001')->firstOrFail();
        $ticketSeats = Ticket::where('buyer_id', $buyerRecord->id)->pluck('seat_code')->sort()->values()->all();
        $this->assertSame(['VIP1-D-L01', 'VIP1-D-L02', 'VIP2-K-R05'], $ticketSeats);
    }

    public function test_upgrading_from_festival_or_vip2_supports_selecting_and_releasing_vip_seats(): void
    {
        $festival = TicketTier::where('code', 'FESTIVAL')->firstOrFail();
        $vip2 = TicketTier::where('code', 'VIP2')->firstOrFail();
        $vip1 = TicketTier::where('code', 'VIP1')->firstOrFail();

        $vip2FirstSeat = VipSeat::where('seat_code', 'VIP2-K-L04')->firstOrFail();
        $vip2SecondSeat = VipSeat::where('seat_code', 'VIP2-K-L06')->firstOrFail();
        $vip1TargetSeat = VipSeat::where('seat_code', 'VIP1-G-R03')->firstOrFail();

        // Buy 1 FESTIVAL ticket
        $buyerUser = User::factory()->create(['role' => UserRole::BUYER]);
        $this->actingAs($buyerUser)->post('/tickets/public/checkout', [
            'quantities' => [$festival->id => 1],
            'name' => 'Penonton Festival Pilih Kursi',
            'phone' => '081244440001',
        ])->assertRedirect();

        $initialPayment = Payment::latest('id')->firstOrFail();
        $this->post("/payments/{$initialPayment->payment_code}/simulate-paid")->assertRedirect();

        $ticket = Ticket::latest('id')->firstOrFail();
        $buyer = Buyer::findOrFail($ticket->buyer_id);
        $this->assertNull($ticket->seat_code);

        // Step 1: Start upgrade FESTIVAL -> VIP 2 with chosen seat VIP2-K-L04
        $this->post("/my/{$buyer->portal_token}/tickets/{$ticket->id}/upgrade", [
            'to_tier_id' => $vip2->id,
            'seat_code' => $vip2FirstSeat->seat_code,
        ])->assertRedirect();

        $this->assertSame('HELD', $vip2FirstSeat->fresh()->status);

        // Switch seat before paying -> VIP2-K-L04 is released back to AVAILABLE and VIP2-K-L06 is HELD
        $this->post("/my/{$buyer->portal_token}/tickets/{$ticket->id}/upgrade", [
            'to_tier_id' => $vip2->id,
            'seat_code' => $vip2SecondSeat->seat_code,
        ])->assertRedirect();

        $this->assertSame('AVAILABLE', $vip2FirstSeat->fresh()->status);
        $this->assertSame('HELD', $vip2SecondSeat->fresh()->status);

        // Pay upgrade FESTIVAL -> VIP 2
        $vip2UpgradePayment = Payment::latest('id')->firstOrFail();
        $this->post("/payments/{$vip2UpgradePayment->payment_code}/simulate-paid")->assertRedirect();

        $ticket->refresh();
        $this->assertSame($vip2->id, $ticket->current_tier_id);
        $this->assertSame($vip2SecondSeat->seat_code, $ticket->seat_code);
        $this->assertSame('SOLD', $vip2SecondSeat->fresh()->status);

        // Step 2: Upgrade VIP 2 -> VIP 1 selecting VIP1-C-R03 -> frees VIP2-K-L06 upon payment!
        $this->post("/my/{$buyer->portal_token}/tickets/{$ticket->id}/upgrade", [
            'to_tier_id' => $vip1->id,
            'seat_code' => $vip1TargetSeat->seat_code,
        ])->assertRedirect();

        $this->assertSame('HELD', $vip1TargetSeat->fresh()->status);

        $vip1UpgradePayment = Payment::latest('id')->firstOrFail();
        $this->post("/payments/{$vip1UpgradePayment->payment_code}/simulate-paid")->assertRedirect();

        $ticket->refresh();
        $this->assertSame($vip1->id, $ticket->current_tier_id);
        $this->assertSame($vip1TargetSeat->seat_code, $ticket->seat_code);
        $this->assertSame('SOLD', $vip1TargetSeat->fresh()->status);
        $this->assertSame('AVAILABLE', $vip2SecondSeat->fresh()->status);
        $this->assertNull($vip2SecondSeat->fresh()->ticket_id);
    }

    public function test_buyer_can_cancel_pending_payment_to_release_seats_but_paid_payment_is_locked(): void
    {
        $vip1 = TicketTier::where('code', 'VIP1')->firstOrFail();
        $seat = VipSeat::where('seat_code', 'VIP1-D-L02')->firstOrFail();

        $buyerUser = User::factory()->create(['role' => UserRole::BUYER]);
        $this->actingAs($buyerUser)->post('/tickets/public/checkout', [
            'quantities' => [$vip1->id => 1],
            'seat_codes' => [$seat->seat_code],
            'name' => 'Pembeli Batal Kursi',
            'phone' => '081288887777',
        ])->assertRedirect();

        $payment = Payment::latest('id')->firstOrFail();
        $this->assertSame('HELD', $seat->fresh()->status);
        $this->assertSame(1, $vip1->fresh()->reserved_count);

        // Cancel pending payment -> seat & quota immediately freed so buyer can re-pick immediately
        $this->actingAs($buyerUser)->post("/payments/{$payment->payment_code}/cancel")
            ->assertRedirect(route('tickets.center'));

        $this->assertSame(PaymentStatus::CANCELLED, $payment->fresh()->status);
        $this->assertSame('AVAILABLE', $seat->fresh()->status);
        $this->assertSame(0, $vip1->fresh()->reserved_count);

        // Re-order and pay -> now PAID payment CANNOT be cancelled
        $otherSeat = VipSeat::where('seat_code', 'VIP1-D-L04')->firstOrFail();
        $this->actingAs($buyerUser)->post('/tickets/public/checkout', [
            'quantities' => [$vip1->id => 1],
            'seat_codes' => [$otherSeat->seat_code],
            'name' => 'Pembeli Batal Kursi',
            'phone' => '081288887777',
        ])->assertRedirect();

        $paidPayment = Payment::latest('id')->firstOrFail();
        $this->post("/payments/{$paidPayment->payment_code}/simulate-paid")->assertRedirect();
        $this->assertSame('SOLD', $otherSeat->fresh()->status);

        $this->actingAs($buyerUser)->post("/payments/{$paidPayment->payment_code}/cancel")
            ->assertSessionHasErrors('payment');
        $this->assertSame(PaymentStatus::PAID, $paidPayment->fresh()->status);
        $this->assertSame('SOLD', $otherSeat->fresh()->status);
    }

    public function test_separate_parent_and_public_schedules_allow_free_festival_claim_and_vvip_anytime(): void
    {
        $event = Event::where('is_active', true)->firstOrFail();
        $admin = User::where('role', UserRole::ADMIN)->firstOrFail();
        $vip1 = TicketTier::where('code', 'VIP1')->firstOrFail();
        $vip2 = TicketTier::where('code', 'VIP2')->firstOrFail();
        $family = Family::where('kk_number', '3573011205120001')->firstOrFail();

        // Admin schedules Parent window to open tomorrow, and Public window in 3 days (WIB inputs)
        $parentStartWib = now('Asia/Jakarta')->addDay();
        $parentEndWib = now('Asia/Jakarta')->addDays(5);
        $publicStartWib = now('Asia/Jakarta')->addDays(3);
        $publicEndWib = now('Asia/Jakarta')->addDays(7);

        $this->actingAs($admin)->post('/admin/event', [
            'name' => $event->name,
            'ticket_sales_open' => true,
            'parent_ticket_sales_start_at' => $parentStartWib->format('Y-m-d\TH:i'),
            'parent_ticket_sales_end_at' => $parentEndWib->format('Y-m-d\TH:i'),
            'public_ticket_sales_start_at' => $publicStartWib->format('Y-m-d\TH:i'),
            'public_ticket_sales_end_at' => $publicEndWib->format('Y-m-d\TH:i'),
            'fb_commission_percent' => $event->fb_commission_percent,
            'payment_expiry_minutes' => $event->payment_expiry_minutes,
            'auto_complete_hub_minutes' => $event->auto_complete_hub_minutes,
        ])->assertRedirect();

        $event->refresh();
        $this->assertNotNull($event->parent_ticket_sales_start_at);
        $this->assertNotNull($event->public_ticket_sales_start_at);

        // 1. Before either window opens:
        // Public user CANNOT buy tickets
        $publicUser = User::factory()->create(['role' => UserRole::BUYER, 'email' => 'umum-jadwal@example.test', 'phone' => '081277770001']);
        $this->actingAs($publicUser)->post('/tickets/public/checkout', [
            'quantities' => [$vip2->id => 1],
            'seat_codes' => ['VIP2-K-L01'],
            'name' => 'Pengunjung Terjadwal',
            'phone' => '081277770001',
        ])->assertSessionHasErrors('tiers');

        // Parent login via KK: paid VIP slot upgrade is BLOCKED before parent window
        $this->post('/parent/login', [
            'kk_number' => $family->kk_number,
            'access_code' => $family->access_code,
        ])->assertRedirect(route('parent.dashboard'));

        $this->post('/parent/redeem-festival', [
            'slots' => ['VIP2', 'FESTIVAL'],
            'seat_codes' => ['VIP2-K-L02'],
        ])->assertSessionHasErrors('slots');

        // Parent VVIP order works ANYTIME without schedule restriction
        $this->post('/parent/vvip/hold', [
            'donation_amount' => 1000000,
        ])->assertRedirect();
        $vvipPay = Payment::latest('id')->firstOrFail();
        $this->post("/payments/{$vvipPay->payment_code}/simulate-paid")->assertRedirect();

        // Parent Free Festival KK Claim (2 tickets) works ANYTIME without schedule restriction
        $this->post('/parent/redeem-festival', [
            'slots' => ['FESTIVAL', 'FESTIVAL'],
        ])->assertRedirect(route('parent.dashboard'));

        $parentFestivalTicket = Ticket::where('family_id', $family->id)
            ->where('current_tier_id', TicketTier::where('code', 'FESTIVAL')->value('id'))
            ->firstOrFail();
        $parentBuyer = Buyer::findOrFail($parentFestivalTicket->buyer_id);

        // Parent upgrade from Festival -> VIP 2 is still BLOCKED because parent paid window hasn't started yet
        $this->post("/my/{$parentBuyer->portal_token}/tickets/{$parentFestivalTicket->id}/upgrade", [
            'to_tier_id' => $vip2->id,
            'seat_code' => 'VIP2-K-L03',
        ])->assertSessionHasErrors('to_tier_id');

        // 2. Travel forward 2 days -> Parent window is NOW OPEN, Public window STILL UPCOMING
        $this->travel(2)->days();

        // Parent can now upgrade Festival -> VIP 1 with seat selection!
        $this->post("/my/{$parentBuyer->portal_token}/tickets/{$parentFestivalTicket->id}/upgrade", [
            'to_tier_id' => $vip1->id,
            'seat_code' => 'VIP1-D-L03',
        ])->assertRedirect();
        $parentUpgradePay = Payment::latest('id')->firstOrFail();
        $this->assertNotSame($vvipPay->id, $parentUpgradePay->id);

        // Log out parent session so the public user is tested as an independent general visitor
        $this->post('/parent/logout');

        // Public buyer is STILL blocked because public window starts in day 3
        $this->actingAs($publicUser)->post('/tickets/public/checkout', [
            'quantities' => [$vip2->id => 1],
            'seat_codes' => ['VIP2-K-L01'],
            'name' => 'Pengunjung Terjadwal',
            'phone' => '081277770001',
        ])->assertSessionHasErrors('tiers');

        // 3. Travel forward 2 more days (total +4 days) -> Public window is NOW OPEN too!
        $this->travel(2)->days();
        $this->actingAs($publicUser)->post('/tickets/public/checkout', [
            'quantities' => [$vip2->id => 1],
            'seat_codes' => ['VIP2-K-L01'],
            'name' => 'Pengunjung Terjadwal',
            'phone' => '081277770001',
        ])->assertRedirect();
    }

    public function test_admin_and_superadmin_can_crud_manual_tickets_without_payment_gateway(): void
    {
        $admin = User::where('role', UserRole::ADMIN)->firstOrFail();
        $superAdmin = User::where('role', UserRole::SUPER_ADMIN)->firstOrFail();
        $nonAdmin = User::where('role', UserRole::BUYER)->firstOrFail();

        $vip1 = TicketTier::where('code', 'VIP1')->firstOrFail();
        $vip2 = TicketTier::where('code', 'VIP2')->firstOrFail();
        $vvip = TicketTier::where('code', 'VVIP')->firstOrFail();
        $family = Family::where('kk_number', '3573011205120001')->firstOrFail();

        // Non-admin cannot access manual ticketing endpoints
        $this->actingAs($nonAdmin)
            ->post('/admin/ticket-orders/manual', [
                'buyer_name' => 'Blocked',
                'buyer_phone' => '081233339999',
                'tier_id' => $vip2->id,
                'qty' => 1,
                'total_amount' => 150000,
            ])
            ->assertForbidden();

        $initialPaymentCount = Payment::count();

        // 1. Admin creates 2 manual VIP2 tickets with chosen seats & notification enabled
        $this->actingAs($admin)
            ->post('/admin/ticket-orders/manual', [
                'buyer_name' => 'Bapak Ahmad Offline',
                'buyer_phone' => '081299990001',
                'buyer_email' => 'ahmad.offline@example.test',
                'tier_id' => $vip2->id,
                'qty' => 2,
                'total_amount' => 300000,
                'seat_codes' => ['VIP2-K-L01', 'VIP2-K-L02'],
                'send_notification' => true,
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        // No payment gateway invoice row was created
        $this->assertSame($initialPaymentCount, Payment::count());

        $vip2Order = TicketOrder::latest('id')->firstOrFail();
        $this->assertSame('manual', $vip2Order->channel);
        $this->assertSame('paid', $vip2Order->status);
        $this->assertSame(300000, (int) $vip2Order->total_amount);
        $this->assertSame(2, $vip2->fresh()->sold_count);
        $this->assertSame('SOLD', VipSeat::where('seat_code', 'VIP2-K-L01')->value('status'));
        $this->assertSame('SOLD', VipSeat::where('seat_code', 'VIP2-K-L02')->value('status'));

        $this->assertDatabaseHas('notification_logs', [
            'channel' => 'fonnte',
            'event_key' => 'ticket_order.manual_issued',
            'target' => '6281299990001',
        ]);

        // Auto-created BUYER user account can log in with phone & access their portal e-Tickets
        $manualBuyerUser = User::where('email', 'ahmad.offline@example.test')->firstOrFail();
        $this->assertSame(UserRole::BUYER, $manualBuyerUser->role);
        $this->post('/logout');

        $this->post('/login', [
            'email' => '081299990001',
            'password' => 'galaksi2027',
        ])->assertRedirect(route('dashboard', absolute: false));

        $this->get('/dashboard')
            ->assertRedirect(route('buyer.portal', $vip2Order->buyer->portal_token));

        $this->get("/my/{$vip2Order->buyer->portal_token}")
            ->assertOk()
            ->assertInertia(fn ($page) => $page->has('tickets', 2));

        // 2. SuperAdmin creates 2 manual VVIP tickets linked to a Wali Murid KK without email
        $this->actingAs($superAdmin)
            ->post('/admin/ticket-orders/manual', [
                'family_id' => $family->id,
                'buyer_name' => $family->parent_name,
                'buyer_phone' => $family->phone,
                'tier_id' => $vvip->id,
                'qty' => 2,
                'total_amount' => 1000000,
                'seat_codes' => ['A-L01', 'A-L02'],
                'send_notification' => false,
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $this->assertSame($initialPaymentCount, Payment::count());
        $vvipOrder = TicketOrder::latest('id')->firstOrFail();
        $this->assertSame($family->id, $vvipOrder->family_id);
        $this->assertSame(2, $vvip->fresh()->sold_count);
        $this->assertSame('SOLD', VvipSeat::where('seat_code', 'A-L01')->value('status'));
        $this->assertSame(2, BazarVoucher::whereIn('ticket_id', $vvipOrder->tickets()->pluck('id'))->count());
        $this->assertNotNull(User::where('phone', $family->phone)->first());

        // 3. Admin updates the VIP2 order buyer details, total_amount & holder names
        $firstTicket = $vip2Order->tickets()->orderBy('id')->firstOrFail();
        $secondTicket = $vip2Order->tickets()->orderBy('id')->skip(1)->firstOrFail();

        $this->actingAs($admin)
            ->post("/admin/ticket-orders/{$vip2Order->id}/update", [
                'buyer_name' => 'Bapak Ahmad Updated',
                'buyer_phone' => '081299990099',
                'buyer_email' => 'updated@example.test',
                'total_amount' => 350000,
                'tickets' => [
                    ['id' => $firstTicket->id, 'holder_name' => 'Pemegang Pertama', 'holder_phone' => '081299990011'],
                    ['id' => $secondTicket->id, 'holder_name' => 'Pemegang Kedua', 'holder_phone' => '081299990012'],
                ],
            ])
            ->assertRedirect();

        $this->assertSame('Bapak Ahmad Updated', $vip2Order->fresh()->buyer->name);
        $this->assertSame(350000, (int) $vip2Order->fresh()->total_amount);
        $this->assertSame('Pemegang Pertama', $firstTicket->fresh()->holder_name);

        // 4. Admin updates single ticket (tier VIP2 -> VIP1 & picks VIP1-D-L05): old VIP2 seat freed, new VIP1 seat sold
        $this->actingAs($admin)
            ->post("/admin/tickets/{$firstTicket->id}/update", [
                'holder_name' => 'Pemegang VIP 1 Baru',
                'holder_phone' => '081299990011',
                'tier_id' => $vip1->id,
                'seat_code' => 'VIP1-D-L05',
                'total_paid_amount' => 250000,
            ])
            ->assertRedirect();

        $firstTicket->refresh();
        $this->assertSame($vip1->id, $firstTicket->current_tier_id);
        $this->assertSame('VIP1-D-L05', $firstTicket->seat_code);
        $this->assertSame('AVAILABLE', VipSeat::where('seat_code', 'VIP2-K-L01')->value('status'));
        $this->assertSame('SOLD', VipSeat::where('seat_code', 'VIP1-D-L05')->value('status'));
        $this->assertSame(1, $vip1->fresh()->sold_count);
        $this->assertSame(1, $vip2->fresh()->sold_count);

        // 5. Delete single manual ticket -> frees VIP1-D-L05 and decrements VIP1 sold_count + recalculates order total
        $this->actingAs($admin)
            ->post("/admin/tickets/{$firstTicket->id}/delete")
            ->assertRedirect();

        $this->assertNull(Ticket::find($firstTicket->id));
        $this->assertSame('AVAILABLE', VipSeat::where('seat_code', 'VIP1-D-L05')->value('status'));
        $this->assertSame(0, $vip1->fresh()->sold_count);
        $this->assertSame(175000, (int) $vip2Order->fresh()->total_amount);

        // 6. Delete remaining manual VVIP order -> frees VVIP seats, deletes vouchers, decrements VVIP sold_count
        $this->actingAs($superAdmin)
            ->post("/admin/ticket-orders/{$vvipOrder->id}/delete")
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $this->assertNull(TicketOrder::find($vvipOrder->id));
        $this->assertSame(0, $vvip->fresh()->sold_count);
        $this->assertSame('AVAILABLE', VvipSeat::where('seat_code', 'A-L01')->value('status'));
        $this->assertSame('AVAILABLE', VvipSeat::where('seat_code', 'A-L02')->value('status'));
        $this->assertSame(0, BazarVoucher::count());

        // 7. Gateway-paid orders remain protected from deletion
        $festival = TicketTier::where('code', 'FESTIVAL')->firstOrFail();
        $buyerUser = User::factory()->create(['role' => UserRole::BUYER]);
        $this->actingAs($buyerUser)->post('/tickets/public/checkout', [
            'quantities' => [$festival->id => 1],
            'name' => 'Pembeli Gateway',
            'phone' => '081211119999',
        ])->assertRedirect();
        $gwPay = Payment::latest('id')->firstOrFail();
        $this->post("/payments/{$gwPay->payment_code}/simulate-paid")->assertRedirect();
        $gwOrder = TicketOrder::findOrFail($gwPay->payable_id);

        $this->actingAs($admin)
            ->post("/admin/ticket-orders/{$gwOrder->id}/delete")
            ->assertSessionHasErrors('order');
        $this->assertNotNull(TicketOrder::find($gwOrder->id));

        // 8. Manual ticket buyer can check in at Gate and Admin Order table receives ticket_code + checked_in_at
        $gateOfficer = User::where('role', UserRole::GATE_OFFICER)->firstOrFail();
        $this->actingAs($gateOfficer)
            ->postJson('/gate/verify', [
                'ticket_id' => $secondTicket->id,
                'action' => 'main_checkin',
            ])
            ->assertOk()
            ->assertJsonPath('ok', true);

        $this->actingAs($admin)
            ->get('/admin?tab=ticket-sales')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('ticketOrders.1.order_number', $vip2Order->order_number)
                ->where('ticketOrders.1.tickets.0.ticket_code', $secondTicket->ticket_code)
                ->where('ticketOrders.1.tickets.0.status', TicketStatus::CHECKED_IN->value)
            );
    }

    public function test_parent_claimed_festival_tickets_do_not_consume_public_festival_quota_while_upgrades_and_public_purchases_do(): void
    {
        $festival = TicketTier::where('code', 'FESTIVAL')->firstOrFail();
        $vip2 = TicketTier::where('code', 'VIP2')->firstOrFail();
        $vip1 = TicketTier::where('code', 'VIP1')->firstOrFail();

        $initialFestivalQuota = (int) $festival->quota;
        $initialVip2Quota = (int) $vip2->quota;
        $initialVip1Quota = (int) $vip1->quota;

        // 1. Public purchase of 2 FESTIVAL tickets (general purchase) MUST consume Festival quota
        $publicBuyerUser = User::factory()->create(['role' => UserRole::BUYER]);
        $this->actingAs($publicBuyerUser)->post('/tickets/public/checkout', [
            'quantities' => [$festival->id => 2],
            'name' => 'Pembeli Umum Festival',
            'phone' => '081355551111',
        ])->assertRedirect();

        $publicPay = Payment::latest('id')->firstOrFail();
        $this->post("/payments/{$publicPay->payment_code}/simulate-paid")->assertRedirect();

        $this->assertSame(2, $festival->fresh()->sold_count);
        $this->assertSame($initialFestivalQuota - 2, $festival->fresh()->availableQuota());

        // 2. Parent claims 2 free FESTIVAL tickets via KK -> MUST NOT reduce Festival public quota
        $family = Family::where('kk_number', '3573011205120001')->firstOrFail();
        $this->post('/parent/login', [
            'kk_number' => $family->kk_number,
            'access_code' => $family->access_code,
        ])->assertRedirect(route('parent.dashboard'));

        $this->post('/parent/redeem-festival', [
            'slots' => ['FESTIVAL', 'FESTIVAL'],
        ])->assertRedirect(route('parent.dashboard'));

        $family->refresh();
        $this->assertSame(2, $family->claimed_count);
        $this->assertSame(2, $festival->fresh()->sold_count);
        $this->assertSame($initialFestivalQuota - 2, $festival->fresh()->availableQuota());

        // 3. Even if public Festival quota reaches 0, another Parent can STILL claim 2 free FESTIVAL tickets
        $festival->update(['sold_count' => $initialFestivalQuota]);
        $this->assertSame(0, $festival->fresh()->availableQuota());

        $family2 = Family::where('id', '!=', $family->id)->firstOrFail();
        $this->post('/parent/logout');
        $this->post('/parent/login', [
            'kk_number' => $family2->kk_number,
            'access_code' => $family2->access_code,
        ])->assertRedirect(route('parent.dashboard'));

        $this->post('/parent/redeem-festival', [
            'slots' => ['FESTIVAL', 'FESTIVAL'],
        ])->assertRedirect(route('parent.dashboard'))->assertSessionHasNoErrors();

        $this->assertSame(2, $family2->fresh()->claimed_count);
        $this->assertSame($initialFestivalQuota, $festival->fresh()->sold_count);

        // Restore Festival sold_count to actual 2 public tickets for upgrade assertion
        $festival->update(['sold_count' => 2]);

        // 4. Parent upgrades 1 claimed Festival ticket to VIP 2:
        //    - VIP 2 stock MUST increment (+1)
        //    - Festival stock MUST stay 2 (claimed Festival was not in Festival public stock)
        $claimedTicket = Ticket::where('family_id', $family->id)
            ->where('channel', 'kk_claim')
            ->where('current_tier_id', $festival->id)
            ->firstOrFail();

        $this->post('/parent/logout');
        $this->post('/parent/login', [
            'kk_number' => $family->kk_number,
            'access_code' => $family->access_code,
        ]);

        $parentPortalBuyer = Buyer::findOrFail($family->buyer_id);

        $this->post("/my/{$parentPortalBuyer->portal_token}/tickets/{$claimedTicket->id}/upgrade", [
            'to_tier_id' => $vip2->id,
            'seat_code' => 'VIP2-K-L01',
        ])->assertRedirect();

        $upgradePay = Payment::latest('id')->firstOrFail();
        $this->assertSame(1, $vip2->fresh()->reserved_count);

        $this->post("/payments/{$upgradePay->payment_code}/simulate-paid")->assertRedirect();

        $this->assertSame(0, $vip2->fresh()->reserved_count);
        $this->assertSame(1, $vip2->fresh()->sold_count);
        $this->assertSame($initialVip2Quota - 1, $vip2->fresh()->availableQuota());
        $this->assertSame(2, $festival->fresh()->sold_count);
        $this->assertSame($initialFestivalQuota - 2, $festival->fresh()->availableQuota());

        // 5. Upgrading that VIP 2 ticket onward to VIP 1 releases VIP 2 and consumes VIP 1
        $this->post("/my/{$parentPortalBuyer->portal_token}/tickets/{$claimedTicket->id}/upgrade", [
            'to_tier_id' => $vip1->id,
            'seat_code' => 'VIP1-D-L01',
        ])->assertRedirect();
        $vip1Pay = Payment::latest('id')->firstOrFail();
        $this->post("/payments/{$vip1Pay->payment_code}/simulate-paid")->assertRedirect();

        $this->assertSame(0, $vip2->fresh()->sold_count);
        $this->assertSame($initialVip2Quota, $vip2->fresh()->availableQuota());
        $this->assertSame(1, $vip1->fresh()->sold_count);
        $this->assertSame($initialVip1Quota - 1, $vip1->fresh()->availableQuota());
        $this->assertSame(2, $festival->fresh()->sold_count);

        // 6. When a Wali Murid buys FESTIVAL through public /e-ticket checkout (not KK claim), Festival quota IS consumed
        $parentUser = User::factory()->create(['role' => UserRole::BUYER]);
        $parentBuyer = Buyer::where('id', $family->buyer_id)->firstOrFail();
        $this->actingAs($parentUser)
            ->withSession(['buyer_portal_id' => $parentBuyer->id])
            ->post('/tickets/public/checkout', [
                'quantities' => [$festival->id => 1],
                'name' => $family->parent_name,
                'phone' => $parentBuyer->phone,
            ])->assertRedirect();

        $parentPublicPay = Payment::latest('id')->firstOrFail();
        $this->post("/payments/{$parentPublicPay->payment_code}/simulate-paid")->assertRedirect();

        $this->assertSame(3, $festival->fresh()->sold_count);
        $this->assertSame($initialFestivalQuota - 3, $festival->fresh()->availableQuota());
    }
}
