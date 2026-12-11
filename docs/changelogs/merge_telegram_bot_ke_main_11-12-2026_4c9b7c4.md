# Merge Branch `feat/telegram-bot` ke `main`

- **Tanggal:** 11/12/2026 (`11-12-2026`)
- **Kode Perubahan:** `4c9b7c4` (branch `main` menggabungkan `feat/telegram-bot` (`ab8910c`) ke atas `main` (`986eb5b`))

---

## 1. Ringkasan Perubahan

Menggabungkan branch `feat/telegram-bot` (`ab8910c`, 23 commit di depan `main`) ke branch `main` menggunakan merge commit (`--no-ff`) tanpa konflik.

Cakupan perubahan yang masuk ke `main`:
1. **Perbaikan MikroTik, OLT, Keamanan & Isolir Terpusat (`fix/mikrotik-isolir`):**
   - Perbaikan encoding query RouterOS dan verifikasi tepat 1 record pada operasi isolir/unisolir/kick (`MikrotikService`).
   - Isolasi multi-router sync, timeout socket, pelacakan deleted count, `withoutOverlapping`, serta dukungan RouterOS API-SSL (port `8729`) per router.
   - Eliminasi enkripsi ganda password OLT + command perbaikan aman (`FixDoubleEncryptedOltPasswords`).
   - Whitelist validasi input CLI OLT (`CliInputValidator`) pada layer Controller dan Driver.
   - Sensor field sensitif di `AuditTrail`, log, dan view read-only; serta konsistensi status pembayaran `belum_bayar`.
   - `IsolirService`, tabel `isolir_logs`, command `AutoIsolirCommand`, dan listener `UnisolatePelangganOnPembayaranLunas`.
   - Penambahan panduan `AGENTS.md` dan `rules/RULE_UTAMA.md`.
2. **Fitur Bot Telegram & UI Pengaturan Telegram (`feat/telegram-bot`):**
   - Pondasi Bot Telegram (config, webhook/polling, linking akun admin, konfirmasi 2 langkah untuk isolir, perintah monitoring).
   - Alert otomatis & anti-spam/grouping outage OLT/ONU, bukti bayar, dan ringkasan tagihan jatuh tempo.
   - Tab UI pengaturan operasional Telegram di halaman Settings (secret tetap env-only) dengan schema guard pra-migrasi dan idempotensi migrasi.

---

## 2. Daftar File yang Berubah

- **Total perubahan dari merge `4c9b7c4`:** 114 file berubah (`+8685` / `-340`), termasuk:
  - Command: `AutoIsolirCommand`, `FixDoubleEncryptedOltPasswords`, `MikrotikHealthCommand`, `SendOverdueSummaryCommand`, `TelegramPollCommand`
  - Events & Listeners Telegram/Isolir: `app/Events/*`, `app/Listeners/Telegram/*`, `UnisolatePelangganOnPembayaranLunas`
  - Controllers & Services: `TelegramWebhookController`, `TelegramLinkController`, `TelegramSettingController`, `IsolirService`, `AlertStateService`, `TelegramService`, `TelegramCommandService`, `TelegramLinkService`, `TelegramSettingService`
  - Migrasi baru (`2026_12_11_000001` s.d. `2026_12_11_000005`) dan guard idempotensi migrasi SQLite/MySQL
  - Dokumentasi & aturan: `AGENTS.md`, `rules/RULE_UTAMA.md`, `docs/TELEGRAM_BOT_SETUP.md`, dan changelog fitur terkait
  - Test suite: 14 file test baru di `tests/Unit/`, `tests/Feature/`, dan `tests/Support/`

---

## 3. Dampak Konfigurasi / Database / Environment

- **Environment (`.env.example`):** Penambahan variabel konfigurasi `TELEGRAM_*` serta default aman `MIKROTIK_TESTING_MODE=true` dan `OLT_MOCK_MODE=true`.
- **Database:** 5 migrasi baru (`mikrotiks` SSL options, `isolir_logs` & router profile, tabel pendukung Telegram, permission `isolir pelanggan`, dan `telegram_settings`). Jalankan `php artisan migrate` sebelum mengaktifkan fitur Telegram/Isolir di server.
- **Scheduler (`routes/console.php`):** Penambahan jadwal `mikrotik:health`, `billing:send-overdue-summary`, serta `withoutOverlapping()` pada sync MikroTik.

---

## 4. Pengujian & Verifikasi

- Perintah: `php artisan test` di branch `main` (commit `4c9b7c4`).
- Hasil: **52 passed (305 assertions), 1 failed**.
  - Seluruh 52 test fitur & unit (MikroTik, OLT, Isolir, Keamanan/Audit, Payment Status, dan seluruh test Bot Telegram & Settings UI) **lulus**.
  - 1 kegagalan berasal dari boilerplate bawaan `Tests\Feature\ExampleTest` (`SQLSTATE[HY000]: General error: 1 no such table: company_profiles`) karena file bawaan tersebut tidak menggunakan trait `RefreshDatabase` (kondisi bawaan sebelum merge).

---

## 5. Hal Penting & Batasan

- Merge ini hanya dilakukan secara lokal pada branch `main` (belum di-push ke `origin/main`).
- Catatan: beberapa perbaikan lanjutan Telegram UX (`9dddced`, `f9896dc`, `3120fb6`) saat ini berada di branch `feat/olt-framework` / `feat/olt-zte-profile`, bukan di `feat/telegram-bot`, sehingga belum termasuk dalam merge ini.
