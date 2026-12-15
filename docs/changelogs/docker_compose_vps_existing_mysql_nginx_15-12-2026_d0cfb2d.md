# Penyesuaian Docker Compose Profiles untuk VPS dengan MySQL & Nginx Existing

- **Tanggal:** 15-12-2026
- **Kode Perubahan (Commit):** `d0cfb2d`
- **Branch:** `main`
- **Lingkup:** `docker-compose.yml`, `.env.docker.example`, dan `docs/DOCKER_SETUP.md`

## Latar Belakang
Pada VPS yang sudah memiliki container MySQL dan Nginx sendiri, menjalankan container MySQL kedua dari stack ini akan memakan RAM berlebih dan berpotensi bentrok port.

## Ringkasan Perubahan
- **[docker-compose.yml](../../docker-compose.yml):**
  - Memisahkan layanan inti (`app`, `worker`, `scheduler`) agar berjalan default pada `docker compose up -d` tanpa menyalakan MySQL maupun Nginx baru.
  - Menggunakan shared image `billing-isp-app:latest` agar image hanya di-build satu kali.
  - Menambahkan `extra_hosts: ["host.docker.internal:host-gateway"]` pada `app`, `worker`, dan `scheduler` agar mudah terhubung ke MySQL host/container yang sudah ada di VPS.
  - Memindahkan `nginx` ke `profiles: ["web", "full"]` (bind ke `${APP_BIND_IP:-127.0.0.1}:${APP_PORT:-8080}:80`) dan `mysql` ke `profiles: ["local-db", "full"]`, sementara `mongo` + `genieacs` tetap di `profiles: ["genieacs"]`.
  - Memakai `${VAR:-}` agar variabel opsional di profile nonaktif tidak memblokir `docker compose up -d`.
- **[.env.docker.example](../../.env.docker.example) & [docs/DOCKER_SETUP.md](../../docs/DOCKER_SETUP.md):**
  - Memperbarui panduan menjadi 2 skenario jelas (**Skenario A** untuk VPS yang sudah ada MySQL & Nginx, serta **Skenario B** `--profile full` untuk laptop/VPS kosong).

## Verifikasi
- Validasi struktur YAML `docker-compose.yml` -> `YAML OK`.
