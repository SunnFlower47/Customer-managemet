# Perbaikan Error `Undefined variable $user` pada Laporan Pendapatan

- **Tanggal:** 11/12/2026 (`11-12-2026`)
- **Kode Perubahan:** `a782699` (branch `main`)

---

## 1. Ringkasan Perubahan

Memperbaiki `ErrorException: Undefined variable $user` (HTTP 500) pada halaman `GET /laporan/pendapatan` (`app/Http/Controllers/Web/LaporanController.php:141`).

- Mengganti pengecekan manual `$user->role === 'penagih'` di loop chart 12 bulan dengan helper `$this->scopeQueryToAuthenticatedPenagih(Pembayaran::query())` agar konsisten dan fail-closed dengan query lain di method `pendapatan()`.
- Menambahkan guard `!$isPenagih` pada query pendapatan non-tagihan (`Pendapatan`) di chart agar penagih tidak melihat agregasi pendapatan perusahaan di luar cakupannya.

---

## 2. Daftar File yang Berubah

- `app/Http/Controllers/Web/LaporanController.php` — Perbaikan scoping penagih pada loop chart di `pendapatan()`.
- `tests/Feature/LaporanPendapatanTest.php` — Penambahan 2 feature test regresi untuk akses admin dan scoping penagih pada `/laporan/pendapatan`.

---

## 3. Dampak Konfigurasi / Database / Environment

Tidak ada perubahan migrasi, `.env`, atau konfigurasi.

---

## 4. Pengujian & Verifikasi

- `php artisan test tests/Feature/LaporanPendapatanTest.php`: **2 passed (4 assertions), 0 failed**.

---

## 5. Hal Penting & Batasan

Perubahan dikerjakan di branch `main` lokal (belum di-push ke remote/server produksi).
