# Merge Branch `feat/olt-zte-profile` ke `main`

- **Tanggal:** 11-12-2026
- **Branch Tujuan:** `main`
- **Commit Merge:** `3877916` (dari `feat/olt-zte-profile` `22f45a4`)

## Ringkasan Perubahan yang Masuk ke `main`
1. **Perbaikan & UX Bot Telegram:**
   - Perbaikan `/start`, `/help`, `/link` untuk chat belum terhubung + safe debug logging + `php artisan telegram:doctor`.
   - Command simulasi end-to-end `php artisan telegram:test-alert`.
   - Command `php artisan telegram:set-commands`, `/help` dinamis sesuai permission Spatie, pencarian parsial dengan tombol inline picker, `/tagihan` lengkap, dan kandidat `/isolir` tetap melewati konfirmasi 2 langkah.
2. **Kerangka OLT Profile-Driven & 3 Profil ZTE Eksperimental (Read-Only):**
   - Transport terpisah (`SnmpClient`, `TelnetClient`, `SshClient`), DTO/Capabilities, `OltProfileRegistry`, `OltProfileValidator`, `ProfileDataMapper`, `olt:probe`, `olt:profile:validate`, dan `olt:profile:verify`.
   - Tiga profil ZTE read-only (`zte_c3xx_mib1012`, `zte_c3xx_v21_mib1082`, `zte_c600_titan`, seluruhnya `verified: false`, `OLT_WRITE_ENABLED=false`).
   - Migrasi `olts.profile_id` dan perluasan `onus.status` (`auth_failed`, `syncing`).
   - Dokumentasi riset `docs/olt/zte-research.md`, `docs/olt/references.md`, dan `THIRD_PARTY_NOTICES.md`.
3. **Pembaruan UI/UX Menu OLT:**
   - Form OLT 4 langkah + modal panduan lengkap 4 tab (`index`, `create`, `edit`, `show`).

## Verifikasi di `main`
- Merge berjalan bersih tanpa konflik (`Auto-merging routes/console.php`).
- `php artisan olt:profile:validate`: 3/3 profil ZTE `[OK] [EXPERIMENTAL]`.
- `php artisan test`: **107 passed (776 assertions), 0 failed**.
