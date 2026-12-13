# Perapihan UI All ONUs (Filter Kompak) & Halaman Setting ONU

- **Tanggal:** 12-12-2026
- **Kode Perubahan (Commit):** `744dcfd`
- **Branch:** `feat/genieacs-integration`
- **Lingkup:** `resources/views/onus/index.blade.php`, `resources/views/onus/show.blade.php`, `app/Http/Controllers/Web/OnuController.php`

## Ringkasan Perubahan
1. **Halaman `All ONUs` (`/onus`) lebih ringkas & hemat ruang:**
   - Menggabungkan 9 kartu statistik lama (5 KPI + 4 kartu sinyal) menjadi **1 baris KPI kompak** (Total/Online, Offline/LOS, GenieACS/Hybrid, Belum Tertaut, dan Kualitas Signal G/W/C).
   - Mengubah form filter 2 baris berlabel besar menjadi **1 toolbar filter kompak** (pencarian + dropdown inline Sumber, OLT, Status, Tautan + tombol Terapkan/Reset) dilengkapi *quick pills* satu baris di bawahnya.
   - Merapikan kolom tabel agar info sumber (`Hybrid`, `GenieACS`, `OLT`), pelanggan, SSID WiFi + jumlah client, PPPoE/SN, status ACS, dan signal dBm langsung terbaca sekilas.
2. **Halaman `Setting ONU` (`/onus/{id}`) lebih rapi & bebas elemen dummy:**
   - Merapikan kartu **Informasi Perangkat** menjadi grid 5 kolom kompak + 4 ringkasan status.
   - Mengganti sidebar kanan lama (yang sebelumnya memuat log dummy `range(1,6)` dan tombol mati `Sync Data Lokal`/`Export Config`) dengan:
     - **Pelanggan & Koneksi** (status pelanggan, link ke detail pelanggan, ODP, WAN IP, SSID utama, jumlah client aktif).
     - **Riwayat Event ONU** menggunakan data asli `$onu->events` (eager loaded di `OnuController::show()`).
     - **Aksi Cepat** yang seluruhnya berfungsi nyata (Edit Info/Tautkan Pelanggan, Summon GenieACS, Pengaturan GenieACS, Hapus ONU).
     - **Traffic OLT** hanya dirender dan di-poll bila ONU terhubung ke OLT.

## Verifikasi
- `php artisan view:clear`
- `php artisan test tests/Feature/GenieAcsIntegrationTest.php tests/Feature/OltProbeAndAntiFlapUiTest.php tests/Feature/OltProfileVerifyCommandTest.php` -> **16 passed (161 assertions), 0 failed**.
