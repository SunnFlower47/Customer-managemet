# Implementasi Profil OLT ZTE Eksperimental (Read-Only), Engine, & Verifikasi

- **Tanggal:** 11-12-2026
- **Branch:** `feat/olt-zte-profile`
- **Commit Kode:** `7bc60e1`
- **Mode Keamanan:** `OLT_WRITE_ENABLED=false`, `OLT_MOCK_MODE=true`, `MIKROTIK_TESTING_MODE=true` (READ-ONLY)

## Ringkasan Perubahan
1. **Atribusi & Fixture Pihak Ketiga (`THIRD_PARTY_NOTICES.md`, `tests/Fixtures/Olt/Zte/`):**
   - Menambahkan teks lisensi MIT lengkap, commit hash, dan pemegang hak cipta untuk `go-snmp-olt-zte-c320` (`647d102`) dan `KusumaVisionNMS` (`fe34255`).
   - Menambahkan 7 fixture `third-party-sample` berheader atribusi (khusus test, tidak dimuat di runtime).
2. **Tiga Profil ZTE Eksperimental (`resources/olt-profiles/`):**
   - `zte_c3xx_mib1012.yaml` (`verified: false`, high=2 / medium=12 / low=8)
   - `zte_c3xx_v21_mib1082.yaml` (`verified: false`, high=8 / medium=9 / low=6)
   - `zte_c600_titan.yaml` (`verified: false`, high=7 / medium=7 / low=6)
   - Seluruh operasi tulis (`provision_onu`, `reboot_onu`, `unregister_onu`, `apply_service_config`) bernilai `null`.
3. **Perluasan Engine, Transport SNMP, & Migrasi:**
   - Migrasi `2026_12_11_000006_add_profile_id_to_olts_and_expand_onu_status.php` menambah `olts.profile_id` (override manual) dan memperluas enum `onus.status` (`auth_failed`, `syncing`).
   - `SnmpClientInterface` / `SnmpClient` / `FakeSnmpClient`: menambah `getNext()`, mode `raw` untuk `octet_hex`, serta penjagaan `max_repetitions > 0`.
   - `ProfileDataMapper`: decoder indeks deklaratif (`zte_1012` + `map_via_ifname`, `zte_1082`), dekoder SN 8-byte `octet_hex` + `strip_prefix: "1,"`, strategi `rx_scale` (`linear_0_002_minus_30`, `multi_range`) lengkap dengan sentinel dan validasi rentang `-40..+10 dBm` (`rx_out_of_range`), serta `parseCliWithUnparsed()`.
   - `OltProfileRegistry` & `OltDriverFactory`: prioritas seleksi `profile_id` manual > `sysObjectID` prefix > `probe_oid` GETNEXT per keluarga (dengan peringatan ambigu bila >1 keluarga lolos) > fallback `GenericSnmpDriver`.
   - `ProfileDrivenSnmpDriver` & `OltRealtimeMonitoringService`: isolasi kegagalan kolom opsional, mempertahankan `rx_power` lama bila walk RX gagal, pemisahan interval `rx_polling_interval`, discovery `uncfg` C600 via SNMP, hardware `.1015` (C3xx) & CLI `show fan`/`show processor` (C600), dan chunked processing.
4. **Alat Verifikasi Read-Only (`php artisan olt:profile:verify`):**
   - `app/Console/Commands/OltProfileVerifyCommand.php`: verifikasi read-only dengan jeda & batas waktu, sanity check, checklist riset §9.B & 7 pertentangan §8.A, cross-check SNMP vs CLI per PON, laporan PASS/WARN/FAIL + saran, dan artefak tersensor di `storage/app/olt-verify/` tanpa pernah mengubah `verified`.
5. **UI Minimal Profil OLT:**
   - Form create/edit OLT (`OltController`, `resources/views/olts/partials/form.blade.php`) menambahkan dropdown "Profil OLT" (`Auto-detect` / daftar profil).
   - Halaman detail OLT (`resources/views/olts/show.blade.php`) menampilkan profil aktif, mode `Manual` vs `Auto-detect`, badge `Confidence`, dan peringatan ambiguitas bila ada.

## Verifikasi
- `php artisan olt:profile:validate`: 3/3 profil ZTE `[OK] [EXPERIMENTAL]`.
- `php artisan test`: **95 passed (697 assertions), 0 failed**.
