<?php

namespace Tests\Feature;

use App\Enums\FoodOrderStatus;
use App\Enums\TicketStatus;
use App\Enums\UserRole;
use App\Events\FoodOrderUpdated;
use App\Events\PaymentConfirmed;
use App\Events\TicketUpgraded;
use App\Models\Buyer;
use App\Models\FoodOrder;
use App\Models\Hub;
use App\Models\MenuItem;
use App\Models\NotificationLog;
use App\Models\Payment;
use App\Models\PushSubscription;
use App\Models\Tenant;
use App\Models\Ticket;
use App\Models\TicketTier;
use App\Models\TicketUpgrade;
use App\Models\User;
use App\Services\Notification\FonnteWhatsappService;
use Database\Seeders\GalaksiSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class GalaksiNotificationAndRealtimeTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(GalaksiSeeder::class);
    }

    public function test_push_subscription_endpoint_requires_identity_and_persists_keys(): void
    {
        $this->postJson('/push/subscribe', [
            'endpoint' => 'https://fcm.googleapis.com/fcm/send/guest-endpoint',
        ])->assertStatus(401);

        $buyer = Buyer::create([
            'name' => 'Pembeli Push',
            'phone' => '081234500001',
            'portal_token' => bin2hex(random_bytes(16)),
        ]);

        $this->postJson('/push/subscribe', [
            'endpoint' => 'https://fcm.googleapis.com/fcm/send/buyer-endpoint-1',
            'public_key' => 'BTestPublicKey123',
            'auth_token' => 'TestAuthToken123',
            'content_encoding' => 'aes128gcm',
            'portal_token' => $buyer->portal_token,
        ])->assertOk()->assertJson(['ok' => true]);

        $this->assertDatabaseHas('push_subscriptions', [
            'subscribable_type' => Buyer::class,
            'subscribable_id' => $buyer->id,
            'endpoint' => 'https://fcm.googleapis.com/fcm/send/buyer-endpoint-1',
            'content_encoding' => 'aes128gcm',
        ]);

        $tenantUser = User::where('email', 'tenant1@galaksi.test')->firstOrFail();
        $this->actingAs($tenantUser)
            ->postJson('/push/subscribe', [
                'endpoint' => 'https://fcm.googleapis.com/fcm/send/tenant-endpoint-1',
                'public_key' => 'BTenantKey',
                'auth_token' => 'TenantAuth',
            ])
            ->assertOk()
            ->assertJson(['ok' => true]);

        $this->assertSame(2, PushSubscription::count());
    }

    public function test_fonnte_service_formats_number_and_sends_when_enabled(): void
    {
        Http::fake([
            'https://api.fonnte.com/send' => Http::response(['status' => true], 200),
        ]);

        config()->set('services.fonnte.driver', 'fonnte');
        config()->set('services.fonnte.token', 'test-fonnte-token');

        $buyer = Buyer::create([
            'name' => 'Ibu Amina',
            'phone' => '081234567899',
            'portal_token' => bin2hex(random_bytes(16)),
        ]);

        app(FonnteWhatsappService::class)->send(
            '0812-3456-7899',
            'Halo GALAKSI',
            'ticket_order.paid',
            $buyer
        );

        Http::assertSent(function ($request) {
            return $request->url() === 'https://api.fonnte.com/send'
                && $request->hasHeader('Authorization', 'test-fonnte-token')
                && $request['target'] === '6281234567899'
                && $request['message'] === 'Halo GALAKSI';
        });

        $this->assertDatabaseHas('notification_logs', [
            'channel' => 'fonnte',
            'event_key' => 'ticket_order.paid',
            'target' => '6281234567899',
            'status' => 'sent',
        ]);
    }

    public function test_ticket_and_food_order_workflows_log_webpush_and_whatsapp_notifications(): void
    {
        $hub = Hub::where('is_active', true)->firstOrFail();
        $tenant = Tenant::where('code', 'TNT-01')->firstOrFail();
        $tenantUser = User::findOrFail($tenant->user_id);
        $runnerUser = User::where('email', 'runner1@galaksi.test')->firstOrFail();
        $menu = MenuItem::where('tenant_id', $tenant->id)->firstOrFail();

        PushSubscription::create([
            'subscribable_type' => User::class,
            'subscribable_id' => $tenantUser->id,
            'endpoint' => 'https://fcm.googleapis.com/fcm/send/tenant-sub',
            'content_encoding' => 'aes128gcm',
        ]);
        PushSubscription::create([
            'subscribable_type' => User::class,
            'subscribable_id' => $runnerUser->id,
            'endpoint' => 'https://fcm.googleapis.com/fcm/send/runner-sub',
            'content_encoding' => 'aes128gcm',
        ]);

        // Ticket checkout + payment logs buyer WhatsApp ticket notification
        $buyerUser = User::factory()->create([
            'role' => UserRole::BUYER,
            'phone' => '081288887777',
            'email' => 'notifbuyer@galaksi.test',
        ]);
        $vip2 = TicketTier::where('code', 'VIP2')->firstOrFail();
        $this->actingAs($buyerUser)->post('/tickets/public/checkout', [
            'quantities' => [$vip2->id => 1],
            'name' => 'Notif Buyer',
            'phone' => '081288887777',
        ]);
        $ticketPayment = Payment::latest('id')->firstOrFail();
        $this->post("/payments/{$ticketPayment->payment_code}/simulate-paid");

        $this->assertDatabaseHas('notification_logs', [
            'channel' => 'fonnte',
            'event_key' => 'ticket_order.paid',
            'target' => '6281288887777',
        ]);

        $buyer = Buyer::where('phone', '081288887777')->firstOrFail();
        Ticket::where('buyer_id', $buyer->id)->update([
            'status' => TicketStatus::CHECKED_IN,
            'checked_in_at' => now(),
        ]);
        PushSubscription::create([
            'subscribable_type' => Buyer::class,
            'subscribable_id' => $buyer->id,
            'endpoint' => 'https://fcm.googleapis.com/fcm/send/buyer-sub',
            'content_encoding' => 'aes128gcm',
        ]);

        // Food order checkout -> paid -> tenant -> runner -> arrived at hub
        $checkoutRes = $this->post('/bazar/checkout', [
            'portal_token' => $buyer->portal_token,
            'hub_id' => $hub->id,
            'items' => [['menu_item_id' => $menu->id, 'qty' => 1]],
        ]);
        $checkoutRes->assertSessionHasNoErrors();
        $foodPayment = Payment::latest('id')->firstOrFail();
        $this->assertNotSame($ticketPayment->id, $foodPayment->id);
        $checkoutRes->assertRedirect(route('payments.show', $foodPayment->payment_code));

        $this->post("/payments/{$foodPayment->payment_code}/simulate-paid")
            ->assertRedirect();

        $order = FoodOrder::latest('id')->firstOrFail();
        $this->assertSame(FoodOrderStatus::WAITING_TENANT, $order->status);

        $this->actingAs($tenantUser)->post("/tenant/orders/{$order->id}/confirm")->assertSessionHasNoErrors();
        $this->actingAs($tenantUser)->post("/tenant/orders/{$order->id}/ready")->assertSessionHasNoErrors();
        $this->actingAs($runnerUser)->post("/runner/orders/{$order->id}/claim")->assertSessionHasNoErrors();
        $this->actingAs($runnerUser)->post("/runner/orders/{$order->id}/arrive")->assertSessionHasNoErrors();

        $this->assertGreaterThan(0, NotificationLog::where('channel', 'webpush')->where('event_key', 'food_order.waiting_tenant')->count());
        $this->assertGreaterThan(0, NotificationLog::where('channel', 'webpush')->where('event_key', 'food_order.ready_for_pickup')->count());
        $this->assertGreaterThan(0, NotificationLog::where('channel', 'webpush')->where('event_key', 'food_order.arrived_at_hub')->count());
        $this->assertGreaterThan(0, NotificationLog::where('channel', 'fonnte')->where('event_key', 'food_order.arrived_at_hub')->count());

        // Verify broadcast channel structure & redaction of sensitive pickup_pin
        $foodEvent = new FoodOrderUpdated($order->fresh());
        $foodChannels = collect($foodEvent->broadcastOn())->map->name->all();
        $this->assertContains("private-tenant.{$tenant->id}", $foodChannels);
        $this->assertContains("private-runners.event.{$order->event_id}", $foodChannels);
        $this->assertContains("private-admin.event.{$order->event_id}", $foodChannels);
        $this->assertContains("buyer.{$buyer->portal_token}", $foodChannels);
        $this->assertArrayNotHasKey('pickup_pin', $foodEvent->broadcastWith());

        $paymentChannels = collect((new PaymentConfirmed($ticketPayment))->broadcastOn())->map->name->all();
        $this->assertSame(["payment.{$ticketPayment->payment_code}"], $paymentChannels);

        $ticket = Ticket::where('buyer_id', $buyer->id)->firstOrFail();
        $upgrade = new TicketUpgrade(['ticket_id' => $ticket->id]);
        $ticketChannels = collect((new TicketUpgraded($ticket, $upgrade))->broadcastOn())->map->name->all();
        $this->assertSame(["buyer.{$buyer->portal_token}"], $ticketChannels);
    }
}
