<?php

namespace App\Services\Settings;

use App\Enums\UserRole;
use App\Models\Event;
use App\Models\SiteSetting;
use App\Models\User;
use App\Services\Payment\WinpayVaChannels;
use App\Support\PhoneNumber;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class SiteSettingService
{
    /** @var array<int|string, array<string, mixed>> */
    private static array $requestCmsMemo = [];

    public static function forgetAllCaches(): void
    {
        self::$requestCmsMemo = [];

        try {
            Cache::forget('galaksi:runtime_env_overrides');
            Cache::forget('galaksi:active_event_id');
            Cache::forget('galaksi:active_event_shell');
            Cache::forget('galaksi:cms:default');

            $trackedIds = Cache::get('galaksi:cms:event_ids', []);
            if (is_array($trackedIds)) {
                foreach ($trackedIds as $id) {
                    Cache::forget("galaksi:cms:{$id}");
                }
            }
            Cache::forget('galaksi:cms:event_ids');
        } catch (\Throwable) {
            // Safe fallback if cache store is unavailable during bootstrap.
        }
    }

    /**
     * Secret setting keys that are masked in the Admin UI unless explicitly updated.
     */
    public const SECRET_KEYS = [
        'winpay_secret_key',
        'winpay_private_key',
        'winpay_sandbox_private_key',
        'winpay_production_private_key',
        'fonnte_token',
        'reverb_app_secret',
        'vapid_private_key',
    ];

    /**
     * Mapping between DB site_settings keys and Laravel runtime config + .env keys.
     */
    public const ENV_CONFIG_MAP = [
        'app_name' => ['env' => 'APP_NAME', 'config' => 'app.name', 'group' => 'env_app'],
        'app_url' => ['env' => 'APP_URL', 'config' => 'app.url', 'group' => 'env_app'],
        'app_locale' => ['env' => 'APP_LOCALE', 'config' => 'app.locale', 'group' => 'env_app'],
        'app_debug' => ['env' => 'APP_DEBUG', 'config' => 'app.debug', 'group' => 'env_app', 'type' => 'bool'],
        'payment_driver' => ['env' => 'PAYMENT_DRIVER', 'config' => 'services.winpay.driver', 'group' => 'env_payment'],
        'winpay_env' => ['env' => 'WINPAY_ENV', 'config' => 'services.winpay.env', 'group' => 'env_payment'],
        'winpay_base_url' => ['env' => 'WINPAY_BASE_URL', 'config' => 'services.winpay.base_url', 'group' => 'env_payment'],
        'winpay_merchant_id' => ['env' => 'WINPAY_MERCHANT_ID', 'config' => 'services.winpay.merchant_id', 'group' => 'env_payment'],
        'winpay_partner_id' => ['env' => 'WINPAY_PARTNER_ID', 'config' => 'services.winpay.partner_id', 'group' => 'env_payment'],
        'winpay_channel_id' => ['env' => 'WINPAY_CHANNEL_ID', 'config' => 'services.winpay.channel_id', 'group' => 'env_payment'],
        'winpay_terminal_id' => ['env' => 'WINPAY_TERMINAL_ID', 'config' => 'services.winpay.terminal_id', 'group' => 'env_payment'],
        'winpay_sub_merchant_id' => ['env' => 'WINPAY_SUB_MERCHANT_ID', 'config' => 'services.winpay.sub_merchant_id', 'group' => 'env_payment'],
        'winpay_secret_key' => ['env' => 'WINPAY_SECRET_KEY', 'config' => 'services.winpay.secret_key', 'group' => 'env_payment'],
        'winpay_private_key' => ['env' => 'WINPAY_PRIVATE_KEY', 'config' => 'services.winpay.private_key', 'group' => 'env_payment'],
        'winpay_private_key_path' => ['env' => 'WINPAY_PRIVATE_KEY_PATH', 'config' => 'services.winpay.private_key_path', 'group' => 'env_payment'],
        'winpay_public_key' => ['env' => 'WINPAY_PUBLIC_KEY', 'config' => 'services.winpay.public_key', 'group' => 'env_payment'],
        'winpay_sandbox_base_url' => ['env' => 'WINPAY_SANDBOX_BASE_URL', 'config' => 'services.winpay.sandbox_base_url', 'group' => 'env_payment'],
        'winpay_sandbox_merchant_id' => ['env' => 'WINPAY_SANDBOX_MERCHANT_ID', 'config' => 'services.winpay.sandbox_merchant_id', 'group' => 'env_payment'],
        'winpay_sandbox_partner_id' => ['env' => 'WINPAY_SANDBOX_PARTNER_ID', 'config' => 'services.winpay.sandbox_partner_id', 'group' => 'env_payment'],
        'winpay_sandbox_private_key' => ['env' => 'WINPAY_SANDBOX_PRIVATE_KEY', 'config' => 'services.winpay.sandbox_private_key', 'group' => 'env_payment'],
        'winpay_sandbox_public_key' => ['env' => 'WINPAY_SANDBOX_PUBLIC_KEY', 'config' => 'services.winpay.sandbox_public_key', 'group' => 'env_payment'],
        'winpay_production_base_url' => ['env' => 'WINPAY_PRODUCTION_BASE_URL', 'config' => 'services.winpay.production_base_url', 'group' => 'env_payment'],
        'winpay_production_merchant_id' => ['env' => 'WINPAY_PRODUCTION_MERCHANT_ID', 'config' => 'services.winpay.production_merchant_id', 'group' => 'env_payment'],
        'winpay_production_partner_id' => ['env' => 'WINPAY_PRODUCTION_PARTNER_ID', 'config' => 'services.winpay.production_partner_id', 'group' => 'env_payment'],
        'winpay_production_private_key' => ['env' => 'WINPAY_PRODUCTION_PRIVATE_KEY', 'config' => 'services.winpay.production_private_key', 'group' => 'env_payment'],
        'winpay_production_public_key' => ['env' => 'WINPAY_PRODUCTION_PUBLIC_KEY', 'config' => 'services.winpay.production_public_key', 'group' => 'env_payment'],
        'whatsapp_driver' => ['env' => 'WHATSAPP_DRIVER', 'config' => 'services.fonnte.driver', 'group' => 'env_whatsapp'],
        'fonnte_token' => ['env' => 'FONNTE_TOKEN', 'config' => 'services.fonnte.token', 'group' => 'env_whatsapp'],
        'fonnte_endpoint' => ['env' => 'FONNTE_ENDPOINT', 'config' => 'services.fonnte.endpoint', 'group' => 'env_whatsapp'],
        'broadcast_connection' => ['env' => 'BROADCAST_CONNECTION', 'config' => 'broadcasting.default', 'group' => 'env_realtime'],
        'reverb_app_id' => ['env' => 'REVERB_APP_ID', 'config' => 'reverb.apps.apps.0.app_id', 'group' => 'env_realtime'],
        'reverb_app_key' => ['env' => 'REVERB_APP_KEY', 'config' => 'reverb.apps.apps.0.key', 'group' => 'env_realtime'],
        'reverb_app_secret' => ['env' => 'REVERB_APP_SECRET', 'config' => 'reverb.apps.apps.0.secret', 'group' => 'env_realtime'],
        'reverb_host' => ['env' => 'REVERB_HOST', 'config' => 'reverb.servers.reverb.hostname', 'group' => 'env_realtime'],
        'reverb_port' => ['env' => 'REVERB_PORT', 'config' => 'reverb.servers.reverb.port', 'group' => 'env_realtime'],
        'reverb_scheme' => ['env' => 'REVERB_SCHEME', 'config' => 'reverb.apps.apps.0.options.scheme', 'group' => 'env_realtime'],
        'vapid_subject' => ['env' => 'VAPID_SUBJECT', 'config' => 'services.webpush.subject', 'group' => 'env_realtime'],
        'vapid_public_key' => ['env' => 'VAPID_PUBLIC_KEY', 'config' => 'services.webpush.public_key', 'group' => 'env_realtime'],
        'vapid_private_key' => ['env' => 'VAPID_PRIVATE_KEY', 'config' => 'services.webpush.private_key', 'group' => 'env_realtime'],
    ];

    public static function defaultCms(): array
    {
        return [
            'organizer_name' => 'Sekolah Alam Anak Saleh',
            'open_gate_label' => 'Open Gate 07.30 WIB',
            'event_date_label' => 'Sabtu, 16 Januari 2027',
            'parent_dialog_title' => 'Wali Murid SAANS?',
            'parent_dialog_body' => 'Wali Murid otomatis dapat 2 tiket Festival gratis & akses Kursi VVIP.',
            'parent_dialog_button' => 'Klaim Sekarang',
            'promo_cards' => [
                [
                    'slug' => 'pentas-seni-tiket-festival',
                    'badge' => 'Informasi Acara & Pentas',
                    'title' => 'Pentas Seni & Tiket Festival',
                    'subtitle' => 'Tiket Festival terbuka untuk Umum · Wali Murid otomatis dapat 2 tiket gratis',
                    'detail' => "Panggung Utama GALAKSI 2027 menghadirkan kolaborasi seni, tahfidz, musik, dan karya prestasi siswa jenjang PAUD, SD, hingga SMP Sekolah Alam Anak Saleh di Graha Cakrawala Universitas Negeri Malang.\n\nOpen Gate dimulai pukul 07.30 WIB dengan alur registrasi cepat berbasis QR e-Ticket. Wali Murid SAANS berhak mengklaim 2 tiket Festival gratis menggunakan Nomor KK, sementara masyarakat umum dapat membeli tiket Festival langsung secara online.",
                    'highlights' => [
                        'Lokasi: Graha Cakrawala, Universitas Negeri Malang',
                        'Jadwal: Sabtu, 16 Januari 2027 · Open Gate 07.30 WIB',
                        'Penampilan kolaborasi siswa PAUD, SD, dan SMP SAANS',
                        'Wali Murid otomatis mendapat 2 tiket Festival gratis via Nomor KK',
                    ],
                    'widget' => 'rundown',
                    'cta_label' => 'Pesan / Klaim Tiket Festival',
                    'cta_href' => '/e-ticket?tier=FESTIVAL',
                    'secondary_cta_label' => 'Masuk Akun Wali Murid',
                    'secondary_cta_href' => '/masuk',
                    'href' => '/informasi/pentas-seni-tiket-festival',
                    'image' => '/images/galaksi/promo-festival.jpg?v=2',
                    'is_active' => true,
                    'show_on_home' => true,
                ],
                [
                    'slug' => 'zona-vip-kursi-vvip',
                    'badge' => 'Informasi Venue & Zona Kursi',
                    'title' => 'Zona VIP & Kursi VVIP',
                    'subtitle' => 'VIP 1 & VIP 2 untuk Umum · Kursi VVIP khusus Wali Murid SAANS',
                    'detail' => "Auditorium Graha Cakrawala UM ditata ke dalam beberapa zona menonton agar seluruh keluarga dan tamu undangan mendapatkan kenyamanan serta sudut pandang terbaik ke panggung utama.\n\nTersedia Zona Festival, Zona Baris Belakang VIP 2, Barisan Depan VIP 1 (terdekat ke panggung) untuk umum maupun upgrade Wali Murid, serta Kursi Bernomor VVIP khusus Wali Murid SAANS (paket 2 kursi lengkap dengan bonus Voucher Bazar Rp25.000/tiket). Penukaran gelang warna zona dilakukan saat check-in QR di meja resepsionis.",
                    'highlights' => [
                        'Festival: Area tribun/reguler terbuka untuk umum & gratis 2× via KK',
                        'VIP 2: Baris belakang zona VVIP & VIP 1 dengan sudut pandang luas ke panggung',
                        'VIP 1: Barisan depan terdekat menuju panggung utama',
                        'VVIP: Kursi bernomor khusus Wali Murid (paket 2 kursi + voucher bazar)',
                    ],
                    'widget' => 'tiers',
                    'cta_label' => 'Lihat Kategori & Pilih Kursi',
                    'cta_href' => '/e-ticket',
                    'secondary_cta_label' => 'Klaim & Seat Map VVIP',
                    'secondary_cta_href' => '/masuk',
                    'href' => '/informasi/zona-vip-kursi-vvip',
                    'image' => '/images/galaksi/promo-vvip.jpg?v=2',
                    'is_active' => true,
                    'show_on_home' => true,
                ],
                [
                    'slug' => 'bazar-kuliner-galaksi',
                    'badge' => 'Informasi Bazar & Booth',
                    'title' => 'Bazar Kuliner GALAKSI',
                    'subtitle' => 'Pesan menu tenant tanpa antre lewat HP',
                    'detail' => "Selain pentas seni di auditorium utama, halaman plaza Graha Cakrawala UM diramaikan oleh Bazar Kuliner & Karya UMKM GALAKSI 2027. Puluhan booth terkurasi terbagi ke dalam 4 zona utama mulai dari minuman & pastry, makanan berat, dessert, hingga mitra UMKM.\n\nSistem pemesanan dirancang serba digital: pengunjung cukup memilih menu dari katalog HP, bayar lewat QRIS, lalu mengambil pesanan matang di Hub Bazar Utama tanpa harus berdiri mengantre di depan stan.",
                    'highlights' => [
                        'Bazar dibuka bersamaan dengan Open Gate pukul 07.30 WIB',
                        '4 Zona Teratur: Minuman/Pastry, Makanan Berat, Dessert & UMKM',
                        'Order online dari kursi auditorium & ambil di Hub Bazar Utama',
                        'Voucher Bazar dari tiket VVIP bisa langsung ditukarkan saat checkout',
                    ],
                    'widget' => 'bazar_zones',
                    'cta_label' => 'Buka Katalog & Pesan Menu',
                    'cta_href' => '/bazar',
                    'secondary_cta_label' => 'Lihat Info & Denah Booth',
                    'secondary_cta_href' => '/info-booth',
                    'href' => '/informasi/bazar-kuliner-galaksi',
                    'image' => '/images/galaksi/promo-bazar.jpg',
                    'is_active' => true,
                    'show_on_home' => true,
                ],
            ],
            'public_visibility' => self::defaultPublicVisibility(),
            'rundown_items' => [
                [
                    'time' => '07.30 WIB',
                    'title' => 'Open Gate & Bazar Kuliner',
                    'desc' => 'Registrasi QR e-Ticket dan pembukaan seluruh booth kuliner.',
                ],
                [
                    'time' => '08.30 WIB',
                    'title' => 'Opening & Tari Kolosal',
                    'desc' => 'Pembukaan resmi GALAKSI 2027 beserta parade talenta pembuka.',
                ],
                [
                    'time' => '09.30 WIB',
                    'title' => 'Pentas Talenta Seni & Prestasi',
                    'desc' => 'Penampilan kolaborasi siswa PAUD, SD, hingga SMP SAANS.',
                ],
                [
                    'time' => '12.00 WIB',
                    'title' => 'Puncak Apresiasi & Penutup',
                    'desc' => 'Penganugerahan karya prestasi siswa dan penutupan acara.',
                ],
            ],
            'venue_guides' => [
                [
                    'key' => 'lokasi',
                    'title' => 'Lokasi & Area Parkir',
                    'desc' => 'Graha Cakrawala UM, Jl. Cakrawala Malang. Area parkir tersedia di halaman selatan gedung.',
                    'badgeClass' => 'bg-[#E3F4F0] text-[#007B69]',
                ],
                [
                    'key' => 'gate',
                    'title' => 'Waktu Open Gate',
                    'desc' => 'Gerbang dibuka pukul 07.30 WIB. Disarankan hadir 30 menit sebelum sesi pembukaan.',
                    'badgeClass' => 'bg-[#FCF2DC] text-[#B87D14]',
                ],
                [
                    'key' => 'checkin',
                    'title' => 'Check-in QR e-Ticket',
                    'desc' => 'Tunjukkan QR e-Ticket di HP Anda saat masuk untuk pemindaian cepat dan penukaran gelang.',
                    'badgeClass' => 'bg-[#E8F3FC] text-[#155E95]',
                ],
            ],
            'tier_notes' => [
                'FESTIVAL' => 'Zona Festival · Dapat dibeli umum · Wali Murid otomatis dapat 2 tiket gratis',
                'VIP2' => 'Zona Baris Belakang VIP · Sudut pandang luas ke panggung utama',
                'VIP1' => 'Barisan Depan VIP · Posisi terdekat menuju panggung utama',
                'VVIP' => 'Khusus Wali Murid SAANS · Pilih 2 kursi VVIP & bonus Voucher Bazar Rp25.000/tiket',
            ],
            'bazar_eyebrow' => 'Expo Kuliner GALAKSI',
            'bazar_heading' => 'Bazar F&B & Kuliner',
            'bazar_subheading' => 'Pesan menu favorit lewat HP tanpa perlu mengantre di booth.',
            'bazar_zones' => [
                ['code' => 'Zona A', 'title' => 'Minuman & Pastry', 'booths' => 'A-01 s/d A-06', 'dotClass' => 'bg-[#007B69]'],
                ['code' => 'Zona B', 'title' => 'Makanan Berat', 'booths' => 'B-01 s/d B-08', 'dotClass' => 'bg-[#C84B31]'],
                ['code' => 'Zona C', 'title' => 'Dessert & Camilan', 'booths' => 'C-01 s/d C-06', 'dotClass' => 'bg-[#D4A024]'],
                ['code' => 'Zona D', 'title' => 'Mitra UMKM & Karya', 'booths' => 'D-01 s/d D-08', 'dotClass' => 'bg-[#155E95]'],
            ],
            'eticket_headline' => 'Pesan & Kelola e-Ticket Anda',
            'eticket_subheadline' => 'Pilih kategori kursi terbaik atau cek kembali e-Ticket beserta QR check-in yang sudah aktif.',
            'infobooth_headline' => 'Info Booth, Denah & Pendaftaran Tenant',
            'infobooth_subheadline' => 'Pantau ketersediaan booth per zona, cek nomor booth yang masih kosong pada denah area bazar, dan daftarkan tenant Anda langsung di sini.',
            'liputan_eyebrow' => 'Dokumentasi & Publikasi',
            'liputan_headline' => 'Liputan Momen & Karya GALAKSI',
            'liputan_subheadline' => 'Kumpulan foto, video highlight, siaran langsung, serta akun media sosial resmi Gelaran Aktualisasi Talenta, Seni dan Prestasi Sekolah Alam Anak Saleh.',
            'livestream_enabled' => true,
            'livestream_title' => 'Siaran Langsung Panggung Utama GALAKSI 2027',
            'livestream_status' => 'Sabtu, 16 Januari 2027 · Mulai 07.30 WIB di Graha Cakrawala UM',
            'livestream_url' => 'https://www.youtube.com/@sekolahalamanaksaleh',
            'livestream_is_live' => false,
            'social_links_enabled' => true,
            'social_links' => [
                [
                    'platform' => 'Instagram',
                    'label' => '@sekolahalamanaksaleh',
                    'url' => 'https://www.instagram.com/sekolahalamanaksaleh/',
                    'is_active' => true,
                ],
                [
                    'platform' => 'YouTube',
                    'label' => 'SAANS Official TV',
                    'url' => 'https://www.youtube.com/@sekolahalamanaksaleh',
                    'is_active' => true,
                ],
                [
                    'platform' => 'TikTok',
                    'label' => '@saans.malang',
                    'url' => 'https://www.tiktok.com/@saans.malang',
                    'is_active' => true,
                ],
                [
                    'platform' => 'Website Sekolah',
                    'label' => 'saans.sch.id',
                    'url' => 'https://saans.sch.id',
                    'is_active' => true,
                ],
                [
                    'platform' => 'Website GALAKSI',
                    'label' => 'galaksi.saans.sch.id',
                    'url' => 'https://galaksi.saans.sch.id',
                    'is_active' => true,
                ],
            ],
            'sponsor_hero_eyebrow' => 'Kemitraan & Kolaborasi',
            'sponsor_hero_title' => 'Bagian dari Perjalanan Talenta Anak Saleh',
            'sponsor_hero_desc' => 'Apresiasi mendalam bagi para sponsor dan mitra kolaborasi yang membersamai terselenggaranya Gelaran Aktualisasi Talenta, Seni dan Prestasi GALAKSI 2027 di Graha Cakrawala UM.',
            'sponsor_impacts' => [
                [
                    'key' => 'audience',
                    'title' => '1.000+ Keluarga & Publik',
                    'desc' => 'Menjangkau wali murid lintas jenjang PAUD, SD, SMP Sekolah Alam Anak Saleh serta pengunjung umum Malang Raya.',
                    'badgeClass' => 'bg-[#E3F4F0] text-[#007B69]',
                ],
                [
                    'key' => 'exposure',
                    'title' => 'Eksposur Panggung & Digital',
                    'desc' => 'Penempatan logo pada LED panggung utama Graha Cakrawala UM, portal e-Ticket digital, dan publikasi resmi acara.',
                    'badgeClass' => 'bg-[#FCF2DC] text-[#B87D14]',
                ],
                [
                    'key' => 'branding',
                    'title' => 'Apresiasi & Branding Resmi',
                    'desc' => 'Penyebutan resmi oleh MC utama di panggung Graha Cakrawala UM, materi publikasi digital, dan dokumentasi acara.',
                    'badgeClass' => 'bg-[#E8F3FC] text-[#155E95]',
                ],
            ],
            'notification_sounds' => self::defaultNotificationSounds(),
            'ticket_schedule_flyer' => self::defaultTicketScheduleFlyer(),
        ];
    }

    public function applyRuntimeConfigOverrides(): void
    {
        try {
            $valuesByKey = Cache::get('galaksi:runtime_env_overrides');
            if (! is_array($valuesByKey)) {
                $valuesByKey = SiteSetting::whereIn('key', array_keys(self::ENV_CONFIG_MAP))
                    ->pluck('value', 'key')
                    ->all();
                Cache::put('galaksi:runtime_env_overrides', $valuesByKey, 300);
            }

            if ($valuesByKey === []) {
                return;
            }

            foreach (self::ENV_CONFIG_MAP as $settingKey => $meta) {
                $rawVal = $valuesByKey[$settingKey] ?? null;
                if ($rawVal === null || $rawVal === '') {
                    continue;
                }

                $val = ($meta['type'] ?? 'string') === 'bool'
                    ? filter_var($rawVal, FILTER_VALIDATE_BOOLEAN)
                    : $rawVal;

                config([$meta['config'] => $val]);
            }

            $reverbKey = config('reverb.apps.apps.0.key');
            $reverbHost = config('reverb.servers.reverb.hostname');
            $reverbPort = config('reverb.servers.reverb.port');
            $reverbScheme = config('reverb.apps.apps.0.options.scheme');
            config([
                'broadcasting.connections.reverb.key' => $reverbKey,
                'broadcasting.connections.reverb.secret' => config('reverb.apps.apps.0.secret'),
                'broadcasting.connections.reverb.app_id' => config('reverb.apps.apps.0.app_id'),
                'broadcasting.connections.reverb.options.host' => $reverbHost,
                'broadcasting.connections.reverb.options.port' => $reverbPort ? (int) $reverbPort : 8080,
                'broadcasting.connections.reverb.options.scheme' => $reverbScheme ?: 'http',
                'broadcasting.connections.reverb.options.useTLS' => ($reverbScheme ?: 'http') === 'https',
            ]);
        } catch (\Throwable) {
            // Skip safely before initial migration or during bootstrap.
        }
    }

    public function getActiveEventId(): ?int
    {
        return $this->resolveActiveEventId();
    }

    public function getActiveEventShell(): ?array
    {
        try {
            $cached = Cache::get('galaksi:active_event_shell');
            if (is_array($cached)) {
                return $cached['exists'] ? $cached['data'] : null;
            }

            $event = Event::where('is_active', true)->first([
                'id',
                'name',
                'edition_year',
                'edition_label',
                'tagline',
                'venue_name',
                'venue_address',
            ]);

            $payload = $event ? [
                'exists' => true,
                'data' => [
                    'id' => $event->id,
                    'name' => $event->name,
                    'edition_year' => $event->edition_year,
                    'edition_label' => $event->edition_label,
                    'tagline' => $event->tagline,
                    'venue_name' => $event->venue_name,
                    'venue_address' => $event->venue_address,
                ],
            ] : ['exists' => false, 'data' => null];

            Cache::put('galaksi:active_event_shell', $payload, 120);

            return $payload['data'];
        } catch (\Throwable) {
            return null;
        }
    }

    private function resolveActiveEventId(?int $eventId = null): ?int
    {
        if ($eventId) {
            return $eventId;
        }
        try {
            $cached = Cache::get('galaksi:active_event_id');
            if ($cached !== null) {
                return $cached ?: null;
            }

            $resolved = Event::where('is_active', true)->value('id')
                ?? Event::orderBy('id')->value('id');
            Cache::put('galaksi:active_event_id', $resolved ?? 0, 120);

            return $resolved;
        } catch (\Throwable) {
            return null;
        }
    }

    public function getCmsContent(?int $eventId = null): array
    {
        $resolvedEventId = $this->resolveActiveEventId($eventId);
        $memoKey = $resolvedEventId ? (string) $resolvedEventId : 'default';

        if (isset(self::$requestCmsMemo[$memoKey])) {
            return self::$requestCmsMemo[$memoKey];
        }

        $cacheKey = "galaksi:cms:{$memoKey}";

        try {
            $cached = Cache::get($cacheKey);
            if (is_array($cached)) {
                return self::$requestCmsMemo[$memoKey] = $cached;
            }
        } catch (\Throwable) {
            // Fall through to DB read.
        }

        $defaults = self::defaultCms();

        try {
            $hasEventCol = Schema::hasColumn('site_settings', 'event_id');
            if ($hasEventCol) {
                $globalRows = SiteSetting::where('group', 'cms')->whereNull('event_id')->get()->keyBy('key')->toBase();
                $eventRows = $resolvedEventId
                    ? SiteSetting::where('group', 'cms')->where('event_id', $resolvedEventId)->get()->keyBy('key')->toBase()
                    : collect();
                $rows = $globalRows->merge($eventRows);
            } else {
                $rows = SiteSetting::where('group', 'cms')->get()->keyBy('key')->toBase();
            }
            foreach ($defaults as $key => $fallback) {
                $row = $rows->get($key);
                if (! $row || $row->value === null || $row->value === '') {
                    continue;
                }

                if (is_array($fallback)) {
                    $decoded = json_decode($row->value, true);
                    if (is_array($decoded)) {
                        $defaults[$key] = $decoded;
                    }
                } elseif (is_bool($fallback)) {
                    $defaults[$key] = filter_var($row->value, FILTER_VALIDATE_BOOLEAN);
                } else {
                    $defaults[$key] = $row->value;
                }
            }
        } catch (\Throwable) {
            return $defaults;
        }

        $defaults['promo_cards'] = self::normalizePromoCards($defaults['promo_cards'] ?? []);
        $defaults['public_visibility'] = self::normalizePublicVisibility($defaults['public_visibility'] ?? []);
        $defaults['notification_sounds'] = self::normalizeNotificationSounds($defaults['notification_sounds'] ?? []);
        $defaults['rundown_items'] = self::normalizeActiveItems($defaults['rundown_items'] ?? []);
        $defaults['venue_guides'] = self::normalizeActiveItems($defaults['venue_guides'] ?? []);
        $defaults['social_links'] = self::normalizeActiveItems($defaults['social_links'] ?? []);
        $defaults['ticket_schedule_flyer'] = self::normalizeTicketScheduleFlyer($defaults['ticket_schedule_flyer'] ?? []);

        try {
            if ($resolvedEventId) {
                $trackedIds = Cache::get('galaksi:cms:event_ids', []);
                if (! is_array($trackedIds)) {
                    $trackedIds = [];
                }
                if (! in_array($resolvedEventId, $trackedIds, true)) {
                    $trackedIds[] = $resolvedEventId;
                    Cache::put('galaksi:cms:event_ids', $trackedIds, 3600);
                }
            }
            Cache::put($cacheKey, $defaults, 300);
        } catch (\Throwable) {
            // Non-fatal cache write failure.
        }

        return self::$requestCmsMemo[$memoKey] = $defaults;
    }

    /**
     * @param  array<int, array<string, mixed>>  $cards
     * @return array<int, array<string, mixed>>
     */
    public static function normalizePromoCards(array $cards): array
    {
        $defaultCards = self::defaultCms()['promo_cards'];
        $usedSlugs = [];
        $normalized = [];

        foreach (array_values($cards) as $index => $rawCard) {
            if (! is_array($rawCard)) {
                continue;
            }

            $fallback = $defaultCards[$index] ?? $defaultCards[0];
            $title = trim((string) ($rawCard['title'] ?? $fallback['title']));
            $baseSlug = Str::slug((string) ($rawCard['slug'] ?? ''))
                ?: Str::slug($title)
                ?: ('informasi-'.($index + 1));

            $slug = $baseSlug;
            $suffix = 2;
            while (in_array($slug, $usedSlugs, true)) {
                $slug = "{$baseSlug}-{$suffix}";
                $suffix++;
            }
            $usedSlugs[] = $slug;

            $rawHref = trim((string) ($rawCard['href'] ?? ''));
            $rawCtaHref = trim((string) ($rawCard['cta_href'] ?? ''));
            if ($rawCtaHref === '') {
                $rawCtaHref = ($rawHref !== '' && ! str_starts_with($rawHref, '/informasi'))
                    ? $rawHref
                    : ($fallback['cta_href'] ?? '/e-ticket');
            }

            $rawHighlights = $rawCard['highlights'] ?? ($fallback['highlights'] ?? []);
            $highlights = is_array($rawHighlights)
                ? array_values(array_filter(array_map(fn ($h) => trim((string) $h), $rawHighlights), fn ($h) => $h !== ''))
                : [];

            $widget = (string) ($rawCard['widget'] ?? ($fallback['widget'] ?? 'venue_guides'));
            if (! in_array($widget, ['rundown', 'tiers', 'bazar_zones', 'venue_guides', 'none'], true)) {
                $widget = 'venue_guides';
            }

            $normalized[] = [
                'slug' => $slug,
                'badge' => trim((string) ($rawCard['badge'] ?? '')) ?: ($fallback['badge'] ?? 'Informasi Acara'),
                'title' => $title,
                'subtitle' => trim((string) ($rawCard['subtitle'] ?? ($fallback['subtitle'] ?? ''))),
                'detail' => trim((string) ($rawCard['detail'] ?? '')) ?: ($fallback['detail'] ?? ''),
                'highlights' => $highlights,
                'widget' => $widget,
                'cta_label' => trim((string) ($rawCard['cta_label'] ?? '')) ?: ($fallback['cta_label'] ?? 'Selengkapnya'),
                'cta_href' => $rawCtaHref,
                'secondary_cta_label' => array_key_exists('secondary_cta_label', $rawCard)
                    ? trim((string) ($rawCard['secondary_cta_label'] ?? ''))
                    : ($fallback['secondary_cta_label'] ?? ''),
                'secondary_cta_href' => array_key_exists('secondary_cta_href', $rawCard)
                    ? trim((string) ($rawCard['secondary_cta_href'] ?? ''))
                    : ($fallback['secondary_cta_href'] ?? ''),
                'href' => "/informasi/{$slug}",
                'image' => trim((string) ($rawCard['image'] ?? '')) ?: ($fallback['image'] ?? '/images/galaksi/promo-festival.jpg'),
                'is_active' => array_key_exists('is_active', $rawCard) ? filter_var($rawCard['is_active'], FILTER_VALIDATE_BOOLEAN) : true,
                'show_on_home' => array_key_exists('show_on_home', $rawCard) ? filter_var($rawCard['show_on_home'], FILTER_VALIDATE_BOOLEAN) : true,
            ];
        }

        self::forgetAllCaches();

        return $normalized;
    }

    public static function defaultTicketScheduleFlyer(): array
    {
        return [
            'enabled' => true,
            'vvip_whatsapp' => '',
            'vvip_contact_name' => 'Panitia Ticketing & VVIP',
            'vvip_note' => 'Khusus tiket VVIP dapat dipesan kapan saja meskipun periode pembelian reguler belum dibuka dengan menghubungi panitia.',
        ];
    }

    public static function normalizeTicketScheduleFlyer(mixed $raw): array
    {
        $defaults = self::defaultTicketScheduleFlyer();
        $rawArray = is_array($raw) ? $raw : [];

        $contactName = trim((string) ($rawArray['vvip_contact_name'] ?? ''));
        $note = trim((string) ($rawArray['vvip_note'] ?? ''));

        return [
            'enabled' => array_key_exists('enabled', $rawArray)
                ? filter_var($rawArray['enabled'], FILTER_VALIDATE_BOOLEAN)
                : (bool) $defaults['enabled'],
            'vvip_whatsapp' => trim((string) ($rawArray['vvip_whatsapp'] ?? '')),
            'vvip_contact_name' => $contactName !== '' ? $contactName : $defaults['vvip_contact_name'],
            'vvip_note' => $note !== '' ? $note : $defaults['vvip_note'],
        ];
    }

    /**
     * Build the public & portal schedule flyer payload from the active event and CMS config.
     * Prices are intentionally excluded per committee policy.
     *
     * @param  array<string, mixed>|null  $cms
     * @return array<string, mixed>|null
     */
    public function getPublicTicketScheduleFlyer(?Event $event = null, ?array $cms = null): ?array
    {
        $resolvedEvent = $event ?? Event::where('is_active', true)->first();
        if (! $resolvedEvent) {
            return null;
        }

        $resolvedCms = $cms ?? $this->getCmsContent($resolvedEvent->id);
        $flyer = self::normalizeTicketScheduleFlyer($resolvedCms['ticket_schedule_flyer'] ?? []);

        $parentStatus = $resolvedEvent->ticketPurchaseStatusFor(true);
        $publicStatus = $resolvedEvent->ticketPurchaseStatusFor(false);
        $hasUpcoming = ($parentStatus['reason'] ?? null) === 'upcoming' || ($publicStatus['reason'] ?? null) === 'upcoming';

        $intlPhone = PhoneNumber::toInternational($flyer['vvip_whatsapp']);
        $waUrl = null;
        if ($intlPhone !== '' && strlen($intlPhone) >= 8) {
            $waMessage = "Halo {$flyer['vvip_contact_name']}, saya ingin menanyakan pemesanan tiket VVIP {$resolvedEvent->name}.";
            $waUrl = 'https://wa.me/'.$intlPhone.'?text='.rawurlencode($waMessage);
        }

        $signature = md5((string) json_encode([
            $resolvedEvent->id,
            $flyer['enabled'],
            $parentStatus['starts_at'] ?? null,
            $parentStatus['ends_at'] ?? null,
            $publicStatus['starts_at'] ?? null,
            $publicStatus['ends_at'] ?? null,
            $waUrl,
            $flyer['vvip_contact_name'],
            $flyer['vvip_note'],
        ]));

        return [
            'enabled' => (bool) $flyer['enabled'],
            'has_upcoming' => $hasUpcoming,
            'signature' => $signature,
            'event_id' => $resolvedEvent->id,
            'event_name' => $resolvedEvent->name,
            'event_date_label' => (string) ($resolvedCms['event_date_label'] ?? ''),
            'open_gate_label' => (string) ($resolvedCms['open_gate_label'] ?? ''),
            'venue_name' => (string) ($resolvedEvent->venue_name ?? ''),
            'vvip_contact_name' => $flyer['vvip_contact_name'],
            'vvip_whatsapp' => $flyer['vvip_whatsapp'],
            'vvip_whatsapp_url' => $waUrl,
            'vvip_note' => $flyer['vvip_note'],
            'parent_status' => $parentStatus,
            'public_status' => $publicStatus,
        ];
    }

    public static function defaultPublicVisibility(): array
    {
        return [
            'disabled_behavior' => 'redirect_home',
            'ticket_price_mask' => 'auto',
            'pages' => [
                'eticket' => true,
                'bazar' => true,
                'info_booth' => true,
                'informasi' => true,
                'sponsor' => true,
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
        ];
    }

    public static function normalizePublicVisibility(mixed $raw): array
    {
        $defaults = self::defaultPublicVisibility();
        $rawArray = is_array($raw) ? $raw : [];

        $behavior = (string) ($rawArray['disabled_behavior'] ?? $defaults['disabled_behavior']);
        if (! in_array($behavior, ['redirect_home', 'coming_soon'], true)) {
            $behavior = $defaults['disabled_behavior'];
        }

        $ticketPriceMask = (string) ($rawArray['ticket_price_mask'] ?? $defaults['ticket_price_mask']);
        if (! in_array($ticketPriceMask, ['auto', 'always', 'off'], true)) {
            $ticketPriceMask = $defaults['ticket_price_mask'];
        }

        $pages = [];
        $rawPages = is_array($rawArray['pages'] ?? null) ? $rawArray['pages'] : [];
        foreach ($defaults['pages'] as $key => $defaultVal) {
            $pages[$key] = array_key_exists($key, $rawPages)
                ? filter_var($rawPages[$key], FILTER_VALIDATE_BOOLEAN)
                : $defaultVal;
        }

        $homeSections = [];
        $rawSections = is_array($rawArray['home_sections'] ?? null) ? $rawArray['home_sections'] : [];
        foreach ($defaults['home_sections'] as $key => $defaultVal) {
            $homeSections[$key] = array_key_exists($key, $rawSections)
                ? filter_var($rawSections[$key], FILTER_VALIDATE_BOOLEAN)
                : $defaultVal;
        }

        return [
            'disabled_behavior' => $behavior,
            'ticket_price_mask' => $ticketPriceMask,
            'pages' => $pages,
            'home_sections' => $homeSections,
        ];
    }

    /**
     * Determine whether ticket prices on public/portal views should be masked as "?K".
     *
     * @param  array<string, mixed>|null  $visibility
     * @param  array<string, mixed>|null  $paymentStatus
     */
    public function isTicketPricesMasked(?array $visibility = null, ?array $paymentStatus = null): bool
    {
        $resolvedVisibility = $visibility ?? ($this->getCmsContent()['public_visibility'] ?? self::defaultPublicVisibility());
        $mode = (string) ($resolvedVisibility['ticket_price_mask'] ?? 'auto');

        if ($mode === 'always') {
            return true;
        }
        if ($mode === 'off') {
            return false;
        }

        $status = $paymentStatus ?? $this->getPaymentModeStatus();

        return ($status['active_mode'] ?? 'manual_sim') === 'manual_sim';
    }

    public static function defaultNotificationSounds(): array
    {
        return [
            'vibrate_pattern' => 'standard',
            'library' => [],
            'channels' => [
                'tenant_new_order' => [
                    'enabled' => true,
                    'source' => 'preset',
                    'preset' => 'tenant_cashier',
                    'custom_url' => null,
                    'custom_name' => null,
                    'volume' => 0.9,
                ],
                'runner_job' => [
                    'enabled' => true,
                    'source' => 'preset',
                    'preset' => 'runner_dispatch',
                    'custom_url' => null,
                    'custom_name' => null,
                    'volume' => 0.9,
                ],
                'hub_arrived' => [
                    'enabled' => true,
                    'source' => 'preset',
                    'preset' => 'hub_bell',
                    'custom_url' => null,
                    'custom_name' => null,
                    'volume' => 0.85,
                ],
                'visitor_ready' => [
                    'enabled' => true,
                    'source' => 'preset',
                    'preset' => 'galaksi_chime',
                    'custom_url' => null,
                    'custom_name' => null,
                    'volume' => 0.85,
                ],
                'navbar_test' => [
                    'enabled' => true,
                    'source' => 'preset',
                    'preset' => 'galaksi_chime',
                    'custom_url' => null,
                    'custom_name' => null,
                    'volume' => 0.8,
                ],
            ],
        ];
    }

    public static function normalizeNotificationSounds(mixed $raw): array
    {
        $defaults = self::defaultNotificationSounds();
        $rawArray = is_array($raw) ? $raw : [];

        $validVibrate = ['standard', 'double', 'gentle', 'off'];
        $vibrate = (string) ($rawArray['vibrate_pattern'] ?? $defaults['vibrate_pattern']);
        if (! in_array($vibrate, $validVibrate, true)) {
            $vibrate = $defaults['vibrate_pattern'];
        }

        $library = [];
        $seenUrls = [];
        if (is_array($rawArray['library'] ?? null)) {
            foreach ($rawArray['library'] as $idx => $item) {
                if (! is_array($item)) {
                    continue;
                }
                $url = trim((string) ($item['url'] ?? ''));
                if ($url === '' || isset($seenUrls[$url])) {
                    continue;
                }
                $seenUrls[$url] = true;
                $name = trim((string) ($item['name'] ?? ''));
                $library[] = [
                    'id' => trim((string) ($item['id'] ?? '')) ?: ('audio-'.($idx + 1)),
                    'name' => $name !== '' ? $name : basename($url),
                    'url' => $url,
                ];
            }
        }

        $validPresets = [
            'galaksi_chime',
            'tenant_cashier',
            'runner_dispatch',
            'hub_bell',
            'crystal_sparkle',
            'urgent_double',
            'soft_chime',
            'voice_galaksi',
            'voice_galaksi_detail',
        ];

        $channels = [];
        $rawChannels = is_array($rawArray['channels'] ?? null) ? $rawArray['channels'] : [];
        foreach ($defaults['channels'] as $key => $fallback) {
            $entry = is_array($rawChannels[$key] ?? null) ? $rawChannels[$key] : [];
            $enabled = array_key_exists('enabled', $entry)
                ? filter_var($entry['enabled'], FILTER_VALIDATE_BOOLEAN)
                : $fallback['enabled'];
            $preset = (string) ($entry['preset'] ?? $fallback['preset']);
            if (! in_array($preset, $validPresets, true)) {
                $preset = $fallback['preset'];
            }
            $customUrl = trim((string) ($entry['custom_url'] ?? ''));
            $customName = trim((string) ($entry['custom_name'] ?? ''));
            $source = (string) ($entry['source'] ?? $fallback['source']);
            if (! in_array($source, ['preset', 'custom'], true)) {
                $source = $fallback['source'];
            }
            if ($source === 'custom' && $customUrl === '') {
                $source = 'preset';
            }
            $volume = (float) ($entry['volume'] ?? $fallback['volume']);
            $volume = max(0.1, min(1.0, round($volume, 2)));

            $channels[$key] = [
                'enabled' => $enabled,
                'source' => $source,
                'preset' => $preset,
                'custom_url' => $customUrl !== '' ? $customUrl : null,
                'custom_name' => $customName !== '' ? $customName : ($customUrl !== '' ? basename($customUrl) : null),
                'volume' => $volume,
            ];
        }

        return [
            'vibrate_pattern' => $vibrate,
            'library' => array_slice($library, 0, 20),
            'channels' => $channels,
        ];
    }

    public static function normalizeActiveItems(mixed $raw): array
    {
        if (! is_array($raw)) {
            return [];
        }

        $normalized = [];
        foreach ($raw as $item) {
            if (! is_array($item)) {
                continue;
            }
            $item['is_active'] = array_key_exists('is_active', $item)
                ? filter_var($item['is_active'], FILTER_VALIDATE_BOOLEAN)
                : true;
            $normalized[] = $item;
        }

        self::forgetAllCaches();

        return $normalized;
    }

    public static function isPublicFeatureEnabled(string $feature): bool
    {
        $cms = app(self::class)->getCmsContent();

        return (bool) data_get($cms, "public_visibility.pages.{$feature}", true);
    }

    public function saveCmsContent(array $payload, ?int $eventId = null): void
    {
        $defaults = self::defaultCms();
        $resolvedEventId = $this->resolveActiveEventId($eventId);
        $hasEventCol = Schema::hasTable('site_settings') && Schema::hasColumn('site_settings', 'event_id');

        foreach ($defaults as $key => $defaultVal) {
            if (! array_key_exists($key, $payload)) {
                continue;
            }

            $val = $payload[$key];
            if (is_array($defaultVal)) {
                $stored = json_encode(
                    is_array($val) ? (array_is_list($defaultVal) ? array_values($val) : $val) : $defaultVal,
                    JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
                );
            } elseif (is_bool($defaultVal)) {
                $stored = filter_var($val, FILTER_VALIDATE_BOOLEAN) ? '1' : '0';
            } else {
                $stored = (string) ($val ?? '');
            }

            if ($hasEventCol) {
                SiteSetting::updateOrCreate(
                    ['event_id' => $resolvedEventId, 'key' => $key],
                    [
                        'group' => 'cms',
                        'value' => $stored,
                        'is_secret' => false,
                    ]
                );
            } else {
                SiteSetting::updateOrCreate(
                    ['key' => $key],
                    [
                        'group' => 'cms',
                        'value' => $stored,
                        'is_secret' => false,
                    ]
                );
            }
        }

        self::forgetAllCaches();
    }

    public function getEnvValuesForAdmin(): array
    {
        $hasEventCol = Schema::hasTable('site_settings') && Schema::hasColumn('site_settings', 'event_id');
        $stored = Schema::hasTable('site_settings')
            ? SiteSetting::whereIn('key', array_keys(self::ENV_CONFIG_MAP))
                ->when($hasEventCol, fn ($q) => $q->whereNull('event_id'))
                ->get()
                ->keyBy('key')
            : collect();

        $out = [];
        foreach (self::ENV_CONFIG_MAP as $settingKey => $meta) {
            $dbRow = $stored->get($settingKey);
            $raw = $dbRow?->value;
            if ($raw === null) {
                $configVal = config($meta['config']);
                $raw = is_bool($configVal) ? ($configVal ? 'true' : 'false') : (string) ($configVal ?? '');
            }

            $isSecret = in_array($settingKey, self::SECRET_KEYS, true);
            $out[$settingKey] = $isSecret ? '' : $raw;
            if ($isSecret) {
                $out[$settingKey.'_configured'] = trim((string) $raw) !== '';
                $out[$settingKey.'_preview'] = trim((string) $raw) !== ''
                    ? str_repeat('•', 8).substr((string) $raw, -4)
                    : '';
            }
        }

        // Backwards-compatible fallback so legacy single-mode keys surface in the active Sandbox/Production profile
        $activeMode = ($out['winpay_env'] ?? 'sandbox') === 'production' ? 'production' : 'sandbox';
        foreach (['merchant_id', 'partner_id', 'public_key'] as $field) {
            $modeKey = "winpay_{$activeMode}_{$field}";
            $legacyKey = "winpay_{$field}";
            if (trim((string) ($out[$modeKey] ?? '')) === '' && trim((string) ($out[$legacyKey] ?? '')) !== '') {
                $out[$modeKey] = $out[$legacyKey];
            }
        }
        if (! ($out["winpay_{$activeMode}_private_key_configured"] ?? false) && ($out['winpay_private_key_configured'] ?? false)) {
            $out["winpay_{$activeMode}_private_key_configured"] = true;
            $out["winpay_{$activeMode}_private_key_preview"] = $out['winpay_private_key_preview'] ?? '';
        }

        return $out;
    }

    /**
     * Evaluate current payment mode and credential readiness for Sandbox & Production profiles.
     *
     * @return array{
     *     active_mode: string,
     *     payment_driver: string,
     *     winpay_env: string,
     *     sandbox_ready: bool,
     *     production_ready: bool,
     *     sandbox_missing: array<int, string>,
     *     production_missing: array<int, string>
     * }
     */
    public function getPaymentModeStatus(): array
    {
        $driver = strtolower(trim((string) config('services.winpay.driver', 'manual_sim')));
        $env = strtolower(trim((string) config('services.winpay.env', 'sandbox'))) === 'production' ? 'production' : 'sandbox';

        $activeMode = $driver === 'winpay'
            ? ($env === 'production' ? 'winpay_production' : 'winpay_sandbox')
            : 'manual_sim';

        $legacyPartner = trim((string) config('services.winpay.partner_id'));
        $legacyPrivate = trim((string) config('services.winpay.private_key'));
        $privateKeyPath = trim((string) config('services.winpay.private_key_path'));
        $hasKeyFile = false;
        if ($privateKeyPath !== '') {
            $resolvedPath = is_file($privateKeyPath) ? $privateKeyPath : base_path($privateKeyPath);
            $hasKeyFile = is_file($resolvedPath) && trim((string) @file_get_contents($resolvedPath)) !== '';
        }

        $sandboxPartner = trim((string) config('services.winpay.sandbox_partner_id')) ?: ($env === 'sandbox' ? $legacyPartner : '');
        $sandboxPrivate = trim((string) config('services.winpay.sandbox_private_key')) ?: ($env === 'sandbox' ? $legacyPrivate : '');
        $sandboxMissing = [];
        if ($sandboxPartner === '') {
            $sandboxMissing[] = 'Partner ID Sandbox';
        }
        if ($sandboxPrivate === '' && ! $hasKeyFile) {
            $sandboxMissing[] = 'RSA Private Key Merchant Sandbox';
        }

        $prodPartner = trim((string) config('services.winpay.production_partner_id')) ?: ($env === 'production' ? $legacyPartner : '');
        $prodPrivate = trim((string) config('services.winpay.production_private_key')) ?: ($env === 'production' ? $legacyPrivate : '');
        $prodPublic = trim((string) config('services.winpay.production_public_key')) ?: ($env === 'production' ? trim((string) config('services.winpay.public_key')) : '');
        $productionMissing = [];
        if ($prodPartner === '') {
            $productionMissing[] = 'Partner ID Production';
        }
        if ($prodPrivate === '' && ! $hasKeyFile) {
            $productionMissing[] = 'RSA Private Key Merchant Production';
        }
        if ($prodPublic === '') {
            $productionMissing[] = 'WINPAY Public Key Production';
        }

        return [
            'active_mode' => $activeMode,
            'payment_driver' => $driver === 'winpay' ? 'winpay' : 'manual_sim',
            'winpay_env' => $env,
            'sandbox_ready' => empty($sandboxMissing),
            'production_ready' => empty($productionMissing),
            'sandbox_missing' => $sandboxMissing,
            'production_missing' => $productionMissing,
        ];
    }

    public function saveEnvSettings(array $input, bool $syncEnvFile = true): void
    {
        $envPairs = [];

        foreach (self::ENV_CONFIG_MAP as $settingKey => $meta) {
            if (! array_key_exists($settingKey, $input)) {
                continue;
            }

            $isSecret = in_array($settingKey, self::SECRET_KEYS, true);
            $val = $input[$settingKey];

            if ($isSecret && trim((string) $val) === '') {
                // Keep existing secret if Admin left the password field blank.
                continue;
            }

            $normalized = ($meta['type'] ?? 'string') === 'bool'
                ? (filter_var($val, FILTER_VALIDATE_BOOLEAN) ? 'true' : 'false')
                : trim((string) ($val ?? ''));

            $hasEventCol = Schema::hasTable('site_settings') && Schema::hasColumn('site_settings', 'event_id');
            if ($hasEventCol) {
                $existingEnv = SiteSetting::whereNull('event_id')->where('key', $settingKey)->first();
                if ($existingEnv) {
                    $existingEnv->update([
                        'group' => $meta['group'],
                        'value' => $normalized,
                        'is_secret' => $isSecret,
                    ]);
                } else {
                    SiteSetting::create([
                        'event_id' => null,
                        'key' => $settingKey,
                        'group' => $meta['group'],
                        'value' => $normalized,
                        'is_secret' => $isSecret,
                    ]);
                }
            } else {
                SiteSetting::updateOrCreate(
                    ['key' => $settingKey],
                    [
                        'group' => $meta['group'],
                        'value' => $normalized,
                        'is_secret' => $isSecret,
                    ]
                );
            }

            $envPairs[$meta['env']] = $normalized;
            if ($settingKey === 'reverb_app_key') {
                $envPairs['VITE_REVERB_APP_KEY'] = '${REVERB_APP_KEY}';
            } elseif ($settingKey === 'vapid_public_key') {
                $envPairs['VITE_VAPID_PUBLIC_KEY'] = '${VAPID_PUBLIC_KEY}';
            }
        }

        if ($syncEnvFile && ! app()->environment('testing')) {
            $this->syncDotEnvFile($envPairs);
        }

        self::forgetAllCaches();
        $this->applyRuntimeConfigOverrides();
    }

    private function syncDotEnvFile(array $pairs): void
    {
        if (empty($pairs)) {
            return;
        }

        $envPath = base_path('.env');
        if (! is_file($envPath) || ! is_writable($envPath)) {
            return;
        }

        $content = (string) file_get_contents($envPath);

        foreach ($pairs as $envKey => $rawVal) {
            $formatted = $this->formatEnvValue($rawVal);
            $pattern = '/^'.preg_quote($envKey, '/').'=.*$/m';
            $line = "{$envKey}={$formatted}";

            if (preg_match($pattern, $content)) {
                $content = (string) preg_replace($pattern, str_replace('$', '\$', $line), $content, 1);
            } else {
                $content = rtrim($content)."\n{$line}\n";
            }
        }

        file_put_contents($envPath, $content);
    }

    private function formatEnvValue(string $value): string
    {
        if ($value === '') {
            return '';
        }

        if (str_contains($value, '${')) {
            return '"'.$value.'"';
        }

        if (preg_match('/[\s#"\\\\$\r\n]/', $value)) {
            $escaped = str_replace(['\\', '"', "\r\n", "\r", "\n"], ['\\\\', '\\"', '\n', '\n', '\n'], $value);

            return '"'.$escaped.'"';
        }

        return $value;
    }

    public static function defaultLoginDemoSettings(): array
    {
        $isDevOrTest = app()->environment('local', 'testing');

        return [
            'enabled' => $isDevOrTest,
            'selection_mode' => 'auto', // 'auto' | 'custom'
            'demo_user_ids' => [],
            'show_parent_demo_families' => $isDevOrTest,
            'show_buyer_demo_tickets' => $isDevOrTest,
            'demo_password_hint' => 'password',
        ];
    }

    public function getLoginDemoSettings(): array
    {
        $defaults = self::defaultLoginDemoSettings();

        try {
            if (! Schema::hasTable('site_settings')) {
                return $defaults;
            }

            $hasEventCol = Schema::hasColumn('site_settings', 'event_id');
            $row = SiteSetting::where('key', 'login_demo_settings')
                ->when($hasEventCol, fn ($q) => $q->whereNull('event_id'))
                ->first();

            if (! $row || ! $row->value) {
                return $defaults;
            }

            $decoded = json_decode($row->value, true);
            if (! is_array($decoded)) {
                return $defaults;
            }

            $mode = (string) ($decoded['selection_mode'] ?? $defaults['selection_mode']);
            if (! in_array($mode, ['auto', 'custom'], true)) {
                $mode = 'auto';
            }

            $rawIds = is_array($decoded['demo_user_ids'] ?? null) ? $decoded['demo_user_ids'] : [];
            $cleanIds = array_values(array_unique(array_filter(array_map('intval', $rawIds), fn ($id) => $id > 0)));
            if (! empty($cleanIds) && Schema::hasTable('users')) {
                // Strictly forbid Super Admin accounts from ever being selected as demo accounts
                $cleanIds = User::whereIn('id', $cleanIds)
                    ->where('role', '!=', UserRole::SUPER_ADMIN->value)
                    ->pluck('id')
                    ->map(fn ($id) => (int) $id)
                    ->values()
                    ->all();
            }

            return [
                'enabled' => array_key_exists('enabled', $decoded)
                    ? filter_var($decoded['enabled'], FILTER_VALIDATE_BOOLEAN)
                    : $defaults['enabled'],
                'selection_mode' => $mode,
                'demo_user_ids' => $cleanIds,
                'show_parent_demo_families' => array_key_exists('show_parent_demo_families', $decoded)
                    ? filter_var($decoded['show_parent_demo_families'], FILTER_VALIDATE_BOOLEAN)
                    : $defaults['show_parent_demo_families'],
                'show_buyer_demo_tickets' => array_key_exists('show_buyer_demo_tickets', $decoded)
                    ? filter_var($decoded['show_buyer_demo_tickets'], FILTER_VALIDATE_BOOLEAN)
                    : $defaults['show_buyer_demo_tickets'],
                'demo_password_hint' => trim((string) ($decoded['demo_password_hint'] ?? $defaults['demo_password_hint'])),
            ];
        } catch (\Throwable) {
            return $defaults;
        }
    }

    public function saveLoginDemoSettings(array $input): array
    {
        $defaults = self::defaultLoginDemoSettings();
        $mode = (string) ($input['selection_mode'] ?? $defaults['selection_mode']);
        if (! in_array($mode, ['auto', 'custom'], true)) {
            $mode = 'auto';
        }

        $rawIds = is_array($input['demo_user_ids'] ?? null) ? $input['demo_user_ids'] : [];
        $cleanIds = array_values(array_unique(array_filter(array_map('intval', $rawIds), fn ($id) => $id > 0)));
        if (! empty($cleanIds)) {
            $cleanIds = User::whereIn('id', $cleanIds)
                ->where('role', '!=', UserRole::SUPER_ADMIN->value)
                ->pluck('id')
                ->map(fn ($id) => (int) $id)
                ->values()
                ->all();
        }

        $normalized = [
            'enabled' => filter_var($input['enabled'] ?? false, FILTER_VALIDATE_BOOLEAN),
            'selection_mode' => $mode,
            'demo_user_ids' => $cleanIds,
            'show_parent_demo_families' => filter_var($input['show_parent_demo_families'] ?? false, FILTER_VALIDATE_BOOLEAN),
            'show_buyer_demo_tickets' => filter_var($input['show_buyer_demo_tickets'] ?? false, FILTER_VALIDATE_BOOLEAN),
            'demo_password_hint' => trim((string) ($input['demo_password_hint'] ?? '')),
        ];

        $hasEventCol = Schema::hasTable('site_settings') && Schema::hasColumn('site_settings', 'event_id');
        $encoded = json_encode($normalized, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        if ($hasEventCol) {
            $existing = SiteSetting::whereNull('event_id')->where('key', 'login_demo_settings')->first();
            if ($existing) {
                $existing->update([
                    'group' => 'security',
                    'value' => $encoded,
                    'is_secret' => false,
                ]);
            } else {
                SiteSetting::create([
                    'event_id' => null,
                    'key' => 'login_demo_settings',
                    'group' => 'security',
                    'value' => $encoded,
                    'is_secret' => false,
                ]);
            }
        } else {
            SiteSetting::updateOrCreate(
                ['key' => 'login_demo_settings'],
                [
                    'group' => 'security',
                    'value' => $encoded,
                    'is_secret' => false,
                ]
            );
        }

        self::forgetAllCaches();

        return $normalized;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function getDemoAccountsForRole(?string $roleKey = null, int $limit = 12): array
    {
        $settings = $this->getLoginDemoSettings();
        if (! ($settings['enabled'] ?? false)) {
            return [];
        }

        $query = User::where('is_active', true)
            ->where('role', '!=', UserRole::SUPER_ADMIN->value)
            ->with(['families' => fn ($q) => $q->where('families.is_active', true)])
            ->orderBy('id');

        match (strtolower(trim((string) $roleKey))) {
            'admin' => $query->where('role', UserRole::ADMIN->value),
            'tenant' => $query->where('role', UserRole::TENANT->value),
            'runner' => $query->where('role', UserRole::RUNNER->value),
            'gate' => $query->where('role', UserRole::GATE_OFFICER->value),
            'hub' => $query->where('role', UserRole::HUB_OFFICER->value),
            'buyer' => $query->where('role', UserRole::BUYER->value),
            default => null,
        };

        if (($settings['selection_mode'] ?? 'auto') === 'custom') {
            $ids = $settings['demo_user_ids'] ?? [];
            if (empty($ids)) {
                return [];
            }
            $query->whereIn('id', $ids);
        }

        return $query->limit($limit)
            ->get(['id', 'name', 'email', 'phone', 'role'])
            ->map(function (User $u) {
                $roleLabel = $u->role?->label() ?? 'Panitia';
                if ($u->role === UserRole::BUYER) {
                    $linkedFamily = $u->families->first();
                    if ($linkedFamily) {
                        $units = collect($linkedFamily->children ?? [])->pluck('unit')->filter()->unique()->implode('·');
                        $roleLabel = 'Wali Murid'.($units !== '' ? " ({$units})" : '');
                    } else {
                        $roleLabel = 'Pengunjung Umum';
                    }
                }

                return [
                    'id' => $u->id,
                    'name' => $u->name,
                    'email' => $u->email,
                    'phone' => $u->phone,
                    'role' => $roleLabel,
                    'role_key' => $u->role?->value ?? 'buyer',
                ];
            })
            ->all();
    }

    /**
     * @return array{ticketing_mode: string, vvip_ticketing_mode: string, bazar_mode: string, enabled_va_channels: array<int, string>, va_fee_amount: int, va_fee_charged_to_buyer: bool}
     */
    public static function defaultPaymentChannelSettings(): array
    {
        return [
            'ticketing_mode' => 'qris_only',      // qris_only | va_only | both (Festival, VIP 1, VIP 2)
            'vvip_ticketing_mode' => 'qris_only', // qris_only | va_only | both (Khusus Kursi VVIP)
            'bazar_mode' => 'qris_only',          // qris_only | va_only | both (Bazar F&B)
            'enabled_va_channels' => WinpayVaChannels::defaultEnabledCodes(),
            'va_fee_amount' => WinpayVaChannels::DEFAULT_FEE_AMOUNT,
            'va_fee_charged_to_buyer' => true,
        ];
    }

    /**
     * @return array{ticketing_mode: string, vvip_ticketing_mode: string, bazar_mode: string, enabled_va_channels: array<int, string>, va_fee_amount: int, va_fee_charged_to_buyer: bool, available_va_channels: array<int, array<string, mixed>>, active_va_channels: array<int, array<string, mixed>>}
     */
    public function getPaymentChannelSettings(): array
    {
        $defaults = self::defaultPaymentChannelSettings();
        $decoded = [];

        try {
            if (Schema::hasTable('site_settings')) {
                $hasEventCol = Schema::hasColumn('site_settings', 'event_id');
                $row = SiteSetting::where('key', 'payment_channel_settings')
                    ->when($hasEventCol, fn ($q) => $q->whereNull('event_id'))
                    ->first();

                if ($row && $row->value) {
                    $parsed = json_decode($row->value, true);
                    if (is_array($parsed)) {
                        $decoded = $parsed;
                    }
                }
            }
        } catch (\Throwable) {
            // Fall back cleanly to defaults if table or cache isn't ready.
        }

        $allowedModes = ['qris_only', 'va_only', 'both'];
        $ticketingMode = in_array((string) ($decoded['ticketing_mode'] ?? ''), $allowedModes, true)
            ? (string) $decoded['ticketing_mode']
            : $defaults['ticketing_mode'];
        $vvipTicketingMode = array_key_exists('vvip_ticketing_mode', $decoded) && in_array((string) $decoded['vvip_ticketing_mode'], $allowedModes, true)
            ? (string) $decoded['vvip_ticketing_mode']
            : ($decoded !== [] ? $ticketingMode : $defaults['vvip_ticketing_mode']);
        $bazarMode = in_array((string) ($decoded['bazar_mode'] ?? ''), $allowedModes, true)
            ? (string) $decoded['bazar_mode']
            : $defaults['bazar_mode'];

        $rawChannels = array_key_exists('enabled_va_channels', $decoded) && is_array($decoded['enabled_va_channels'])
            ? $decoded['enabled_va_channels']
            : $defaults['enabled_va_channels'];
        $enabledChannels = array_values(array_unique(array_filter(array_map(
            fn ($c) => WinpayVaChannels::normalizeCode(is_string($c) ? $c : ''),
            $rawChannels
        ))));

        $vaFeeAmount = array_key_exists('va_fee_amount', $decoded)
            ? max(0, (int) $decoded['va_fee_amount'])
            : $defaults['va_fee_amount'];
        $vaFeeCharged = array_key_exists('va_fee_charged_to_buyer', $decoded)
            ? filter_var($decoded['va_fee_charged_to_buyer'], FILTER_VALIDATE_BOOLEAN)
            : $defaults['va_fee_charged_to_buyer'];

        $allChannels = WinpayVaChannels::all();
        $activeVaChannels = array_values(array_filter(
            $allChannels,
            fn (array $ch) => in_array($ch['code'], $enabledChannels, true)
        ));

        return [
            'ticketing_mode' => $ticketingMode,
            'vvip_ticketing_mode' => $vvipTicketingMode,
            'bazar_mode' => $bazarMode,
            'enabled_va_channels' => $enabledChannels,
            'va_fee_amount' => $vaFeeAmount,
            'va_fee_charged_to_buyer' => $vaFeeCharged,
            'available_va_channels' => $allChannels,
            'active_va_channels' => $activeVaChannels,
        ];
    }

    public function savePaymentChannelSettings(array $input): array
    {
        $defaults = self::defaultPaymentChannelSettings();
        $allowedModes = ['qris_only', 'va_only', 'both'];

        $ticketingMode = in_array((string) ($input['ticketing_mode'] ?? ''), $allowedModes, true)
            ? (string) $input['ticketing_mode']
            : $defaults['ticketing_mode'];
        $vvipTicketingMode = in_array((string) ($input['vvip_ticketing_mode'] ?? ''), $allowedModes, true)
            ? (string) $input['vvip_ticketing_mode']
            : $defaults['vvip_ticketing_mode'];
        $bazarMode = in_array((string) ($input['bazar_mode'] ?? ''), $allowedModes, true)
            ? (string) $input['bazar_mode']
            : $defaults['bazar_mode'];

        $rawChannels = is_array($input['enabled_va_channels'] ?? null) ? $input['enabled_va_channels'] : [];
        $enabledChannels = array_values(array_unique(array_filter(array_map(
            fn ($c) => WinpayVaChannels::normalizeCode(is_string($c) ? $c : ''),
            $rawChannels
        ))));

        if (($ticketingMode !== 'qris_only' || $vvipTicketingMode !== 'qris_only' || $bazarMode !== 'qris_only') && empty($enabledChannels)) {
            throw ValidationException::withMessages([
                'enabled_va_channels' => 'Pilih minimal 1 channel Virtual Account WINPAY jika metode VA diaktifkan.',
            ]);
        }

        $normalized = [
            'ticketing_mode' => $ticketingMode,
            'vvip_ticketing_mode' => $vvipTicketingMode,
            'bazar_mode' => $bazarMode,
            'enabled_va_channels' => $enabledChannels,
            'va_fee_amount' => max(0, (int) ($input['va_fee_amount'] ?? $defaults['va_fee_amount'])),
            'va_fee_charged_to_buyer' => array_key_exists('va_fee_charged_to_buyer', $input)
                ? filter_var($input['va_fee_charged_to_buyer'], FILTER_VALIDATE_BOOLEAN)
                : $defaults['va_fee_charged_to_buyer'],
        ];

        $hasEventCol = Schema::hasTable('site_settings') && Schema::hasColumn('site_settings', 'event_id');
        $encoded = json_encode($normalized, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        if ($hasEventCol) {
            $existing = SiteSetting::whereNull('event_id')->where('key', 'payment_channel_settings')->first();
            if ($existing) {
                $existing->update([
                    'group' => 'env_payment',
                    'value' => $encoded,
                    'is_secret' => false,
                ]);
            } else {
                SiteSetting::create([
                    'event_id' => null,
                    'key' => 'payment_channel_settings',
                    'group' => 'env_payment',
                    'value' => $encoded,
                    'is_secret' => false,
                ]);
            }
        } else {
            SiteSetting::updateOrCreate(
                ['key' => 'payment_channel_settings'],
                [
                    'group' => 'env_payment',
                    'value' => $encoded,
                    'is_secret' => false,
                ]
            );
        }

        self::forgetAllCaches();

        return $this->getPaymentChannelSettings();
    }

    /**
     * Resolve and validate the chosen payment method (`qris` or `va`) and optional VA channel
     * for a given checkout scope (`ticketing`, `vvip_ticketing`, or `bazar`).
     *
     * @return array{method_type: 'qris'|'va', method: string, channel: ?string, channel_label: string}
     */
    public function resolvePaymentSelection(string $scope, ?string $requestedMethod = null, ?string $requestedChannel = null): array
    {
        $settings = $this->getPaymentChannelSettings();
        $mode = match ($scope) {
            'bazar' => $settings['bazar_mode'],
            'vvip_ticketing' => $settings['vvip_ticketing_mode'],
            default => $settings['ticketing_mode'],
        };
        $enabledChannels = $settings['enabled_va_channels'];

        // Safety fallback if somehow VA was selected globally without any active VA channel.
        if ($mode === 'va_only' && empty($enabledChannels)) {
            $mode = 'qris_only';
        }

        $cleanMethod = strtolower(trim((string) $requestedMethod));
        $cleanChannel = WinpayVaChannels::normalizeCode($requestedChannel);

        if ($cleanMethod === '' && $cleanChannel !== null) {
            $cleanMethod = 'va';
        }

        if ($cleanMethod === '') {
            $cleanMethod = $mode === 'va_only' ? 'va' : 'qris';
        }

        if ($cleanMethod === 'qris') {
            if ($mode === 'va_only') {
                throw ValidationException::withMessages([
                    'payment_method' => 'Transaksi ini hanya menerima pembayaran Virtual Account (QRIS sedang dinonaktifkan oleh Super Admin).',
                ]);
            }

            return [
                'method_type' => 'qris',
                'method' => 'qris',
                'channel' => null,
                'channel_label' => 'QRIS',
            ];
        }

        if ($cleanMethod !== 'va') {
            throw ValidationException::withMessages([
                'payment_method' => 'Metode pembayaran yang dipilih tidak valid.',
            ]);
        }

        if ($mode === 'qris_only' || empty($enabledChannels)) {
            throw ValidationException::withMessages([
                'payment_method' => 'Pembayaran Virtual Account belum diaktifkan untuk jenis transaksi ini.',
            ]);
        }

        $chosenChannel = $cleanChannel ?? $enabledChannels[0];
        if (! in_array($chosenChannel, $enabledChannels, true)) {
            throw ValidationException::withMessages([
                'payment_channel' => 'Channel Bank Virtual Account yang dipilih sedang tidak aktif.',
            ]);
        }

        $channelMeta = WinpayVaChannels::find($chosenChannel);

        return [
            'method_type' => 'va',
            'method' => WinpayVaChannels::methodStringForChannel($chosenChannel),
            'channel' => $chosenChannel,
            'channel_label' => $channelMeta ? "VA {$channelMeta['short']}" : "VA {$chosenChannel}",
        ];
    }

    public function calculateServiceFee(Event $event, int $baseAmount, string $methodType = 'qris'): int
    {
        if ($baseAmount <= 0) {
            return 0;
        }

        if ($methodType === 'va') {
            $settings = $this->getPaymentChannelSettings();

            return ($settings['va_fee_charged_to_buyer'] ?? true)
                ? max(0, (int) ($settings['va_fee_amount'] ?? WinpayVaChannels::DEFAULT_FEE_AMOUNT))
                : 0;
        }

        return $event->calculateQrisFee($baseAmount);
    }

    /**
     * Compact public payment capability summary shared via Inertia props.
     *
     * @return array<string, mixed>
     */
    public function getPublicPaymentOptions(?Event $event = null): array
    {
        $settings = $this->getPaymentChannelSettings();
        $activeChannels = array_map(fn (array $ch) => [
            'code' => $ch['code'],
            'name' => $ch['name'],
            'short' => $ch['short'],
            'accent' => $ch['accent'],
            'guide' => $ch['guide'],
        ], $settings['active_va_channels']);

        $vaBuyerFee = ($settings['va_fee_charged_to_buyer'] ?? true)
            ? max(0, (int) $settings['va_fee_amount'])
            : 0;

        return [
            'ticketing_mode' => empty($activeChannels) && $settings['ticketing_mode'] === 'va_only'
                ? 'qris_only'
                : $settings['ticketing_mode'],
            'vvip_ticketing_mode' => empty($activeChannels) && $settings['vvip_ticketing_mode'] === 'va_only'
                ? 'qris_only'
                : $settings['vvip_ticketing_mode'],
            'bazar_mode' => empty($activeChannels) && $settings['bazar_mode'] === 'va_only'
                ? 'qris_only'
                : $settings['bazar_mode'],
            'va_channels' => $activeChannels,
            'va_fee_amount' => $vaBuyerFee,
            'va_fee_charged_to_buyer' => (bool) $settings['va_fee_charged_to_buyer'],
            'qris_fee_percent' => $event ? (float) ($event->qris_fee_percent ?? 0.7) : 0.7,
        ];
    }
}
