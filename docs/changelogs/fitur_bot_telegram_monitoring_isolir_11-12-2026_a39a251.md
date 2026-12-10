# Implementasi Bot Telegram Monitoring, Alert Queue, & Isolir 2-Langkah

- **Tanggal:** 11/12/2026 (`11-12-2026`)
- **Kode Perubahan:** `a39a251`
- **Branch:** `feat/telegram-bot`

---

## 1. Ringkasan Perubahan

1. **Fondasi & Keamanan (`config/telegram.php`, `.env.example`, Migrasi)**
   - Token bot (`TELEGRAM_BOT_TOKEN`), webhook secret (`TELEGRAM_WEBHOOK_SECRET`), dan mode (`TELEGRAM_MODE=webhook|polling`) dibaca hanya dari env, tanpa disimpan di DB maupun dicatat ke log (termasuk redaction token pada log error).
   - `TelegramService` menggunakan Laravel `Http` facade (timeout 10 detik, bounded retry, penanganan HTTP `429 retry_after`, pemotongan pesan > 4096 karakter, escape HTML, dan fallback tulis ke log bila token kosong).
   - Penambahan kolom `users.telegram_chat_id` (unique nullable), `users.telegram_linked_at`, tabel `telegram_link_tokens` (one-time, TTL 10 menit), `alert_states` (dedupe, cooldown, anti-flap), `telegram_confirmations` (token konfirmasi 60 detik), dan permission Spatie `isolir-pelanggan`.
   - Penautan akun dari UI web (`/telegram/link` + card di Settings Profile tab) dan perintah `/link KODE` (hanya di private chat).

2. **Alert Keluar via Queue (`SendTelegramAlertJob`, Listeners, & Scheduled Commands)**
   - `SendTelegramAlertJob` (`ShouldQueue`, 3 tries, backoff `[10, 60, 180]`) menerima pesan dari event:
     - ONU `offline`/`los`/`dying_gasp` & pemulihan via `OnuEventService` (`OnuAlertTriggered`)
     - OLT unreachable & recovery via `OltMonitoringService`, `OltRealtimeMonitoringService`, `OltEventService` (`OltUnreachable`, `OltRecovered`)
     - Bukti bayar masuk (`CustomerPaymentController` -> `PaymentProofSubmitted`)
     - Isolir berhasil/gagal & batas `ISOLIR_MAX_PER_RUN` tercapai (`PelangganIsolated`, `IsolirFailed`, `AutoIsolirLimitExceeded`)
     - Ringkasan harian tagihan overdue (`billing:send-overdue-summary` setiap 09:45 WIB, 1 ringkasan)
     - `mikrotik:health` (setiap menit, `withoutOverlapping()`), update `connection_status`, mengirim alert DOWN setelah 3 kegagalan beruntun dan alert UP saat pulih.
   - `AlertStateService` menangani dedupe, cooldown, anti-flap, pemulihan, dan pengelompokan **gangguan massal** saat >= threshold ONU di PON/OLT yang sama down dalam satu window.
   - Format alert ringkas berisi jenis alert, lokasi, jumlah & daftar pelanggan terdampak (maks 10 nama), waktu `Asia/Jakarta` (WIB), dan link halaman detail.

3. **Perintah Masuk (`Webhook` + `telegram:poll`) & Kontrol Isolir Terbatas**
   - `POST /api/telegram/webhook` memverifikasi header `X-Telegram-Bot-Api-Secret-Token` dengan `hash_equals`, mengabaikan chat yang belum terhubung, menerapkan rate limit (`api.rate:120,1`), merespons `200` cepat, dan memproses via `ProcessTelegramUpdateJob`.
   - `php artisan telegram:poll` untuk server tanpa URL HTTPS publik.
   - Perintah: `/start`, `/help`, `/link`, `/status`, `/cek <pppoe|nama>`, `/onu <serial|pppoe>` (read-only), `/tagihan <pppoe>`, `/isolir <pppoe> [alasan]`, `/unisolir <pppoe>` (tanpa perintah massal dan tanpa perintah tulis ke OLT).
   - `/isolir` & `/unisolir` mengecek permission `$user->can('isolir-pelanggan')` (tanpa `RoleMiddleware` legacy), mensyaratkan exact match 1 pelanggan, membatasi aksi per jam per user, memakai konfirmasi tombol inline 2 langkah (berlaku 60 detik, 1x pakai, terikat `chat_id` & `user_id`), mengeksekusi lewat `IsolirService`, dan mencatat semua aksi ke `AuditTrail`.

---

## 2. Daftar File Baru & Diubah

- **Baru:** `config/telegram.php`, `app/Services/TelegramService.php`, `app/Services/AlertStateService.php`, `app/Services/TelegramLinkService.php`, `app/Services/TelegramCommandService.php`, `app/Support/TelegramAlertFormatter.php`, `app/Jobs/SendTelegramAlertJob.php`, `app/Jobs/ProcessTelegramUpdateJob.php`, `app/Http/Controllers/Api/TelegramWebhookController.php`, `app/Http/Controllers/Web/TelegramLinkController.php`, `app/Console/Commands/MikrotikHealthCommand.php`, `app/Console/Commands/SendOverdueSummaryCommand.php`, `app/Console/Commands/TelegramPollCommand.php`, `app/Models/{AlertState,TelegramConfirmation,TelegramLinkToken}.php`, `app/Events/{OnuAlertTriggered,OltUnreachable,OltRecovered,PaymentProofSubmitted}.php`, `app/Listeners/Telegram/*.php`, `database/migrations/2026_12_11_000003_add_telegram_support_tables.php`, `database/migrations/2026_12_11_000004_add_isolir_pelanggan_permission.php`, `resources/views/telegram/link.blade.php`, `docs/TELEGRAM_BOT_SETUP.md`, serta 3 file test feature Telegram.
- **Diubah:** `.env.example`, `routes/api.php`, `routes/web.php`, `routes/console.php`, `database/seeders/RolePermissionSeeder.php`, `resources/views/settings/index.blade.php`, `app/Models/{User,Pelanggan}.php`, `app/Services/{OnuEventService,OltEventService,OltMonitoringService,OltRealtimeMonitoringService}.php`, `app/Http/Controllers/Api/CustomerPaymentController.php`.

---

## 3. Hasil Pengujian

- Suite baru Telegram (`TelegramFoundationAndWebhookTest`, `TelegramAlertsAndGroupingTest`, `TelegramCommandsAndIsolirConfirmationTest`): `16 passed` menggunakan `Http::fake()`, `Sleep::fake()`, `Queue::fake()`, dan Mock `MikrotikService`.
- Gabungan 12 suite MikroTik/OLT/Isolir/Telegram: `47 passed (264 assertions)`.

---

## 4. Hal Penting & Langkah Setup Produksi

1. Isi `TELEGRAM_BOT_TOKEN` & `TELEGRAM_WEBHOOK_SECRET` di `.env` produksi dan jalankan `php artisan migrate`.
2. Ikuti panduan di `docs/TELEGRAM_BOT_SETUP.md` untuk setup BotFather, `setWebhook` / `telegram:poll`, cron `schedule:run`, dan queue worker Supervisor.
3. Semua uji coba dilakukan dengan `Http::fake()`, `MIKROTIK_TESTING_MODE=true`, dan `OLT_MOCK_MODE=true`; uji end-to-end dengan API Telegram & router/OLT nyata perlu dilakukan saat deployment.
