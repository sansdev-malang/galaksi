<?php

namespace Tests\Feature\Auth;

use App\Models\Buyer;
use App\Models\User;
use Database\Seeders\GalaksiSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class RegistrationTest extends TestCase
{
    use RefreshDatabase;

    public function test_registration_screen_can_be_rendered()
    {
        $response = $this->get('/register');

        $response->assertStatus(200);
    }

    public function test_new_users_can_register()
    {
        $response = $this->post('/register', [
            'name' => 'Test User',
            'phone' => '081234567890',
            'email' => 'test@example.com',
            'password' => 'password',
            'password_confirmation' => 'password',
        ]);

        $this->assertAuthenticated();
        $this->assertDatabaseHas('users', [
            'email' => 'test@example.com',
            'phone' => '081234567890',
        ]);
        $response->assertRedirect(route('dashboard', absolute: false));
    }

    public function test_general_account_registration_skips_parent_prompt_on_portal(): void
    {
        $this->seed(GalaksiSeeder::class);

        $response = $this->post('/register', [
            'name' => 'Pengunjung Umum',
            'phone' => '081299990001',
            'email' => 'umum@example.com',
            'password' => 'password',
            'password_confirmation' => 'password',
            'account_type' => 'general',
        ]);

        $this->assertAuthenticated();
        $this->assertDatabaseHas('users', [
            'email' => 'umum@example.com',
            'buyer_account_type' => 'general',
        ]);
        $response->assertRedirect(route('dashboard', absolute: false));

        $buyer = Buyer::where('email', 'umum@example.com')->firstOrFail();
        $this->get('/dashboard')->assertRedirect(route('buyer.portal', $buyer->portal_token));

        $this->get(route('buyer.portal', $buyer->portal_token))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('buyer/Portal')
                ->where('showParentPrompt', false)
                ->where('canLinkFamily', false)
                ->where('linkedFamily', null)
            );

        $this->get(route('tickets.center'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('tickets/ETicket')
                ->where('isParentLoggedIn', false)
                ->where('canLinkFamily', false)
                ->where('buyerAccountType', 'general')
            );
    }

    public function test_parent_account_registration_uses_two_step_verification_and_auto_claims_tickets(): void
    {
        $this->seed(GalaksiSeeder::class);

        // Step 1: Register choosing parent account type -> redirects to /verifikasi-wali
        $step1 = $this->post('/register', [
            'name' => 'Wali Murid Baru',
            'phone' => '081211110001',
            'email' => 'wali.baru@example.com',
            'password' => 'password',
            'password_confirmation' => 'password',
            'account_type' => 'parent',
        ]);

        $this->assertAuthenticated();
        $step1->assertRedirect(route('buyer.family.verify'));

        $this->get(route('buyer.family.verify'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('auth/VerifyFamily')
                ->where('userName', 'Wali Murid Baru')
                ->has('matchingFamilies', 1)
            );

        // Failed Step 2 validation keeps user authenticated on Step 2
        $this->from(route('buyer.family.verify'))
            ->post('/portal/link-family', [
                'identifier' => '20241002',
                'birth_date' => '2010-01-01',
                'redirect_to_portal' => true,
            ])
            ->assertRedirect(route('buyer.family.verify'))
            ->assertSessionHasErrors('birth_date');
        $this->assertAuthenticated();

        // Successful Step 2 verification redirects straight to Buyer Portal with 2 free Festival tickets
        $buyer = Buyer::where('email', 'wali.baru@example.com')->firstOrFail();
        $this->post('/portal/link-family', [
            'identifier' => '20241002',
            'birth_date' => '2017-08-19',
            'relationship_label' => 'Ibu',
            'redirect_to_portal' => true,
        ])
            ->assertRedirect(route('buyer.portal', $buyer->portal_token))
            ->assertSessionHas('success', fn ($msg) => str_contains($msg, '2 tiket Festival gratis otomatis diklaim'));

        $this->get(route('buyer.portal', $buyer->portal_token))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('linkedFamily.parent_name', 'Bapak Ahmad Fauzi')
                ->has('tickets', 2)
            );
    }

    public function test_parent_account_can_skip_step_two_and_verify_later_in_portal(): void
    {
        $this->seed(GalaksiSeeder::class);

        $this->post('/register', [
            'name' => 'Wali Skip',
            'phone' => '081344445555',
            'email' => 'wali.skip@example.com',
            'password' => 'password',
            'password_confirmation' => 'password',
            'account_type' => 'parent',
        ])->assertRedirect(route('buyer.family.verify'));

        $buyer = Buyer::where('email', 'wali.skip@example.com')->firstOrFail();

        $this->post('/portal/dismiss-family-prompt', [
            'choice' => 'later',
            'redirect_to_portal' => true,
        ])->assertRedirect(route('buyer.portal', $buyer->portal_token));

        $user = User::where('email', 'wali.skip@example.com')->firstOrFail();
        $this->assertNull($user->buyer_account_type);

        $this->get(route('buyer.portal', $buyer->portal_token))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('showParentPrompt', false)
                ->where('canLinkFamily', true)
            );
    }

    public function test_registration_requires_whatsapp_phone()
    {
        $this->post('/register', [
            'name' => 'Test User',
            'email' => 'nophone@example.com',
            'password' => 'password',
            'password_confirmation' => 'password',
        ])->assertSessionHasErrors('phone');

        $this->assertGuest();
    }
}
