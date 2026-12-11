# Update UI/UX Menu OLT & Panduan Lengkap Interaktif

- **Tanggal:** 11-12-2026
- **Branch:** `feat/olt-zte-profile`
- **Commit Kode:** `6d19420`

## Ringkasan Perubahan
1. **Modal Panduan Lengkap 4 Tab ([guide-modal.blade.php](../../resources/views/olts/partials/guide-modal.blade.php)):**
   - Dapat dibuka dari seluruh halaman OLT (`index`, `create`, `edit`, `show`).
   - Tab 1: Cara Isi Form (langkah demi langkah + penjelasan Mode Read-Only & Auto-detect vs Manual).
   - Tab 2: Setup SNMPv2c Read-Only ZTE C300/C320 dengan tombol salin perintah CLI.
   - Tab 3: Setup SNMPv2c Read-Only & cek hardware ZTE Titan C600.
   - Tab 4: Verifikasi aman (`olt:probe` & `olt:profile:verify`), arti badge `Eksperimental`/`Terbatas`/`Confidence`, dan troubleshooting cepat.
2. **Desain Ulang Form OLT 4 Bagian ([form.blade.php](../../resources/views/olts/partials/form.blade.php)):**
   - Bagian 1 (Identitas Perangkat): chip pilih cepat `ZTE C300`, `ZTE C320`, `ZTE C600`.
   - Bagian 2 (Koneksi & Kredensial): kartu pilihan visual `SNMP` (Rekomendasi) / `Telnet` / `SSH` / `API` dengan penyesuaian port default otomatis, toggle tampilkan/sembunyikan SNMP Community & Password, dan tampilan kondisional untuk SNMPv3/Telnet/SSH/API.
   - Bagian 3 (Profil Driver OLT): dropdown Auto-detect / Manual disertai kartu info dinamis target firmware & hitungan confidence (`H/M/L`).
   - Bagian 4 (Lokasi, Koordinat & Catatan): section collapsible opsional agar form utama ringkas.
3. **Halaman Create & Edit ([create.blade.php](../../resources/views/olts/create.blade.php), [edit.blade.php](../../resources/views/olts/edit.blade.php)):**
   - Layout 2 kolom dengan sidebar **Checklist Cepat** dinamis mengikuti protokol yang dipilih + banner pengingat Mode Read-Only.
4. **Halaman Daftar & Detail OLT ([index.blade.php](../../resources/views/olts/index.blade.php), [show.blade.php](../../resources/views/olts/show.blade.php)):**
   - Daftar OLT menampilkan bar ketersediaan uptime, protokol, badge mode driver, dan profil aktif pada desktop & mobile.
   - Detail OLT menambahkan quick metrics strip, pewarnaan sinyal RX power & status ONU lengkap (`auth_failed`, `syncing`, `dying_gasp`, `los`), kartu perintah verifikasi CLI siap salin, serta tetap menjaga masking `snmp_community` untuk role read-only.

## Verifikasi
- `php artisan view:clear && php artisan test`: **95 passed (697 assertions), 0 failed**.
