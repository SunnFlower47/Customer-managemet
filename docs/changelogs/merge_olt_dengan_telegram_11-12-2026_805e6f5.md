# Merge Branch `feat/telegram-bot` ke `feat/olt-framework`

- **Tanggal:** 11/12/2026 (`11-12-2026`)
- **Kode Perubahan:** `805e6f5` (branch `feat/olt-framework` menggabungkan `feat/telegram-bot` (`ab8910c`) dan `feat/olt-framework` (`9ed6b26`))

---

## 1. Ringkasan Integrasi

Menggabungkan seluruh implementasi Bot Telegram (peringatan keluar, anti-spam/grouping outage PON/OLT, webhook/polling, linking akun, isolir 2-langkah dengan konfirmasi, & UI Settings Telegram) ke dalam branch `feat/olt-framework` yang membawa kerangka OLT berbasis profil, transport terpisah, probe read-only, dan perlindungan anti-flap.

### Resolusi Konflik & Penyatuan Semantik
1. **`app/Services/OltMonitoringService.php`:**
   - Mempertahankan DTO `OltSystemInfo`/`PonPortData`, `DriverResult`/`DriverCapabilities`, serta pencatatan kesehatan OLT melalui `OltEventService::recordConnectionStatus()` (yang menerbitkan event Telegram `OltUnreachable` / `OltRecovered` setelah lolos ambang anti-flap).
2. **`app/Services/OltRealtimeMonitoringService.php`:**
   - Mempertahankan polling batch per OLT (`pollAllOnus()`) dengan `Cache::lock` per OLT dan evaluasi status lewat `OnuEventService::recordPollStatus()`.
3. **`app/Services/OnuEventService.php`:**
   - Mempertahankan anti-flap `recordPollStatus()` sekaligus parameter `$dispatchAlert = false` pada pemanggilan `logLos()` / `logDyingGasp()` setelah `logStatusChange()`, agar event `OnuAlertTriggered` tidak terkirim ganda ke listener Telegram.
4. **`.env.example`, `routes/console.php`, & `app/Services/OltEventService.php`:**
   - Menggabungkan default aman OLT/MikroTik (`OLT_MOCK_MODE=true`, `OLT_WRITE_ENABLED=false`, `OLT_LEGACY_DRIVERS_ENABLED=false`, `OLT_AUTO_SYNC_ENABLED=false`, `MIKROTIK_TESTING_MODE=true`) dengan variabel `TELEGRAM_*`.
   - Mempertahankan guard scheduler `->when(fn () => (bool) config('olt.auto_sync_enabled', false))` untuk job OLT bersama jadwal `mikrotik:health` dan `billing:send-overdue-summary`.

---

## 2. Pengujian & Verifikasi Gabungan

- `php artisan test` menjalankan seluruh suite OLT, MikroTik, Isolir, ExampleTest, dan Bot Telegram (`TelegramFoundationAndWebhookTest`, `TelegramAlertsAndGroupingTest`, `TelegramCommandsAndIsolirConfirmationTest`, `TelegramSettingsUiTest`):
  - **68 passed (434 assertions), 0 failed**.
