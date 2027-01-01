<?php

namespace Tests\Feature\Auth;

use App\Enums\TicketStatus;
use App\Enums\UserRole;
use App\Models\Buyer;
use App\Models\Family;
use App\Models\Payment;
use App\Models\Ticket;
use App\Models\TicketTier;
use App\Models\User;
use App\Support\PhoneNumber;
use Database\Seeders\GalaksiSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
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
        $this->seed(GalaksiSeeder::class);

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

        $tenant = User::factory()->create(['name' => 'Kasir Kopi', 'role' => UserRole::TENANT]);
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

        Auth::guard('web')->logout();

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

        $res = $this->from('/masuk')->post('/login', [
            'email' => $user->email,
            'password' => 'wrong-password',
        ]);

        $this->assertGuest();
        $res->assertSessionHasErrors('email');
        $this->assertSame(
            'Email, nomor WhatsApp, atau kata sandi yang Anda masukkan salah.',
            session('errors')->first('email')
        );
    }

    public function test_buyer_login_portal_lookup_and_public_registration_flow()
    {
        $this->seed(GalaksiSeeder::class);

        $this->get('/buyer/login')
            ->assertRedirect(route('login.roles'));

        $vip1 = TicketTier::where('code', 'VIP1')->firstOrFail();
        $buyerUser = User::where('email', 'pengunjung@galaksi.test')->firstOrFail();
        $this->actingAs($buyerUser)->post('/tickets/public/checkout', [
            'quantities' => [$vip1->id => 1],
            'name' => 'Pembeli Uji',
            'phone' => '081299988877',
            'email' => 'uji@example.test',
        ])->assertRedirect();

        $payment = Payment::latest('id')->firstOrFail();
        $this->actingAs($buyerUser)->post("/payments/{$payment->payment_code}/simulate-paid")
            ->assertRedirect();

        Auth::guard('web')->logout();

        $ticket = Ticket::query()
            ->where('status', TicketStatus::ACTIVE)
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
        $this->assertSame(UserRole::BUYER, $registered->role);

        $buyer = Buyer::query()->where('email', 'pembeli@example.com')->firstOrFail();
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
        $family = Family::where('kk_number', '3573011205120001')->firstOrFail();
        Auth::guard('web')->logout();
        $parentLoginRes = $this->post('/parent/login', [
            'kk_number' => $family->kk_number,
            'access_code' => $family->access_code,
        ]);
        $parentBuyer = Buyer::where('phone', $family->phone)->firstOrFail();
        $parentLoginRes->assertRedirect(route('buyer.portal', $parentBuyer->portal_token));

        $this->get("/my/{$parentBuyer->portal_token}")
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('buyer/Portal')
                ->where('linkedFamily.parent_name', $family->parent_name)
                ->where('linkedFamily.is_parent_session', true)
            );

        // Legacy /buyer/login redirects cleanly to unified /masuk
        $this->post('/parent/logout')->assertRedirect('/');
        $this->get('/buyer/login')
            ->assertRedirect(route('login.roles'));
    }

    public function test_users_can_logout()
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->post('/logout');

        $this->assertGuest();
        $response->assertRedirect('/');
    }

    public function test_phone_number_variants_work_consistently_across_register_login_reset_and_fonnte(): void
    {
        $this->seed(GalaksiSeeder::class);

        // Register using +62 855-3038-777 format -> saved canonically as 08553038777
        $this->post('/register', [
            'name' => 'Wali Format',
            'phone' => '+62 855-3038-777',
            'email' => 'waliformat@example.test',
            'password' => 'password123',
            'password_confirmation' => 'password123',
        ])->assertRedirect(route('dashboard', absolute: false));

        $user = User::where('email', 'waliformat@example.test')->firstOrFail();
        $this->assertSame('08553038777', $user->phone);
        $this->post('/logout');

        // Duplicate registration with 8553038777 or 628553038777 must be blocked
        $this->post('/register', [
            'name' => 'Wali Duplikat',
            'phone' => '8553038777',
            'email' => 'waliduplikat@example.test',
            'password' => 'password123',
            'password_confirmation' => 'password123',
        ])->assertSessionHasErrors('phone');

        // Can log in with +628..., 628..., 08..., and bare 8...
        foreach (['+628553038777', '628553038777', '08553038777', '8553038777'] as $variant) {
            $this->post('/login', [
                'email' => $variant,
                'password' => 'password123',
            ])->assertRedirect(route('dashboard', absolute: false));

            $this->assertAuthenticatedAs($user);
            $this->post('/logout');
        }

        // Fonnte normalizes all formats cleanly into 628...
        $this->assertSame('628553038777', PhoneNumber::toInternational('+62 855-3038-777'));
        $this->assertSame('628553038777', PhoneNumber::toInternational('8553038777'));
        $this->assertSame('628553038777', PhoneNumber::toInternational('0855-3038-777'));
    }

    public function test_cross_role_login_after_session_expiry_never_hits_403_and_lands_on_own_portal(): void
    {
        $this->seed(GalaksiSeeder::class);

        $buyerUser = User::where('email', 'pengunjung@galaksi.test')->firstOrFail();
        $tenantUser = User::factory()->create(['role' => UserRole::TENANT, 'is_active' => true]);
        $runnerUser = User::factory()->create(['role' => UserRole::RUNNER, 'is_active' => true]);
        $adminUser = User::where('role', UserRole::ADMIN)->firstOrFail();
        $superAdminUser = User::where('role', UserRole::SUPER_ADMIN)->firstOrFail();

        // 1. Admin session expires on /admin -> auth stores url.intended = /admin -> Buyer logs in -> goes to buyer dashboard (never 403)
        $this->get('/admin')->assertRedirect('/login');
        $this->post('/login', [
            'email' => $buyerUser->email,
            'password' => 'password',
        ])->assertRedirect(route('dashboard', absolute: false));

        $this->get('/dashboard')->assertRedirectContains('/my/');
        $this->post('/logout');

        // 2. SuperAdmin session expires on /admin?tab=integrations -> regular Admin logs in -> lands on /dashboard, NOT 403 integrations
        $this->get('/admin?tab=integrations')->assertRedirect('/login');
        $this->post('/login', [
            'email' => $adminUser->email,
            'password' => 'password',
        ])->assertRedirect(route('dashboard', absolute: false));
        $this->get('/dashboard')->assertOk();
        $this->post('/logout');

        // 3. Tenant session expires on /tenant -> Runner logs in -> goes to /runner
        $this->get('/tenant')->assertRedirect('/login');
        $this->post('/login', [
            'email' => $runnerUser->email,
            'password' => 'password',
        ])->assertRedirect(route('runner.index', absolute: false));
        $this->post('/logout');

        // 4. Switching directly from active /masuk login form while another account is logged in switches cleanly
        $this->actingAs($tenantUser)
            ->post('/login', [
                'email' => $superAdminUser->email,
                'password' => 'password',
            ])
            ->assertRedirect(route('dashboard', absolute: false));
        $this->assertAuthenticatedAs($superAdminUser);
        $this->post('/logout');

        // 5. Same-role session expiry (/admin/online-users -> SuperAdmin logs back in) preserves intended URL
        $this->get('/admin/online-users')->assertRedirect('/login');
        $this->post('/login', [
            'email' => $superAdminUser->email,
            'password' => 'password',
        ])->assertRedirect(url('/admin/online-users'));
    }
}
