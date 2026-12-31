<?php

namespace Database\Seeders;

use App\Enums\UserRole;
use App\Models\Buyer;
use App\Models\Coverage;
use App\Models\Event;
use App\Models\Family;
use App\Models\Hub;
use App\Models\MenuItem;
use App\Models\Runner;
use App\Models\Sponsor;
use App\Models\Tenant;
use App\Models\TicketTier;
use App\Models\TicketUpgradeRule;
use App\Models\User;
use App\Models\VipSeat;
use App\Models\VvipSeat;
use Illuminate\Database\Seeder;

class GalaksiSeeder extends Seeder
{
    public function run(): void
    {
        $superAdmin = User::updateOrCreate(
            ['email' => 'superadmin@galaksi.test'],
            [
                'name' => 'Super Admin GALAKSI',
                'phone' => '081200000001',
                'password' => 'password',
                'role' => UserRole::SUPER_ADMIN,
                'is_active' => true,
            ]
        );

        User::updateOrCreate(
            ['email' => 'admin@galaksi.test'],
            [
                'name' => 'Admin Panitia',
                'phone' => '081200000002',
                'password' => 'password',
                'role' => UserRole::ADMIN,
                'is_active' => true,
            ]
        );

        User::updateOrCreate(
            ['email' => 'resepsionis@galaksi.test'],
            [
                'name' => 'Petugas Resepsionis Gate',
                'phone' => '081200000003',
                'password' => 'password',
                'role' => UserRole::GATE_OFFICER,
                'is_active' => true,
            ]
        );

        User::updateOrCreate(
            ['email' => 'hub@galaksi.test'],
            [
                'name' => 'Petugas Hub Bazar Utama',
                'phone' => '081200000004',
                'password' => 'password',
                'role' => UserRole::HUB_OFFICER,
                'is_active' => true,
            ]
        );

        $buyerUser = User::updateOrCreate(
            ['email' => 'pengunjung@galaksi.test'],
            [
                'name' => 'Pengunjung Demo GALAKSI',
                'phone' => '081200000099',
                'password' => 'password',
                'role' => UserRole::BUYER,
                'is_active' => true,
            ]
        );

        $event = Event::updateOrCreate(
            ['code' => 'GALAKSI-2026'],
            [
                'name' => 'GALAKSI 2027',
                'edition_year' => 2027,
                'edition_label' => 'Edisi 2027',
                'tagline' => 'Gelaran Aktualisasi Talenta, Seni, dan Prestasi — Sekolah Alam Anak Saleh',
                'description' => 'Pertunjukan Teater Musikal lintas jenjang Playgroup, TK, SD, dan SMP disertai Expo Pendidikan dan Bazar Kuliner Sekolah Alam Anak Saleh.',
                'start_at' => '2027-01-16 07:00:00',
                'end_at' => '2027-01-16 17:00:00',
                'venue_name' => 'Graha Cakrawala, Universitas Negeri Malang',
                'venue_address' => 'Jl. Ambarawa, Sumbersari, Kec. Lowokwaru, Kota Malang',
                'ticket_sales_open' => true,
                'fb_sales_open' => true,
                'fb_commission_percent' => 10.00,
                'payment_expiry_minutes' => 15,
                'auto_complete_hub_minutes' => 45,
                'is_active' => true,
            ]
        );

        $hubVvip = Hub::updateOrCreate(
            ['event_id' => $event->id, 'code' => 'HUB-VVIP'],
            [
                'name' => 'Hub VVIP Lounge',
                'zone_note' => 'Dinonaktifkan — digabung ke 1 titik Hub Bazar Utama',
                'pic_user_id' => $superAdmin->id,
                'sort_order' => 2,
                'is_active' => false,
            ]
        );

        $hubBarat = Hub::updateOrCreate(
            ['event_id' => $event->id, 'code' => 'HUB-BARAT'],
            [
                'name' => 'Hub Sayap Barat (VIP)',
                'zone_note' => 'Dinonaktifkan — digabung ke 1 titik Hub Bazar Utama',
                'sort_order' => 3,
                'is_active' => false,
            ]
        );

        $hubUtama = Hub::updateOrCreate(
            ['event_id' => $event->id, 'code' => 'HUB-UTAMA'],
            [
                'name' => 'Hub Bazar Utama',
                'zone_note' => 'Lobby Selatan Graha Cakrawala UM',
                'pic_user_id' => $superAdmin->id,
                'sort_order' => 1,
                'is_active' => true,
            ]
        );

        Buyer::updateOrCreate(
            ['email' => $buyerUser->email],
            [
                'name' => $buyerUser->name,
                'phone' => $buyerUser->phone,
                'portal_token' => 'BYR-DEMO-GALAKSI',
                'default_hub_id' => $hubUtama->id,
            ]
        );

        $festival = TicketTier::where('event_id', $event->id)->where('level', 1)->first();
        if ($festival) {
            $festival->update([
                'code' => 'FESTIVAL',
                'name' => 'Festival',
                'pricing_type' => 'fixed',
                'price' => 50000,
                'kk_upgrade_price' => 0,
                'public_price' => 50000,
                'min_price' => 0,
                'quota' => 600,
                'default_hub_id' => $hubUtama->id,
                'wristband_color' => 'emerald',
                'wristband_label' => 'Gelang Hijau Zamrud',
                'ticket_type_label' => 'Per Kursi',
                'gate_label' => 'Gate Utama Timur',
                'zone_label' => 'Zona Utama Festival',
                'benefits' => ['Bisa Dibeli Umum (Rp50.000/kursi)', 'Wali Murid Otomatis Dapat 2 Tiket Gratis (per KK)', 'Gelang Hijau Zamrud'],
                'allow_checkin_upgrade' => true,
                'is_active' => true,
                'is_public_purchasable' => true,
                'max_per_order' => 5,
            ]);
        } else {
            $festival = TicketTier::create([
                'event_id' => $event->id,
                'code' => 'FESTIVAL',
                'name' => 'Festival',
                'level' => 1,
                'pricing_type' => 'fixed',
                'price' => 50000,
                'kk_upgrade_price' => 0,
                'public_price' => 50000,
                'min_price' => 0,
                'quota' => 600,
                'default_hub_id' => $hubUtama->id,
                'wristband_color' => 'emerald',
                'wristband_label' => 'Gelang Hijau Zamrud',
                'ticket_type_label' => 'Per Kursi',
                'gate_label' => 'Gate Utama Timur',
                'zone_label' => 'Zona Utama Festival',
                'benefits' => ['Bisa Dibeli Umum (Rp50.000/kursi)', 'Wali Murid Otomatis Dapat 2 Tiket Gratis (per KK)', 'Gelang Hijau Zamrud'],
                'allow_checkin_upgrade' => true,
                'is_active' => true,
                'is_public_purchasable' => true,
                'max_per_order' => 5,
            ]);
        }

        $tiers = [
            'FESTIVAL' => $festival,
            'VIP2' => TicketTier::updateOrCreate(
                ['event_id' => $event->id, 'code' => 'VIP2'],
                [
                    'name' => 'VIP 2',
                    'level' => 2,
                    'pricing_type' => 'fixed',
                    'price' => 100000,
                    'kk_upgrade_price' => 75000,
                    'public_price' => 100000,
                    'min_price' => 75000,
                    'quota' => 240,
                    'default_hub_id' => $hubUtama->id,
                    'wristband_color' => 'sky',
                    'wristband_label' => 'Gelang Biru Safir',
                    'ticket_type_label' => 'Per Kursi',
                    'gate_label' => 'Gate VIP Selatan',
                    'zone_label' => 'Baris Belakang Zona VIP',
                    'benefits' => ['Tempat Duduk Zona VIP 2', 'Upgrade KK Rp75.000 • Umum Rp100.000', 'Gelang Biru Safir'],
                    'allow_checkin_upgrade' => true,
                    'is_active' => true,
                    'is_public_purchasable' => true,
                    'max_per_order' => 5,
                ]
            ),
            'VIP1' => TicketTier::updateOrCreate(
                ['event_id' => $event->id, 'code' => 'VIP1'],
                [
                    'name' => 'VIP 1',
                    'level' => 3,
                    'pricing_type' => 'fixed',
                    'price' => 125000,
                    'kk_upgrade_price' => 100000,
                    'public_price' => 125000,
                    'min_price' => 100000,
                    'quota' => 240,
                    'default_hub_id' => $hubUtama->id,
                    'wristband_color' => 'violet',
                    'wristband_label' => 'Gelang Merah Marun / VIP 1',
                    'ticket_type_label' => 'Per Kursi',
                    'gate_label' => 'Gate VIP Selatan',
                    'zone_label' => 'Barisan Depan Sayap & Tengah',
                    'benefits' => ['Baris Depan Zona VIP 1', 'Upgrade KK Rp100.000 • Umum Rp125.000', 'Gelang Merah Marun VIP 1'],
                    'allow_checkin_upgrade' => true,
                    'is_active' => true,
                    'is_public_purchasable' => true,
                    'max_per_order' => 5,
                ]
            ),
            'VVIP' => TicketTier::updateOrCreate(
                ['event_id' => $event->id, 'code' => 'VVIP'],
                [
                    'name' => 'VVIP',
                    'level' => 4,
                    'pricing_type' => 'donation',
                    'price' => 0,
                    'kk_upgrade_price' => 1000000,
                    'public_price' => 1000000,
                    'min_price' => 1000000,
                    'quota' => VvipSeat::DEFAULT_TOTAL_SEATS,
                    'default_hub_id' => $hubUtama->id,
                    'wristband_color' => 'amber',
                    'wristband_label' => 'Gelang Gold (Emas)',
                    'ticket_type_label' => 'Paket 2 Kursi',
                    'gate_label' => 'Lounge VVIP Selatan',
                    'zone_label' => 'Zona Tengah Depan Panggung (Khusus Wali Murid)',
                    'benefits' => ['Khusus Wali Murid SAANS (2 Tiket, Kursi Diatur Panitia)', 'Bonus Voucher Bazar Rp25.000 / tiket', 'Akses VVIP Lounge & Gelang Gold VVIP'],
                    'allow_checkin_upgrade' => false,
                    'is_active' => true,
                    'is_public_purchasable' => false,
                ]
            ),
        ];

        $allowedUpgradePairs = [
            ['from' => 'FESTIVAL', 'to' => 'VIP2', 'fee' => 0],
            ['from' => 'FESTIVAL', 'to' => 'VIP1', 'fee' => 0],
            ['from' => 'VIP2', 'to' => 'VIP1', 'fee' => 10000],
        ];

        $allowedIds = [];
        foreach ($allowedUpgradePairs as $pair) {
            $from = $tiers[$pair['from']] ?? null;
            $to = $tiers[$pair['to']] ?? null;
            if ($from && $to) {
                $rule = TicketUpgradeRule::updateOrCreate(
                    ['from_tier_id' => $from->id, 'to_tier_id' => $to->id],
                    [
                        'event_id' => $event->id,
                        'calculation_mode' => 'diff_plus_fee',
                        'upgrade_fee' => $pair['fee'],
                        'is_active' => true,
                    ]
                );
                $allowedIds[] = $rule->id;
            }
        }

        TicketUpgradeRule::where('event_id', $event->id)
            ->whereNotIn('id', $allowedIds)
            ->delete();

        // Seed VVIP Inverted-Triangle Auditorium Seats + VIP1/VIP2 flanking/rear seats
        VvipSeat::seedForEvent($event->id, (int) $tiers['VVIP']->quota);
        VipSeat::seedForEvent($event->id, (int) $tiers['VIP1']->quota, (int) $tiers['VIP2']->quota);

        // Seed Demo KK Wali Murid
        $demoFamilies = [
            [
                'kk_number' => '3573011205120001',
                'access_code' => 'KK-SALEH01',
                'parent_name' => 'Bapak Ahmad Fauzi',
                'phone' => '081211110001',
                'children' => [
                    ['name' => 'Aisyah Humaira', 'unit' => 'PAUD', 'class_name' => 'TK B - Merpati', 'nis' => '20271001', 'birth_date' => '2021-05-12'],
                    ['name' => 'Zaidan Al-Fatih', 'unit' => 'SD', 'class_name' => 'SD 3 - Ibnu Sina', 'nis' => '20241002', 'birth_date' => '2017-08-19'],
                ],
            ],
            [
                'kk_number' => '3573011809150002',
                'access_code' => 'KK-SALEH02',
                'parent_name' => 'Ibu Siti Rahmawati',
                'phone' => '081211110002',
                'children' => [
                    ['name' => 'Nayla Azkadina', 'unit' => 'PAUD', 'class_name' => 'TPA Al-Kautsar', 'nis' => '20271003', 'birth_date' => '2022-03-04'],
                    ['name' => 'Raka Pratama', 'unit' => 'SMP', 'class_name' => 'SMP 8 - Al Farabi', 'nis' => '20211004', 'birth_date' => '2013-09-18'],
                ],
            ],
            [
                'kk_number' => '3573012203180003',
                'access_code' => 'KK-SALEH03',
                'parent_name' => 'Bapak Hendra Wijaya',
                'phone' => '081211110003',
                'children' => [
                    ['name' => 'Kiano Arkanza', 'unit' => 'PAUD', 'class_name' => 'KB Bintang', 'nis' => '20271005', 'birth_date' => '2023-01-22'],
                ],
            ],
            [
                'kk_number' => '3573010904110004',
                'access_code' => 'KK-SALEH04',
                'parent_name' => 'Ibu Ratna Kusumawardani',
                'phone' => '081211110004',
                'children' => [
                    ['name' => 'Alya Putri', 'unit' => 'SD', 'class_name' => 'SD 5 - Umar', 'nis' => '20221006', 'birth_date' => '2015-04-09'],
                    ['name' => 'Bagas Putra', 'unit' => 'SMP', 'class_name' => 'SMP 7 - Khalid', 'nis' => '20201007', 'birth_date' => '2014-07-15'],
                    ['name' => 'Cinta Kirana', 'unit' => 'PAUD', 'class_name' => 'TK A - Cendrawasih', 'nis' => '20271008', 'birth_date' => '2021-11-28'],
                ],
            ],
        ];

        foreach ($demoFamilies as $fam) {
            Family::updateOrCreate(
                ['event_id' => $event->id, 'kk_number' => $fam['kk_number']],
                [
                    'access_code' => $fam['access_code'],
                    'parent_name' => $fam['parent_name'],
                    'phone' => $fam['phone'],
                    'children' => $fam['children'],
                    'max_free_tickets' => 2,
                    'is_active' => true,
                ]
            );
        }

        $tenantUser1 = User::updateOrCreate(
            ['email' => 'tenant1@galaksi.test'],
            [
                'name' => 'Kasir Kopi Bintang',
                'phone' => '081200000011',
                'password' => 'password',
                'role' => UserRole::TENANT,
                'is_active' => true,
            ]
        );

        $tenant1 = Tenant::updateOrCreate(
            ['event_id' => $event->id, 'code' => 'TNT-01'],
            [
                'user_id' => $tenantUser1->id,
                'name' => 'Kopi & Matcha Bintang',
                'category' => 'Minuman & Snack',
                'booth_number' => 'Booth A-01',
                'logo_path' => '/images/galaksi/tenant-kopi.jpg',
                'description' => 'Kopi susu gula aren, matcha latte, dan pastry hangat.',
                'is_open' => true,
                'is_active' => true,
            ]
        );

        MenuItem::updateOrCreate(
            ['tenant_id' => $tenant1->id, 'name' => 'Es Kopi Susu Galaksi'],
            [
                'price' => 22000,
                'image_path' => '/images/galaksi/menu-kopi-susu.jpg',
                'description' => 'Espresso arabika dengan susu segar & gula aren.',
                'is_available' => true,
                'sort_order' => 1,
            ]
        );
        MenuItem::updateOrCreate(
            ['tenant_id' => $tenant1->id, 'name' => 'Croissant Cokelat'],
            [
                'price' => 25000,
                'image_path' => '/images/galaksi/menu-croissant.jpg',
                'description' => 'Croissant renyah isi cokelat lumer.',
                'is_available' => true,
                'sort_order' => 2,
            ]
        );

        $tenantUser2 = User::updateOrCreate(
            ['email' => 'tenant2@galaksi.test'],
            [
                'name' => 'Kasir Bakmie Nusantara',
                'phone' => '081200000012',
                'password' => 'password',
                'role' => UserRole::TENANT,
                'is_active' => true,
            ]
        );

        $tenant2 = Tenant::updateOrCreate(
            ['event_id' => $event->id, 'code' => 'TNT-02'],
            [
                'user_id' => $tenantUser2->id,
                'name' => 'Dapur Bakmie Nusantara',
                'category' => 'Makanan Berat',
                'booth_number' => 'Booth B-04',
                'logo_path' => '/images/galaksi/tenant-bakmie.jpg',
                'description' => 'Aneka rice bowl, bakmie ayam jamur, dan dimsum.',
                'is_open' => true,
                'is_active' => true,
            ]
        );

        MenuItem::updateOrCreate(
            ['tenant_id' => $tenant2->id, 'name' => 'Rice Bowl Chicken Teriyaki'],
            [
                'price' => 35000,
                'image_path' => '/images/galaksi/menu-ricebowl.jpg',
                'description' => 'Nasi hangat, ayam teriyaki crispy, dan salad.',
                'is_available' => true,
                'sort_order' => 1,
            ]
        );
        MenuItem::updateOrCreate(
            ['tenant_id' => $tenant2->id, 'name' => 'Dimsum Ayam Udang (4 pcs)'],
            [
                'price' => 28000,
                'image_path' => '/images/galaksi/menu-dimsum.jpg',
                'description' => 'Disajikan hangat dengan saus chili oil.',
                'is_available' => true,
                'sort_order' => 2,
            ]
        );

        $runnerUser1 = User::updateOrCreate(
            ['email' => 'runner1@galaksi.test'],
            [
                'name' => 'Runner Andi',
                'phone' => '081200000021',
                'password' => 'password',
                'role' => UserRole::RUNNER,
                'is_active' => true,
            ]
        );

        Runner::updateOrCreate(
            ['user_id' => $runnerUser1->id],
            [
                'event_id' => $event->id,
                'code' => 'RNR-01',
                'phone' => '081200000021',
                'zone_note' => 'Area Plaza & Sayap Barat',
                'availability_status' => 'online',
                'last_seen_at' => now(),
            ]
        );

        $defaultSponsors = [
            ['name' => 'PROFAST', 'tier_type' => 'main', 'role_label' => 'Sponsor Utama Acara', 'image_path' => '/images/galaksi/sponsors/sponsor-profast.png', 'sort_order' => 1],
            ['name' => 'Vauza Tamma Abadi', 'tier_type' => 'main', 'role_label' => 'Sponsor Utama Perjalanan & Kemitraan', 'image_path' => '/images/galaksi/sponsors/sponsor-vauza.png', 'sort_order' => 2],
            ['name' => 'Arle', 'tier_type' => 'partner', 'role_label' => 'Collaboration Partner', 'image_path' => '/images/galaksi/sponsors/partner-arle.jpg', 'sort_order' => 3],
            ['name' => 'SACLA Official 1', 'tier_type' => 'partner', 'role_label' => 'Collaboration Partner', 'image_path' => '/images/galaksi/sponsors/partner-sacla-1.jpg', 'sort_order' => 4],
            ['name' => 'SACLA Official 2', 'tier_type' => 'partner', 'role_label' => 'Collaboration Partner', 'image_path' => '/images/galaksi/sponsors/partner-sacla-2.jpg', 'sort_order' => 5],
            ['name' => 'SACLA Official 3', 'tier_type' => 'partner', 'role_label' => 'Collaboration Partner', 'image_path' => '/images/galaksi/sponsors/partner-sacla-3.jpg', 'sort_order' => 6],
            ['name' => 'SACLA Official', 'tier_type' => 'partner', 'role_label' => 'Collaboration Partner', 'image_path' => '/images/galaksi/sponsors/partner-sacla-4.jpg', 'sort_order' => 7],
            ['name' => 'Mitra UMKM 1', 'tier_type' => 'partner', 'role_label' => 'Mitra UMKM', 'image_path' => '/images/galaksi/sponsors/partner-umkm-1.jpg', 'sort_order' => 8],
            ['name' => 'Mitra UMKM 2', 'tier_type' => 'partner', 'role_label' => 'Mitra UMKM', 'image_path' => '/images/galaksi/sponsors/partner-umkm-2.jpg', 'sort_order' => 9],
            ['name' => 'Mitra UMKM 3', 'tier_type' => 'partner', 'role_label' => 'Mitra UMKM', 'image_path' => '/images/galaksi/sponsors/partner-umkm-3.jpg', 'sort_order' => 10],
            ['name' => 'Mitra UMKM 4', 'tier_type' => 'partner', 'role_label' => 'Mitra UMKM', 'image_path' => '/images/galaksi/sponsors/partner-umkm-4.jpg', 'sort_order' => 11],
            ['name' => 'Jeruk Bahagia', 'tier_type' => 'partner', 'role_label' => 'Mitra UMKM', 'image_path' => '/images/galaksi/sponsors/partner-jeruk-bahagia.png', 'sort_order' => 12],
        ];

        foreach ($defaultSponsors as $sp) {
            Sponsor::updateOrCreate(
                ['event_id' => $event->id, 'name' => $sp['name']],
                [
                    'tier_type' => $sp['tier_type'],
                    'role_label' => $sp['role_label'],
                    'image_path' => $sp['image_path'],
                    'sort_order' => $sp['sort_order'],
                    'is_active' => true,
                ]
            );
        }

        $defaultCoverages = [
            [
                'title' => 'Pentas Kolaborasi Talenta & Seni Siswa SAANS',
                'media_type' => 'photo',
                'category' => 'Pentas Seni',
                'media_url' => '/images/galaksi/promo-festival.jpg',
                'thumbnail_url' => '/images/galaksi/promo-festival.jpg',
                'summary' => 'Cuplikan persiapan dan penampilan siswa lintas jenjang PAUD, SD, hingga SMP Sekolah Alam Anak Saleh di panggung utama Graha Cakrawala UM.',
                'published_label' => 'Sorotan Utama',
                'is_featured' => true,
                'sort_order' => 1,
            ],
            [
                'title' => 'Suasana Panggung & Zona Penonton Graha Cakrawala UM',
                'media_type' => 'photo',
                'category' => 'Venue & Panggung',
                'media_url' => '/images/galaksi/promo-vvip.jpg',
                'thumbnail_url' => '/images/galaksi/promo-vvip.jpg',
                'summary' => 'Tata panggung, kursi VVIP, serta zona penonton VIP 1, VIP 2, dan Festival untuk kenyamanan keluarga GALAKSI 2027.',
                'published_label' => 'Venue Resmi',
                'is_featured' => false,
                'sort_order' => 2,
            ],
            [
                'title' => 'Antusiasme Bazar Kuliner & UMKM Keluarga SAANS',
                'media_type' => 'photo',
                'category' => 'Bazar & UMKM',
                'media_url' => '/images/galaksi/promo-bazar.jpg',
                'thumbnail_url' => '/images/galaksi/promo-bazar.jpg',
                'summary' => 'Beragam booth makanan hangat, kopi artisan, dessert, dan karya UMKM keluarga yang siap dipesan langsung lewat sistem digital Hub Bazar Utama.',
                'published_label' => 'Expo Kuliner',
                'is_featured' => false,
                'sort_order' => 3,
            ],
            [
                'title' => 'Klip Sajian Kopi & Pastry Tenant Bazar',
                'media_type' => 'photo',
                'category' => 'Bazar & UMKM',
                'media_url' => '/images/galaksi/tenant-kopi.jpg',
                'thumbnail_url' => '/images/galaksi/tenant-kopi.jpg',
                'summary' => 'Salah satu tenant minuman dan pastry favorit yang melayani pesanan pengunjung melalui pengambilan Hub tanpa antre.',
                'published_label' => 'Tenant Pilihan',
                'is_featured' => false,
                'sort_order' => 4,
            ],
            [
                'title' => 'GALAKSI 2027 Hadirkan Sistem e-Ticket QR & Bazar Digital Terpadu',
                'media_type' => 'article',
                'category' => 'Liputan Acara',
                'media_url' => '/images/galaksi/promo-vvip.jpg',
                'thumbnail_url' => '/images/galaksi/promo-vvip.jpg',
                'summary' => 'Panitia GALAKSI Sekolah Alam Anak Saleh menghadirkan alur check-in QR real-time untuk 1.000+ penonton di Graha Cakrawala UM serta pemesanan bazar terhubung kurir runner.',
                'published_label' => 'Publikasi Resmi',
                'is_featured' => false,
                'sort_order' => 5,
            ],
        ];

        foreach ($defaultCoverages as $cv) {
            Coverage::updateOrCreate(
                ['event_id' => $event->id, 'title' => $cv['title']],
                [
                    'media_type' => $cv['media_type'],
                    'category' => $cv['category'],
                    'media_url' => $cv['media_url'],
                    'thumbnail_url' => $cv['thumbnail_url'],
                    'summary' => $cv['summary'],
                    'published_label' => $cv['published_label'],
                    'is_featured' => $cv['is_featured'],
                    'sort_order' => $cv['sort_order'],
                    'is_active' => true,
                ]
            );
        }
    }
}
