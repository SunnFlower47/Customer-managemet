# Panduan Setup Bot Telegram (Monitoring & Isolir ISP)

Dokumen ini menjelaskan konfigurasi Telegram Bot secara aman untuk menerima alert jaringan/billing dan menjalankan perintah operasional terbatas.

---

## 1. Buat Bot via @BotFather

1. Buka Telegram, cari `@BotFather`, lalu jalankan `/newbot`.
2. Beri nama tampilan bot dan username (berakhiran `bot`, mis. `isp_ops_bot`).
3. Salin **Bot Token** yang diberikan oleh `@BotFather`.
4. (Disarankan) Nonaktifkan penambahan ke grup lewat `/setjoingroups` -> `Disable` agar admin hanya berinteraksi lewat private chat.

---

## 2. Konfigurasi Environment (`.env`)

Tambahkan/isi variabel berikut di file `.env` (token **hanya** disimpan di `.env`, jangan di database atau repository):

```env
TELEGRAM_BOT_TOKEN=123456789:replace-with-your-real-token
TELEGRAM_WEBHOOK_SECRET=ganti-dengan-random-string-panjang-yang-kuat
TELEGRAM_MODE=webhook # atau polling jika server tidak punya HTTPS publik

# Opsional tuning alert & rate limit
TELEGRAM_ALERT_COOLDOWN_SECONDS=300
TELEGRAM_ALERT_ANTI_FLAP_POLLS=2
TELEGRAM_ALERT_ANTI_FLAP_MINUTES=0
TELEGRAM_MASS_OUTAGE_THRESHOLD=3
TELEGRAM_MASS_OUTAGE_WINDOW_SECONDS=120
TELEGRAM_ACTION_RATE_LIMIT_PER_HOUR=20
```

Pastikan permission `isolir-pelanggan` sudah termigrasi/ter-seed (`php artisan migrate`).

---

## 3. Mode Transport

### Opsi A — Webhook (Server memiliki Domain HTTPS Publik)
1. Pastikan `TELEGRAM_MODE=webhook` dan `TELEGRAM_WEBHOOK_SECRET` terisi.
2. Daftarkan webhook ke Telegram API:
   ```bash
   curl -X POST "https://api.telegram.org/bot${TELEGRAM_BOT_TOKEN}/setWebhook" \
     -d "url=https://domain-anda.com/api/telegram/webhook" \
     -d "secret_token=${TELEGRAM_WEBHOOK_SECRET}" \
     -d 'allowed_updates=["message","callback_query"]'
   ```
3. Verifikasi status webhook:
   ```bash
   curl "https://api.telegram.org/bot${TELEGRAM_BOT_TOKEN}/getWebhookInfo"
   ```

### Opsi B — Polling (Server Lokal / Tanpa URL HTTPS Publik)
1. Pastikan `TELEGRAM_MODE=polling` dan hapus webhook bila sebelumnya pernah diset:
   ```bash
   curl -X POST "https://api.telegram.org/bot${TELEGRAM_BOT_TOKEN}/deleteWebhook"
   ```
2. Jalankan command polling via **Supervisor** (`/etc/supervisor/conf.d/telegram-poll.conf`):
   ```ini
   [program:telegram-poll]
   process_name=%(program_name)s
   command=php /path/to/backend/artisan telegram:poll
   autostart=true
   autorestart=true
   user=www-data
   redirect_stderr=true
   stdout_logfile=/path/to/backend/storage/logs/telegram-poll.log
   ```

---

## 4. Queue Worker & Cron Scheduler (Wajib)

Alert keluar dan pemrosesan webhook berjalan melalui antrean (`QUEUE_CONNECTION=database`).

### Cron `schedule:run` (jalankan tiap menit)
Tambahkan di `crontab -e`:
```cron
* * * * * cd /path/to/backend && php artisan schedule:run >> /dev/null 2>&1
```
Scheduler ini menjalankan `mikrotik:health` (tiap menit), `billing:send-overdue-summary` (harian 09:45), serta sinkronisasi MikroTik/OLT lainnya.

### Queue Worker di Supervisor
Buat `/etc/supervisor/conf.d/isp-queue.conf`:
```ini
[program:isp-queue-worker]
process_name=%(program_name)s_%(process_num)02d
command=php /path/to/backend/artisan queue:work --sleep=3 --tries=3 --backoff=10 --max-time=3600
autostart=true
autorestart=true
numprocs=2
user=www-data
redirect_stderr=true
stdout_logfile=/path/to/backend/storage/logs/queue-worker.log
```
Aktifkan Supervisor:
```bash
sudo supervisorctl reread
sudo supervisorctl update
sudo supervisorctl start all
```

---

## 5. Cara Menautkan Akun Admin ke Bot

1. Login ke Web Admin, buka menu `/telegram/link` (atau tab Telegram di Settings).
2. Klik **Buat Kode Link** (berlaku 10 menit, 1x pakai).
3. Kirim `/link KODE` ke bot Telegram melalui **private chat** (perintah `/link` di grup ditolak).
4. Setelah tertaut, cek dengan `/status`. Aksi `/isolir` dan `/unisolir` memerlukan permission Spatie `isolir-pelanggan` serta konfirmasi tombol inline dalam 60 detik.

---

## 6. Daftarkan Menu Perintah & Diagnostik

- **Daftarkan menu perintah `/` di Telegram (`setMyCommands`):**
  ```bash
  php artisan telegram:set-commands
  ```
- **Diagnostik koneksi, webhook, mode, & antrean lokal:**
  ```bash
  php artisan telegram:doctor
  php artisan telegram:doctor --fix-webhook
  ```
- **Uji jalur alert lokal (simulasi aman tanpa menyentuh perangkat/DB):**
  ```bash
  php artisan telegram:test-alert basic
  php artisan telegram:test-alert onu-mass
  php artisan telegram:test-alert dedupe
  ```
