# Perjelas Panduan Ramah Pemula pada Menu OLT

- **Tanggal:** 11-12-2026
- **Branch:** `main`
- **Commit Kode:** `d7ebb75`

## Ringkasan Perubahan
- **[guide-modal.blade.php](../../resources/views/olts/partials/guide-modal.blade.php):** menambah Tab default **1. Pahami Dulu (Pemula)** berisi ringkasan visual 3 langkah, penjelasan awam tentang OID (analogi lemari arsip & laci bernomor bahwa pengguna tidak perlu mengatur OID di OLT), penjelasan syarat jaringan/server (VPS+VPN vs Server Lokal+Cloudflare Tunnel vs keterbatasan shared hosting), dan mode aman read-only; serta merapikan urutan tab ZTE C300/C320 (cek `show snmp community` lebih dulu).
- **[index.blade.php](../../resources/views/olts/index.blade.php) & [create.blade.php](../../resources/views/olts/create.blade.php):** menambahkan banner ringkas panduan cepat 3 langkah & kotak info "Tidak Perlu Setting OID di OLT!" pada sidebar form Tambah OLT.

## Verifikasi
- `OltProfileVerifyCommandTest`: **4 passed (25 assertions)**.
- `OltProbeAndAntiFlapUiTest`: **5 passed (75 assertions)**.
