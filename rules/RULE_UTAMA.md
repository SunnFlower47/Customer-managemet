# RULE UTAMA PROYEK — Billing ISP (MikroTik + OLT)

Dokumen ini adalah acuan utama agar pengembangan fitur, perbaikan bug, dan struktur kode tetap konsisten, aman, rapi, mudah dipelihara, dan tidak keluar jalur.

---

## 1. Prinsip Arsitektur & Clean Code

1. **Tanggung Jawab Terpisah (Separation of Concerns)**
   - **Controller (`app/Http/Controllers/Web` & `Api`)** hanya menangani validasi input, otorisasi/permission, pemanggilan Service, dan format response. Jangan menulis logika bisnis kompleks atau query panjang langsung di Controller.
   - **Service (`app/Services/`)** menyimpan logika bisnis inti (contoh: `IsolirService`, `MikrotikService`, `OnuConfigurationService`).
   - **Driver (`app/Drivers/`)** menangani komunikasi spesifik perangkat/vendor (contoh: `ZteC300Driver`, `ZteC320Driver`).
   - **Support (`app/Support/`)** untuk helper murni/reusable tanpa state berat (contoh: `CliInputValidator`, `BillingDueDateHelper`).
   - **Event & Listener (`app/Events/`, `app/Listeners/`)** untuk efek samping lintas modul agar modul tetap decoupled (contoh: `PembayaranLunas` -> `UnisolatePelangganOnPembayaranLunas`).

2. **Kode Bersih, Sederhana, & Mudah Dikembangkan**
   - Hindari duplikasi logika; ekstrak ke helper atau service bersama bila pola berulang.
   - Buat fungsi kecil, fokus satu tugas, dengan nesting dangkal (*early return*).
   - Gunakan penamaan class, method, dan variabel yang deskriptif sesuai domain (Billing, MikroTik, OLT).
   - Jangan mengubah perilaku atau kontrak API/DB lama secara diam-diam tanpa migrasi atau fallback yang aman.
   - Jangan menambah dependency eksternal (Composer/NPM) tanpa alasan kuat, pengecekan lisensi, dan persetujuan.

---

## 2. Aturan Struktur Folder (`backend/`)

Penempatan file wajib mengikuti struktur Laravel proyek ini:

| Kebutuhan | Lokasi Folder |
| :--- | :--- |
| Controller Web & API | `app/Http/Controllers/Web/` & `app/Http/Controllers/Api/` |
| Logika Bisnis Utama | `app/Services/` |
| Driver Vendor OLT/Router | `app/Drivers/` |
| Validasi & Helper Murni | `app/Support/` |
| Model Eloquent | `app/Models/` |
| Event & Listener | `app/Events/` & `app/Listeners/` |
| Command Artisan / Cron | `app/Console/Commands/` & `routes/console.php` |
| Migrasi & Seeder | `database/migrations/` & `database/seeders/` |
| Test Unit & Feature | `tests/Unit/`, `tests/Feature/`, `tests/Support/` |
| Dokumentasi Sistem | `docs/` |
| **Riwayat Perubahan** | `docs/changelogs/` |
| **Aturan Proyek** | `rules/` |

---

## 3. Aturan Keamanan & Integrasi Perangkat (Wajib)

1. **Lingkungan Testing & Perangkat Nyata**
   - `MIKROTIK_TESTING_MODE=true` dan `OLT_MOCK_MODE=true` harus tetap aktif secara default pada `.env.example` dan environment testing.
   - Dilarang menjalankan perintah yang menyentuh MikroTik, OLT, atau database produksi secara langsung saat development/testing.

2. **Keamanan Secret & Audit**
   - Password router/OLT, `snmp_community`, password PPPoE, WiFi password, API key, dan token **tidak boleh** muncul di `AuditTrail`, file log, maupun view milik role read-only.
   - Gunakan `App\Traits\Auditable` dan pastikan field sensitif masuk ke `$hidden` model serta tersensor sebelum dicatat ke log.
   - Password OLT hanya boleh dienkripsi satu lapis melalui mutator model (`App\Models\Olt`).

3. **Integritas Operasi MikroTik & OLT**
   - Semua input yang menuju CLI/Telnet OLT wajib melewati whitelist validator (`App\Support\CliInputValidator`) di layer Controller **dan** Driver (tolak `\r`, `\n`, karakter kontrol, dan metakarakter shell).
   - Operasi sensitif RouterOS (`isolate`, `unisolate`, `kick`) wajib memverifikasi tepat **1 record** dengan username persis sama dan `.id` valid; jika 0 atau >1, batalkan dan lempar exception.
   - Status pelanggan (`aktif` / `isolir`) hanya boleh diperbarui di database **setelah** operasi router berhasil.

---

## 4. Aturan Wajib Changelog (`docs/changelogs/`)

Setiap kali ada perubahan fitur, perbaikan bug, refactor penting, atau perubahan skema/konfigurasi, wajib membuat dokumentasi perubahan di:

- **Folder:** `backend/docs/changelogs/`
- **Format Nama File:** `nama_perubahan_dd-mm-yyyy_kode_perubahan.md`
  - *Catatan teknis OS:* Format tanggal `dd/mm/yyyy` ditulis dengan tanda hubung `-` (`dd-mm-yyyy`) karena karakter `/` tidak valid pada nama file sistem operasi (Windows/Linux).
  - Gunakan huruf kecil + underscore (`snake_case`) untuk `nama_perubahan`.
  - `kode_perubahan` diisi kode commit pendek Git (misalnya `8876ce7`), nomor tiket, atau kode perubahan unik.
  - Contoh: `perbaikan_mikrotik_olt_isolir_11-12-2026_8876ce7.md`

### Isi Minimum File Changelog

1. **Header Ringkas**: Judul perubahan, tanggal (`dd/mm/yyyy`), `kode_perubahan`, branch/commit terkait.
2. **Ringkasan Perubahan**: Apa yang dikerjakan dan alasan perubahannya.
3. **Daftar File yang Berubah**: File baru, diubah, atau dihapus (dengan penjelasan singkat fungsinya).
4. **Dampak Konfigurasi / Database / Environment**: Migrasi baru, `.env` baru, perubahan permission/schedule.
5. **Pengujian & Verifikasi**: Test yang dijalankan/ditambahkan beserta hasil nyatanya.
6. **Hal Penting & Batasan**: Risiko, hal yang belum diuji di perangkat nyata, atau catatan tindak lanjut.
