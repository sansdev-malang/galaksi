<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\Buyer;
use App\Models\Coverage;
use App\Models\Event;
use App\Models\Family;
use App\Models\MenuItem;
use App\Models\NotificationLog;
use App\Models\Sponsor;
use App\Models\User;
use App\Services\Settings\SiteSettingService;
use Database\Seeders\GalaksiSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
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

    public function test_super_admin_can_update_env_integrations_preserves_blank_secrets_and_tests_whatsapp(): void
    {
        $admin = User::where('role', UserRole::SUPER_ADMIN)->firstOrFail();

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

    public function test_regular_admin_cannot_access_env_integrations_or_secrets(): void
    {
        $admin = User::where('role', UserRole::ADMIN)->firstOrFail();

        $this->actingAs($admin)
            ->get('/dashboard')
            ->assertOk()
            ->assertInertia(fn ($page) => $page->where('integrations', null));

        $this->actingAs($admin)
            ->get('/admin')
            ->assertOk()
            ->assertInertia(fn ($page) => $page->where('envSettings', null));

        $this->actingAs($admin)->get('/admin?tab=integrations')->assertForbidden();
        $this->actingAs($admin)->post('/admin/env-settings', ['app_name' => 'HACKED'])->assertForbidden();
        $this->actingAs($admin)->post('/admin/env-settings/payment-mode', ['mode' => 'manual_sim'])->assertForbidden();
        $this->actingAs($admin)->post('/admin/env-settings/test-winpay')->assertForbidden();
        $this->actingAs($admin)->post('/admin/env-settings/test-wa', ['phone' => '081212341234'])->assertForbidden();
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
            ->post('/admin/cms', [
                'livestream_enabled' => false,
                'social_links_enabled' => true,
                'social_links' => [
                    [
                        'platform' => 'Instagram',
                        'label' => '@sekolahalamanaksaleh',
                        'url' => 'https://www.instagram.com/sekolahalamanaksaleh/',
                        'is_active' => true,
                    ],
                    [
                        'platform' => 'TikTok',
                        'label' => '@saans.malang',
                        'url' => 'https://www.tiktok.com/@saans.malang',
                        'is_active' => false,
                    ],
                ],
            ])
            ->assertRedirect();

        $this->get('/liputan')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('cms.livestream_enabled', false)
                ->where('cms.social_links_enabled', true)
                ->where('cms.social_links.0.is_active', true)
                ->where('cms.social_links.1.is_active', false)
                ->has('publicShell.social_links', 1)
                ->where('publicShell.social_links.0.platform', 'Instagram')
            );

        $this->actingAs($admin)
            ->post('/admin/cms', [
                'social_links_enabled' => false,
            ])
            ->assertRedirect();

        $this->get('/liputan')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('cms.social_links_enabled', false)
                ->has('publicShell.social_links', 1)
                ->where('publicShell.social_links.0.platform', 'Instagram')
            );

        $this->actingAs($admin)
            ->post("/admin/coverages/{$coverage->id}/delete")
            ->assertRedirect();

        $this->assertDatabaseMissing('coverages', ['id' => $coverage->id]);
    }

    public function test_superadmin_and_admin_can_manage_users_with_role_guards(): void
    {
        $superAdmin = User::where('role', UserRole::SUPER_ADMIN)->firstOrFail();
        $admin = User::where('role', UserRole::ADMIN)->firstOrFail();

        $this->actingAs($admin)
            ->post('/admin/users', [
                'name' => 'Ilegal Super',
                'email' => 'illegal-super@galaksi.test',
                'role' => UserRole::SUPER_ADMIN->value,
                'password' => 'secret123',
            ])
            ->assertSessionHasErrors('role');

        $this->actingAs($superAdmin)
            ->post('/admin/users', [
                'name' => 'Petugas Baru',
                'email' => 'petugas.baru@galaksi.test',
                'phone' => '081234567899',
                'role' => UserRole::GATE_OFFICER->value,
                'password' => 'secret123',
            ])
            ->assertRedirect();

        $created = User::where('email', 'petugas.baru@galaksi.test')->firstOrFail();
        $this->assertSame(UserRole::GATE_OFFICER, $created->role);
        $this->assertTrue($created->is_active);

        $this->actingAs($superAdmin)
            ->post("/admin/users/{$created->id}/update", [
                'name' => 'Petugas Hub Baru',
                'email' => 'petugas.baru@galaksi.test',
                'phone' => '081299998888',
                'role' => UserRole::HUB_OFFICER->value,
                'password' => 'newpass123',
                'is_active' => true,
            ])
            ->assertRedirect();

        $created->refresh();
        $this->assertSame(UserRole::HUB_OFFICER, $created->role);
        $this->assertSame('Petugas Hub Baru', $created->name);

        $this->actingAs($superAdmin)
            ->post("/admin/users/{$created->id}/toggle")
            ->assertRedirect();
        $this->assertFalse($created->fresh()->is_active);

        $this->actingAs($superAdmin)
            ->post("/admin/users/{$superAdmin->id}/toggle")
            ->assertSessionHasErrors('user');

        $this->actingAs($superAdmin)
            ->post("/admin/users/{$created->id}/delete")
            ->assertRedirect();
        $this->assertDatabaseMissing('users', ['id' => $created->id]);
    }

    public function test_admin_can_manage_multi_child_families_and_import_csv_across_units(): void
    {
        $admin = User::where('role', UserRole::ADMIN)->firstOrFail();

        $this->actingAs($admin)
            ->get('/admin/families/template')
            ->assertOk()
            ->assertHeader('Content-Type', 'text/csv; charset=UTF-8');

        $this->actingAs($admin)
            ->post('/admin/families', [
                'kk_number' => '3573018888000001',
                'access_code' => 'kk-multi01',
                'parent_name' => 'Bapak Budi Santoso',
                'phone' => '081255551111',
                'max_free_tickets' => 2,
                'children' => [
                    ['name' => 'Larasati Budi', 'unit' => 'TK', 'class_name' => 'TK B'],
                    ['name' => 'Dimas Budi', 'unit' => 'SD', 'class_name' => 'SD 4'],
                ],
            ])
            ->assertRedirect();

        $manual = Family::where('kk_number', '3573018888000001')->firstOrFail();
        $this->assertSame('KK-MULTI01', $manual->access_code);
        $this->assertCount(2, $manual->children);
        $this->assertSame('PAUD', $manual->children[0]['unit']);
        $this->assertSame('SD', $manual->children[1]['unit']);

        $csv = implode("\n", [
            'no_kk,kode_akses,nama_wali,no_wa,nama_siswa,unit,kelas,kuota_tiket',
            '3573019999000001,KK-IMP01,Ibu Dewi Kartika,081277770001,Rania Kartika,PAUD,TK A,2',
            '3573019999000001,KK-IMP01,Ibu Dewi Kartika,081277770001,Farel Kartika,SD,SD 2,2',
            '3573019999000001,KK-IMP01,Ibu Dewi Kartika,081277770001,Naufal Kartika,SMP,SMP 8,2',
            '3573019999000001,KK-IMP01,Ibu Dewi Kartika,081277770001,Farel Kartika,SD,SD 2 Plus,2',
            '3573011205120001,KK-SALEH01,Bapak Ahmad Fauzi,081211110001,Bilal Fauzi,SMP,SMP 7,2',
        ]);

        $file = UploadedFile::fake()->createWithContent('wali-murid.csv', $csv);

        $this->actingAs($admin)
            ->post('/admin/families/import', [
                'file' => $file,
                'default_unit' => 'AUTO',
                'default_max_free_tickets' => 2,
            ])
            ->assertRedirect();

        $imported = Family::where('kk_number', '3573019999000001')->firstOrFail();
        $this->assertCount(3, $imported->children);
        $this->assertSame(['PAUD', 'SD', 'SMP'], array_column($imported->children, 'unit'));
        $this->assertSame('SD 2 Plus', $imported->children[1]['class_name']);

        $existingMerged = Family::where('kk_number', '3573011205120001')->firstOrFail();
        $this->assertCount(3, $existingMerged->children);

        $this->actingAs($admin)
            ->post("/admin/families/{$imported->id}/toggle")
            ->assertRedirect();
        $this->assertFalse($imported->fresh()->is_active);

        $this->actingAs($admin)
            ->post("/admin/families/{$imported->id}/delete")
            ->assertRedirect();
        $this->assertDatabaseMissing('families', ['id' => $imported->id]);

        // Creating family without access_code auto-generates a unique code
        $this->actingAs($admin)
            ->post('/admin/families', [
                'kk_number' => '3573017777000001',
                'parent_name' => 'Wali Otomatis Kode',
                'max_free_tickets' => 2,
                'children' => [
                    ['name' => 'Siswa Otomatis', 'unit' => 'SD', 'class_name' => '1A'],
                ],
            ])
            ->assertRedirect();

        $autoFamily = Family::where('kk_number', '3573017777000001')->firstOrFail();
        $this->assertNotEmpty($autoFamily->access_code);
    }

    public function test_admin_editing_family_kk_merges_existing_family_without_duplicate_access_code_error(): void
    {
        $admin = User::where('role', UserRole::ADMIN)->firstOrFail();

        $this->actingAs($admin)->post('/admin/families', [
            'kk_number' => '3276050602140018',
            'access_code' => 'KK-A4RZUF',
            'parent_name' => "Ahmad Rifa'i Arifin, St., Mm",
            'phone' => '081381477942',
            'max_free_tickets' => 2,
            'children' => [
                ['name' => 'Sulthon Zayn Ahmad Arifin', 'unit' => 'PAUD', 'class_name' => 'TPA 1', 'nis' => '26873005', 'birth_date' => '2025-04-08'],
                ['name' => 'ADREENA SHAKILA MAULIDINA ARIFIN', 'unit' => 'SD', 'class_name' => '3B - Aquamarine', 'nis' => '1966', 'birth_date' => '2017-12-04'],
            ],
        ])->assertRedirect();

        $this->actingAs($admin)->post('/admin/families', [
            'kk_number' => '3376050602140018',
            'access_code' => 'KK-WPS9M5',
            'parent_name' => "Ahmad Rifa'i Arifin, S.T., M.M.",
            'phone' => '081381477942',
            'max_free_tickets' => 2,
            'children' => [
                ['name' => 'MUHAMMAD ADZKA HABIBI ARIFIN', 'unit' => 'SMP', 'class_name' => '7 - Samudra Pasai', 'nis' => '26875009', 'birth_date' => '2014-05-19'],
            ],
        ])->assertRedirect();

        $paudSd = Family::where('kk_number', '3276050602140018')->firstOrFail();
        $smp = Family::where('kk_number', '3376050602140018')->firstOrFail();

        $parentAccount = User::factory()->create(['role' => UserRole::BUYER, 'phone' => '081288168774']);
        $smp->users()->attach($parentAccount->id, ['relationship_label' => 'Ayah / Ibu', 'linked_at' => now()]);

        // Changing typo KK on SMP row to match PAUD+SD KK must merge all 3 children cleanly
        $this->actingAs($admin)
            ->post('/admin/families', [
                'family_id' => $smp->id,
                'kk_number' => '3276050602140018',
                'access_code' => 'KK-WPS9M5',
                'parent_name' => "Ahmad Rifa'i Arifin, S.T., M.M.",
                'phone' => '081381477942',
                'max_free_tickets' => 2,
                'children' => [
                    ['name' => 'MUHAMMAD ADZKA HABIBI ARIFIN', 'unit' => 'SMP', 'class_name' => '7 - Samudra Pasai', 'nis' => '26875009', 'birth_date' => '2014-05-19'],
                ],
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $this->assertDatabaseMissing('families', ['id' => $smp->id]);
        $merged = $paudSd->fresh();
        $this->assertCount(3, $merged->children);
        $this->assertSame(['PAUD', 'SD', 'SMP'], array_column($merged->children, 'unit'));
        $this->assertTrue($merged->users()->where('users.id', $parentAccount->id)->exists());

        // Attempting to change access code to one already held by another family returns validation error (not 500)
        $other = Family::where('kk_number', '3573011205120001')->firstOrFail();
        $this->actingAs($admin)
            ->post('/admin/families', [
                'family_id' => $merged->id,
                'kk_number' => '3276050602140018',
                'access_code' => $other->access_code,
                'parent_name' => $merged->parent_name,
                'phone' => $merged->phone,
                'max_free_tickets' => 2,
                'children' => $merged->children,
            ])
            ->assertSessionHasErrors('access_code');
    }

    public function test_admin_can_manage_dedicated_info_pages_and_public_routes_render(): void
    {
        $admin = User::where('role', UserRole::ADMIN)->firstOrFail();

        $this->actingAs($admin)
            ->post('/admin/info-pages', [
                'items' => [
                    [
                        'slug' => 'denah-graha-cakrawala',
                        'badge' => 'Panduan Venue',
                        'title' => 'Denah & Akses Parkir Graha Cakrawala',
                        'subtitle' => 'Panduan pintu masuk gate dan parkir kendaraan.',
                        'detail' => "Pintu masuk utama dibuka pukul 07.30 WIB.\n\nArea parkir tersedia di sisi selatan gedung.",
                        'highlights' => ['Open Gate 07.30 WIB', 'Parkir Selatan UM'],
                        'widget' => 'venue_guides',
                        'cta_label' => 'Pesan Tiket Sekarang',
                        'cta_href' => '/e-ticket',
                        'secondary_cta_label' => 'Info Booth',
                        'secondary_cta_href' => '/info-booth',
                        'image' => '/images/galaksi/promo-vvip.jpg?v=2',
                        'is_active' => true,
                        'show_on_home' => true,
                    ],
                ],
            ])
            ->assertRedirect();

        $this->get('/informasi')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('infoCards.0.slug', 'denah-graha-cakrawala')
                ->where('infoCards.0.title', 'Denah & Akses Parkir Graha Cakrawala')
            );

        $this->get('/informasi/denah-graha-cakrawala')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('infoItem.badge', 'Panduan Venue')
                ->where('infoItem.widget', 'venue_guides')
                ->where('infoItem.highlights.0', 'Open Gate 07.30 WIB')
            );
    }

    public function test_admin_can_toggle_public_visibility_and_item_active_status(): void
    {
        $admin = User::where('role', UserRole::ADMIN)->firstOrFail();

        // 1. Default visibility shares enabled flags on home
        $this->get('/')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('publicShell.visibility.disabled_behavior', 'redirect_home')
                ->where('publicShell.visibility.pages.bazar', true)
                ->where('publicShell.visibility.home_sections.countdown', true)
            );

        // 2. Disable bazar, sponsor, & informasi with redirect_home behavior
        $this->actingAs($admin)
            ->post('/admin/visibility', [
                'disabled_behavior' => 'redirect_home',
                'pages' => [
                    'eticket' => true,
                    'bazar' => false,
                    'info_booth' => true,
                    'informasi' => false,
                    'sponsor' => false,
                    'liputan' => true,
                    'parent_portal' => false,
                ],
                'home_sections' => [
                    'countdown' => false,
                    'ticket_lookup' => true,
                    'parent_banner' => false,
                    'info_cards' => true,
                    'rundown' => true,
                    'tiers' => true,
                    'venue_guides' => true,
                    'bazar_showcase' => false,
                    'sponsors' => false,
                ],
            ])
            ->assertRedirect();

        $this->get('/bazar')
            ->assertRedirect('/')
            ->assertSessionHas('error');

        $this->get('/sponsor')
            ->assertRedirect('/')
            ->assertSessionHas('error');

        $this->get('/informasi')
            ->assertRedirect('/')
            ->assertSessionHas('error');

        $this->get('/parent/login')
            ->assertRedirect('/')
            ->assertSessionHas('error');

        // Enabled public route & admin/operator routes remain accessible
        $this->get('/e-ticket')->assertOk();
        $this->actingAs($admin)->get('/admin?tab=visibility')->assertOk();
        $this->actingAs($admin)->get('/gate')->assertOk();

        // Home page receives updated visibility flags
        $this->get('/')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('publicShell.visibility.pages.bazar', false)
                ->where('publicShell.visibility.home_sections.countdown', false)
                ->where('publicShell.visibility.home_sections.sponsors', false)
            );

        // 3. Switch disabled_behavior to coming_soon
        $this->actingAs($admin)
            ->post('/admin/visibility', [
                'disabled_behavior' => 'coming_soon',
                'pages' => [
                    'eticket' => true,
                    'bazar' => false,
                    'info_booth' => true,
                    'informasi' => true,
                    'sponsor' => false,
                    'liputan' => true,
                    'parent_portal' => true,
                ],
                'home_sections' => [
                    'countdown' => true,
                    'ticket_lookup' => true,
                    'parent_banner' => true,
                    'info_cards' => true,
                    'rundown' => true,
                    'tiers' => true,
                    'venue_guides' => true,
                    'bazar_showcase' => true,
                    'sponsors' => true,
                ],
            ])
            ->assertRedirect();

        $this->get('/bazar')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('public/Unavailable')
                ->where('featureKey', 'bazar')
            );

        // 4. Per-item is_active toggle on rundown_items & venue_guides persists
        $this->actingAs($admin)
            ->post('/admin/cms', [
                'rundown_items' => [
                    [
                        'time' => '07.30 WIB',
                        'title' => 'Open Gate',
                        'desc' => 'Sesi aktif',
                        'is_active' => true,
                    ],
                    [
                        'time' => '10.00 WIB',
                        'title' => 'Sesi Rahasia',
                        'desc' => 'Disembunyikan',
                        'is_active' => false,
                    ],
                ],
                'venue_guides' => [
                    [
                        'key' => 'lokasi',
                        'title' => 'Lokasi',
                        'desc' => 'Graha Cakrawala UM',
                        'badgeClass' => 'bg-[#E3F4F0] text-[#007B69]',
                        'is_active' => false,
                    ],
                ],
            ])
            ->assertRedirect();

        $this->get('/')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('cms.rundown_items.0.is_active', true)
                ->where('cms.rundown_items.1.is_active', false)
                ->where('cms.venue_guides.0.is_active', false)
            );
    }

    public function test_admin_can_upload_and_configure_notification_sounds_per_channel(): void
    {
        $admin = User::where('role', UserRole::ADMIN)->firstOrFail();

        $audioFile = UploadedFile::fake()->create('galaksi-voice.mp3', 120, 'audio/mpeg');
        $uploadResponse = $this->actingAs($admin)
            ->post('/admin/notification-sounds/upload', ['file' => $audioFile])
            ->assertOk()
            ->assertJsonStructure(['id', 'name', 'url']);

        $uploadedUrl = (string) $uploadResponse->json('url');
        $uploadedPath = public_path(ltrim($uploadedUrl, '/'));
        $this->assertFileExists($uploadedPath);

        try {
            $payload = [
                'vibrate_pattern' => 'double',
                'library' => [
                    [
                        'id' => (string) $uploadResponse->json('id'),
                        'name' => 'galaksi-voice.mp3',
                        'url' => $uploadedUrl,
                    ],
                ],
                'channels' => [
                    'tenant_new_order' => [
                        'enabled' => true,
                        'source' => 'custom',
                        'preset' => 'tenant_cashier',
                        'custom_url' => $uploadedUrl,
                        'custom_name' => 'galaksi-voice.mp3',
                        'volume' => 0.95,
                    ],
                    'runner_job' => [
                        'enabled' => true,
                        'source' => 'preset',
                        'preset' => 'urgent_double',
                        'custom_url' => null,
                        'custom_name' => null,
                        'volume' => 0.85,
                    ],
                    'hub_arrived' => [
                        'enabled' => false,
                        'source' => 'preset',
                        'preset' => 'hub_bell',
                        'custom_url' => null,
                        'custom_name' => null,
                        'volume' => 0.75,
                    ],
                    'visitor_ready' => [
                        'enabled' => true,
                        'source' => 'preset',
                        'preset' => 'crystal_sparkle',
                        'custom_url' => null,
                        'custom_name' => null,
                        'volume' => 0.9,
                    ],
                    'navbar_test' => [
                        'enabled' => true,
                        'source' => 'preset',
                        'preset' => 'voice_galaksi',
                        'custom_url' => null,
                        'custom_name' => null,
                        'volume' => 0.8,
                    ],
                ],
            ];

            $this->actingAs($admin)
                ->post('/admin/notification-sounds', $payload)
                ->assertRedirect();

            $this->get('/')
                ->assertOk()
                ->assertInertia(fn ($page) => $page
                    ->where('publicShell.notification_sounds.vibrate_pattern', 'double')
                    ->where('publicShell.notification_sounds.channels.tenant_new_order.source', 'custom')
                    ->where('publicShell.notification_sounds.channels.tenant_new_order.custom_url', $uploadedUrl)
                    ->where('publicShell.notification_sounds.channels.runner_job.preset', 'urgent_double')
                    ->where('publicShell.notification_sounds.channels.hub_arrived.enabled', false)
                    ->where('publicShell.notification_sounds.channels.visitor_ready.preset', 'crystal_sparkle')
                );
        } finally {
            if (is_file($uploadedPath)) {
                @unlink($uploadedPath);
            }
        }
    }

    public function test_ticket_schedule_flyer_shares_upcoming_schedules_and_vvip_whatsapp_without_prices(): void
    {
        $admin = User::where('role', UserRole::ADMIN)->firstOrFail();
        $event = Event::where('is_active', true)->firstOrFail();

        $futureStart = now('Asia/Jakarta')->addDays(5)->format('Y-m-d\TH:i');
        $futureEnd = now('Asia/Jakarta')->addDays(15)->format('Y-m-d\TH:i');

        $this->actingAs($admin)
            ->post('/admin/event', [
                'name' => $event->name,
                'fb_commission_percent' => $event->fb_commission_percent ?? 10,
                'payment_expiry_minutes' => $event->payment_expiry_minutes ?? 15,
                'auto_complete_hub_minutes' => $event->auto_complete_hub_minutes ?? 30,
                'ticket_sales_open' => true,
                'parent_ticket_sales_start_at' => $futureStart,
                'parent_ticket_sales_end_at' => $futureEnd,
                'public_ticket_sales_start_at' => $futureStart,
                'public_ticket_sales_end_at' => $futureEnd,
                'flyer_enabled' => true,
                'flyer_vvip_whatsapp' => '0812-3456-7890',
                'flyer_vvip_contact_name' => 'Ustadzah Panitia VVIP',
                'flyer_vvip_note' => 'VVIP dapat dipesan kapan saja lewat panitia resmi.',
            ])
            ->assertRedirect();

        $this->get('/')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('publicShell.ticket_schedule_flyer.enabled', true)
                ->where('publicShell.ticket_schedule_flyer.has_upcoming', true)
                ->where('publicShell.ticket_schedule_flyer.vvip_contact_name', 'Ustadzah Panitia VVIP')
                ->where('publicShell.ticket_schedule_flyer.vvip_note', 'VVIP dapat dipesan kapan saja lewat panitia resmi.')
                ->where('publicShell.ticket_schedule_flyer.parent_status.reason', 'upcoming')
                ->where('publicShell.ticket_schedule_flyer.public_status.reason', 'upcoming')
                ->where('publicShell.ticket_schedule_flyer.vvip_whatsapp_url', fn ($url) => is_string($url) && str_starts_with($url, 'https://wa.me/6281234567890?text='))
                ->missing('publicShell.ticket_schedule_flyer.tiers')
            );

        $buyer = Buyer::create([
            'name' => 'Pengunjung Uji Flyer',
            'phone' => '081299990001',
            'portal_token' => 'BYR-FLYER001',
        ]);
        $this->get("/my/{$buyer->portal_token}")
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('publicShell.ticket_schedule_flyer.enabled', true)
                ->where('publicShell.ticket_schedule_flyer.has_upcoming', true)
            );

        // Clearing schedules marks has_upcoming false so auto-popup stops triggering.
        $this->actingAs($admin)
            ->post('/admin/event', [
                'name' => $event->name,
                'fb_commission_percent' => $event->fb_commission_percent ?? 10,
                'payment_expiry_minutes' => $event->payment_expiry_minutes ?? 15,
                'auto_complete_hub_minutes' => $event->auto_complete_hub_minutes ?? 30,
                'ticket_sales_open' => true,
                'parent_ticket_sales_start_at' => '',
                'parent_ticket_sales_end_at' => '',
                'public_ticket_sales_start_at' => '',
                'public_ticket_sales_end_at' => '',
                'flyer_enabled' => true,
            ])
            ->assertRedirect();

        $this->get('/')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('publicShell.ticket_schedule_flyer.has_upcoming', false)
                ->where('publicShell.ticket_schedule_flyer.parent_status.reason', 'open')
                ->where('publicShell.ticket_schedule_flyer.public_status.reason', 'open')
            );
    }
}
