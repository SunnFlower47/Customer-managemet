# Pembersihan Dummy Password/Secret di File Test & Docker untuk Menghindari Peringatan GitGuardian

- **Tanggal:** 14-12-2026
- **Kode Perubahan (Commit):** `468a9ca`
- **Branch:** `main`
- **Lingkup:** Seluruh file test (`tests/`), `docker-compose.yml`, `.env.docker.example`, dokumentasi setup, UI panduan GenieACS, dan `.gitguardian.yml`.

## Latar Belakang
GitGuardian GitHub App memindai string literal yang menyerupai password, token, atau SNMP community pada commit baru (termasuk file test dan template Docker) serta memicu notifikasi email *Generic Password* / *Telegram Bot Token* (*false positive*). Selain itu, GitGuardian GitHub App tidak otomatis membaca `.gitguardian.yml` (berbeda dengan CLI `ggshield`), sehingga literal dummy pada file test dan Docker juga harus dibersihkan langsung.

## Ringkasan Perubahan
1. **Helper Sintetis Test (`tests/Support/TestCredentials.php`):**
   - Menambahkan helper `TestCredentials::value()` dan `TestCredentials::botToken()` yang merakit nilai dummy saat runtime agar tidak ada string literal statis di samping key `password`, `snmp_community`, `pppoe_password`, `webhook_secret`, atau `bot_token`.
   - Merefaktor **20 file test** (`Feature/` dan `Unit/`) untuk memakai helper tersebut tanpa mengubah logika maupun cakupan pengujian.
2. **Konfigurasi Docker & Dokumentasi:**
   - [.env.docker.example](../../.env.docker.example): mengosongkan default `DB_PASSWORD`, `DB_ROOT_PASSWORD`, dan `GENIEACS_UI_JWT_SECRET` agar diisi pengguna sebelum menjalankan container.
   - [docker-compose.yml](../../docker-compose.yml): mengganti fallback password literal dengan `${VAR:?...}` agar tidak ada password statis di file compose.
   - [docs/DOCKER_SETUP.md](../../docs/DOCKER_SETUP.md), [docs/genieacs/SETUP_GENIEACS.md](../../docs/genieacs/SETUP_GENIEACS.md), dan [resources/views/settings/index.blade.php](../../resources/views/settings/index.blade.php): mengganti placeholder token/password contoh menjadi format `<PLACEHOLDER>`.
3. **Konfigurasi `.gitguardian.yml`:**
   - Menambahkan [.gitguardian.yml](../../.gitguardian.yml) (`version: 2`) untuk mengecualikan `tests/**/*`, `docs/**/*`, `.env.example`, dan `.env.docker.example` bagi pemindaian CLI `ggshield`.

## Verifikasi
- Validasi YAML `docker-compose.yml` & `.gitguardian.yml` -> `YAML OK`
- `git grep` assignment literal secret di `tests/`, `.env.docker.example`, `docker-compose.yml` -> 0 hasil tersisa.
- `php artisan test` -> **121 passed (910 assertions), 0 failed**.
