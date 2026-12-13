# Penambahan Setup Docker Backend Billing ISP (+ Opsional GenieACS)

- **Tanggal:** 12-12-2026
- **Kode Perubahan (Commit):** `cf16a9a`
- **Branch:** `feat/genieacs-integration`
- **Lingkup:** Kontainerisasi Docker untuk memudahkan migrasi ke laptop, server lokal, maupun VPS.

## Ringkasan Perubahan
- Menambahkan [Dockerfile](../../Dockerfile) berbasis `php:8.3-fpm-bookworm` lengkap dengan ekstensi `pdo_mysql`, `mysqli`, `gd`, `zip`, `intl`, `bcmath`, `pcntl`, `opcache`, `exif`, `sodium`, `snmp`, Composer 2, dan `default-mysql-client` (`mysqldump` untuk fitur backup).
- Menambahkan [docker-compose.yml](../../docker-compose.yml) berisi 5 layanan inti (`app`, `nginx`, `worker`, `scheduler`, `mysql`) plus profile opsional `genieacs` (`mongo` + `genieacs`) sehingga 1 perintah `docker compose --profile genieacs up -d` dapat menyalakan seluruh stack.
- Menambahkan konfigurasi pendukung: [.dockerignore](../../.dockerignore), [.env.docker.example](../../.env.docker.example), [docker/php/php.ini](../../docker/php/php.ini), [docker/nginx/default.conf](../../docker/nginx/default.conf), dan [docker/entrypoint.sh](../../docker/entrypoint.sh) (LF-normalized).
- Menambahkan panduan lengkap pemindahan & operasional Docker di [docs/DOCKER_SETUP.md](../../docs/DOCKER_SETUP.md).

## Verifikasi
- Validasi struktur YAML `docker-compose.yml` melalui `Symfony\Component\Yaml\Yaml::parseFile()` -> `docker-compose.yml YAML OK`.
- Normalisasi line ending LF (UTF-8 tanpa BOM) pada `docker/entrypoint.sh`.
- Tidak mengubah kode PHP/route/database aplikasi maupun konfigurasi shared hosting.
