<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\Buyer;
use App\Models\Event;
use App\Models\Family;
use App\Models\Hub;
use App\Models\OnlinePresence;
use App\Models\User;
use App\Services\Presence\OnlinePresenceService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

class AdminOnlineUsersTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(\Database\Seeders\GalaksiSeeder::class);
    }

    public function test_non_admin_cannot_access_online_users_monitoring(): void
    {
        $this->get('/admin/online-users')->assertRedirect('/login');

        $gateUser = User::where('role', UserRole::GATE_OFFICER->value)->firstOrFail();
        $this->actingAs($gateUser)->get('/admin/online-users')->assertStatus(403);
        $this->actingAs($gateUser)->getJson('/admin/online-users/feed')->assertStatus(403);

        $buyerUser = User::where('role', UserRole::BUYER->value)->firstOrFail();
        $this->actingAs($buyerUser)->get('/admin/online-users')->assertStatus(403);
    }

    public function test_superadmin_and_admin_can_view_online_users_including_staff_parent_and_buyer_portal(): void
    {
        $superAdmin = User::where('role', UserRole::SUPER_ADMIN->value)->firstOrFail();
        $admin = User::where('role', UserRole::ADMIN->value)->firstOrFail();
        $gate = User::where('role', UserRole::GATE_OFFICER->value)->firstOrFail();

        $event = Event::where('is_active', true)->firstOrFail();
        $hub = Hub::where('event_id', $event->id)->firstOrFail();
        $family = Family::where('event_id', $event->id)->firstOrFail();

        $buyer = Buyer::create([
            'name' => 'Pengunjung Portal Test',
            'phone' => '081234569999',
            'email' => 'portal-test@example.test',
            'portal_token' => 'BYR-PRESENCE-1',
            'default_hub_id' => $hub->id,
        ]);

        // 1. Gate officer opens /gate
        $this->actingAs($gate)->get('/gate')->assertOk();

        // Simulate separate visitor browser sessions
        auth()->logout();
        $this->flushSession();

        // 2. Direct parent session opens /parent/dashboard
        $this->withSession(['parent_family_id' => $family->id])
            ->get('/parent/dashboard')
            ->assertOk();

        $this->flushSession();

        // 3. Magic-link buyer opens /my/{token}
        $this->get('/my/' . $buyer->portal_token)->assertOk();
        $this->flushSession();

        // 4. Superadmin views /admin/online-users and fetches live feed
        $this->actingAs($superAdmin)->get('/admin/online-users')->assertOk();

        $feed = $this->actingAs($admin)
            ->getJson('/admin/online-users/feed')
            ->assertOk()
            ->json();

        $actorKeys = collect($feed['active_sessions'])->pluck('actor_key')->all();
        $this->assertContains('user:' . $gate->id, $actorKeys);
        $this->assertContains('family:' . $family->id, $actorKeys);
        $this->assertContains('buyer:' . $buyer->id, $actorKeys);
        $this->assertGreaterThanOrEqual(4, $feed['summary']['total_online']);

        // 5. Heartbeat ping updates last_seen_at while keeping path from payload
        Cache::flush();
        $this->actingAs($gate)
            ->post('/presence/ping', ['path' => '/gate'])
            ->assertNoContent();

        $gatePresence = OnlinePresence::where('actor_key', 'user:' . $gate->id)->firstOrFail();
        $this->assertSame('/gate', $gatePresence->current_path);
        $this->assertSame('Meja Gate Check-in', $gatePresence->page_label);

        // 6. Idle vs Offline thresholds
        $gatePresence->update(['last_seen_at' => now()->subMinutes(3)]);
        $idleSnapshot = app(OnlinePresenceService::class)->snapshot();
        $idleGate = collect($idleSnapshot['active_sessions'])->firstWhere('actor_key', 'user:' . $gate->id);
        $this->assertNotNull($idleGate);
        $this->assertSame('idle', $idleGate['status']);

        // 7. Logout immediately marks user offline
        $this->actingAs($gate)->post('/logout')->assertRedirect('/');

        $afterLogout = app(OnlinePresenceService::class)->snapshot();
        $this->assertNull(collect($afterLogout['active_sessions'])->firstWhere('actor_key', 'user:' . $gate->id));
        $this->assertNotNull(collect($afterLogout['recent_offline'])->firstWhere('actor_key', 'user:' . $gate->id));
    }
}
