# Perubahan Nama Service Worker `sw.js` dari `bcm.net` ke `andri.net`

- **Tanggal:** 13-12-2026
- **Kode Perubahan (Commit):** `b5130ec`
- **Branch:** `feat/genieacs-integration`
- **Lingkup:** `public/sw.js`

## Ringkasan Perubahan
- Mengubah header komentar `BCM.net - Service Worker` menjadi `andri.net - Service Worker`.
- Mengubah `CACHE_NAME` dari `'bcm-net-v1'` menjadi `'andri-net-v1'` sehingga cache lama otomatis dibersihkan saat service worker baru aktif di browser.

## Verifikasi
- Pengecekan manual isi [public/sw.js](../../public/sw.js) memastikan tidak ada lagi referensi `bcm.net` / `bcm-net`.
