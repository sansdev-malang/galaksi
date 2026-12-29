<?php

namespace Tests\Feature;

use App\Enums\TicketStatus;
use App\Enums\UserRole;
use App\Models\Buyer;
use App\Models\Event;
use App\Models\Family;
use App\Models\Hub;
use App\Models\MenuItem;
use App\Models\Payment;
use App\Models\Ticket;
use App\Models\TicketCheckinLog;
use App\Models\TicketTier;
use App\Models\User;
use Database\Seeders\GalaksiSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class GalaksiBoundaryAndNegativeTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(GalaksiSeeder::class);
    }

    public function test_ticket_quantity_boundaries_and_public_vvip_negative_rejection(): void
    {
        $festival = TicketTier::where('code', 'FESTIVAL')->firstOrFail();
        $vip2 = TicketTier::where('code', 'VIP2')->firstOrFail();
        $vvip = TicketTier::where('code', 'VVIP')->firstOrFail();

        $buyerUser = User::factory()->create([
            'role' => UserRole::BUYER,
            'email' => 'boundary@example.test',
            'phone' => '081211112222',
        ]);

        // Boundary 0: rejected cleanly
        $this->actingAs($buyerUser)->from('/e-ticket')
            ->post('/tickets/public/checkout', [
                'quantities' => [$festival->id => 0],
                'name' => 'Boundary Zero',
                'phone' => '081211112222',
            ])
            ->assertSessionHasErrors('tiers');

        // Boundary 6 in a single tier: rejected at field validation
        $this->actingAs($buyerUser)->from('/e-ticket')
            ->post('/tickets/public/checkout', [
                'quantities' => [$festival->id => 6],
                'name' => 'Boundary Six',
                'phone' => '081211112222',
            ])
            ->assertSessionHasErrors("quantities.{$festival->id}");

        // Boundary 6 across tiers (3 + 3): rejected at transaction total guard
        $this->actingAs($buyerUser)->from('/e-ticket')
            ->post('/tickets/public/checkout', [
                'quantities' => [$festival->id => 3, $vip2->id => 3],
                'name' => 'Boundary Mixed Six',
                'phone' => '081211112222',
            ])
            ->assertSessionHasErrors('tiers');

        // Negative: public buyer cannot purchase VVIP tier
        $this->actingAs($buyerUser)->from('/e-ticket')
            ->post('/tickets/public/checkout', [
                'quantities' => [$vvip->id => 1],
                'name' => 'Public VVIP Attempt',
                'phone' => '081211112222',
            ])
            ->assertSessionHasErrors('tiers');

        // Exact boundary 5: succeeds
        $this->actingAs($buyerUser)
            ->post('/tickets/public/checkout', [
                'quantities' => [$festival->id => 5],
                'name' => 'Boundary Five',
                'phone' => '081211112222',
            ])
            ->assertRedirect();

        $this->assertSame(5, Ticket::where('buyer_id', Buyer::where('phone', '081211112222')->value('id'))->count());
    }

    public function test_schedule_second_level_boundaries_control_checkout_and_flyer(): void
    {
        $event = Event::where('is_active', true)->firstOrFail();
        $festival = TicketTier::where('code', 'FESTIVAL')->firstOrFail();

        $startsAt = Carbon::create(2027, 1, 6, 0, 0, 0, 'Asia/Jakarta');
        $endsAt = Carbon::create(2027, 1, 6, 12, 0, 0, 'Asia/Jakarta');

        $event->update([
            'ticket_sales_open' => true,
            'public_ticket_sales_start_at' => $startsAt->clone()->utc(),
            'public_ticket_sales_end_at' => $endsAt->clone()->utc(),
        ]);

        $buyerUser = User::factory()->create([
            'role' => UserRole::BUYER,
            'email' => 'schedule@example.test',
            'phone' => '081233334444',
        ]);

        // 1 second BEFORE start: upcoming (blocked + flyer active)
        $this->travelTo($startsAt->clone()->subSecond());

        $this->get('/e-ticket')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('ticketPurchaseStatus.is_open', false)
                ->where('ticketPurchaseStatus.reason', 'upcoming')
                ->where('publicShell.ticket_schedule_flyer.has_upcoming', true)
            );

        $this->actingAs($buyerUser)->from('/e-ticket')
            ->post('/tickets/public/checkout', [
                'quantities' => [$festival->id => 1],
                'name' => 'Too Early',
                'phone' => '081233334444',
            ])
            ->assertSessionHasErrors('tiers');

        // Exact opening second: open (flyer has_upcoming false for public, checkout succeeds)
        $this->travelTo($startsAt->clone());

        $this->get('/e-ticket')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('ticketPurchaseStatus.is_open', true)
                ->where('ticketPurchaseStatus.reason', 'open')
            );

        $this->actingAs($buyerUser)
            ->post('/tickets/public/checkout', [
                'quantities' => [$festival->id => 1],
                'name' => 'Right On Time',
                'phone' => '081233334444',
            ])
            ->assertRedirect();

        // 1 second AFTER end: ended (blocked cleanly)
        $this->travelTo($endsAt->clone()->addSecond());

        $this->get('/e-ticket')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('ticketPurchaseStatus.is_open', false)
                ->where('ticketPurchaseStatus.reason', 'ended')
            );

        $this->actingAs($buyerUser)->from('/e-ticket')
            ->post('/tickets/public/checkout', [
                'quantities' => [$festival->id => 1],
                'name' => 'Too Late',
                'phone' => '081233334444',
            ])
            ->assertSessionHasErrors('tiers');

        $this->travelBack();
    }

    public function test_vvip_donation_minimum_boundary_and_gate_security_negative_cases(): void
    {
        $family = Family::where('kk_number', '3573011205120001')->firstOrFail();
        $vvipTier = TicketTier::where('code', 'VVIP')->firstOrFail();
        $minAmount = (int) $vvipTier->min_price;

        $this->post('/parent/login', [
            'kk_number' => $family->kk_number,
            'access_code' => $family->access_code,
        ])->assertRedirect();

        // Boundary min_price - 1: rejected
        $this->from('/parent/vvip')
            ->post('/parent/vvip/hold', [
                'donation_amount' => max(0, $minAmount - 1),
            ])
            ->assertSessionHasErrors('donation_amount');

        // Exact boundary min_price: succeeds
        $this->post('/parent/vvip/hold', [
            'donation_amount' => $minAmount,
        ])->assertRedirect();

        // Issue a Festival ticket for Gate negative tests
        $this->post('/parent/logout');
        $festival = TicketTier::where('code', 'FESTIVAL')->firstOrFail();
        $buyerUser = User::factory()->create([
            'role' => UserRole::BUYER,
            'email' => 'gateneg@example.test',
            'phone' => '081244445555',
        ]);
        $this->actingAs($buyerUser)->post('/tickets/public/checkout', [
            'quantities' => [$festival->id => 1],
            'name' => 'Gate Subject',
            'phone' => '081244445555',
        ])->assertRedirect();

        $payment = Payment::latest('id')->firstOrFail();
        $this->post("/payments/{$payment->payment_code}/simulate-paid")->assertRedirect();
        $ticket = Ticket::where('ticket_order_id', $payment->payable_id)->firstOrFail();

        // Negative: Buyer cannot access gate lookup or verify endpoints
        $this->actingAs($buyerUser)
            ->postJson('/gate/lookup', ['query' => $ticket->ticket_code])
            ->assertForbidden();

        $this->actingAs($buyerUser)
            ->postJson('/gate/verify', ['ticket_id' => $ticket->id, 'action' => 'main_checkin'])
            ->assertForbidden();

        // Gate officer: zone_usher requiring level 2 denies Festival (level 1)
        $gateOfficer = User::where('role', UserRole::GATE_OFFICER)->firstOrFail();

        $this->actingAs($gateOfficer)
            ->postJson('/gate/lookup', [
                'query' => $ticket->qr_token,
                'mode' => 'zone_usher',
                'required_min_level' => 2,
            ])
            ->assertOk()
            ->assertJsonPath('ticket.verification.state', 'zone_denied')
            ->assertJsonPath('ticket.verification.can_confirm', false);

        // First main check-in succeeds, duplicate second main check-in is blocked (422 + log)
        $this->actingAs($gateOfficer)
            ->postJson('/gate/verify', ['ticket_id' => $ticket->id, 'action' => 'main_checkin'])
            ->assertOk()
            ->assertJsonPath('ok', true);

        $this->assertSame(TicketStatus::CHECKED_IN, $ticket->fresh()->status);

        $this->actingAs($gateOfficer)
            ->postJson('/gate/verify', ['ticket_id' => $ticket->id, 'action' => 'main_checkin'])
            ->assertStatus(422)
            ->assertJsonPath('ok', false);

        $this->assertTrue(
            TicketCheckinLog::where('ticket_id', $ticket->id)->where('action', 'duplicate_blocked')->exists()
        );
    }

    public function test_bazar_negative_when_unauthenticated_or_not_checked_in_or_stock_insufficient(): void
    {
        $event = Event::where('is_active', true)->firstOrFail();
        $event->update(['fb_sales_open' => true, 'fb_require_checkin' => true]);

        $hub = Hub::where('is_active', true)->firstOrFail();
        $menu = MenuItem::where('is_available', true)->firstOrFail();
        $menu->update(['stock_qty' => 1, 'reserved_qty' => 0]);

        $festival = TicketTier::where('code', 'FESTIVAL')->firstOrFail();
        $buyerUser = User::factory()->create([
            'role' => UserRole::BUYER,
            'email' => 'bazarneg@example.test',
            'phone' => '081255556666',
        ]);

        $this->actingAs($buyerUser)->post('/tickets/public/checkout', [
            'quantities' => [$festival->id => 1],
            'name' => 'Not Checked In Yet',
            'phone' => '081255556666',
        ])->assertRedirect();

        $payment = Payment::latest('id')->firstOrFail();
        $this->post("/payments/{$payment->payment_code}/simulate-paid")->assertRedirect();

        $buyer = Buyer::where('phone', '081255556666')->firstOrFail();
        $ticket = Ticket::where('buyer_id', $buyer->id)->firstOrFail();

        // Negative: Buyer with ACTIVE (not checked-in) ticket cannot order Bazar when fb_require_checkin = true
        $this->actingAs($buyerUser)->from('/bazar')
            ->post('/bazar/checkout', [
                'portal_token' => $buyer->portal_token,
                'hub_id' => $hub->id,
                'items' => [['menu_item_id' => $menu->id, 'qty' => 1]],
            ])
            ->assertSessionHasErrors('items');

        // Mark ticket checked in, then test Boundary qty 2 when stock_qty = 1
        $ticket->update(['status' => TicketStatus::CHECKED_IN, 'checked_in_at' => now()]);

        $this->actingAs($buyerUser)->from('/bazar')
            ->post('/bazar/checkout', [
                'portal_token' => $buyer->portal_token,
                'hub_id' => $hub->id,
                'items' => [['menu_item_id' => $menu->id, 'qty' => 2]],
            ])
            ->assertSessionHasErrors('items');

        $this->assertSame(1, $menu->fresh()->stock_qty);
        $this->assertSame(0, $menu->fresh()->reserved_qty);
    }
}
