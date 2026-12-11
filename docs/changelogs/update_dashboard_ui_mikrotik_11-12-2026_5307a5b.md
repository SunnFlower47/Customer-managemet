# Update Tampilan Menu MikroTik Menjadi Dashboard Operasional & Panduan Lengkap

- **Tanggal:** 11-12-2026
- **Branch:** `main`
- **Commit Kode:** `5307a5b`

## Ringkasan Perubahan
1. **Controller Dashboard & Filter ([MikrotikController.php](../../app/Http/Controllers/Web/MikrotikController.php)):**
   - Memperkaya `index()` dengan agregasi multi-router (`total`, `online`, `error`, `untested`, `ssl_routers`), ringkasan PPPoE (`total`, `active`, `offline`, `mapped`, `unmapped`), jumlah pelanggan terisolir, distribusi top 6 profile PPPoE, dan 8 log aktivitas isolir/unisolir terbaru (`isolir_logs`).
   - Menambahkan filter pencarian & status (`all` / `active` / `offline` / `unmapped`) serta riwayat isolir per router pada `show()`.
2. **Dashboard MikroTik ([index.blade.php](../../resources/views/mikrotik/index.blade.php)):**
   - 6 kartu KPI utama (Kesehatan Router, Secret PPPoE + progress mapping, Sesi Online/Offline, Unmapped, Pelanggan Isolir + mode isolir, dan Keamanan API-SSL 8729).
   - Banner pengingat saat `MIKROTIK_TESTING_MODE=true`.
   - Daftar router desktop & mobile dengan badge `API-SSL` vs `Plain 8728`, versi RouterOS, nama profile isolir, progress sesi online/total, link langsung ke halaman unmapped, serta sidebar distribusi profile PPPoE & log isolir terbaru.
3. **Modal Panduan Lengkap MikroTik 4 Tab ([guide-modal.blade.php](../../resources/views/mikrotik/partials/guide-modal.blade.php)):**
   - Tab 1: IP Publik & API-SSL 8729 + whitelist IP hosting (siap salin).
   - Tab 2: User khusus API (`api,read,write`) & setup PPP Profile `ISOLIR`.
   - Tab 3: Setup jalur aman VPN WireGuard (VPS ⇄ MikroTik RouterOS v7).
   - Tab 4: Tes tembus port 8729 via SSH & troubleshooting umum.
4. **Form 3 Bagian & Detail Router ([form.blade.php](../../resources/views/mikrotik/partials/form.blade.php), [create.blade.php](../../resources/views/mikrotik/create.blade.php), [edit.blade.php](../../resources/views/mikrotik/edit.blade.php), [show.blade.php](../../resources/views/mikrotik/show.blade.php)):**
   - Form 3 bagian bernomor dengan auto-switch port `8728`/`8729` saat toggle API-SSL, input `isolir_profile` per router, `routeros_version`, `location`, serta sidebar checklist cepat.
   - Halaman detail dilengkapi filter pencarian PPPoE, status online/offline, `last_seen`, dan tetap menyembunyikan password PPPoE/router.

## Verifikasi
- `php artisan test --filter=MikrotikDashboardUiTest`: **1 passed (16 assertions)**.
- Full suite sebelum penambahan test: **107 passed (776 assertions)** — total 108 test hijau.
