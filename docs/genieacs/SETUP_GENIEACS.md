# Panduan Setup Server GenieACS (TR-069) + Integrasi Web Billing

Dokumen ini menjelaskan cara memasang server **GenieACS** menggunakan Docker (VPS / server lokal / Mini PC), mengamankan NBI API dengan Nginx HTTPS + Bearer Token, dan menyambungkannya ke aplikasi Billing ISP Laravel.

---

## 1. Kebutuhan Minimum Server GenieACS
- **OS:** Ubuntu 22.04 / 24.04 LTS atau Debian 12 (Docker + Docker Compose terpasang).
- **Spesifikasi:** 1–2 vCPU, RAM 2 GB, Disk 20 GB (cukup untuk ratusan hingga ribuan ONT).
- **Port yang digunakan:**
  - `7547` (CWMP / TR-069): diakses oleh **Modem/ONT pelanggan** (via jaringan ISP/VPN atau publik terbatas).
  - `7557` (NBI REST API): **hanya boleh diakses oleh Web Billing** (bind ke `127.0.0.1` + lindungi lewat Nginx HTTPS + Token + IP Whitelist).
  - `3000` (GenieACS UI): opsional untuk admin server (bind ke `127.0.0.1` atau IP VPN admin).

---

## 2. File `docker-compose.yml` Siap Pakai

Buat folder `/opt/genieacs` di server, lalu buat file `docker-compose.yml`:

```yaml
services:
  mongo:
    image: mongo:7
    container_name: genieacs-mongo
    restart: unless-stopped
    volumes:
      - genieacs_mongo_data:/data/db

  genieacs:
    image: drumsergio/genieacs:1.2.13
    container_name: genieacs-app
    restart: unless-stopped
    depends_on:
      - mongo
    environment:
      GENIEACS_MONGODB_CONNECTION_URL: mongodb://mongo:27017/genieacs
      GENIEACS_CWMP_ACCESS_LOG_FILE: /var/log/genieacs/cwmp-access.log
      GENIEACS_NBI_ACCESS_LOG_FILE: /var/log/genieacs/nbi-access.log
      GENIEACS_FS_ACCESS_LOG_FILE: /var/log/genieacs/fs-access.log
      GENIEACS_UI_ACCESS_LOG_FILE: /var/log/genieacs/ui-access.log
      GENIEACS_DEBUG_FILE: /var/log/genieacs/debug.yaml
      GENIEACS_EXT_DIR: /opt/genieacs/ext
      GENIEACS_UI_JWT_SECRET: GANTI_DENGAN_SECRET_ACAK_64_KARAKTER
    ports:
      # Port TR-069 untuk modem/ONT pelanggan
      - "7547:7547"
      # Bind NBI & UI HANYA ke localhost (jangan expose 7557 langsung ke publik!)
      - "127.0.0.1:7557:7557"
      - "127.0.0.1:3000:3000"
    volumes:
      - ./logs:/var/log/genieacs

volumes:
  genieacs_mongo_data:
```

Jalankan server GenieACS:

```bash
cd /opt/genieacs
docker compose up -d
docker compose logs -f genieacs
```

---

## 3. Amankan NBI API (`:7557`) dengan Nginx HTTPS + Bearer Token

Jangan pernah membuka port `7557` bebas ke internet. Pasang Nginx Reverse Proxy (dengan SSL Certbot/Let's Encrypt) + cek Bearer Token + Whitelist IP server hosting/billing Anda:

```nginx
server {
    listen 443 ssl http2;
    server_name acs-api.domainkamu.com;

    ssl_certificate     /etc/letsencrypt/live/acs-api.domainkamu.com/fullchain.pem;
    ssl_certificate_key /etc/letsencrypt/live/acs-api.domainkamu.com/privkey.pem;

    # Opsional sangat disarankan: batasi hanya IP server web billing Anda
    # allow 103.xxx.xxx.xxx;
    # deny all;

    location / {
        # Wajib cocok dengan GENIEACS_AUTH_TOKEN di .env Laravel
        if ($http_authorization != "Bearer GANTI_TOKEN_RAHASIA_PANJANG_ANDA") {
            return 401;
        }

        proxy_pass http://127.0.0.1:7557;
        proxy_http_version 1.1;
        proxy_set_header Host $host;
        proxy_set_header X-Real-IP $remote_addr;
        proxy_read_timeout 30s;
    }
}
```

---

## 4. Konfigurasi `.env` di Aplikasi Billing Laravel

Tambahkan atau ubah baris berikut di file `.env` server billing Anda:

```env
GENIEACS_ENABLED=true
GENIEACS_MOCK_MODE=false
GENIEACS_NBI_URL=https://acs-api.domainkamu.com
GENIEACS_AUTH_TYPE=bearer
GENIEACS_AUTH_TOKEN=GANTI_TOKEN_RAHASIA_PANJANG_ANDA
GENIEACS_TIMEOUT_SECONDS=12
GENIEACS_VERIFY_SSL=true
GENIEACS_AUTO_SYNC_ENABLED=true
GENIEACS_AUTO_LINK_BY_PPPOE=true
GENIEACS_CONNECTION_REQUEST=true
GENIEACS_ALLOW_PPPOE_WRITE=false
```

Lalu jalankan di terminal server billing:

```bash
php artisan migrate
php artisan db:seed --class=GenieAcsPermissionSeeder
php artisan config:clear
php artisan genieacs:doctor
php artisan genieacs:sync --force
```

---

## 5. Mengisi ACS URL di Modem / ONT Pelanggan

Masuk ke halaman admin ONT (ZTE F609/F660/F670L, Huawei HG8245H, FiberHome AN5506) di menu **Application → TR-069** atau **System Tools → TR-069**:
- **Enable TR-069 / CWMP:** Centang / Enable
- **ACS URL:** `http://<IP-SERVER-GENIEACS>:7547` (atau `http://acs.domainkamu.com:7547`)
- **Periodic Inform Enable:** Enable
- **Periodic Inform Interval:** `300` (5 menit) atau `600` (10 menit)
- **Connection Request Port:** `7547` (default ONT)

> **Tips Real-Time Connection Request:**
> Agar klik **Ganti WiFi** atau **Reboot** langsung berubah dalam 2–10 detik, pastikan server GenieACS bisa menjangkau IP WAN modem pelanggan (misalnya lewat rute VPN/WireGuard ke MikroTik Core). Jika tidak bisa dijangkau langsung, perintah tetap aman masuk antrean (status `Queued / HTTP 202`) dan otomatis dijalankan pada siklus Inform berikutnya.
