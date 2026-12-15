# Panduan Menjalankan Backend Billing ISP dengan Docker (VPS & Laptop)

`docker-compose.yml` memakai **Docker Compose Profiles** supaya tidak boros RAM (tidak menyalakan MySQL/Nginx ganda jika di VPS Anda sudah ada MySQL & Nginx yang berjalan):

| Skenario | Perintah Jalankan | Container yang Hidup |
| :--- | :--- | :--- |
| **VPS sudah ada MySQL & Nginx** (pakai Docker/host existing) | `docker compose up -d --build` | `app` + `worker` + `scheduler` *(tanpa MySQL/Nginx baru)* |
| **VPS sudah ada MySQL, proxy HTTP ke port `127.0.0.1:8080`** | `docker compose --profile web up -d --build` | `app` + `worker` + `scheduler` + `nginx` (~8 MB RAM) |
| **Laptop baru / VPS kosong** (butuh semua dari nol) | `docker compose --profile full up -d --build` | `app` + `worker` + `scheduler` + `nginx` + `mysql` |
| **Tambah GenieACS (TR-069)** pada skenario mana saja | Tambahkan `--profile genieacs` | + `mongo` + `genieacs` |

---

## Skenario A — VPS Sudah Punya MySQL & Nginx Docker (Paling Hemat RAM)

1. **Siapkan `.env` dari template:**
   ```bash
   cp .env.docker.example .env
   ```
   Isi koneksi database yang menunjuk ke **MySQL VPS Anda yang sudah ada**:
   - Jika port MySQL VPS terbuka di host (`3306`):
     ```env
     DB_HOST=host.docker.internal
     DB_PORT=3306
     DB_DATABASE=nama_db_anda
     DB_USERNAME=user_db_anda
     DB_PASSWORD=<DB_PASSWORD_ANDA>
     ```
   - *(Jika MySQL & Nginx Docker Anda hanya terhubung lewat internal Docker network tanpa port host)*, buat file kecil `docker-compose.override.yml` (tidak perlu di-commit ke Git) agar container app ikut masuk ke network VPS Anda, misalnya `vps_network`:
     ```yaml
     services:
       app:
         networks: [billing_net, vps_network]
       worker:
         networks: [billing_net, vps_network]
       scheduler:
         networks: [billing_net, vps_network]

     networks:
       vps_network:
         external: true
     ```
     Lalu di `.env`, isi `DB_HOST=<nama_service_mysql_vps>` dan di config Nginx Docker VPS arahkan `fastcgi_pass billing-isp-app:9000;` (atau pakai `--profile web` dan `proxy_pass http://billing-isp-nginx:80;`).

2. **Nyalakan container aplikasi saja (tanpa MySQL ke-2):**
   - Tanpa container Nginx tambahan:
     ```bash
     docker compose up -d --build
     ```
   - Atau dengan mini Nginx upstream di `127.0.0.1:8080` (~8 MB RAM, supaya Nginx utama VPS cukup `proxy_pass http://host.docker.internal:8080` tanpa perlu mount file PHP):
     ```bash
     docker compose --profile web up -d --build
     ```

3. **Migrasi & Permission:**
   ```bash
   docker compose exec app php artisan key:generate
   docker compose exec app php artisan migrate --force
   docker compose exec app php artisan db:seed --class=RolePermissionSeeder
   docker compose exec app php artisan db:seed --class=GenieAcsPermissionSeeder
   ```

---

## Skenario B — Laptop Baru / VPS Kosong (`--profile full`)

1. **Clone & siapkan `.env`:**
   ```bash
   git clone https://github.com/SunnFlower47/Customer-managemet.git
   cd Customer-managemet
   cp .env.docker.example .env
   ```
   Ubah `DB_HOST=mysql` di `.env`, lalu isi `DB_PASSWORD`, `DB_ROOT_PASSWORD`, dan `GENIEACS_UI_JWT_SECRET` (jika pakai GenieACS).

2. **Build & nyalakan semua container:**
   ```bash
   # Tanpa GenieACS:
   docker compose --profile full up -d --build

   # Atau sekaligus GenieACS + MongoDB:
   docker compose --profile full --profile genieacs up -d --build
   ```

3. **Setup awal Laravel:**
   ```bash
   docker compose exec app php artisan key:generate
   docker compose exec app php artisan migrate --force
   docker compose exec app php artisan db:seed --class=RolePermissionSeeder
   docker compose exec app php artisan db:seed --class=GenieAcsPermissionSeeder
   ```

4. **Akses di browser:**
   - Web Billing: `http://localhost:8080`
   - *(Jika pakai `--profile genieacs`)* GenieACS UI: `http://localhost:3000` (port TR-069 ONT: `7547`, NBI internal untuk Laravel: `http://genieacs:7557`).

---

## Memindahkan Database Lama (Opsional)

Jika ingin import backup SQL ke MySQL container (`--profile full`):
```bash
docker compose exec -T mysql mysql -u billing_user -p<DB_PASSWORD_ANDA> billing_isp < backup_lama.sql
docker compose exec app php artisan migrate --force
```

---

## Perintah Harian

```bash
# Cek container yang sedang berjalan
docker compose ps

# Lihat log worker (Telegram) & scheduler
docker compose logs -f worker scheduler

# Diagnosa koneksi
docker compose exec app php artisan genieacs:doctor
docker compose exec app php artisan telegram:doctor

# Update kode terbaru dari GitHub (sesuaikan profile yang dipakai)
git pull origin main
docker compose up -d --build
docker compose exec app php artisan migrate --force
docker compose exec app php artisan optimize:clear
```
