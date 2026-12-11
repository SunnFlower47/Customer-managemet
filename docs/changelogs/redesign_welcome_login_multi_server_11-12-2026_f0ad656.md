# Redesign Welcome Page & Login Page dengan Pemilih Multi-Server Portal

- **Tanggal:** 11/12/2026 (`11-12-2026`)
- **Kode Perubahan:** `f0ad656` (branch `main`)

---

## 1. Ringkasan Perubahan

Memperbarui tampilan UI/UX halaman **Welcome** (`resources/views/welcome.blade.php`) dan **Login** (`resources/views/auth/login.blade.php`) serta menambahkan opsi pilihan server portal untuk 2 domain operasional:
- **Server 1 (Server Utama):** `https://andrinet.id` (`/login`)
- **Server 2 (Server Baru):** `https://serverbaruandri.online` (`/login`)

Pembaruan utama:
1. **Konfigurasi & Helper Multi-Server (`config/portals.php`, `app/Support/PortalServerHelper.php`):**
   - Daftar server portal dikelola terpusat di `config/portals.php` (bisa di-override lewat `.env` bila diperlukan).
   - Deteksi host aktif otomatis (`request()->getHost()`), sehingga server yang sedang dibuka otomatis ditandai aktif dan mengarah ke `route('login')`, sedangkan server satunya mengarah ke `https://<domain>/login`. Saat diakses dari `localhost`/`127.0.0.1`, tersedia pula tautan cepat login lokal.
   - Guard pra-migrasi untuk pembacaan `CompanyProfile`, `Pelanggan`, dan `Paket` agar halaman publik tidak crash ketika tabel belum dimigrasi.
2. **Welcome Page (`welcome.blade.php`):**
   - Layout split-hero 2 kolom yang seimbang & modern: kolom kiri menampilkan identitas brand, status sistem, dan 3 kartu statistik ringkas; kolom kanan menampilkan kartu elevasi pilihan login **Server 1 (`andrinet.id`)** dan **Server 2 (`serverbaruandri.online`)** lengkap dengan indikator server aktif dan tautan cepat login lokal saat diakses di `localhost`; diikuti 1 baris ringkas 4 kapabilitas inti dan footer bersih.
3. **Login Page (`auth/login.blade.php`):**
   - Panel kiri menampilkan status server aktif dan highlight fitur keamanan.
   - Panel form dilengkapi **Server Portal Switcher** 1-klik (`Server 1 • andrinet.id` ↔ `Server 2 • serverbaruandri.online`) untuk mencegah salah login domain, toggle lihat password, pesan status/error yang jelas, serta tombol submit dengan loading spinner.

---

## 2. Daftar File yang Berubah

- **Baru:** `config/portals.php` — Daftar konfigurasi server portal admin/billing.
- **Baru:** `app/Support/PortalServerHelper.php` — Resolver daftar server, deteksi host aktif, serta helper aman `safeCompanyProfile()` dan `safeWelcomeStats()` (menghindari cache nilai `0` dan bypass cache saat unit test).
- **Diubah:** `resources/views/welcome.blade.php` — Redesign UI/UX Welcome Page dengan opsi pilih server login.
- **Diubah:** `resources/views/auth/login.blade.php` — Redesign UI/UX Login Page dengan server switcher & indikator domain aktif.
- **Baru:** `tests/Feature/WelcomeAndLoginPortalTest.php` — 3 feature test untuk Welcome multi-server, deteksi host aktif, switcher login, dan autentikasi.

---

## 3. Dampak Konfigurasi / Database / Environment

- Tidak ada migrasi database baru.
- Variabel `.env` opsional (sudah memiliki default siap pakai di `config/portals.php`):
  - `PORTAL_PRIMARY_HOST` (default `andrinet.id`), `PORTAL_PRIMARY_URL` (default `https://andrinet.id`)
  - `PORTAL_SECONDARY_HOST` (default `serverbaruandri.online`), `PORTAL_SECONDARY_URL` (default `https://serverbaruandri.online`)

---

## 4. Pengujian & Verifikasi

- `php artisan test` (full suite): **65 passed (384 assertions), 0 failed** (termasuk 3 test baru `WelcomeAndLoginPortalTest` dan `ExampleTest`).

---

## 5. Hal Penting & Batasan

- Perubahan di-commit di branch `main` lokal (belum di-push ke `origin/main`).
