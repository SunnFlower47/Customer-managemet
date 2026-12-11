# Kerangka OLT Fleksibel Berbasis Profil (Profile-Driven), Transport Terpisah, Probe, & Anti-Flap

- **Tanggal:** 11/12/2026 (`11-12-2026`)
- **Kode Perubahan:** `f48f79b` (branch `feat/olt-framework`, base `fix/mikrotik-isolir`)
- **Lingkungan Aman:** `OLT_MOCK_MODE=true`, `MIKROTIK_TESTING_MODE=true`, `OLT_WRITE_ENABLED=false`, `OLT_LEGACY_DRIVERS_ENABLED=false`

---

## 1. Ringkasan Perubahan

Tahap ini membangun kerangka OLT yang terpisah antara layer transport, kontrak DTO, profil vendor berbasis data YAML, fallback standar MIB-II/IF-MIB, command probe read-only, serta integrasi anti-flap — **tanpa mengarang OID vendor atau perintah CLI vendor di dalam kode PHP**.

1. **Transport Terpisah dari Vendor:**
   - [`SnmpClient`](../../app/Services/Olt/Transports/SnmpClient.php) (`SnmpClientInterface`): membaca timeout/retry/max_walk dari config, memakai `SNMP_VALUE_PLAIN`, mendukung SNMPv1/v2c/v3 (bila ekstensi `\SNMP` mendukung) **tanpa downgrade diam-diam**, serta memetakan kegagalan ke typed exception.
   - [`TelnetClient`](../../app/Services/Olt/Transports/TelnetClient.php) (`TelnetClientInterface`): menangani negosiasi RFC 854 IAC, login & expect prompt regex, `pagination_command` dari profil, `--More--` pager, read timeout, satu sesi per operasi dengan `Cache::lock` per OLT (`LockTimeoutException` dipetakan ke `TimeoutException`), serta selalu menutup socket dan melepas lock di blok `finally`.
   - [`SshClient`](../../app/Services/Olt/Transports/SshClient.php) (`SshClientInterface`): stub yang melempar `UnsupportedOperationException` dengan rekomendasi `phpseclib/phpseclib` (lisensi MIT) tanpa menambah dependency tanpa persetujuan.

2. **Kontrak Driver, DTO, & Typed Exception:**
   - Memperbarui [`OltDriverInterface`](../../app/Contracts/OltDriverInterface.php) untuk mengembalikan [`DriverCapabilities`](../../app/DataTransferObjects/Olt/DriverCapabilities.php) dan [`DriverResult`](../../app/DataTransferObjects/Olt/DriverResult.php) bersama DTO [`OltProfile`](../../app/DataTransferObjects/Olt/OltProfile.php), [`OltSystemInfo`](../../app/DataTransferObjects/Olt/OltSystemInfo.php), [`PonPortData`](../../app/DataTransferObjects/Olt/PonPortData.php), dan [`OnuData`](../../app/DataTransferObjects/Olt/OnuData.php) serta batch method `pollAllOnus()`.
   - Menambahkan hirarki exception di `app/Exceptions/Olt/`: `OltException`, `ConnectionFailedException`, `AuthFailedException`, `TimeoutException`, `UnsupportedOperationException`, dan `ProfileErrorException`.

3. **Engine Profil YAML (`resources/olt-profiles/`):**
   - Memilih format YAML memanfaatkan `symfony/yaml` yang sudah tersedia tanpa dependency tambahan.
   - [`OltProfileRegistry`](../../app/Services/Olt/Profiles/OltProfileRegistry.php), [`OltProfileValidator`](../../app/Services/Olt/Profiles/OltProfileValidator.php), dan [`ProfileDataMapper`](../../app/Services/Olt/Profiles/ProfileDataMapper.php).
   - Profil [`demo_fake.yaml`](../../resources/olt-profiles/fake/demo_fake.yaml) (`is_fake: true`) khusus pengujian/simulasi dan **tidak pernah dimuat di `APP_ENV=production`**.
   - Satu merek/keluarga baru cukup menambah satu file `.yaml` + fixture test tanpa mengubah PHP (kecuali kasus khusus lewat `driver_class`).

4. **Driver Profil, Generic MIB-II/IF-MIB, & Deprekasi Legacy:**
   - [`ProfileDrivenSnmpDriver`](../../app/Drivers/ProfileDrivenSnmpDriver.php): polling batch sekali walk per tabel OLT dengan `Cache::lock` per OLT serta delegasi hybrid ke CLI bila profil memetakan fitur via `cli`.
   - [`ProfileDrivenCliDriver`](../../app/Drivers/ProfileDrivenCliDriver.php): eksekusi CLI + parser regex named-group dari profil YAML.
   - [`GenericSnmpDriver`](../../app/Drivers/GenericSnmpDriver.php): terbatas pada OID standar `SNMPv2-MIB` & `IF-MIB` (label **Terbatas**).
   - [`MockOltDriver`](../../app/Drivers/MockOltDriver.php): memakai profil/dataset simulasi dan tetap menolak operasi tulis saat `OLT_WRITE_ENABLED=false`.
   - [`BaseOltDriver`](../../app/Drivers/BaseOltDriver.php), [`ZteC300Driver`](../../app/Drivers/ZteC300Driver.php), dan [`ZteC320Driver`](../../app/Drivers/ZteC320Driver.php) ditandai `@deprecated`; hanya dipakai lewat [`LegacyOltDriverAdapter`](../../app/Drivers/LegacyOltDriverAdapter.php) jika tidak ada profil yang cocok **dan** `OLT_LEGACY_DRIVERS_ENABLED=true` (default `false`).

5. **Lintas Fitur, Probe, Validasi, Anti-Flap, & UI:**
   - Value Object [`PonLocation`](../../app/ValueObjects/Olt/PonLocation.php) menggantikan format port lama di [`Olt::getFullPortName()`](../../app/Models/Olt.php) dan [`OltPonPort`](../../app/Models/OltPonPort.php).
   - Command [`olt:probe`](../../app/Console/Commands/OltProbeCommand.php) (read-only: hanya `show`/`display`, dukungan `--walk` + `--max` + jeda antar request, menyimpan hasil tersensor IP/serial/kredensial ke `storage/app/olt-probe/`).
   - Command [`olt:profile:validate`](../../app/Console/Commands/OltProfileValidateCommand.php) (menolak OID/command CLI tanpa field `source`).
   - Integrasi anti-flap pada [`OnuEventService::recordPollStatus()`](../../app/Services/OnuEventService.php) & [`OltEventService::recordConnectionStatus()`](../../app/Services/OltEventService.php) serta pembaruan `OltMonitoringService`, `OltRealtimeMonitoringService`, `OltSyncService`, `OnuProvisioningService`, `OnuManagementService`, `OnuConfigurationService`, controller web/API, dan label kapabilitas UI (`Eksperimental`, `Terbatas`, `Tidak didukung perangkat ini`).

---

## 2. Daftar File Baru & Diubah

- **Config & Environment:** `.env.example`, `config/olt.php`, `app/Providers/AppServiceProvider.php`, `routes/console.php`
- **Contracts, DTOs, Exceptions, ValueObject:**
  - `app/Contracts/OltDriverInterface.php`
  - `app/Contracts/Olt/{SnmpClientInterface,TelnetClientInterface,SshClientInterface}.php`
  - `app/DataTransferObjects/Olt/{DriverCapabilities,DriverResult,OltProfile,OltSystemInfo,PonPortData,OnuData}.php`
  - `app/Exceptions/Olt/{OltException,ConnectionFailedException,AuthFailedException,TimeoutException,UnsupportedOperationException,ProfileErrorException}.php`
  - `app/ValueObjects/Olt/PonLocation.php`
- **Transports & Profile Engine:**
  - `app/Services/Olt/Transports/{SnmpClient,TelnetClient,SshClient}.php`
  - `app/Services/Olt/Profiles/{OltProfileRegistry,OltProfileValidator,ProfileDataMapper}.php`
  - `resources/olt-profiles/{README.md,_template.yaml,fake/demo_fake.yaml}`
- **Drivers & Services:**
  - `app/Drivers/{AbstractModernOltDriver,ProfileDrivenSnmpDriver,ProfileDrivenCliDriver,GenericSnmpDriver,MockOltDriver,LegacyOltDriverAdapter}.php`
  - `app/Drivers/{BaseOltDriver,ZteC300Driver,ZteC320Driver}.php` (`@deprecated`)
  - `app/Services/{OltDriverFactory,OltEventService,OnuEventService,OltMonitoringService,OltRealtimeMonitoringService,OltSyncService,OnuProvisioningService,OnuManagementService,OnuConfigurationService}.php`
- **Commands, Models, Controllers, Views:**
  - `app/Console/Commands/{OltProbeCommand,OltProfileValidateCommand}.php`
  - `app/Models/{Olt,OltPonPort}.php`
  - `app/Http/Controllers/Web/{OltController,OnuController}.php`, `app/Http/Controllers/Api/OltApiController.php`
  - `resources/views/olts/{index,show,partials/form}.blade.php`, `resources/views/onus/show.blade.php`
- **Tests:**
  - `tests/Support/FakeSnmpClient.php`
  - `tests/Feature/{OltProfileRegistryAndValidatorTest,OltProfileDriversAndTransportsTest,OltProbeAndAntiFlapUiTest}.php`

---

## 3. Dampak Konfigurasi / Environment

- Variabel `.env.example` baru / dipertegas:
  - `MIKROTIK_TESTING_MODE=true`
  - `OLT_MOCK_MODE=true`
  - `OLT_WRITE_ENABLED=false`
  - `OLT_LEGACY_DRIVERS_ENABLED=false`
- Tidak ada migrasi database baru pada tahap ini; jadwal `olts:monitor`, `olts:sync`, `olts:check-unregistered` memakai `withoutOverlapping()` di `routes/console.php`.

---

## 4. Pengujian & Verifikasi (Commit `f48f79b`)

- `php artisan olt:profile:validate` -> keluar dengan kode `0` (`Tidak ada file profil OLT untuk divalidasi.`, karena profil produksi belum diisi menunggu data perangkat nyata).
- `php artisan olt:profile:validate --include-fake` -> keluar dengan kode `0` (`[OK] .../resources/olt-profiles/fake/demo_fake.yaml [FAKE]`).
- Rangkaian test OLT & regresi (`php artisan test tests/Feature/OltProfileRegistryAndValidatorTest.php tests/Feature/OltProfileDriversAndTransportsTest.php tests/Feature/OltProbeAndAntiFlapUiTest.php tests/Feature/OltBug4DoubleEncryptionTest.php tests/Feature/OltBug5CliInjectionTest.php tests/Feature/Bug6SecretsAuditAndLastSeenTest.php`):
  - **22 passed (144 assertions), 0 failed**.
- Suite penuh sebelumnya (`php artisan test`): **46 passed (252 assertions), 1 failed** — satu-satunya kegagalan adalah test bawaan `Tests\Feature\ExampleTest::test_the_application_returns_a_successful_response` (pre-existing, tidak memakai `RefreshDatabase` sehingga tabel `company_profiles` belum tersedia di `sqlite :memory:`).

---

## 5. Hal Penting & Menunggu Data Perangkat Nyata

- Belum ada profil vendor nyata (`ZTE`, `Huawei`, `FiberHome`, `VSOL`, `HSGQ`, dll.) yang diaktifkan secara default; semua profil nyata harus dibuat lewat capture `php artisan olt:probe` + validasi.
- Seluruh operasi tulis (`provisionOnu`, `rebootOnu`, `unregisterOnu`, `applyServiceConfig`, dll.) diblokir di interface/capability saat `OLT_WRITE_ENABLED=false` sampai profil vendor terverifikasi di perangkat nyata.
- Transport SSH belum diaktifkan dan direkomendasikan memakai `phpseclib/phpseclib` (MIT) apabila OLT target tidak mendukung Telnet/SNMP.
