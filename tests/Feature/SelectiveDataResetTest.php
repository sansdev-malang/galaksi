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
use App\Models\FoodPaymentBatch;
use App\Models\Hub;
use App\Models\Payment;
use App\Models\PaymentTest;
use App\Models\Tenant;
use App\Models\Ticket;
use App\Models\TicketCheckinLog;
use App\Models\TicketOrder;
use App\Models\TicketTier;
use App\Models\TicketUpgrade;
use App\Models\User;
use App\Models\VvipSeat;
use Database\Seeders\GalaksiSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class SelectiveDataResetTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(GalaksiSeeder::class);
    }

    public function test_only_super_admin_can_access_data_reset_tab_and_endpoint(): void
    {
        $admin = User::where('role', UserRole::ADMIN)->firstOrFail();

        $this->actingAs($admin)->get('/admin?tab=data-reset')->assertForbidden();
        $this->actingAs($admin)
            ->post('/admin/data-reset', [
                'targets' => ['notification_logs'],
                'confirm_text' => 'RESET',
            ])
            ->assertForbidden();

        $this->actingAs($admin)
            ->post('/admin/reset-simulation-transactions', [
                'confirm_text' => 'RESET',
            ])
            ->assertForbidden();
    }

    public function test_selective_ticketing_and_unit_family_reset_preserves_payment_tests_and_other_units(): void
    {
        $superAdmin = User::where('role', UserRole::SUPER_ADMIN)->firstOrFail();
        $event = Event::where('is_active', true)->firstOrFail();
        $festival = TicketTier::where('event_id', $event->id)->where('level', 1)->firstOrFail();
        $vip2 = TicketTier::where('event_id', $event->id)->where('level', 2)->firstOrFail();
        $hub = Hub::where('event_id', $event->id)->where('is_active', true)->firstOrFail();

        // Create an isolated PaymentTest that must stay safe when resetting ticketing / bazar
        $paymentTest = PaymentTest::create([
            'test_code' => 'TST-261221-SAFE',
            'tester_name' => 'Bendahara',
            'mode' => 'winpay_production',
            'amount' => 1000,
            'status' => 'paid',
            'paid_at' => now(),
        ]);
        Payment::create([
            'payment_code' => $paymentTest->test_code,
            'payable_type' => PaymentTest::class,
            'payable_id' => $paymentTest->id,
            'gateway' => 'winpay',
            'method' => 'qris',
            'amount' => 1000,
            'status' => PaymentStatus::PAID,
            'paid_at' => now(),
        ]);

        // Create buyer, families (1 PAUD only, 1 cross-unit PAUD+SD), ticket, checkin, upgrade, seat, and voucher
        $buyerUser = User::factory()->create(['role' => UserRole::BUYER]);
        $buyer = Buyer::create([
            'name' => $buyerUser->name,
            'email' => $buyerUser->email,
            'phone' => '081234560099',
            'portal_token' => 'BYR-'.strtoupper(Str::random(8)),
            'default_hub_id' => $hub->id,
        ]);

        $paudOnlyFamily = Family::create([
            'event_id' => $event->id,
            'kk_number' => '3573011111111111',
            'access_code' => 'KK-PAUDONLY',
            'parent_name' => 'Wali PAUD',
            'children' => [
                ['name' => 'Anak PAUD Saja', 'unit' => 'PAUD', 'class_name' => 'KB A1', 'nis' => '9001', 'birth_date' => '2022-01-01'],
            ],
            'max_free_tickets' => 2,
            'claimed_count' => 1,
            'is_active' => true,
        ]);

        $crossUnitFamily = Family::create([
            'event_id' => $event->id,
            'kk_number' => '3573022222222222',
            'access_code' => 'KK-CROSS01',
            'parent_name' => 'Wali Lintas Unit',
            'children' => [
                ['name' => 'Adik PAUD', 'unit' => 'PAUD', 'class_name' => 'TK A1', 'nis' => '9002', 'birth_date' => '2021-02-02'],
                ['name' => 'Kakak SD', 'unit' => 'SD', 'class_name' => '3A', 'nis' => '9003', 'birth_date' => '2017-03-03'],
            ],
            'max_free_tickets' => 2,
            'claimed_count' => 2,
            'is_active' => true,
        ]);

        $paudOnlyFamily->users()->attach($buyerUser->id, ['relationship_label' => 'Ayah']);
        $crossUnitFamily->users()->attach($buyerUser->id, ['relationship_label' => 'Ayah']);

        $paidOrder = TicketOrder::create([
            'event_id' => $event->id,
            'buyer_id' => $buyer->id,
            'family_id' => $crossUnitFamily->id,
            'order_number' => 'TKT-RESET-001',
            'channel' => 'kk_free',
            'total_amount' => 0,
            'status' => 'paid',
            'paid_at' => now(),
        ]);

        $ticket = Ticket::create([
            'event_id' => $event->id,
            'ticket_order_id' => $paidOrder->id,
            'buyer_id' => $buyer->id,
            'family_id' => $crossUnitFamily->id,
            'initial_tier_id' => $festival->id,
            'current_tier_id' => $vip2->id,
            'ticket_code' => 'GLK-RST01',
            'qr_token' => bin2hex(random_bytes(16)),
            'holder_name' => 'Wali Lintas Unit',
            'channel' => 'kk_free',
            'initial_paid_amount' => 0,
            'total_paid_amount' => 75000,
            'status' => TicketStatus::CHECKED_IN,
            'checked_in_at' => now(),
            'upgraded_at' => now(),
        ]);

        TicketCheckinLog::create([
            'ticket_id' => $ticket->id,
            'tier_id_at_scan' => $vip2->id,
            'action' => 'check_in',
            'wristband_color_given' => 'Biru Safir',
            'scanned_at' => now(),
        ]);

        TicketUpgrade::create([
            'ticket_id' => $ticket->id,
            'from_tier_id' => $festival->id,
            'to_tier_id' => $vip2->id,
            'upgrade_number' => 'UPG-RST-001',
            'base_diff_amount' => 75000,
            'total_amount' => 75000,
            'status' => 'paid',
            'paid_at' => now(),
            'fulfilled_at' => now(),
        ]);

        $vip2->update(['sold_count' => 1]);

        $voucher = BazarVoucher::create([
            'event_id' => $event->id,
            'buyer_id' => $buyer->id,
            'ticket_id' => $ticket->id,
            'code' => 'VCR-'.strtoupper(Str::random(6)),
            'amount' => 25000,
            'status' => 'used',
            'used_at' => now(),
        ]);

        $batch = FoodPaymentBatch::create([
            'event_id' => $event->id,
            'buyer_id' => $buyer->id,
            'hub_id' => $hub->id,
            'batch_number' => 'FNB-RST-01',
            'gross_amount' => 25000,
            'voucher_discount_amount' => 25000,
            'voucher_id' => $voucher->id,
            'runner_fee_amount' => 0,
            'total_amount' => 0,
            'status' => 'paid',
            'paid_at' => now(),
        ]);
        FoodOrder::create([
            'batch_id' => $batch->id,
            'event_id' => $event->id,
            'buyer_id' => $buyer->id,
            'tenant_id' => Tenant::where('event_id', $event->id)->firstOrFail()->id,
            'hub_id' => $hub->id,
            'order_number' => 'ORD-RST-01',
            'pickup_pin' => '1234',
            'subtotal_amount' => 25000,
            'commission_percent_snapshot' => 20,
            'commission_amount' => 5000,
            'tenant_net_amount' => 20000,
            'status' => FoodOrderStatus::COMPLETED,
        ]);

        // 1. Reset check-in gate & upgrade history only (ticket stays active on initial Festival tier)
        $this->actingAs($superAdmin)
            ->post('/admin/data-reset', [
                'targets' => ['ticket_checkins', 'ticket_upgrades', 'bazar_vouchers_reset'],
                'confirm_text' => 'RESET',
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertSame(TicketStatus::ACTIVE, $ticket->fresh()->status);
        $this->assertSame($festival->id, $ticket->fresh()->current_tier_id);
        $this->assertSame(0, TicketCheckinLog::count());
        $this->assertSame(0, TicketUpgrade::count());
        $this->assertSame('active', $voucher->fresh()->status);
        $this->assertSame(1, $festival->fresh()->sold_count);
        $this->assertSame(0, $vip2->fresh()->sold_count);

        // 2. Reset Family data specifically for unit PAUD only -> PAUD-only family deleted, SD child in cross-unit stays
        $this->actingAs($superAdmin)
            ->post('/admin/data-reset', [
                'targets' => ['family_records'],
                'family_units' => ['PAUD'],
                'confirm_text' => 'RESET',
            ])
            ->assertRedirect();

        $this->assertDatabaseMissing('families', ['id' => $paudOnlyFamily->id]);
        $this->assertDatabaseHas('families', ['id' => $crossUnitFamily->id]);
        $remainingChildren = $crossUnitFamily->fresh()->children;
        $this->assertCount(1, $remainingChildren);
        $this->assertSame('SD', $remainingChildren[0]['unit']);

        // 3. Reset all ticketing & food orders while leaving PaymentTest intact
        $seat = VvipSeat::where('event_id', $event->id)->firstOrFail();
        $seat->update(['status' => 'HELD', 'held_until' => now()->addMinutes(10)]);

        $this->actingAs($superAdmin)
            ->post('/admin/data-reset', [
                'targets' => ['tickets_all', 'food_orders'],
                'confirm_text' => 'RESET',
            ])
            ->assertRedirect();

        $this->assertSame(0, TicketOrder::count());
        $this->assertSame(0, Ticket::count());
        $this->assertSame(0, FoodOrder::count());
        $this->assertSame(0, FoodPaymentBatch::count());
        $this->assertSame('AVAILABLE', $seat->fresh()->status);
        $this->assertSame(0, (int) $festival->fresh()->sold_count);
        $this->assertSame(0, (int) $crossUnitFamily->fresh()->claimed_count);

        // PaymentTest remains untouched until explicitly selected
        $this->assertDatabaseHas('payment_tests', ['id' => $paymentTest->id, 'test_code' => 'TST-261221-SAFE']);

        // 4. Deleting buyer accounts keeps admins & superadmin safe
        $this->actingAs($superAdmin)
            ->post('/admin/data-reset', [
                'targets' => ['buyer_accounts'],
                'confirm_text' => 'RESET',
            ])
            ->assertRedirect();

        $this->assertDatabaseMissing('users', ['id' => $buyerUser->id]);
        $this->assertDatabaseHas('users', ['id' => $superAdmin->id]);
        $this->assertSame(1, User::where('role', UserRole::SUPER_ADMIN)->count());
    }
}
