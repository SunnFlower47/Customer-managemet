# Perbaikan UX Bot Telegram (`telegram:set-commands`, `/help` Dinamis, Pencarian Sebagian, & `/tagihan`)

- **Tanggal:** 11/12/2026 (`11-12-2026`)
- **Kode Perubahan:** `3120fb6` (branch `feat/olt-framework`)

---

## 1. Ringkasan Perubahan

1. **Menu Perintah `php artisan telegram:set-commands`:**
   - Menambahkan `TelegramService::setMyCommands()` di [`app/Services/TelegramService.php`](../../app/Services/TelegramService.php) dan command manual [`app/Console/Commands/TelegramSetCommandsCommand.php`](../../app/Console/Commands/TelegramSetCommandsCommand.php) yang mendaftarkan 9 perintah nyata bot (`/start`, `/help`, `/link`, `/status`, `/cek`, `/onu`, `/tagihan`, `/isolir`, `/unisolir`).
   - Memperbarui [`docs/TELEGRAM_BOT_SETUP.md`](../../docs/TELEGRAM_BOT_SETUP.md) dengan panduan `telegram:set-commands`, `telegram:doctor`, dan `telegram:test-alert`.
2. **`/help` Dinamis Berdasarkan Permission Spatie ([`app/Services/TelegramCommandService.php`](../../app/Services/TelegramCommandService.php)):**
   - Chat belum terhubung hanya melihat `/start`, `/help`, dan `/link`.
   - User terhubung hanya melihat perintah sesuai permission Spatie (`view-dashboard`/`view-mikrotik`/`view-olt` -> `/status`, `view-pelanggan` -> `/cek`, `view-onu` -> `/onu`, `view-pembayaran` -> `/tagihan`, `isolir-pelanggan` -> `/isolir` & `/unisolir`).
3. **Pencarian Pelanggan & ONU untuk Perintah Baca (`/cek`, `/tagihan`, `/onu`):**
   - Trim & case-insensitive (`LOWER(...)`), fallback pencarian sebagian pada `pppoe` dan `nama` (serta `serial_number` untuk `/onu`).
   - 1 hasil -> langsung tampil; 2–5 hasil -> daftar bernomor + tombol inline `pick:{target}:{id}`; >5 hasil -> minta kata kunci lebih spesifik.
4. **Kandidat `/isolir` & `/unisolir` Tanpa Mengurangi Keamanan:**
   - Pencarian tetap exact match pada `pppoe`. Jika tidak ketemu, ditawarkan kandidat mirip (1–5 hasil) dengan tombol inline `pick:isolir:{id}` / `pick:unisolir:{id}` yang **tetap masuk ke alur konfirmasi 2 langkah** (`TelegramConfirmation` 60 detik, 1x pakai, cek permission & rate limit). Tidak ada eksekusi langsung dari pencarian sebagian.
5. **Pesan Informatif "Tidak Ditemukan" & Tanpa Argumen:**
   - Kata kunci yang dicari dipotong maks 40 karakter, menjelaskan kolom pencarian (`username PPPoE atau nama`), serta memberi contoh pemakaian; perintah tanpa argumen menampilkan cara pakai.
6. **Peningkatan `/tagihan`:**
   - Menampilkan nama, PPPoE, paket, status pelanggan, total tunggakan, daftar tagihan `belum_bayar` (bulan/tahun, nominal, jatuh tempo), dan **3 pembayaran terakhir** yang berstatus `lunas`.
7. **Test Tambahan ([`tests/Feature/TelegramCommandsAndIsolirConfirmationTest.php`](../../tests/Feature/TelegramCommandsAndIsolirConfirmationTest.php)):**
   - Pencarian sebagian (1, 2–5 dengan picker inline, >5, 0 dengan potong 40 karakter, kosong) & format `/tagihan`, isolir kandidat dari daftar tetap wajib konfirmasi 2 langkah, `/help` dinamis per permission, serta `telegram:set-commands`.
