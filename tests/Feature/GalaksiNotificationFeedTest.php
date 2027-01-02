<?php

namespace Tests\Feature;

use App\Enums\FoodOrderStatus;
use App\Models\Buyer;
use App\Models\Event;
use App\Models\FoodOrder;
use App\Models\FoodPaymentBatch;
use App\Models\Hub;
use App\Models\NotificationLog;
use App\Models\Tenant;
use App\Models\TicketOrder;
use App\Models\User;
use Database\Seeders\GalaksiSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class GalaksiNotificationFeedTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(GalaksiSeeder::class);
    }

    public function test_unauthenticated_visitor_cannot_fetch_notification_feed(): void
    {
        $this->getJson('/notifications/feed')->assertStatus(401);
    }

    public function test_buyer_sees_deduplicated_notifications_and_never_other_buyers_logs(): void
    {
        $event = Event::where('is_active', true)->firstOrFail();
        $hub = Hub::where('event_id', $event->id)->firstOrFail();
        $tenant = Tenant::where('event_id', $event->id)->firstOrFail();

        $buyer1 = Buyer::create([
            'name' => 'Pembeli Satu',
            'phone' => '081234560001',
            'email' => 'satu@example.test',
            'portal_token' => 'BYR-NOTIF-1',
            'default_hub_id' => $hub->id,
        ]);

        $buyer2 = Buyer::create([
            'name' => 'Pembeli Dua',
            'phone' => '081234560002',
            'email' => 'dua@example.test',
            'portal_token' => 'BYR-NOTIF-2',
            'default_hub_id' => $hub->id,
        ]);

        // Duplicate fonnte + webpush logs for same order should collapse to webpush entry
        NotificationLog::create([
            'recipient_type' => Buyer::class,
            'recipient_id' => $buyer1->id,
            'channel' => 'fonnte',
            'event_key' => 'food_order.arrived_at_hub',
            'target' => '6281234560001',
            'payload' => [
                'message' => 'Pesanan ORD-001 tiba di Hub.',
                'meta' => ['order_id' => 999],
            ],
            'status' => 'sent',
            'sent_at' => now()->subMinute(),
        ]);

        NotificationLog::create([
            'recipient_type' => Buyer::class,
            'recipient_id' => $buyer1->id,
            'channel' => 'webpush',
            'event_key' => 'food_order.arrived_at_hub',
            'target' => 'https://push.example/sub1',
            'payload' => [
                'title' => 'Pesanan ORD-001 Tiba di Hub Utama',
                'body' => 'PIN Ambil: 4321. Silakan ambil pesanan.',
                'url' => "/my/{$buyer1->portal_token}?tab=orders",
                'meta' => ['order_id' => 999],
            ],
            'status' => 'sent',
            'sent_at' => now()->subMinute(),
        ]);

        // Secret reset log must never appear in feed
        NotificationLog::create([
            'recipient_type' => Buyer::class,
            'recipient_id' => $buyer1->id,
            'channel' => 'fonnte',
            'event_key' => 'password.reset',
            'target' => '6281234560001',
            'payload' => ['message' => 'Reset link secret token'],
            'status' => 'sent',
            'sent_at' => now(),
        ]);

        // Other buyer log must remain invisible
        NotificationLog::create([
            'recipient_type' => Buyer::class,
            'recipient_id' => $buyer2->id,
            'channel' => 'webpush',
            'event_key' => 'ticket_order.paid',
            'target' => 'https://push.example/sub2',
            'payload' => [
                'title' => 'Rahasia Pembeli Dua',
                'body' => 'Jangan tampil di Pembeli Satu',
                'url' => "/my/{$buyer2->portal_token}",
            ],
            'status' => 'sent',
            'sent_at' => now(),
        ]);

        // Active ticket & bazar status not yet in logs are also surfaced
        TicketOrder::create([
            'event_id' => $event->id,
            'buyer_id' => $buyer1->id,
            'order_number' => 'TKT-NOTIF-1',
            'channel' => 'kk_claim',
            'total_amount' => 0,
            'status' => 'paid',
            'paid_at' => now()->subMinutes(5),
        ]);

        $batch = FoodPaymentBatch::create([
            'event_id' => $event->id,
            'buyer_id' => $buyer1->id,
            'hub_id' => $hub->id,
            'batch_number' => 'FBT-NOTIF-1',
            'total_amount' => 25000,
            'status' => 'paid',
            'paid_at' => now()->subMinutes(2),
        ]);

        FoodOrder::create([
            'batch_id' => $batch->id,
            'event_id' => $event->id,
            'buyer_id' => $buyer1->id,
            'tenant_id' => $tenant->id,
            'hub_id' => $hub->id,
            'order_number' => 'ORD-LIVE-2',
            'pickup_pin' => '7788',
            'subtotal_amount' => 25000,
            'commission_amount' => 2500,
            'tenant_net_amount' => 22500,
            'status' => FoodOrderStatus::PREPARING,
        ]);

        $res = $this->withSession(['buyer_portal_id' => $buyer1->id])
            ->getJson('/notifications/feed')
            ->assertOk();

        $items = collect($res->json('items'));
        $titles = $items->pluck('title')->all();

        $this->assertCount(1, $items->where('title', 'Pesanan ORD-001 Tiba di Hub Utama'));
        $this->assertContains('Klaim e-Ticket TKT-NOTIF-1 Aktif', $titles);
        $this->assertContains('Bazar ORD-LIVE-2: Sedang Disiapkan Tenant', $titles);
        $this->assertNotContains('Rahasia Pembeli Dua', $titles);
        $this->assertFalse($items->contains(fn ($it) => str_contains((string) $it['body'], 'Reset link')));

        // User auth also works
        $user = User::factory()->create(['email' => 'satu@example.test', 'phone' => '081234560001']);
        $this->actingAs($user)
            ->getJson('/notifications/feed')
            ->assertOk()
            ->assertJsonPath('items.0.category', fn ($cat) => in_array($cat, ['ticket', 'bazar', 'system'], true));
    }
}
