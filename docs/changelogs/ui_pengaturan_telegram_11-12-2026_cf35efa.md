# Penambahan UI Pengaturan Operasional Bot Telegram

- **Tanggal:** 11/12/2026 (`11-12-2026`)
- **Kode Perubahan:** `cf35efa`, `0d1f1c4`, `616da8d`, `2979f54`, `92d343e`
- **Branch:** `feat/telegram-bot`

---

## 1. Ringkasan Perubahan

1. **Pengaturan Operasional via Database (`telegram_settings` & `TelegramSettingService`)**
   - Menambahkan tabel `telegram_settings` dan model `TelegramSetting` (`Auditable`) untuk menyimpan pengaturan operasional non-secret dari UI Settings: status aktif/nonaktif global (`is_enabled`), mode transport (`webhook` | `polling`), `alert_cooldown_seconds`, `alert_anti_flap_polls`, `alert_anti_flap_minutes`, `mikrotik_down_consecutive_failures`, `mass_outage_threshold`, `mass_outage_window_seconds`, `action_rate_limit_per_hour`, `confirmation_ttl_seconds`, `link_token_ttl_minutes`, serta toggle per kategori notifikasi (`notify_onu_alerts`, `notify_olt_alerts`, `notify_mikrotik_health`, `notify_payment_proof`, `notify_overdue_summary`, `notify_isolir_events`).
   - **Token & Webhook Secret tetap hanya dari `.env`** (`TELEGRAM_BOT_TOKEN`, `TELEGRAM_WEBHOOK_SECRET`), tidak disimpan di DB dan tidak pernah ditampilkan nilainya di UI maupun log.
   - `TelegramSettingService` menggabungkan konfigurasi UI (bila sudah disimpan) dengan default `config/telegram.php` / `.env`, dipakai oleh `AlertStateService`, `TelegramLinkService`, `TelegramCommandService`, `MikrotikHealthCommand`, `SendOverdueSummaryCommand`, serta listener Telegram.

2. **Tab Telegram di Halaman Settings (`/settings?tab=telegram`)**
   - Menambahkan `TelegramSettingController` (`permission:manage-company-profile`) dengan endpoint:
     - `PUT /settings/telegram` — simpan pengaturan operasional
     - `POST /settings/telegram/test` — test koneksi bot (`getMe`)
     - `POST /settings/telegram/webhook/sync` — pasang webhook ke `/api/telegram/webhook`
     - `POST /settings/telegram/webhook/delete` — hapus webhook untuk mode polling
     - `DELETE /settings/telegram/linked-users/{user}` — putuskan tautan Telegram user
   - Menambahkan method `getMe()`, `getWebhookInfo()`, `setWebhook()`, `deleteWebhook()` di `TelegramService`.

---

## 2. Daftar File Baru & Diubah

- **Baru:** `database/migrations/2026_12_11_000005_create_telegram_settings_table.php`, `app/Models/TelegramSetting.php`, `app/Services/TelegramSettingService.php`, `app/Http/Controllers/Web/TelegramSettingController.php`, `tests/Feature/TelegramSettingsUiTest.php`.
- **Diubah:** `app/Services/TelegramService.php`, `app/Services/AlertStateService.php`, `app/Services/TelegramLinkService.php`, `app/Services/TelegramCommandService.php`, `app/Console/Commands/MikrotikHealthCommand.php`, `app/Console/Commands/SendOverdueSummaryCommand.php`, keempat listener di `app/Listeners/Telegram/`, `app/Http/Controllers/Web/SettingController.php`, `routes/web.php`, `resources/views/settings/index.blade.php`.

   - Menambahkan guard skema (`Schema::hasColumns`/`hasTable`) di `SettingController::index()` + banner peringatan di UI bila migrasi Telegram belum dijalankan agar `/settings` tidak error SQL `42S22`.
   - Memperbaiki tag penutup `</div>` berlebih pada `#content-audit` di `resources/views/settings/index.blade.php` yang sebelumnya menutup `#settings-tab-content-wrapper` terlalu awal, menghapus log debug JS, serta merapikan tata letak, input, toggle kategori, status `.env`, dan tabel akun tertaut pada tab **Telegram** & tab **Settings** lainnya.
   - Menambahkan guard skema pada `TelegramLinkController` & `TelegramSettingController` agar tombol Buat Kode `/link`, Simpan Pengaturan, dan Unlink mengembalikan pesan error ramah (bukan 500 `QueryException`) bila `php artisan migrate` belum dijalankan.
   - Menambahkan guard idempoten (`Schema::hasTable` / `Schema::hasColumns`) pada migrasi lama `2025_11_23_120000_create_odps_table.php` dan `2025_11_26_120100_add_location_fields_to_pelanggans_table.php` karena tabel/kolomnya sudah ada di database `dev_db` namun tercatat `Pending` di `migrations`.

---

## 3. Hasil Pengujian Terakhir

- Suite Telegram lengkap (4 file: `TelegramSettingsUiTest`, `TelegramFoundationAndWebhookTest`, `TelegramAlertsAndGroupingTest`, `TelegramCommandsAndIsolirConfirmationTest`): `20 passed (135 assertions)`.

---

## 4. Hal Penting & Langkah Produksi

- Jalankan `php artisan migrate` agar tabel `telegram_settings` terbuat.
- Isi `TELEGRAM_BOT_TOKEN` & `TELEGRAM_WEBHOOK_SECRET` pada `.env` server; status terpasang/kosong akan tampil otomatis pada tab **Telegram** di menu **Settings**.
