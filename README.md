# GALAKSI 2027 — Sekolah Alam Anak Saleh

Platform digital terintegrasi untuk penyelenggaraan **GALAKSI 2027 (Gelaran Aktualisasi Talenta, Seni, dan Prestasi)** Sekolah Alam Anak Saleh di Graha Cakrawala, Universitas Negeri Malang.

Aplikasi ini menggabungkan **sistem e-Ticket QR & Check-in Gate**, **Cinema Seat Map VVIP khusus Wali Murid**, **Bazar Kuliner F&B berbasis Runner & Hub**, **Info Booth & Pendaftaran Tenant**, **Sponsor & Liputan**, serta **Panel Admin + Integrasi Payment Gateway WINPAY SNAP QRIS, WhatsApp Fonnte, dan Web Push / Reverb Real-time**.

---

## Fitur Utama

### 1. Ticketing & Portal Pengunjung
- **Landing Page Publik**: Countdown acara, rangkaian rundown, panduan venue, info kategori kursi, pratinjau tenant bazar, dan mitra sponsor.
- **Pusat e-Ticket (`/e-ticket`)**:
  - Pembelian tiket publik multi-kelas dalam satu transaksi (**Festival**, **VIP 2**, dan **VIP 1**, maksimal 5 tiket per transaksi).
  - Wajib login/daftar sebelum pembuatan QRIS melalui popup modal langsung dari halaman checkout, dengan **keranjang tahan kuota otomatis selama 5 menit** (`in_cart`) beserta pembatalan manual dan rilis stok otomatis jika kedaluwarsa.
  - Tab **e-Ticket Saya** menampilkan tiket riil milik akun yang sedang login serta pencarian tiket riil tanpa login lewat kode tiket (`GLK-...`) atau nomor HP.
  - Desain kartu **Digital Gate Pass** bergaya boarding pass lengkap dengan QR Code (dapat diunduh & diperbesar) dan status check-in.
- **Upgrade Kelas Tiket**: Mendukung peningkatan kelas `Festival → VIP 2 / VIP 1` dan `VIP 2 → VIP 1` dari portal pengunjung maupun setelah check-in.

### 2. Portal Wali Murid SAANS & Cinema Seat Map VVIP
- Login menggunakan **Nomor KK** dan **Kode Akses KK** (`/parent/login`).
- Klaim otomatis hingga **2 tiket Festival gratis per keluarga** atau pilih langsung tarif khusus Wali Murid (VIP 2 / VIP 1).
- **Cinema Seat Map VVIP (`/parent/vvip`)**: Pemilihan 2 kursi auditorium per sektor (**Sayap Kiri & Sayap Kanan**, Baris A–B) dengan penguncian kursi sementara selama 10 menit dan bonus **Voucher Bazar Rp 25.000 per tiket VVIP**.

### 3. Bazar Kuliner F&B, Hub & Runner Logistics
- **Pesan Tanpa Antre (`/bazar`)**: Multi-tenant checkout ke titik serah terima **Hub Bazar Utama** menggunakan QRIS instan dan dukungan penukaran **Voucher Bazar VVIP**.
- **Info Booth & Pendaftaran Tenant (`/info-booth`, `/daftar-tenant`)**: Peta ketersediaan booth per zona (Zona A–D) serta formulir pendaftaran tenant yang memerlukan persetujuan Admin sebelum aktif beroperasi.
- **Portal Operasional Petugas**:
  - **Meja Resepsionis / Gate (`/gate`)**: Pemindaian QR kamera maupun pencarian manual, antrean tiket siap check-in, mode *Meja Resepsionis Utama* (penukaran gelang & tukar gelang upgrade) serta *Usher Pintu Zona*.
  - **Portal Tenant (`/tenant`)**: Konfirmasi pesanan masuk, update status pesanan siap, toggle buka/tutup booth, dan pengelolaan stok/gambar menu.
  - **Portal Runner (`/runner`)**: Pengambilan pesanan siap dari tenant dan pengantaran ke Hub Bazar.
  - **Portal Hub (`/hub`)**: Penerimaan pesanan dari Runner dan serah terima ke pengunjung melalui verifikasi **PIN Ambil 4 digit**.

### 4. Panel Eksekutif Admin & Integrasi Sistem (`/admin`, `/dashboard`)
- Pengelolaan kuota, harga kelas tiket, aturan upgrade, daftar Wali Murid (KK), kursi VVIP, approval tenant, sponsor, liputan, dan rekap keuangan (termasuk biaya dinamis **QRIS %** dan **Runner Bazar**).
- **CMS & `.env` UI Settings**: Pengaturan teks landing page, rundown, logo sponsor, gambar menu, serta kredensial **WINPAY SNAP API (Sandbox/Production terpisah)**, **WhatsApp Fonnte**, **Laravel Reverb**, dan **Web Push VAPID** langsung dari UI Admin.

---

## Teknologi yang Digunakan

- **Backend**: PHP 8.2+, Laravel 12, Inertia Laravel, Laravel Reverb (WebSocket)
- **Frontend**: Vue 3, TypeScript, Inertia.js v2, Tailwind CSS v3, Lucide Icons, `qrcode`, `html5-qrcode`
- **Pembayaran & Notifikasi**: WINPAY SNAP API (QRIS MPM Asymmetric RSA-SHA256) + Simulator Pembayaran Lokal (`manual_sim`), Fonnte WhatsApp API, Web Push (`minishlink/web-push`), `chillerlan/php-qrcode`
- **Database & Testing**: SQLite / MySQL / PostgreSQL, PHPUnit 11

---

## Instalasi & Menjalankan Secara Lokal

### 1. Kloning & Instalasi Dependensi
```bash
git clone https://github.com/sansdev-malang/galaksi.git
cd galaksi
composer install
npm install
```

### 2. Konfigurasi Environment
```bash
cp .env.example .env
php artisan key:generate
```

Jika menggunakan SQLite untuk pengembangan lokal:
```bash
# Windows PowerShell
New-Item -ItemType File -Path database/database.sqlite -Force

# macOS / Linux
touch database/database.sqlite
```

### 3. Migrasi & Seeder Data Demo
```bash
php artisan migrate --seed
```
Untuk menyegarkan seluruh database demo dari awal:
```bash
php artisan migrate:fresh --seed
```

### 4. Build / Jalankan Server Pengembangan
```bash
# Jalankan frontend + server (atau gunakan Herd / Nginx lokal)
npm run build
php artisan serve
```
Atau jalankan seluruh service secara bersamaan (`server`, `reverb`, `queue`, `logs`, `vite`):
```bash
composer dev
```

---

## Akun Demo Hasil Seeder (`GalaksiSeeder`)

> Seluruh akun staf & pembeli berikut menggunakan kata sandi default: **`password`** (khusus lingkungan `local` / `testing`).

| Peran | Email | Halaman Login |
| :--- | :--- | :--- |
| Super Admin | `superadmin@galaksi.test` | `/login?role=admin` |
| Admin Panitia | `admin@galaksi.test` | `/login?role=admin` |
| Petugas Resepsionis / Gate | `resepsionis@galaksi.test` | `/login?role=gate` |
| Petugas Hub Bazar | `hub@galaksi.test` | `/login?role=hub` |
| Tenant Bazar | `tenant1@galaksi.test` | `/login?role=tenant` |
| Pembeli / Pengunjung Umum | `pengunjung@galaksi.test` | `/buyer/login` |

**Contoh Akun Wali Murid (Login via `/parent/login`):**
- Nomor KK: `3573011205120001` · Kode Akses: `KK-SALEH01` (*Bapak Ahmad Fauzi*)

---

## Pengujian (Testing)

Jalankan seluruh test suite PHPUnit dan build produksi Vite:
```bash
npm run build
php artisan test
```

Pemeriksaan type-check Vue/TypeScript:
```bash
npx vue-tsc --noEmit
```

---

## Lisensi

Hak cipta © **Sekolah Alam Anak Saleh — GALAKSI 2027**. Dikembangkan untuk kebutuhan operasional acara internal sekolah dan mitra.
