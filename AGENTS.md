# AGENTS.md — Panduan Kerja Agent (`backend/`)

Sebelum menulis atau mengubah kode di repository ini, ikuti aturan dasar berikut agar kode tetap rapi, aman, mudah dirawat, dan konsisten dengan [rules/RULE_UTAMA.md](rules/RULE_UTAMA.md).

---

## 1. Wajib Dilakukan Sebelum Mengerjakan Tugas

1. **Cek Kondisi Workspace & Git**
   - Pastikan berada di direktori kerja dan branch yang tepat (`git status`, `git branch`).
   - Pastikan tidak menyentuh konfigurasi/database produksi.
2. **Baca Kode & Aturan Terkait Terlebih Dahulu**
   - Baca [rules/RULE_UTAMA.md](rules/RULE_UTAMA.md) serta file/controller/service/model yang akan diubah sebelum menebak perilaku kode.
   - Cek apakah sudah ada helper/service/trait yang bisa dipakai ulang agar tidak membuat logika ganda.
3. **Pastikan Mode Aman Perangkat Aktif**
   - Pertahankan `MIKROTIK_TESTING_MODE=true` dan `OLT_MOCK_MODE=true` saat pengembangan dan pengujian otomatis.
4. **Rencanakan Batas Perubahan**
   - Pahami dampak perubahan terhadap billing (`tagihans`, `pembayarans`), sinkronisasi PPPoE, isolir, OLT, dan role permission.
   - Jika memperbaiki bug, prioritaskan membuat test gagal terlebih dahulu (TDD) memakai fake transport/database test (`sqlite :memory:`).

---

## 2. Aturan Dasar Penulisan Kode

- **Clean Code**: Fungsi ringkas, satu tanggung jawab, nesting dangkal (*early return*), penamaan jelas, tanpa kode mati (*dead code*) atau logika duplikat.
- **Struktur Folder Rapi**:
  - Controller (`Web/` atau `Api/`) tetap tipis.
  - Logika bisnis ditaruh di `app/Services/`.
  - Protokol vendor ditaruh di `app/Drivers/`.
  - Helper/validator murni di `app/Support/`.
- **Mudah Di-Maintenance**:
  - Jangan hardcode secret, IP, atau kredensial.
  - Pastikan semua input eksternal divalidasi dengan ketat (khususnya input CLI/RouterOS).
  - Jangan membocorkan password/token/SNMP community ke audit trail, log, atau UI read-only.
- **Mudah Dikembangkan**:
  - Gunakan Event/Listener untuk aksi lanjutan lintas modul (misal pelunasan -> un-isolir).
  - Jaga kompatibilitas migrasi jika test berjalan di SQLite maupun produksi di MySQL.

---

## 3. Wajib Dilakukan Setelah Selesai Mengerjakan

1. **Jalankan Verifikasi Test**: Jalankan `php artisan test` pada test terkait (dan suite penuh bila memungkinkan) setelah edit terakhir.
2. **Catat Changelog Wajib**:
   - Simpan catatan perubahan ke `docs/changelogs/` dengan format nama file:
     `nama_perubahan_dd-mm-yyyy_kode_perubahan.md`
     *(tanda `/` pada `dd/mm/yyyy` diganti `-` agar valid sebagai nama file OS)*.
   - Sertakan ringkasan perubahan, daftar file berubah, perubahan `.env`/migrasi, hasil test aktual, dan hal penting yang perlu diperhatikan.
3. **Cek Kebersihan Akhir**: Pastikan `git status` bersih dari file sampah/debug dan tidak ada perubahan sensitif yang bocor.
