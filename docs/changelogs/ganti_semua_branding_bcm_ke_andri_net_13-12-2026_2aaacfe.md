# Penggantian Seluruh Referensi Branding `BCM` / `BCM.net` ke `andri.net`

- **Tanggal:** 13-12-2026
- **Kode Perubahan (Commit):** `2aaacfe`
- **Branch:** `feat/genieacs-integration`
- **Lingkup:** PWA manifest, fallback judul/inisial PDF laporan, halaman error/notifikasi, controller, config default, dan dokumentasi.

## Ringkasan Perubahan
Mengganti seluruh sisa referensi `BCM` / `BCM.net` / `bcm_db` / `security@bcmnet.com` di 13 file menjadi `andri.net` / `ANDRI` / `andri_net_db` / `security@andri.net`:
- `public/manifest.json`
- `app/Http/Controllers/Api/WhatsAppController.php`
- `app/Http/Controllers/Web/PembayaranController.php`
- `config/database.php`
- `docs/API_SECURITY_GUIDE.md`
- `resources/views/errors/403.blade.php`
- `resources/views/laporan/laba-rugi-pdf.blade.php`
- `resources/views/notifications/index.blade.php`
- `resources/views/pembayarans/pdf.blade.php`
- `resources/views/pendapatans/pdf.blade.php`
- `resources/views/pengeluarans/pdf.blade.php`
- `resources/views/settings/index.blade.php`
- `routes/web.php`

## Verifikasi
- `git grep -in "bcm"` (di luar `vendor`, `node_modules`, `docs/changelogs`, `bcmath`) -> 0 hasil tersisa.
- `php artisan view:clear`
- `php artisan test tests/Feature/ExampleTest.php tests/Feature/WelcomeAndLoginPortalTest.php` -> **4 passed (22 assertions), 0 failed**.
