<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AuthenticationTest extends TestCase
{
    use RefreshDatabase;

    public function test_login_screen_can_be_rendered()
    {
        $response = $this->get('/login');

        $response->assertStatus(200);
    }

    public function test_role_selector_page_and_role_specific_login_pages_render_and_redirect_properly()
    {
        $this->seed(\Database\Seeders\GalaksiSeeder::class);

        $this->get('/masuk')
            ->assertOk()
            ->assertInertia(fn ($page) => $page->component('auth/RoleSelect'));

        foreach (['admin', 'tenant', 'runner', 'gate', 'hub'] as $roleKey) {
            $this->get("/login?role={$roleKey}")
                ->assertOk()
                ->assertInertia(fn ($page) => $page
                    ->component('auth/Login')
                    ->where('roleKey', $roleKey)
                );
        }

        $tenant = User::factory()->create(['name' => 'Kasir Kopi', 'role' => \App\Enums\UserRole::TENANT]);
        $this->post('/login', [
            'email' => $tenant->email,
            'password' => 'password',
            'intended_role' => 'tenant',
        ])->assertRedirect(route('tenant.index', absolute: false));

        $this->actingAs($tenant)
            ->get('/')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('auth.user.name', 'Kasir Kopi')
                ->where('auth.user.role_label', 'Tenant F&B')
            );
    }

    public function test_users_can_authenticate_using_the_login_screen()
    {
        $user = User::factory()->create(['phone' => '081211223344']);

        $response = $this->post('/login', [
            'email' => $user->email,
            'password' => 'password',
        ]);

        $this->assertAuthenticated();
        $response->assertRedirect(route('dashboard', absolute: false));

        \Illuminate\Support\Facades\Auth::guard('web')->logout();

        $phoneResponse = $this->post('/login', [
            'email' => '6281211223344',
            'password' => 'password',
        ]);

        $this->assertAuthenticatedAs($user);
        $phoneResponse->assertRedirect(route('dashboard', absolute: false));
    }

    public function test_users_can_not_authenticate_with_invalid_password()
    {
        $user = User::factory()->create();

        $this->post('/login', [
            'email' => $user->email,
            'password' => 'wrong-password',
        ]);

        $this->assertGuest();
    }

    public function test_buyer_login_portal_lookup_and_public_registration_flow()
    {
        $this->seed(\Database\Seeders\GalaksiSeeder::class);

        $this->get('/buyer/login')
            ->assertOk()
            ->assertInertia(fn ($page) => $page->component('buyer/Login'));

        $vip1 = \App\Models\TicketTier::where('code', 'VIP1')->firstOrFail();
        $buyerUser = \App\Models\User::where('email', 'pengunjung@galaksi.test')->firstOrFail();
        $this->actingAs($buyerUser)->post('/tickets/public/checkout', [
            'quantities' => [$vip1->id => 1],
            'name' => 'Pembeli Uji',
            'phone' => '081299988877',
            'email' => 'uji@example.test',
        ])->assertRedirect();

        $payment = \App\Models\Payment::latest('id')->firstOrFail();
        $this->actingAs($buyerUser)->post("/payments/{$payment->payment_code}/simulate-paid")
            ->assertRedirect();

        \Illuminate\Support\Facades\Auth::guard('web')->logout();

        $ticket = \App\Models\Ticket::query()
            ->where('status', \App\Enums\TicketStatus::ACTIVE)
            ->with('buyer')
            ->firstOrFail();

        $this->post('/portal/lookup', ['query' => $ticket->ticket_code])
            ->assertRedirect(route('buyer.portal', $ticket->buyer->portal_token, false));

        $this->get('/')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('auth.buyer.name', $ticket->buyer->name)
                ->where('auth.buyer.portal_token', $ticket->buyer->portal_token)
            );

        $this->post('/buyer/logout')
            ->assertRedirect('/');

        $this->get('/')
            ->assertOk()
            ->assertInertia(fn ($page) => $page->where('auth.buyer', null));

        $this->post('/register', [
            'name' => 'Pembeli Baru',
            'phone' => '081288887777',
            'email' => 'pembeli@example.com',
            'password' => 'password',
            'password_confirmation' => 'password',
        ])->assertRedirect(route('dashboard', absolute: false));

        $registered = User::query()->where('email', 'pembeli@example.com')->firstOrFail();
        $this->assertSame(\App\Enums\UserRole::BUYER, $registered->role);

        $buyer = \App\Models\Buyer::query()->where('email', 'pembeli@example.com')->firstOrFail();
        $this->actingAs($registered)
            ->get('/dashboard')
            ->assertRedirect(route('buyer.portal', $buyer->portal_token, false));

        // Regular general buyer never sees linkedFamily / Wali Murid claim links
        $this->actingAs($registered)
            ->get("/my/{$buyer->portal_token}")
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('buyer/Portal')
                ->where('linkedFamily', null)
            );

        // /buyer/login demo list excludes Family (Wali Murid) phones
        $family = \App\Models\Family::where('kk_number', '3573011205120001')->firstOrFail();
        \Illuminate\Support\Facades\Auth::guard('web')->logout();
        $this->post('/parent/login', [
            'kk_number' => $family->kk_number,
            'access_code' => $family->access_code,
        ])->assertRedirect(route('parent.dashboard'));

        $parentBuyer = \App\Models\Buyer::where('phone', $family->phone)->firstOrFail();
        $this->get("/my/{$parentBuyer->portal_token}")
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('buyer/Portal')
                ->where('linkedFamily.parent_name', $family->parent_name)
                ->where('linkedFamily.is_parent_session', true)
            );

        // If user logs out of parent and checks /buyer/login, parentBuyer is excluded from demoBuyers
        $this->post('/parent/logout')->assertRedirect('/');
        $this->get('/buyer/login')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('demoBuyers', fn ($items) => ! collect($items)->pluck('phone')->contains($family->phone))
            );
    }

    public function test_users_can_logout()
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->post('/logout');

        $this->assertGuest();
        $response->assertRedirect('/');
    }
}
