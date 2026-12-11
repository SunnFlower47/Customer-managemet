# Perbaikan Bug MikroTik, Keamanan OLT, & Implementasi IsolirService Terpusat

- **Tanggal:** 11/12/2026 (`11-12-2026`)
- **Kode Perubahan:** `8876ce7` (cakupan commit `e31917d` s.d. `8876ce7`)
- **Branch:** `fix/mikrotik-isolir`

---

## 1. Ringkasan Perubahan

Pekerjaan ini dibagi menjadi dua tahap utama pada `backend/`:

### Tahap 1 — Perbaikan 7 Bug (dengan pendekatan TDD)
1. **Perbaikan Query Word & Verifikasi Record Tunggal MikroTik (`e31917d`)**
   - Memperbaiki `MikrotikService::write()` agar query word `?key=value` tidak terkirim sebagai `=?key=value`.
   - Menegakkan verifikasi ketat tepat **1 record** dengan username persis sama dan `.id` valid sebelum operasi `isolateUser()`, `unisolateUser()`, dan `kickActiveSession()` (plus `kickActiveSessionIfPresent()` saat pelanggan offline ketika diisolir).
2. **Isolasi Multi-Router, Timeout Socket, Key `deleted`, & Scheduler (`f8c5e1f`)**
   - Menambahkan `stream_set_timeout($this->socket, 10)`, `disconnect()` di `finally`, pembersihan user stale dengan key return `'deleted'`, satu instance `MikrotikService` + isolasi error per router pada `mikrotik:sync`, serta `withoutOverlapping()` di `routes/console.php`.
3. **Dukungan RouterOS API-SSL Port 8729 (`595763b`, test distabilkan di `8876ce7`)**
   - Menambahkan opsi `use_ssl` dan `ssl_verify` per router di tabel `mikrotiks`, model `Mikrotik`, controller, view create/edit router, dan transport `ssl://` pada `MikrotikService::openSocket()`.
   - Memperbaiki `MikrotikService::login()`/`read()` agar EOF socket tanpa `!done` tidak dianggap login sukses.
4. **Penghapusan Double Encryption Password OLT (`3bd089a`)**
   - Menghilangkan panggilan `encrypt()` ganda di `OltController` karena enkripsi sudah ditangani mutator model `Olt`.
   - Menambahkan command `olt:fix-double-encrypted-passwords` (mendukung `--dry-run`) untuk mendeteksi dan memperbaiki data terenkripsi ganda secara aman.
5. **Pencegahan Injeksi CLI pada Modul OLT (`e45ac5b`)**
   - Menambahkan whitelist validator (`App\Support\CliInputValidator`) yang menolak `\r`, `\n`, karakter kontrol, dan karakter berbahaya, diterapkan di layer Controller (`OnuRegisterController`, `OnuServiceController`, `OnuController`) dan layer Driver (`ZteC320Driver`, `ZteC300Driver`).
6. **Perlindungan Secret di AuditTrail/Log/UI & Pelestarian `last_seen` (`bdeb304`)**
   - Memastikan `Auditable` menyensor/mengecualikan field secret termasuk key nested JSON (`wifi_config.password`), menyensor password di log `OnuConfigurationService`, menyembunyikan field sensitif di model (`$hidden`), membatasi tampilan `snmp_community` (`@can('manage-olt')`) dan PPPoE password (`@can('manage-mikrotik')`), serta menjaga `last_seen` tidak tertimpa `null` saat user offline.
7. **Konsistensi Enum Status Tagihan `'belum_bayar'` (`f5b2db6`)**
   - Mengganti penggunaan `'belum_lunas'` menjadi `'belum_bayar'` di `WhatsAppController` dan `PaymentApiController`.

### Tahap 2 — `IsolirService` Terpusat, `isolir_logs`, Auto-Isolir, & Auto Un-Isolir (`9dbe313`)
- Menambahkan `App\Services\IsolirService` (`isolate` & `unisolate` idempoten) dengan dukungan mode `profile` (menggunakan `isolir_profile` router / default config) dan mode `disable`, selalu melakukan kick sesi aktif, menyimpan kondisi asal ke tabel `isolir_logs` agar un-isolir mengembalikan kondisi semula, serta hanya mengubah `pelanggans.status` ke `'isolir'` setelah router sukses.
- Mengembalikan status `skipped` (bukan sukses palsu) bila pelanggan tidak memiliki `mikrotik_id` atau username tidak ditemukan di router.
- Menambahkan event `PelangganIsolated`, `PelangganUnisolated`, `IsolirFailed`, dan `AutoIsolirLimitExceeded` beserta pencatatan ke `AuditTrail`.
- Menambahkan command `billing:auto-isolir` (`ISOLIR_AUTO_ENABLED=false`, `ISOLIR_DRY_RUN=true`, `ISOLIR_GRACE_DAYS=3`, `ISOLIR_MAX_PER_RUN=20` dengan fail-safe stop + event alert bila kandidat melebihi batas) dan penjadwalan `withoutOverlapping()`.
- Menambahkan event `PembayaranLunas` + listener `UnisolatePelangganOnPembayaranLunas` (un-isolir otomatis hanya jika tidak ada tagihan `belum_bayar` lain yang lewat jatuh tempo), dipicu dari `PembayaranController`, `AdminPaymentProofController`, `PaymentController`, dan `PaymentApiController`.

---

## 2. Daftar File Terkait

- **Konfigurasi & Routing:** `.env.example`, `config/mikrotik.php`, `routes/console.php`
- **Services & Support Baru/Diubah:** `app/Services/IsolirService.php`, `app/Services/MikrotikService.php`, `app/Services/OnuConfigurationService.php`, `app/Support/CliInputValidator.php`, `app/Support/BillingDueDateHelper.php`, `app/Traits/Auditable.php`
- **Drivers:** `app/Drivers/ZteC300Driver.php`, `app/Drivers/ZteC320Driver.php`
- **Models & Migrations:** `app/Models/IsolirLog.php`, `app/Models/Mikrotik.php`, `app/Models/MikrotikPppoeUser.php`, `app/Models/Olt.php`, `app/Models/OnuService.php`, `database/migrations/2026_12_11_000001_add_ssl_options_to_mikrotiks_table.php`, `database/migrations/2026_12_11_000002_create_isolir_logs_and_router_profile.php`, plus penyesuaian kompatibilitas SQLite pada 5 migrasi lama (`024a7af`)
- **Commands, Events, Listeners:** `app/Console/Commands/AutoIsolirCommand.php`, `app/Console/Commands/FixDoubleEncryptedOltPasswords.php`, `app/Console/Commands/MikrotikSyncCommand.php`, `app/Events/*`, `app/Listeners/UnisolatePelangganOnPembayaranLunas.php`
- **Controllers & Views:** `PaymentApiController.php`, `PaymentController.php`, `WhatsAppController.php`, `AdminPaymentProofController.php`, `MikrotikController.php`, `OltController.php`, `OnuController.php`, `OnuRegisterController.php`, `OnuServiceController.php`, `PembayaranController.php`, serta view terkait di `resources/views/mikrotik{,s}/` dan `resources/views/olts/`
- **Tests & Fake Transport:** `tests/Support/FakeRouterOsStream.php` + 9 file test (`MikrotikBug1QueryAndVerificationTest.php`, `MikrotikBug2MultiRouterSyncTest.php`, `MikrotikBug3SslSupportTest.php`, `OltBug4DoubleEncryptionTest.php`, `OltBug5CliInjectionTest.php`, `Bug6SecretsAuditAndLastSeenTest.php`, `Bug7PaymentStatusEnumTest.php`, `IsolirServiceTest.php`, `AutoIsolirAndPaymentListenerTest.php`)

---

## 3. Perubahan Konfigurasi / `.env`

Penambahan variabel di `.env.example`:
- `MIKROTIK_TESTING_MODE=true`
- `OLT_MOCK_MODE=true`
- `ISOLIR_MODE=profile`
- `ISOLIR_DEFAULT_PROFILE=ISOLIR`
- `ISOLIR_AUTO_ENABLED=false`
- `ISOLIR_DRY_RUN=true`
- `ISOLIR_GRACE_DAYS=3`
- `ISOLIR_MAX_PER_RUN=20`

---

## 4. Hasil Pengujian Terakhir

Pengujian dijalankan pada commit `8876ce7` menggunakan SQLite `:memory:` (`phpunit.xml`):
- **9 file test baru:** `31 passed (163 assertions)` dalam `3.12s`.
- **Full `php artisan test`:** `32 passed (165 assertions)`, `1 failed` pada test bawaan `Tests\Feature\ExampleTest` (`no such table: company_profiles` karena test tersebut belum memakai `RefreshDatabase`).

---

## 5. Hal Penting & Yang Belum Bisa Diverifikasi Tanpa Perangkat Nyata

1. **Verifikasi Hardware:** Protokol wire RouterOS API / API-SSL port `8729` (v6 vs v7), variasi `!trap`, keberadaan profile `ISOLIR` di router nyata, dan respon Telnet ZTE C300/C320 asli baru diuji via fake stream (`FakeRouterOsStream`) dan server TLS loopback lokal.
2. **Migrasi & Repair Data Produksi:** Jalankan `php artisan migrate` dan uji terlebih dahulu `php artisan olt:fix-double-encrypted-passwords --dry-run` sebelum dijalankan pada database MySQL produksi.
3. **Catatan di Luar Cakupan Bug 7:** `DashboardController`, `PackageController`, dan `ReportController` di `app/Http/Controllers/Api/` masih mengandung `'belum_lunas'`; selain itu endpoint API memakai middleware `auth:sanctum` sedangkan permission Spatie di seeder menggunakan guard `web`.
