# Load Test GALAKSI dengan k6

Skrip [`galaksi-load.js`](./galaksi-load.js) mensimulasikan ratusan wali murid & pengunjung membuka halaman utama GALAKSI secara bersamaan (`/` → `/e-ticket` + `/tickets/seats` → `/bazar` & `/informasi`, plus `/my/{token}` jika diberikan token uji) untuk mengukur kekuatan VPS (Nginx + PHP-FPM + Redis + MySQL).

> **Catatan keamanan:** Skrip ini hanya melakukan request **baca (GET)** sehingga **tidak mengotori data tiket, kursi, maupun transaksi keuangan**. Jalankan tetap di luar jam ramai acara agar tidak membebani pengguna sungguhan.

---

## 1. Instalasi k6 (Cukup di Laptop Anda)

Jalankan dari PowerShell (Windows):

```powershell
winget install k6 --source winget
```

Atau jika menggunakan Chocolatey:

```powershell
choco install k6
```

Cek instalasi berhasil:

```powershell
k6 version
```

---

## 2. Menjalankan Load Test Secara Bertahap

### A. Smoke Check (5 user serentak, 35 detik) — Uji koneksi awal

```powershell
k6 run -e BASE_URL=https://galaksi.saans.sch.id -e PROFILE=smoke tests/Load/galaksi-load.js
```

### B. Baseline (50 user serentak, ~1 menit 45 detik)

```powershell
k6 run -e BASE_URL=https://galaksi.saans.sch.id -e PROFILE=baseline tests/Load/galaksi-load.js
```

### C. Peak / Simulasi Ratusan Wali Murid (hingga 250 user serentak, 3 menit)

*(Opsional: tambahkan `-e PORTAL_TOKEN=BYR-XXXX` milik akun demo/uji jika ingin ikut menguji beban Portal `/my/{token}`)*

```powershell
k6 run -e BASE_URL=https://galaksi.saans.sch.id -e PROFILE=peak -e PORTAL_TOKEN=BYR-XXXXXXXXXXXX tests/Load/galaksi-load.js
```

---

## 3. Cara Membaca Hasil & Indikator Sehat

Perhatikan ringkasan di akhir run `k6`:

| Metrik | Target Sehat | Arti Jika Gagal |
| :--- | :--- | :--- |
| `http_req_failed` | `< 2%` (idealnya `0.00%`) | Muncul error `502 Bad Gateway` / `504` / timeout PHP-FPM |
| `http_req_duration` (`p(95)`) | `< 2000ms` (2 detik) | VPS lambat di 5% request terberat saat puncak beban |
| `galaksi_seat_map_duration` (`p(95)`) | `< 1000ms` (1 detik) | Query `/tickets/seats` melambat saat banyak akses bersamaan |

Sambil menjalankan profil **peak (250 VU)**, buka terminal VPS (aaPanel Terminal / SSH) dan pantau:

1. **CPU & RAM:** `htop`
2. **Error log Nginx / PHP-FPM:** `tail -f /www/wwwlogs/galaksi.saans.sch.id.error.log`
3. **aaPanel Supervisor:** pastikan `reverb` dan `queue-worker` tetap berstatus **Running** selama pengujian.
