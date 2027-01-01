<?php

namespace Tests\Feature;

use App\Enums\TicketStatus;
use App\Enums\UserRole;
use App\Events\GateCheckInUpdated;
use App\Models\Buyer;
use App\Models\Event;
use App\Models\Ticket;
use App\Models\TicketCheckinLog;
use App\Models\TicketOrder;
use App\Models\TicketTier;
use App\Models\User;
use Database\Seeders\GalaksiSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event as EventFacade;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class TierGateAndOpenGateTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_update_tier_gate_and_open_gate_and_propagate_to_portal_and_eticket(): void
    {
        $this->seed(GalaksiSeeder::class);

        $event = Event::firstOrFail();
        $admin = User::where('role', UserRole::SUPER_ADMIN)->firstOrFail();
        $vip1 = TicketTier::where('event_id', $event->id)->where('code', 'VIP1')->firstOrFail();
        $buyer = Buyer::firstOrFail();

        $this->actingAs($admin)
            ->post("/admin/tiers/{$vip1->id}", [
                'name' => $vip1->name,
                'price' => $vip1->price,
                'kk_upgrade_price' => $vip1->kk_upgrade_price,
                'public_price' => $vip1->public_price,
                'min_price' => $vip1->min_price,
                'quota' => $vip1->quota,
                'default_hub_id' => $vip1->default_hub_id,
                'wristband_color' => $vip1->wristband_color,
                'wristband_label' => $vip1->wristband_label,
                'ticket_type_label' => $vip1->ticket_type_label,
                'gate_label' => 'Pintu VIP Timur Baru',
                'open_gate_label' => '06.45 WIB',
                'zone_label' => $vip1->zone_label,
                'benefits' => $vip1->benefits ?? [],
                'allow_checkin_upgrade' => $vip1->allow_checkin_upgrade,
                'is_public_purchasable' => $vip1->is_public_purchasable,
                'is_active' => $vip1->is_active,
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertDatabaseHas('ticket_tiers', [
            'id' => $vip1->id,
            'gate_label' => 'Pintu VIP Timur Baru',
            'open_gate_label' => '06.45 WIB',
        ]);

        $order = TicketOrder::create([
            'event_id' => $event->id,
            'buyer_id' => $buyer->id,
            'order_number' => 'TKT-GATE-001',
            'channel' => 'public',
            'total_amount' => 125000,
            'status' => 'paid',
            'paid_at' => now(),
        ]);

        Ticket::create([
            'event_id' => $event->id,
            'ticket_order_id' => $order->id,
            'buyer_id' => $buyer->id,
            'initial_tier_id' => $vip1->id,
            'current_tier_id' => $vip1->id,
            'ticket_code' => 'GLK-GATE01',
            'qr_token' => bin2hex(random_bytes(16)),
            'holder_name' => $buyer->name,
            'holder_phone' => $buyer->phone,
            'channel' => 'public',
            'initial_paid_amount' => 125000,
            'total_paid_amount' => 125000,
            'status' => TicketStatus::ACTIVE,
        ]);

        $this->withSession(['buyer_portal_id' => $buyer->id])
            ->get("/my/{$buyer->portal_token}")
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('buyer/Portal')
                ->where('tickets.0.current_tier.gate_label', 'Pintu VIP Timur Baru')
                ->where('tickets.0.current_tier.open_gate_label', '06.45 WIB')
            );

        $this->withSession(['buyer_portal_id' => $buyer->id])
            ->get('/e-ticket')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('tickets/ETicket')
                ->where('myTickets.0.gateLabel', 'Pintu VIP Timur Baru · 06.45 WIB')
                ->where('myTickets.0.openGateLabel', '06.45 WIB')
            );
    }

    public function test_eticket_checkout_charges_parent_price_for_parent_and_public_price_for_general_visitor(): void
    {
        $this->seed(GalaksiSeeder::class);

        $event = Event::firstOrFail();
        $festival = TicketTier::where('event_id', $event->id)->where('code', 'FESTIVAL')->firstOrFail();
        $vip2 = TicketTier::where('event_id', $event->id)->where('code', 'VIP2')->firstOrFail();
        $vip1 = TicketTier::where('event_id', $event->id)->where('code', 'VIP1')->firstOrFail();

        // Ensure clear difference between kk_upgrade_price and public_price
        $vip2->update(['kk_upgrade_price' => 75000, 'public_price' => 100000]);
        $vip1->update(['kk_upgrade_price' => 100000, 'public_price' => 150000]);
        $festival->update(['kk_upgrade_price' => 0, 'public_price' => 25000, 'price' => 25000]);

        $family = \App\Models\Family::where('event_id', $event->id)->firstOrFail();
        $parentUser = User::factory()->create([
            'role' => UserRole::BUYER,
            'buyer_account_type' => 'parent',
            'phone' => '081277770001',
        ]);
        $family->users()->attach($parentUser->id, ['relationship_label' => 'Ayah']);

        // Parent /e-ticket render receives parent session state and parent tariff
        $this->actingAs($parentUser)
            ->get('/e-ticket')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('tickets/ETicket')
                ->where('isParentLoggedIn', true)
            );

        // Parent checkout charges kk_upgrade_price for VIP2 + VIP1 and public_price for paid FESTIVAL
        $this->actingAs($parentUser)
            ->post('/tickets/public/checkout', [
                'quantities' => [
                    $vip2->id => 1,
                    $vip1->id => 1,
                    $festival->id => 1,
                ],
                'name' => $parentUser->name,
                'phone' => $parentUser->phone,
                'email' => $parentUser->email,
            ])
            ->assertRedirect();

        $parentOrder = TicketOrder::latest('id')->firstOrFail();
        $this->assertSame(75000 + 100000 + 25000, (int) $parentOrder->total_amount);

        // General visitor in a separate session ordering the same tiers is charged full public_price
        $this->flushSession();
        $generalUser = User::factory()->create([
            'role' => UserRole::BUYER,
            'buyer_account_type' => 'general',
            'phone' => '081277770002',
        ]);

        $this->actingAs($generalUser)
            ->post('/tickets/public/checkout', [
                'quantities' => [
                    $vip2->id => 1,
                    $vip1->id => 1,
                    $festival->id => 1,
                ],
                'name' => $generalUser->name,
                'phone' => $generalUser->phone,
                'email' => $generalUser->email,
            ])
            ->assertRedirect();

        $generalOrder = TicketOrder::latest('id')->firstOrFail();
        $this->assertSame(100000 + 150000 + 25000, (int) $generalOrder->total_amount);
    }

    public function test_multi_officer_gate_checkin_prevents_duplicates_broadcasts_realtime_and_counts_free_kk_tickets(): void
    {
        $this->seed(GalaksiSeeder::class);

        $event = Event::firstOrFail();
        $festival = TicketTier::where('event_id', $event->id)->where('code', 'FESTIVAL')->firstOrFail();
        $family = \App\Models\Family::where('event_id', $event->id)->firstOrFail();
        $buyer = Buyer::firstOrFail();

        $officer1 = User::factory()->create(['role' => UserRole::GATE_OFFICER, 'name' => 'Petugas Gate 1', 'is_active' => true]);
        $officer2 = User::factory()->create(['role' => UserRole::GATE_OFFICER, 'name' => 'Petugas Gate 2', 'is_active' => true]);

        // Redeem 2 free KK Festival tickets (does not increment tier sold_count, yet must count in gate denominator)
        $this->post('/parent/login', [
            'kk_number' => $family->kk_number,
            'access_code' => $family->access_code,
        ])->assertRedirect();

        $this->post('/parent/redeem-festival', [
            'slots' => ['FESTIVAL', 'FESTIVAL'],
        ])->assertRedirect();

        $freeTicket = Ticket::where('family_id', $family->id)->firstOrFail();

        // Check gate index before check-in -> Festival denominator shows 2 valid tickets (not 0)
        $this->actingAs($officer1)
            ->get('/gate')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('gate/Receptionist')
                ->where('tiers.0.code', 'FESTIVAL')
                ->where('tiers.0.sold_count', 2)
                ->where('tiers.0.checked_in_count', 0)
            );

        EventFacade::fake([GateCheckInUpdated::class]);

        // Officer 1 confirms check-in -> succeeds & broadcasts GateCheckInUpdated
        $this->actingAs($officer1)
            ->postJson('/gate/verify', [
                'ticket_id' => $freeTicket->id,
                'action' => 'main_checkin',
                'gate_label' => 'Gate 1',
            ])
            ->assertOk()
            ->assertJson(['ok' => true]);

        EventFacade::assertDispatched(GateCheckInUpdated::class, fn (GateCheckInUpdated $e) => $e->ticketId === $freeTicket->id
            && $e->action === 'main_checkin'
            && $e->actorId === $officer1->id
        );

        // Officer 2 scanning same ticket immediately afterwards is blocked (422) and logged as duplicate_blocked
        $this->actingAs($officer2)
            ->postJson('/gate/verify', [
                'ticket_id' => $freeTicket->id,
                'action' => 'main_checkin',
                'gate_label' => 'Gate 2',
            ])
            ->assertStatus(422)
            ->assertJson(['ok' => false]);

        $this->assertDatabaseHas('ticket_checkin_logs', [
            'ticket_id' => $freeTicket->id,
            'action' => 'duplicate_blocked',
            'gate_label' => 'Gate 2',
            'scanned_by' => $officer2->id,
        ]);

        // Check gate index after check-in -> 1 / 2 (not 1 / 0) and 1 remaining in queue
        $this->actingAs($officer2)
            ->get('/gate')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('gate/Receptionist')
                ->where('tiers.0.sold_count', 2)
                ->where('tiers.0.checked_in_count', 1)
                ->has('readyTickets', 1)
            );
    }
}
