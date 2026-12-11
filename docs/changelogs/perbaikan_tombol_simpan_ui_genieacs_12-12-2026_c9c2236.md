# Perbaikan Tombol Simpan & Test Koneksi Tidak Terlihat di UI GenieACS

- **Tanggal:** 12-12-2026
- **Kode Perubahan (Commit):** `c9c2236`
- **Branch:** `feat/genieacs-integration`
- **Lingkup:** `resources/views/settings/index.blade.php` & `resources/views/onus/show.blade.php`

## Penyebab
Kelas Tailwind `bg-teal-600`, `from-teal-600`, dan `to-teal-700` belum termasuk di bundle CSS `public/build/assets/app-*.css`, sehingga tombol dengan teks `text-white` (seperti **Simpan Pengaturan GenieACS**, **Test Koneksi GenieACS**, tab aktif **WiFi & Client / TR-069**, dan **Kirim ke ONT**) tampil putih di atas putih (tidak terlihat).

## Perubahan
- [index.blade.php](../../resources/views/settings/index.blade.php): mengganti warna tombol **Test Koneksi GenieACS** dan **Simpan Pengaturan GenieACS** ke `bg-emerald-600` / `from-emerald-600 to-emerald-700` yang sudah terkompilasi di CSS produksi.
- [show.blade.php](../../resources/views/onus/show.blade.php): mengganti warna tab aktif **WiFi & Client**, **TR-069 / Remote**, serta tombol **Kirim ke ONT** ke `bg-blue-600 hover:bg-blue-700`.

## Verifikasi
- `php artisan view:clear`
- `php artisan test tests/Feature/GenieAcsIntegrationTest.php` -> **6 passed (54 assertions), 0 failed**.
