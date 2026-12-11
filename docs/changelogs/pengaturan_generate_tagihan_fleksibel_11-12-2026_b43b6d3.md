# Pengaturan Generate Tagihan Fleksibel & Penyatuan BillingGenerationService

- **Tanggal:** 11/12/2026 (`11-12-2026`)
- **Kode Perubahan:** `b43b6d3` (branch `main`)

---

## 1. Ringkasan Perubahan

Memperbaiki seluruh temuan audit sistem generate tagihan dan menambahkan tab **Tagihan** di menu Pengaturan agar aturan penagihan bulanan dan pelanggan baru bisa diatur fleksibel tanpa mengubah kode:

1. **Penyatuan Engine Generate Tagihan (`BillingGenerationService`):**
   - Menyatukan seluruh jalur generate tagihan (`bills:generate-smart`, `bills:generate-monthly`, `bills:generate-monthly-accurate`, `PembayaranController::generateBills`, dan `PaymentApiController::generatePayments`) ke satu service terpusat.
   - Memperbaiki bug kritis `kode_pembayaran` kosong (NOT NULL) pada command bulanan lama serta selalu mengisi snapshot historis (`paket_id`, `nama_paket`, `harga_paket`, `nama_penagih`).
   - Memperbaiki bug tanggal 29/30/31 di bulan pendek (Februari / 30 hari) dengan clamping `min($dueDay, $daysInMonth)` dan catch-up jika cron sempat terlewat (`>=`).
   - Mencegah crash `UNIQUE` constraint akibat record `SoftDeletes` dengan preload `Pembayaran::withTrashed()`, menghilangkan N+1 query, memproses dalam `chunkById(200)`, dan menambahkan null-guard untuk pelanggan tanpa paket valid.
   - Menghilangkan blocking `$this->confirm()` pada command non-interaktif dan skip global ketika baru ada sebagian tagihan (sekarang 100% idempoten per pelanggan).
2. **Pengaturan Tagihan Fleksibel di Menu Settings (`Settings -> Tagihan`):**
   - Toggle master **Auto-Generate Tagihan (Cronjob)**.
   - Pilihan **Mode Penerbitan**: `monthly_first` (serentak awal bulan mulai `monthly_generate_day`, default tgl 1) atau `per_payment_date` (bertahap sesuai `tanggal_pembayaran` masing-masing pelanggan).
   - Pilihan **Aturan Pelanggan Baru**: Pascabayar (`bill_new_customer_immediately = false`, default — baru ditagih bulan berikutnya) atau Prabayar (`true`) dengan opsional **Cutoff Day** (1–31).
   - Opsi mengikutkan status `bayar double` dan tombol **Generate Tagihan Sekarang**.
3. **Pembersihan Scheduler (`routes/console.php`):**
   - Mengganti 3 jadwal generate tagihan yang saling tumpang tindih menjadi 1 jadwal tunggal `bills:generate-smart` harian pukul `08:00` WIB dengan `->withoutOverlapping()`.

---

## 2. Daftar File yang Berubah

### File Baru
- `database/migrations/2026_12_11_000006_create_billing_settings_table.php` — Migrasi idempoten tabel `billing_settings`.
- `database/migrations/2026_12_11_000007_add_generate_time_to_billing_settings_table.php` — Migrasi idempoten penambahan kolom `generate_time` (`HH:MM`, default `08:00`) untuk mengatur jam eksekusi otomatis.
- `database/migrations/2026_12_11_000008_add_auto_isolir_fields_to_billing_settings_table.php` — Migrasi idempoten penambahan pengaturan **Auto-Isolir** (`auto_isolir_enabled`, `auto_isolir_dry_run`, `auto_isolir_time`, `auto_isolir_grace_days`, `auto_isolir_max_per_run`) yang dibaca oleh `AutoIsolirCommand` dan `routes/console.php`.
- `config/billing.php` — Default konfigurasi billing fallback pra-migrasi.
- `app/Models/BillingSetting.php` — Model `BillingSetting` (`Auditable`, auto-invalidasi cache).
- `app/Services/BillingSettingService.php` — Pembacaan & penyimpanan pengaturan billing dengan cache + schema guard.
- `app/Services/BillingGenerationService.php` — Service tunggal generate tagihan bulanan & terjadwal.
- `app/Http/Controllers/Web/BillingSettingController.php` — Controller simpan pengaturan & eksekusi manual.
- `tests/Feature/BillingGenerationAndSettingsTest.php` — 7 feature test mencakup seluruh mode, cutoff, Februari tgl 31, soft-delete, command CLI, permission UI, dan schedule.

### File Diubah
- `app/Console/Commands/GenerateSmartBills.php` — Delegasi ke `BillingGenerationService::generateForSchedule()` + opsi `--date` dan `--force`.
- `app/Console/Commands/GenerateMonthlyBillsAccurate.php` — Delegasi ke `BillingGenerationService::generateForPeriod()` (non-interaktif aman).
- `app/Console/Commands/GenerateMonthlyBills.php` — Delegasi ke `BillingGenerationService::generateForPeriod()`.
- `app/Http/Controllers/Web/PembayaranController.php` — `generateBills()` didelegasikan ke `BillingGenerationService`.
- `app/Http/Controllers/Api/PaymentApiController.php` — `generatePayments()` didelegasikan ke `BillingGenerationService`.
- `app/Http/Controllers/Web/SettingController.php` — Mengirim `billingSettings` & `billingSchemaReady` ke view Settings.
- `routes/console.php` — 1 jadwal tunggal `bills:generate-smart` harian `08:00` + `withoutOverlapping()`.
- `routes/web.php` — Route `PUT /settings/billing` dan `POST /settings/billing/run-now` di dalam middleware `permission:manage-company-profile`.
- `resources/views/settings/index.blade.php` — Penambahan tab **Tagihan** lengkap dengan panduan cronjob server serta form dinamis (field *Tanggal Terbit Bulanan* hanya muncul pada mode *Serentak Awal Bulan*, info ringkas muncul pada mode *Bertahap*, *Cutoff Day* hanya muncul saat mode *Prabayar* dicentang, dan banner status muncul saat auto-generate dimatikan).

---

## 3. Dampak Konfigurasi / Database / Environment

- **Database:** Jalankan `php artisan migrate` untuk membuat tabel `billing_settings`. Sebelum migrasi dijalankan, aplikasi tetap aman menggunakan fallback dari `config/billing.php`.
- **Cronjob Server:** Cukup 1 baris cron standar Laravel:
  `* * * * * cd /path/to/backend && php artisan schedule:run >> /dev/null 2>&1`

---

## 4. Pengujian & Verifikasi

- `php artisan test --filter=BillingGenerationAndSettingsTest`: **7 passed (46 assertions), 0 failed**.
- `php artisan test` (suite penuh): **59 passed (351 assertions), 1 failed** (hanya boilerplate bawaan `Tests\Feature\ExampleTest` yang sejak awal tidak memakai `RefreshDatabase`).

---

## 5. Hal Penting & Batasan

- Perubahan dikerjakan di branch `main` lokal (belum di-push ke remote).
- Jangan lupa menjalankan `php artisan migrate` di server/lokal agar tab **Pengaturan -> Tagihan** dapat menyimpan konfigurasi ke database.
