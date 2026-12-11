# Perbaikan Pencarian Pelanggan di Modal Edit Info ONU

- **Tanggal:** 11-12-2026
- **Kode Perubahan (Commit):** `aecdd0f`
- **Branch:** `main`
- **Lingkup:** Detail ONU (`/onus/{id}`), modal **Edit Info**

## Masalah yang Ditemukan
1. **JSON rusak karena tanda petik tunggal (`'`):** Di `resources/views/onus/show.blade.php`, daftar opsi pelanggan sebelumnya disisipkan lewat atribut HTML `data-options='@json($pelangganSearchOptionsModal)'`. Ketika ada nama atau PPPoE pelanggan yang mengandung apostrof (`'`, misalnya `Ma'ruf` / `Sa'adah`), atribut HTML terpotong dan `JSON.parse()` mengalami `SyntaxError`, sehingga fitur pencarian pelanggan/PPPoE tidak menampilkan hasil apa pun.
2. **Pelanggan `isolir` dan `nonaktif` tidak ikut dimuat:** `OnuController::show()` sebelumnya hanya mengambil pelanggan dengan status `aktif` dan `bayar double`, sehingga pelanggan yang sedang diisolir tidak bisa dicari dan ditautkan ke ONU.
3. **UX pencarian terbatas:** Input pencarian sebelumnya baru memunculkan hasil setelah minimal 2 karakter dan belum membuka daftar saat kolom difokuskan.

## Perubahan yang Dilakukan
- [`app/Http/Controllers/Web/OnuController.php`](../../app/Http/Controllers/Web/OnuController.php):
  - Memuat seluruh pelanggan (termasuk status `aktif`, `bayar double`, `isolir`, `nonaktif`) beserta kolom `status` untuk dropdown pencarian di halaman detail ONU.
- [`resources/views/onus/show.blade.php`](../../resources/views/onus/show.blade.php):
  - Memindahkan data opsi pencarian pelanggan dari atribut `data-options='...'` ke `<script type="application/json" id="onu-pelanggan-search-options">` dengan `json_encode(..., JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE)` agar aman dari karakter petik/HTML.
  - Membungkus `JSON.parse()` dengan `try/catch`, menampilkan daftar saran otomatis saat kolom diklik (`focus`), mendukung pencarian mulai 1 karakter, menaikkan batas tampil hingga 10 hasil, menampilkan status pelanggan, dan menambahkan tombol hapus tautan (`×`).
- [`tests/Feature/OltProfileVerifyCommandTest.php`](../../tests/Feature/OltProfileVerifyCommandTest.php):
  - Menambahkan test `test_onu_show_edit_info_search_handles_apostrophe_names_and_isolir_customers` untuk memastikan nama dengan apostrof (`Ma'ruf Sa'adah`) dan status `isolir` menghasilkan JSON valid dan tersedia di modal Edit Info ONU.

## Verifikasi
- `php artisan view:clear`
- `php artisan test --filter=OltProfileVerifyCommandTest` -> **5 passed (32 assertions), 0 failed**.
