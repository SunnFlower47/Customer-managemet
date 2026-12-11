# Command Lokal `demo:network-mock` (Isi & Hapus Data Mock MikroTik + OLT)

- **Tanggal:** 11-12-2026
- **Branch:** `main`
- **Commit Kode:** `8b7661c`

## Ringkasan Perubahan
- **[NetworkDemoMockCommand.php](../../app/Console/Commands/NetworkDemoMockCommand.php):**
  - `php artisan demo:network-mock`: menambahkan data mock lokal untuk preview Dashboard MikroTik (3 router, 22 PPPoE secrets, 4 riwayat isolir) & Menu OLT (3 OLT: ZTE C320, ZTE C600 Titan, Huawei Mode Terbatas; 6 PON port; 14 ONU berbagai status & RX power).
  - `php artisan demo:network-mock --clean`: menghapus bersih seluruh data mock berawalan `[DEMO]` / `DEMO-OLT-` / `demo_` tanpa menyentuh data asli.
  - Hard guard menolak eksekusi pada `APP_ENV=production`.
- **[NetworkDemoMockCommandTest.php](../../tests/Feature/NetworkDemoMockCommandTest.php):** verifikasi seed, `--clean` tidak menyentuh data asli, dan penolakan di production.

## Verifikasi
- `php artisan test --filter=NetworkDemoMockCommandTest`: **2 passed (17 assertions)**.
- Sudah dijalankan di database lokal (`php artisan demo:network-mock`).
