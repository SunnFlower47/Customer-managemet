# Riset & Dokumentasi Teknis Profil OLT ZTE (C300 / C320 / C600)

- **Tanggal:** 11/12/2026 (`11-12-2026`)
- **Kode Perubahan:** `099cc74` (branch `feat/olt-zte-profile`)
- **Cakupan:** Riset & dokumentasi murni — **tanpa perubahan kode aplikasi** dan tanpa menyentuh perangkat nyata.

---

## 1. Ringkasan Perubahan

- **[`docs/olt/references.md`](../olt/references.md):**
  - Inventarisasi repositori referensi di `D:\refs`: `go-snmp-olt-zte-c320` (`647d102`, MIT) dan `KusumaVisionNMS` (`fe34255`, MIT) beserta `https://mibs.observium.org/`, termasuk hash commit, ringkasan `LICENSE`, stack, cakupan model, dan implikasi lisensi.
- **[`docs/olt/zte-research.md`](../olt/zte-research.md):**
  - Matriks fitur x keluarga MIB (`.3902.1012`, `.3902.1082`, `.3902.1015`, dan standar RFC) disertai sitasi file/baris atau URL MIB.
  - Penjelasan bit-packing `ifIndex` (`.1012` vs `.1082`) lengkap dengan contoh dekode & catatan tabrakan indeks.
  - Daftar command CLI ZTE read-only (`terminal length 0`, `show gpon onu uncfg`, `show gpon onu detail-info`, `show pon power onu-rx`, `show pon power attenuation`, `show card`, `show processor`, `show fan`), sampel `third-party-sample`, perbandingan strategi polling, urutan langkah provisioning ONU (dokumentasi saja), 7 pertentangan antar sumber (`perlu dibuktikan di perangkat`), 7 poin `BELUM ADA SUMBER`, dan rekomendasi urutan profil + checklist verifikasi perangkat nyata.
