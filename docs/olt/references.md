# Referensi Riset OLT ZTE

Dokumen ini mencatat seluruh repositori pihak ketiga di `D:\refs` dan rujukan MIB publik yang digunakan sebagai sumber fakta teknis dalam riset profil OLT ZTE (`docs/olt/zte-research.md`).

> **Aturan Penggunaan:** Tidak ada file atau potongan kode yang disalin dari repositori referensi ke dalam proyek ini. Seluruh temuan ditulis ulang dalam bentuk fakta teknis (OID, format indeks, enum, skala satuan, perintah CLI, dan pola arsitektur) disertai sitasi sumber eksplisit.

---

## 1. Repositori Lokal (`D:\refs`)

| Nama Repo | URL Remote | Hash Commit (`HEAD`) | Lisensi | Bahasa / Stack | Cakupan Merek / Model | Catatan Kualitas |
| :--- | :--- | :--- | :--- | :--- | :--- | :--- |
| **`go-snmp-olt-zte-c320`** *(nama baru: `snmp-olt-zte`)* | `https://github.com/Cepat-Kilat-Teknologi/go-snmp-olt-zte-c320.git` | `647d102ad44093da7d8dd23b2bd4be9ad2b69420` (`647d102`) | **MIT License** — Copyright (c) 2025 Cepat Kilat Teknologi | Go 1.26, Chi v5, GoSNMP, Redis, Prometheus, OpenTelemetry, Zap | ZTE ZXA10 C320 & C300 (terverifikasi pada firmware **V2.1.0**), SNMP v2c read-only + SNMP Trap webhook | Sangat rapi, memiliki dokumentasi formula bit-packing ifIndex eksplisit, catatan bug lapangan (`MaxRepetitions=0` hang di C300), serta test coverage tinggi. Tidak mencakup CLI/provisioning atau ZTE C600. |
| **`KusumaVisionNMS`** | `https://github.com/Masamune21-dev/KusumaVisionNMS.git` | `fe3425594f5492ede41f8cf644e843459320c732` (`fe34255`) | **MIT License** — Copyright (c) 2026 PT BERKAH MEDIA KUSUMA VISION (BMKV) | Laravel 12 (PHP 8.3), Vue 3/Inertia, PostgreSQL, Redis, Go SNMP poller (`gosnmp`), Telnet CLI, `phpseclib/phpseclib`, Flutter | ZTE C300/C320 (`.1012` GPON + EPON) & ZTE Titan C600 (`.1082` V1.2.2), C-Data (EPON/GPON), HiOSO EPON, HSGQ (eksperimental) | Sangat kaya catatan verifikasi perangkat nyata (C300, C320, C600 V1.2.2), mencakup SNMP, CLI read-only, hardware/fan, dan provisioning script builder lengkap beserta unit test fixture. |

---

## 2. Detail Lisensi & Implikasinya bagi Proyek Ini

### A. `go-snmp-olt-zte-c320` (`LICENSE`, baris 1–21)
- **Jenis:** MIT License (permisif).
- **Pemegang Hak Cipta:** `Copyright (c) 2025 Cepat Kilat Teknologi`.
- **Implikasi:** Secara hukum permisif untuk dipelajari dan diadaptasi (jika menyalin kode wajib menyertakan pemberitahuan hak cipta + teks lisensi). **Namun sesuai kebijakan internal proyek ini**, kita tidak menyalin kode — hanya mengekstrak fakta teknis OID/indeks/enum/strategi polling dan mengimplementasikan profil data YAML sendiri.

### B. `KusumaVisionNMS` (`LICENSE`, baris 1–21)
- **Jenis:** MIT License (permisif).
- **Pemegang Hak Cipta:** `Copyright (c) 2026 PT BERKAH MEDIA KUSUMA VISION (BMKV)`.
- **Implikasi:** Sama seperti di atas, permisif dan aman untuk riset fakta teknis serta referensi arsitektur. Tetap tidak menyalin kode PHP/Go ke proyek ini; sampel output CLI/SNMP dari fixture test hanya dikutip seperlunya dengan label `third-party-sample` dan atribusi sumber + lisensi MIT.

---

## 3. Rujukan MIB Publik

| Sumber | URL | Cakupan MIB ZTE | Catatan |
| :--- | :--- | :--- | :--- |
| **Observium MIB Browser** | `https://mibs.observium.org/` | `ZXGPON-SERVICE-MIB` (`.1.3.6.1.4.1.3902.1012.*`), `ZTE-AN-GPON-SERVICE-MIB` & `ZTE-AN-GPON-REMOTE-ONU-MIB` (`.1.3.6.1.4.1.3902.1082.*`), `ZTE-AN-EQUIP-MIB` (`.1.3.6.1.4.1.3902.1015.*`) | Rujukan definisi objek MIB (`zxGponOntPhaseState`, `zxAnGponOnuMgmtSn`, `zxAnCardCpuLoad`, `zxAnCardMemUsage`, `zxAnEnvExFanFaultCleard`). Detail skala satuan dan nilai sentinel pada perangkat nyata tetap harus dikonfirmasi terhadap perilaku firmware OLT. |
