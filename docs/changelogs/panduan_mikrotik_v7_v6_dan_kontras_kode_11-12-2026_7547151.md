# Panduan MikroTik RouterOS v7 & v6 + Perbaikan Kontras Blok Kode

- **Tanggal:** 11-12-2026
- **Branch:** `main`
- **Commit Kode:** `7547151`

## Ringkasan Perubahan
1. **Dukungan RouterOS v7 & v6 di Panduan MikroTik ([guide-modal.blade.php](../../resources/views/mikrotik/partials/guide-modal.blade.php)):**
   - Menambahkan tombol pemilih versi **RouterOS v7** / **RouterOS v6** di header modal panduan.
   - Tab 1 (API-SSL 8729): perintah sertifikat & service sesuai masing-masing versi (`key-usage=tls-server` di v7 vs v6 + alternatif port 8728 untuk LAN/VPN).
   - Tab 2 (User API & Isolir): syntax `/user group` spesifik v7 & v6 + profile `ISOLIR`.
   - Tab 3 (Jalur VPN): **WireGuard** untuk RouterOS v7 dan **L2TP/IPsec** untuk RouterOS v6.
2. **Perbaikan Kontras Teks Blok Kode (`<pre>`):**
   - Menambahkan warna kontras tinggi eksplisit (`background-color:#0f172a` dengan teks terang `#86efac`/`#7dd3fc`/`#fde047`) pada seluruh blok kode panduan MikroTik & OLT ([mikrotik/partials/guide-modal.blade.php](../../resources/views/mikrotik/partials/guide-modal.blade.php), [mikrotik/index.blade.php](../../resources/views/mikrotik/index.blade.php), [olts/partials/guide-modal.blade.php](../../resources/views/olts/partials/guide-modal.blade.php), [olts/show.blade.php](../../resources/views/olts/show.blade.php), [olts/edit.blade.php](../../resources/views/olts/edit.blade.php)) agar tetap terbaca tajam tanpa bergantung pada rebuild CSS Vite.

## Verifikasi
- `MikrotikDashboardUiTest`: **1 passed (16 assertions)**.
- `OltProfileVerifyCommandTest`: **4 passed (25 assertions)**.
