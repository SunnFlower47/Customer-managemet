# Integrasi Hybrid OLT Monitoring + GenieACS (TR-069) untuk Remote ONT

- **Tanggal:** 11-12-2026
- **Kode Perubahan (Commit):** `72e3af6`
- **Branch:** `feat/genieacs-integration`
- **Lingkup:** Integrasi GenieACS NBI API (`:7557`), Hybrid `All ONUs`, Remote Setting ONT (`WiFi & Client`, `TR-069 / Remote`), Tab Pengaturan GenieACS, dan Sidebar OLT Read-Only.

## Ringkasan Perubahan
1. **Arsitektur Hybrid OLT + GenieACS:**
   - OLT Monitoring (SNMP Read-Only) tetap dipertahankan untuk status fiber (`Online`/`LOS`/`Dying Gasp`), PON port, dan alert gangguan massal Telegram.
   - Tabel `onus` diperluas dengan `olt_id` nullable serta metadata GenieACS (`genieacs_device_id`, `source`, `acs_last_inform_at`, `acs_product_class`, `acs_software_version`, `acs_wan_ip`, `acs_pppoe_username`, `acs_rx_power`, `acs_ssid_24`, `acs_ssid_5`, `acs_connected_hosts_count`, `acs_snapshot`).
   - ONT yang cocok Serial Number dengan OLT otomatis bergabung menjadi `source = 'hybrid'` (tanpa menimpa data fiber OLT). ONT dari GenieACS tanpa OLT masuk sebagai `source = 'genieacs'` (`olt_id = null`) dan otomatis ditautkan ke `Pelanggan` via exact-match `acs_pppoe_username` bila diaktifkan.
2. **Backend Modular (`app/Services/GenieAcs/`):**
   - `GenieAcsClientInterface`, `GenieAcsHttpClient` (HTTP `200` executed / `202` queued, Basic/Bearer Auth dari `.env`), dan `MockGenieAcsClient` (`GENIEACS_MOCK_MODE=true` default aman untuk uji lokal).
   - `GenieAcsParameterNormalizer` mendukung TR-098 (`InternetGatewayDevice.*`), TR-181 (`Device.*`), dan `VirtualParameters.*` tanpa menyalin plaintext password WiFi/PPPoE.
   - `GenieAcsSyncService` dan `GenieAcsRemoteService` (`summon`, `updateWifi`, `reboot`, serta `updateWanPppoe` opsional yang dikendalikan toggle `allow_pppoe_write`, default `false`).
   - Semua aksi remote dicatat ke `genieacs_task_logs` dan `audit_trails` dengan redaksi password (`[REDACTED]`).
   - Command Artisan baru: `php artisan genieacs:sync` (terjadwal `withoutOverlapping()` bila aktif) dan `php artisan genieacs:doctor`.
3. **UI, Pengaturan & Keamanan:**
   - Tab baru **GenieACS** di `Pengaturan Sistem` (status `.env`, Test Koneksi, Sync Sekarang, toggle operasional termasuk `allow_pppoe_write`, serta panduan singkat `.env`).
   - Halaman `All ONUs` (`/onus`) dilengkapi tombol **Sync GenieACS**, filter sumber (`Hybrid`, `GenieACS`, `OLT`) & tautan pelanggan, serta ringkasan SSID & jumlah perangkat konek.
   - Halaman `Detail ONU` (`/onus/{id}`) dilengkapi tab live **WiFi & Client** (daftar SSID 2.4G/5G + form ubah SSID/Password + daftar HP/perangkat konek), tab **TR-069 / Remote** (Summon, Reboot ONT, WAN PPPoE read-only / tulis fleksibel, Riwayat Task GenieACS), dan banner jujur OLT Read-Only di tab Service.
   - Menu sidebar `VLAN Database` & `Speed Profiles` otomatis disembunyikan selama `OLT_WRITE_ENABLED=false`.
   - Permission Spatie baru: `view-genieacs`, `manage-genieacs`, `remote-onu`.
4. **Dokumentasi Setup Server:**
   - Menambahkan `backend/docs/genieacs/SETUP_GENIEACS.md` (Docker Compose GenieACS + MongoDB, Nginx Reverse Proxy HTTPS + Bearer Auth + IP Whitelist, serta panduan isi ACS URL di ONT ZTE/Huawei/FiberHome).

## Daftar File Utama
- **Konfigurasi & Env:** `config/genieacs.php`, `.env.example`
- **Database & Seeder:** `database/migrations/2026_12_12_000001_add_genieacs_support_to_onus_table.php`, `database/migrations/2026_12_12_000002_create_genieacs_settings_and_task_logs_tables.php`, `database/seeders/GenieAcsPermissionSeeder.php`, `database/seeders/OltRoleSeeder.php`, `database/seeders/RolePermissionSeeder.php`
- **Model & Contract:** `app/Contracts/GenieAcsClientInterface.php`, `app/Models/Onu.php`, `app/Models/GenieAcsSetting.php`, `app/Models/GenieAcsTaskLog.php`
- **Services & Commands:** `app/Services/GenieAcs/*`, `app/Services/OnuManagementService.php`, `app/Console/Commands/GenieAcsSyncCommand.php`, `app/Console/Commands/GenieAcsDoctorCommand.php`, `app/Providers/AppServiceProvider.php`, `routes/console.php`
- **Controller, Routes & Views:** `app/Http/Controllers/Web/GenieAcsSettingController.php`, `app/Http/Controllers/Web/OnuGenieAcsController.php`, `app/Http/Controllers/Web/OnuController.php`, `app/Http/Controllers/Web/SettingController.php`, `routes/web.php`, `resources/views/layouts/sidebar.blade.php`, `resources/views/settings/index.blade.php`, `resources/views/onus/index.blade.php`, `resources/views/onus/show.blade.php`
- **Dokumentasi & Test:** `docs/genieacs/SETUP_GENIEACS.md`, `tests/Unit/GenieAcsParameterNormalizerTest.php`, `tests/Feature/GenieAcsIntegrationTest.php`

## Dampak Migrasi / Konfigurasi
- Jalankan `php artisan migrate` dan `php artisan db:seed --class=GenieAcsPermissionSeeder`.
- Default aman pada `.env.example`: `GENIEACS_ENABLED=false`, `GENIEACS_MOCK_MODE=true`, `GENIEACS_ALLOW_PPPOE_WRITE=false`.

## Pengujian & Verifikasi
- `php artisan test` -> **121 passed (910 assertions), 0 failed** (termasuk 8 test baru GenieACS Unit & Feature).

## Hal Penting & Batasan
- Mode default adalah `GENIEACS_MOCK_MODE=true`; komunikasi live ke server GenieACS NBI API diuji melalui `Http::fake()` (HTTP `200`/`202` + Bearer Auth) dan belum diuji ke server GenieACS produksi nyata.
- Jangan membuka port `7557` langsung ke publik; selalu gunakan Nginx HTTPS Reverse Proxy + Auth Token/IP Whitelist seperti pada `docs/genieacs/SETUP_GENIEACS.md`.
