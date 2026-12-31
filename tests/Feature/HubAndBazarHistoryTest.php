<?php

namespace Tests\Feature;

use App\Enums\FoodOrderStatus;
use App\Enums\UserRole;
use App\Models\Buyer;
use App\Models\Event;
use App\Models\FoodOrder;
use App\Models\FoodPaymentBatch;
use App\Models\Hub;
use App\Models\Tenant;
use App\Models\User;
use Database\Seeders\GalaksiSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class HubAndBazarHistoryTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_update_and_safely_delete_hubs(): void
    {
        $this->seed(GalaksiSeeder::class);

        $event = Event::firstOrFail();
        $admin = User::where('role', UserRole::SUPER_ADMIN)->firstOrFail();
        $buyer = Buyer::firstOrFail();
        $tenant = Tenant::where('event_id', $event->id)->firstOrFail();

        $unusedHub = Hub::create([
            'event_id' => $event->id,
            'code' => 'HUB-TEMP',
            'name' => 'Hub Sementara',
            'zone_note' => 'Lobby Utara',
            'is_active' => true,
        ]);

        // Update hub
        $this->actingAs($admin)
            ->post("/admin/hubs/{$unusedHub->id}/update", [
                'code' => 'HUB-NORTH',
                'name' => 'Hub Lobby Utara',
                'zone_note' => 'Dekat Pintu Masuk Utara',
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertDatabaseHas('hubs', [
            'id' => $unusedHub->id,
            'code' => 'HUB-NORTH',
            'name' => 'Hub Lobby Utara',
            'zone_note' => 'Dekat Pintu Masuk Utara',
        ]);

        // Delete unused hub succeeds
        $this->actingAs($admin)
            ->post("/admin/hubs/{$unusedHub->id}/delete")
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertDatabaseMissing('hubs', ['id' => $unusedHub->id]);

        // Hub referenced by a FoodOrder cannot be deleted
        $usedHub = Hub::create([
            'event_id' => $event->id,
            'code' => 'HUB-USED',
            'name' => 'Hub Aktif Order',
            'is_active' => true,
        ]);

        $batch = FoodPaymentBatch::create([
            'event_id' => $event->id,
            'buyer_id' => $buyer->id,
            'hub_id' => $usedHub->id,
            'batch_number' => 'FNB-HUB-01',
            'gross_amount' => 25000,
            'voucher_discount_amount' => 0,
            'runner_fee_amount' => 2000,
            'total_amount' => 27000,
            'status' => 'paid',
            'paid_at' => now(),
        ]);

        FoodOrder::create([
            'batch_id' => $batch->id,
            'event_id' => $event->id,
            'buyer_id' => $buyer->id,
            'tenant_id' => $tenant->id,
            'hub_id' => $usedHub->id,
            'order_number' => 'ORD-HUB-01',
            'pickup_pin' => '1234',
            'subtotal_amount' => 25000,
            'commission_percent_snapshot' => 10,
            'commission_amount' => 2500,
            'tenant_net_amount' => 22500,
            'status' => FoodOrderStatus::COMPLETED,
        ]);

        $this->actingAs($admin)
            ->post("/admin/hubs/{$usedHub->id}/delete")
            ->assertRedirect()
            ->assertSessionHas('error');

        $this->assertDatabaseHas('hubs', ['id' => $usedHub->id]);
    }

    public function test_bazar_recent_orders_reflects_database_and_clears_after_data_reset(): void
    {
        $this->seed(GalaksiSeeder::class);

        $event = Event::firstOrFail();
        $superAdmin = User::where('role', UserRole::SUPER_ADMIN)->firstOrFail();
        $buyer = Buyer::firstOrFail();
        $buyerUser = User::where('email', $buyer->email)->first() ?? User::factory()->create([
            'name' => $buyer->name,
            'email' => $buyer->email,
            'phone' => $buyer->phone,
            'role' => UserRole::BUYER,
        ]);
        $hub = Hub::where('event_id', $event->id)->firstOrFail();
        $tenant = Tenant::where('event_id', $event->id)->firstOrFail();

        $batch = FoodPaymentBatch::create([
            'event_id' => $event->id,
            'buyer_id' => $buyer->id,
            'hub_id' => $hub->id,
            'batch_number' => 'FNB-HIST-01',
            'gross_amount' => 35000,
            'voucher_discount_amount' => 0,
            'runner_fee_amount' => 2000,
            'total_amount' => 37000,
            'status' => 'paid',
            'paid_at' => now(),
        ]);

        FoodOrder::create([
            'batch_id' => $batch->id,
            'event_id' => $event->id,
            'buyer_id' => $buyer->id,
            'tenant_id' => $tenant->id,
            'hub_id' => $hub->id,
            'order_number' => 'ORD-HIST-01',
            'pickup_pin' => '5678',
            'subtotal_amount' => 35000,
            'commission_percent_snapshot' => 10,
            'commission_amount' => 3500,
            'tenant_net_amount' => 31500,
            'status' => FoodOrderStatus::PREPARING,
        ]);

        $this->actingAs($buyerUser)
            ->get('/bazar')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('bazar/Index')
                ->has('recentOrders', 1)
                ->where('recentOrders.0.id', 'ORD-HIST-01')
                ->where('recentOrders.0.status_label', FoodOrderStatus::PREPARING->label())
                ->where('recentOrders.0.total', 35000)
            );

        // Reset food orders via admin selective reset
        $this->actingAs($superAdmin)
            ->post('/admin/data-reset', [
                'targets' => ['food_orders'],
                'confirm_text' => 'RESET',
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->actingAs($buyerUser)
            ->get('/bazar')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('bazar/Index')
                ->has('recentOrders', 0)
            );
    }
}
