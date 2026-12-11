# Perbaikan Bot Telegram Tidak Membalas `/start` & Penambahan `telegram:doctor`

- **Tanggal:** 11/12/2026 (`11-12-2026`)
- **Kode Perubahan:** `9dddced` (branch `feat/olt-framework`)

---

## 1. Akar Masalah

1. `TelegramCommandService::handleMessage()` mengabaikan diam-diam (`return;`) semua chat yang belum terhubung kecuali `/link`, termasuk `/start` dan `/help`.
2. `TelegramWebhookController::handle()` mengabaikan (`ignored: true`) semua update dari chat belum terhubung selain `/link` private sehingga `/start` tidak pernah sampai ke job/router.
3. `TelegramPollCommand::handle()` hanya memeriksa `if (!empty($response['ok']))` tanpa menangani response error HTTP `409 Conflict` dari `TelegramService::getUpdates()` ketika webhook masih aktif.
4. Belum tersedia log debug aman untuk melacak update masuk maupun hasil kirim (`status`, `error_code`) serta command diagnostik cepat untuk lingkungan lokal.

---

## 2. Ringkasan Perubahan

- **[`app/Services/TelegramCommandService.php`](../../app/Services/TelegramCommandService.php):**
  - Menambahkan balasan panduan cara menautkan akun untuk `/start` & `/help` pada chat belum terhubung, balasan satu kalimat `"Akun belum terhubung, gunakan /link KODE."` untuk perintah lain dari chat belum terhubung (tetap tanpa akses data apa pun), serta instruksi private chat untuk `/link` di grup.
  - Menambahkan log level `debug` aman (`update_id`, `chat_id`, `command` saja, tanpa isi pesan/args/token).
- **[`app/Http/Controllers/Api/TelegramWebhookController.php`](../../app/Http/Controllers/Api/TelegramWebhookController.php):**
  - Meneruskan pesan command (`/...`) ke `ProcessTelegramUpdateJob` agar `/start`, `/help`, `/link`, maupun perintah lain mendapat balasan aman; teks non-command dari chat belum terhubung tetap diabaikan.
- **[`app/Services/TelegramService.php`](../../app/Services/TelegramService.php):**
  - Menyertakan `error_code` pada hasil error API, menambahkan log level `debug` hasil request (`method`, `status`, `ok`, `error_code`, `chat_id`), dan memperketat `redactToken()` (termasuk bentuk URL-encoded & pola `bot<TOKEN>`).
- **[`app/Console/Commands/TelegramPollCommand.php`](../../app/Console/Commands/TelegramPollCommand.php):**
  - Menangani HTTP `409 Conflict` dengan pesan error jelas (webhook aktif + saran `--fix-webhook`) serta menampilkan ringkasan tiap update di terminal.
- **[`app/Console/Commands/TelegramDoctorCommand.php`](../../app/Console/Commands/TelegramDoctorCommand.php):**
  - Command `php artisan telegram:doctor` (plus `--fix-webhook`) untuk memeriksa status token (tanpa membocorkan nilai), `getMe`, `getWebhookInfo`, `TELEGRAM_MODE`, `QUEUE_CONNECTION` & jumlah job menunggu/gagal, serta peringatan konflik polling/webhook aktif dan webhook dengan `APP_URL` non-HTTPS publik.
- **[`tests/Feature/TelegramFoundationAndWebhookTest.php`](../../tests/Feature/TelegramFoundationAndWebhookTest.php):**
  - Menambahkan test untuk `/start` & `/help` & `/isolir` dari chat belum terhubung, kepastian token tidak masuk log, penanganan 409 di `telegram:poll`, serta diagnostik `telegram:doctor`.

---

## 3. Verifikasi

Setelah commit kode & changelog, dijalankan `php artisan test` untuk seluruh suite aplikasi.
