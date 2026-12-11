# Command `php artisan telegram:test-alert` untuk Uji Alert Lokal

- **Tanggal:** 11/12/2026 (`11-12-2026`)
- **Kode Perubahan:** `f9896dc` (branch `feat/olt-framework`)

---

## 1. Ringkasan Perubahan

- **[`app/Console/Commands/TelegramTestAlertCommand.php`](../../app/Console/Commands/TelegramTestAlertCommand.php):**
  - Menambahkan command `php artisan telegram:test-alert {skenario}` dengan skenario:
    - `basic`: memicu `OltUnreachable` -> `SendOltTelegramAlertListener` -> `SendTelegramAlertJob` -> `TelegramService::sendMessage`.
    - `onu-down`: simulasi 1 ONU LOS melewati `OnuAlertTriggered` -> `SendOnuTelegramAlertListener`.
    - `onu-mass`: simulasi 15 ONU di PON `1/1` down dalam satu window -> dikelompokkan menjadi **1** alert `"GANGGUAN MASSAL"`.
    - `router-down`: simulasi `mikrotik:health` gagal 3x beruntun (memakai stub `MikrotikService` di container tanpa menyentuh router nyata) lalu pulih -> alert DOWN lalu UP.
    - `overdue-summary`: simulasi tagihan jatuh tempo lewat `billing:send-overdue-summary`.
    - `dedupe`: mengirim event `OltUnreachable` identik 5x berturut-turut -> hanya 1 pesan terkirim, 4 ditahan oleh cooldown (`alert_cooldown_seconds`, default 300 detik).
  - Seluruh simulasi dibungkus `DB::beginTransaction()` + `DB::rollBack()` di `finally` sehingga tidak ada data dummy pelanggan/OLT/router/tagihan yang tersisa, serta memakai `queue.default = sync` selama simulasi dan awalan `"[TEST]"` via `telegram.test_alert_prefix`.
- **[`app/Jobs/SendTelegramAlertJob.php`](../../app/Jobs/SendTelegramAlertJob.php):**
  - Menambahkan dukungan `config('telegram.test_alert_prefix')` (kosong di produksi) untuk memberi awalan `[TEST]` pada pesan simulasi.
- **[`tests/Feature/TelegramAlertsAndGroupingTest.php`](../../tests/Feature/TelegramAlertsAndGroupingTest.php):**
  - Menambahkan test `onu-mass` (15 ONU -> 1 pesan + rollback bersih), `dedupe` (5x event -> 1 pesan + cooldown 300 detik), dan seluruh skenario lain (`basic`, `onu-down`, `router-down`, `overdue-summary`).
