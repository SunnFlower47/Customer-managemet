# Panduan Menjalankan Backend Billing ISP dengan Docker (Laptop / Server Lokal / VPS)

Setup Docker ini sudah menyertakan **semua yang dibutuhkan aplikasi** dalam satu paket:
- **PHP 8.3 FPM** lengkap dengan ekstensi `pdo_mysql`, `snmp`, `sodium`, `gd`, `zip`, `intl`, `bcmath`, `opcache`, `pcntl`, dan `mysqldump`.
- **Nginx** (default `http://localhost:8080`).
- **MySQL 8.0** (data tersimpan aman di volume `mysql_data`).
- **Queue Worker** (`queue:work`) — otomatis mengirim alert Telegram & job background.
- **Scheduler** (`schedule:work`) — otomatis menjalankan `mikrotik:health`, `olts:monitor`, `genieacs:sync`, generate tagihan, & auto-isolir tanpa perlu setup crontab manual.
- **Opsional GenieACS + MongoDB** (tinggal tambah `--profile genieacs`).

---

## 1. Prasyarat di Laptop / Server Tujuan
- **Windows / macOS:** Install [Docker Desktop](https://www.docker.com/products/docker-desktop/).
- **Ubuntu / Debian (Server Lokal / VPS):** Install Docker Engine + Docker Compose plugin.

---

## 2. Langkah Pindah & Jalankan di Laptop Baru (5 Menit)

1. **Clone repository di laptop/server tujuan:**
   ```bash
   git clone https://github.com/SunnFlower47/Customer-managemet.git
   cd Customer-managemet
   ```
   *(Jika struktur folder kamu ada di dalam `backend/`, masuk ke folder yang berisi `docker-compose.yml`.)*

2. **Siapkan file `.env` dari template Docker:**
   ```bash
   cp .env.docker.example .env
   ```
   Buka `.env` dan wajib isi `DB_PASSWORD`, `DB_ROOT_PASSWORD`, `GENIEACS_UI_JWT_SECRET` (jika memakai `--profile genieacs`), serta opsional `TELEGRAM_BOT_TOKEN`.

3. **Build & nyalakan semua container:**
   - **Tanpa GenieACS (ringan, hanya Web Billing + MySQL + Worker + Scheduler):**
     ```bash
     docker compose up -d --build
     ```
   - **Sekaligus dengan GenieACS + MongoDB (TR-069):**
     ```bash
     docker compose --profile genieacs up -d --build
     ```

4. **Generate APP_KEY, jalankan migrasi & seeder permission:**
   ```bash
   docker compose exec app php artisan key:generate
   docker compose exec app php artisan migrate --force
   docker compose exec app php artisan db:seed --class=RolePermissionSeeder
   docker compose exec app php artisan db:seed --class=GenieAcsPermissionSeeder
   ```

5. **Buka aplikasi di browser:**
   - Web Billing: `http://localhost:8080`
   - *(Jika pakai `--profile genieacs`)* GenieACS UI: `http://localhost:3000` (port TR-069 ONT: `7547`, NBI internal untuk Laravel: `http://genieacs:7557`).

---

## 3. Memindahkan Data Database Lama (Opsional)

Jika ingin membawa data pelanggan & tagihan dari PC lama ke Docker di laptop baru:

1. **Export SQL dari PC lama** (dari Herd/MySQL atau menu Backup di Settings).
2. **Import ke container MySQL Docker di laptop baru:**
   ```bash
   docker compose exec -T mysql mysql -u billing_user -p<DB_PASSWORD_ANDA> billing_isp < backup_lama.sql
   docker compose exec app php artisan migrate --force
   ```

---

## 4. Perintah Harian yang Sering Dipakai

```bash
# Cek status semua container
docker compose ps

# Lihat log worker / scheduler / app
docker compose logs -f worker scheduler

# Jalankan artisan command di dalam container
docker compose exec app php artisan genieacs:doctor
docker compose exec app php artisan telegram:doctor

# Matikan container (data database tetap aman)
docker compose down

# Update kode terbaru dari GitHub
git pull origin main
docker compose up -d --build
docker compose exec app php artisan migrate --force
docker compose exec app php artisan optimize:clear
```
