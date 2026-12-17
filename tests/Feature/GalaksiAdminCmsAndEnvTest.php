<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\Coverage;
use App\Models\MenuItem;
use App\Models\NotificationLog;
use App\Models\Sponsor;
use App\Models\User;
use App\Services\Settings\SiteSettingService;
use Database\Seeders\GalaksiSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class GalaksiAdminCmsAndEnvTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(GalaksiSeeder::class);
    }

    public function test_admin_can_update_cms_content_and_public_pages_receive_dynamic_props(): void
    {
        $admin = User::where('role', UserRole::ADMIN)->firstOrFail();

        $payload = SiteSettingService::defaultCms();
        $payload['organizer_name'] = 'SAANS Malang Custom';
        $payload['eticket_headline'] = 'Pesan Tiket Resmi 2027';
        $payload['infobooth_headline'] = 'Katalog Kuliner & UMKM';
        $payload['sponsor_hero_title'] = 'Mitra Kolaborasi Hebat';
        $payload['livestream_title'] = 'Live Panggung Utama 2027';
        $payload['livestream_url'] = 'https://www.youtube.com/watch?v=live123456';
        $payload['livestream_is_live'] = true;
        $payload['social_links'] = [
            ['platform' => 'Instagram', 'label' => '@galaksi.saans', 'url' => 'https://instagram.com/galaksi.saans'],
        ];
        $payload['rundown_items'] = [
            ['time' => '08.00 WIB', 'title' => 'Registrasi Peserta', 'desc' => 'Scan QR di gerbang utama'],
        ];

        $this->actingAs($admin)
            ->post('/admin/cms', $payload)
            ->assertRedirect();

        $this->get('/')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('cms.organizer_name', 'SAANS Malang Custom')
                ->where('cms.rundown_items.0.title', 'Registrasi Peserta')
            );

        $this->get('/e-ticket')
            ->assertOk()
            ->assertInertia(fn ($page) => $page->where('cms.eticket_headline', 'Pesan Tiket Resmi 2027'));

        $this->get('/info-booth')
            ->assertOk()
            ->assertInertia(fn ($page) => $page->where('cms.infobooth_headline', 'Katalog Kuliner & UMKM'));

        $this->get('/sponsor')
            ->assertOk()
            ->assertInertia(fn ($page) => $page->where('cms.sponsor_hero_title', 'Mitra Kolaborasi Hebat'));

        $this->get('/liputan')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('cms.livestream_title', 'Live Panggung Utama 2027')
                ->where('cms.livestream_is_live', true)
                ->where('cms.social_links.0.label', '@galaksi.saans')
            );
    }

    public function test_admin_can_manage_sponsor_logos_and_menu_images(): void
    {
        $admin = User::where('role', UserRole::ADMIN)->firstOrFail();

        $this->actingAs($admin)
            ->post('/admin/sponsors', [
                'name' => 'Bank Mitra Syariah',
                'tier_type' => 'main',
                'role_label' => 'Sponsor Resmi',
                'image_path' => '/images/galaksi/sponsors/sponsor-profast.png',
                'sort_order' => 99,
            ])
            ->assertRedirect();

        $sponsor = Sponsor::where('name', 'Bank Mitra Syariah')->firstOrFail();

        $this->get('/sponsor')
            ->assertOk()
            ->assertInertia(fn ($page) => $page->where('sponsors.main.2.name', 'Bank Mitra Syariah'));

        // Deactivate hides sponsor from public pages
        $this->actingAs($admin)
            ->post("/admin/sponsors/{$sponsor->id}/update", [
                'name' => 'Bank Mitra Syariah',
                'tier_type' => 'main',
                'role_label' => 'Sponsor Resmi',
                'image_path' => '/images/galaksi/sponsors/sponsor-profast.png',
                'sort_order' => 1,
                'is_active' => false,
            ])
            ->assertRedirect();

        $this->assertFalse($sponsor->fresh()->is_active);

        $this->actingAs($admin)
            ->post("/admin/sponsors/{$sponsor->id}/delete")
            ->assertRedirect();

        $this->assertDatabaseMissing('sponsors', ['id' => $sponsor->id]);

        // Update menu item with custom photo
        $menu = MenuItem::firstOrFail();
        $this->actingAs($admin)
            ->post("/admin/menu-items/{$menu->id}/update", [
                'name' => 'Menu Custom Foto',
                'price' => 27500,
                'stock_qty' => 20,
                'image_path' => '/images/galaksi/menu-croissant.jpg',
            ])
            ->assertRedirect();

        $this->assertSame('/images/galaksi/menu-croissant.jpg', $menu->fresh()->image_path);
        $this->assertSame(27500, $menu->fresh()->price);
    }

    public function test_admin_can_update_env_integrations_preserves_blank_secrets_and_tests_whatsapp(): void
    {
        $admin = User::where('role', UserRole::ADMIN)->firstOrFail();

        $this->actingAs($admin)
            ->post('/admin/env-settings', [
                'app_name' => 'GALAKSI CMS',
                'app_url' => 'https://galaksi.test',
                'app_locale' => 'id',
                'app_debug' => false,
                'payment_driver' => 'manual_sim',
                'winpay_base_url' => 'https://sandbox-snap.winpay.id',
                'winpay_partner_id' => 'PENDING-ID-01',
                'winpay_secret_key' => 'rahasia-winpay-123',
                'whatsapp_driver' => 'log',
                'fonnte_token' => 'token-fonnte-abc',
                'fonnte_endpoint' => 'https://api.fonnte.com/send',
                'broadcast_connection' => 'reverb',
                'reverb_app_id' => '114612',
                'reverb_app_key' => 'key123',
                'reverb_app_secret' => 'sec123',
                'reverb_host' => 'localhost',
                'reverb_port' => 8080,
                'reverb_scheme' => 'http',
                'vapid_subject' => 'mailto:panitia@galaksi.saans.sch.id',
                'vapid_public_key' => 'pub123',
                'vapid_private_key' => 'priv123',
                'sync_env_file' => false,
            ])
            ->assertRedirect();

        $this->assertSame('GALAKSI CMS', config('app.name'));
        $this->assertSame('PENDING-ID-01', config('services.winpay.partner_id'));
        $this->assertSame('rahasia-winpay-123', config('services.winpay.secret_key'));

        // Re-submitting with blank secret fields must keep previously stored secrets
        $this->actingAs($admin)
            ->post('/admin/env-settings', [
                'app_name' => 'GALAKSI 2027',
                'app_url' => 'https://galaksi.test',
                'app_locale' => 'id',
                'app_debug' => false,
                'payment_driver' => 'manual_sim',
                'winpay_base_url' => 'https://sandbox-snap.winpay.id',
                'winpay_partner_id' => 'PENDING-ID-02',
                'winpay_secret_key' => '',
                'whatsapp_driver' => 'log',
                'fonnte_token' => '',
                'fonnte_endpoint' => 'https://api.fonnte.com/send',
                'broadcast_connection' => 'reverb',
                'reverb_app_id' => '114612',
                'reverb_app_key' => 'key123',
                'reverb_app_secret' => '',
                'reverb_host' => 'localhost',
                'reverb_port' => 8080,
                'reverb_scheme' => 'http',
                'vapid_subject' => 'mailto:panitia@galaksi.saans.sch.id',
                'vapid_public_key' => 'pub123',
                'vapid_private_key' => '',
                'sync_env_file' => false,
            ])
            ->assertRedirect();

        $this->assertSame('rahasia-winpay-123', config('services.winpay.secret_key'));
        $this->assertSame('token-fonnte-abc', config('services.fonnte.token'));

        // Send test WhatsApp via Admin panel
        $this->actingAs($admin)
            ->post('/admin/env-settings/test-wa', [
                'phone' => '081212341234',
                'message' => 'Tes Admin Panel',
            ])
            ->assertRedirect();

        $this->assertDatabaseHas('notification_logs', [
            'channel' => 'fonnte',
            'event_key' => 'admin.test',
            'target' => '6281212341234',
        ]);
        $this->assertGreaterThan(0, NotificationLog::where('event_key', 'admin.test')->count());
    }

    public function test_admin_can_manage_liputan_items_and_public_page_renders_them(): void
    {
        $admin = User::where('role', UserRole::ADMIN)->firstOrFail();

        $this->actingAs($admin)
            ->post('/admin/coverages', [
                'title' => 'Aftermovie Resmi GALAKSI 2027',
                'media_type' => 'video',
                'category' => 'Aftermovie',
                'media_url' => 'https://www.youtube.com/watch?v=dQw4w9WgXcQ',
                'thumbnail_url' => '/images/galaksi/promo-festival.jpg',
                'summary' => 'Kilas balik momen panggung utama.',
                'published_label' => 'Rilis Terbaru',
                'is_featured' => true,
                'sort_order' => 1,
            ])
            ->assertRedirect();

        $coverage = Coverage::where('title', 'Aftermovie Resmi GALAKSI 2027')->firstOrFail();

        $this->get('/liputan')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('coverage/Index')
                ->where('coverages.0.title', 'Aftermovie Resmi GALAKSI 2027')
            );

        $this->actingAs($admin)
            ->post("/admin/coverages/{$coverage->id}/update", [
                'title' => 'Aftermovie GALAKSI Diperbarui',
                'media_type' => 'video',
                'category' => 'Aftermovie',
                'media_url' => 'https://www.youtube.com/watch?v=dQw4w9WgXcQ',
                'thumbnail_url' => '/images/galaksi/promo-festival.jpg',
                'summary' => 'Ringkasan diperbarui.',
                'published_label' => 'Rilis Terbaru',
                'is_featured' => true,
                'sort_order' => 1,
                'is_active' => true,
            ])
            ->assertRedirect();

        $this->assertSame('Aftermovie GALAKSI Diperbarui', $coverage->fresh()->title);

        $this->actingAs($admin)
            ->post("/admin/coverages/{$coverage->id}/delete")
            ->assertRedirect();

        $this->assertDatabaseMissing('coverages', ['id' => $coverage->id]);
    }
}
