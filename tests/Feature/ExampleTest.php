<?php

namespace Tests\Feature;

use Database\Seeders\GalaksiSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ExampleTest extends TestCase
{
    use RefreshDatabase;

    public function test_returns_a_successful_response(): void
    {
        $this->seed(GalaksiSeeder::class);

        $response = $this->get('/');

        $response->assertStatus(200);
    }

    public function test_public_galaksi_pages_render_successfully(): void
    {
        $this->seed(GalaksiSeeder::class);

        $this->get('/e-ticket')->assertStatus(200);
        $this->get('/tickets/public')->assertStatus(200);
        $this->get('/info-booth')->assertStatus(200);
        $this->get('/bazar')->assertStatus(200);
        $this->get('/daftar-tenant')->assertStatus(200);
        $this->get('/liputan')->assertStatus(200);
        $this->get('/informasi')->assertStatus(200);
        $this->get('/informasi/pentas-seni-tiket-festival')->assertStatus(200);
        $this->get('/informasi/zona-vip-kursi-vvip')->assertStatus(200);
        $this->get('/informasi/bazar-kuliner-galaksi')->assertStatus(200);
        $this->get('/sponsor')->assertStatus(200);
    }
}
