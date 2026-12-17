<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\User;
use Database\Seeders\GalaksiSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DashboardTest extends TestCase
{
    use RefreshDatabase;

    public function test_guests_are_redirected_to_the_login_page(): void
    {
        $response = $this->get('/dashboard');
        $response->assertRedirect('/login');
    }

    public function test_admin_and_superadmin_can_visit_dashboard_while_operators_redirect_by_role(): void
    {
        $this->seed(GalaksiSeeder::class);

        $superAdmin = User::factory()->create(['role' => UserRole::SUPER_ADMIN]);
        $this->actingAs($superAdmin)->get('/dashboard')->assertOk();

        $admin = User::factory()->create(['role' => UserRole::ADMIN]);
        $this->actingAs($admin)->get('/dashboard')->assertOk();

        $gate = User::factory()->create(['role' => UserRole::GATE_OFFICER]);
        $this->actingAs($gate)->get('/dashboard')->assertRedirect(route('gate.index'));

        $hub = User::factory()->create(['role' => UserRole::HUB_OFFICER]);
        $this->actingAs($hub)->get('/dashboard')->assertRedirect(route('hub.index'));

        $tenant = User::factory()->create(['role' => UserRole::TENANT]);
        $this->actingAs($tenant)->get('/dashboard')->assertRedirect(route('tenant.index'));

        $runner = User::factory()->create(['role' => UserRole::RUNNER]);
        $this->actingAs($runner)->get('/dashboard')->assertRedirect(route('runner.index'));
    }
}
