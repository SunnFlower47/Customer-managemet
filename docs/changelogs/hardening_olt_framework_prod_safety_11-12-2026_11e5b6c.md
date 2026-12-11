# Hardening Dependency Produksi, Default Aman OLT_AUTO_SYNC, & Test Probe/Registry

- **Tanggal:** 11/12/2026 (`11-12-2026`)
- **Kode Perubahan:** `11e5b6c` (branch `feat/olt-framework`, setelah `8770d37`)
- **Lingkungan Aman:** `OLT_MOCK_MODE=true`, `MIKROTIK_TESTING_MODE=true`, `OLT_WRITE_ENABLED=false`, `OLT_LEGACY_DRIVERS_ENABLED=false`, `OLT_AUTO_SYNC_ENABLED=false`

---

## 1. Ringkasan Perubahan

1. **Promosi `symfony/yaml` ke `require` Produksi (`composer.json` / `composer.lock`):**
   - Pemeriksaan `composer why symfony/yaml` menunjukkan sebelumnya `symfony/yaml` hanya terbawa lewat `laravel/sail` (`require-dev`) sehingga `composer install --no-dev --dry-run` menghapus paket ini.
   - Menambahkan `"symfony/yaml": "^7.2"` ke `require` dan memperbarui lock file (`v7.3.3` -> `v7.4.26`).
2. **Perbaikan `Tests\Feature\ExampleTest`:**
   - Menambahkan trait `RefreshDatabase` di `tests/Feature/ExampleTest.php` agar query `CompanyProfile`, `Pelanggan`, dan `Paket` pada `welcome.blade.php` berjalan bersih di database testing SQLite `:memory:`.
3. **Konsistensi Default & Kepatuhan `OLT_AUTO_SYNC_ENABLED=false`:**
   - Menambahkan `OLT_AUTO_SYNC_ENABLED=false` ke `.env.example` bersama default aman lain (`OLT_MOCK_MODE=true`, `OLT_WRITE_ENABLED=false`, `OLT_LEGACY_DRIVERS_ENABLED=false`, `MIKROTIK_TESTING_MODE=true`).
   - Menambahkan key `'auto_sync_enabled'` (`env('OLT_AUTO_SYNC_ENABLED', false)`) di `config/olt.php`.
   - Memperbarui jadwal `olts:monitor`, `olts:sync`, dan `olts:check-unregistered` di `routes/console.php` menggunakan `->when(fn () => (bool) config('olt.auto_sync_enabled', false))`.
   - Menambahkan penjagaan pada `MonitorAllOlts` (`olts:monitor`), `SyncOltDatabase` (`olts:sync`), dan `CheckUnregisteredOnu` (`olts:check-unregistered`) agar langsung melewati eksekusi saat `olt.auto_sync_enabled` bernilai `false` (disertai opsi `--force` untuk eksekusi manual).
4. **Hardening Validasi & Masking `olt:probe` serta Penambahan Test (`4a`, `4b`, `4c`):**
   - `OltProbeCommand::isReadOnlyCommand()` kini mengecek `\r`/`\n`/`\x00` sebelum `trim()` serta memblokir `;`, `&&`, `||`, backtick, `$(`, dan awalan selain `show`/`display`.
   - `OltProbeCommand::maskSensitiveText()` kini menyensor IP (IPv4/IPv6), serial ONU, MAC (`:`, `-`, dan titik Cisco), SNMP community, password, nilai teks bebas dari field database ONU/pelanggan (`Onu::nama`, `Onu::description`, `Pelanggan::nama`), field key-value/quoted berlabel (`Name`, `Description`, `desc`, `alias`, dsb. — nilai disensor sambil menjaga label), serta teks bebas multi-kata pada hasil `--walk` / `ifDescr`.
   - Memperluas cakupan test di `tests/Feature/OltProbeAndAntiFlapUiTest.php` dan `tests/Feature/OltProfileRegistryAndValidatorTest.php`.

---

## 2. Daftar File Berubah

- `composer.json`, `composer.lock`
- `.env.example`, `config/olt.php`, `routes/console.php`
- `app/Console/Commands/{MonitorAllOlts,SyncOltDatabase,CheckUnregisteredOnu,OltProbeCommand}.php`
- `tests/Feature/{ExampleTest,OltProbeAndAntiFlapUiTest,OltProfileRegistryAndValidatorTest}.php`

---

## 3. Verifikasi

Setelah commit kode & changelog, jalankan verifikasi `composer why symfony/yaml`, `composer install --no-dev --dry-run`, `git diff --stat`, dan seluruh test `php artisan test`.
