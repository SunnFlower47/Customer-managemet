# Auto-Fill Tambah Pelanggan & Tautkan PPPoE Unmapped ke Pelanggan Existing

- **Tanggal:** 11-12-2026
- **Branch:** `main`
- **Commit Kode:** `b363ea1`

## Ringkasan Perubahan
1. **Auto-Fill & Auto-Link Tambah Pelanggan dari PPPoE MikroTik:**
   - [MikrotikController.php](../../app/Http/Controllers/Web/MikrotikController.php) (`createCustomerFromPppoe`): mengirim `pppoe_user_id`, `mikrotik_id`, `pppoe_username`, dan `packet_name` ke halaman `pelanggans.create`.
   - [PelangganController.php](../../app/Http/Controllers/Web/PelangganController.php) (`create`, `store`) & [create.blade.php](../../resources/views/pelanggans/create.blade.php): mengisi otomatis field **PPPoE**, mencocokkan **Paket** berdasarkan profile MikroTik, menampilkan banner sumber router/PPPoE, serta menautkan otomatis `mikrotik_pppoe_users.pelanggan_id` dan `pelanggans.mikrotik_id` saat pelanggan disimpan.
2. **Fitur Tautkan ke Pelanggan Existing (+ Perbaiki Salah Ketik PPPoE):**
   - Route `POST /mikrotik/pppoe-users/{pppoeUser}/link-customer` (`mikrotik.link-customer`) pada [routes/web.php](../../routes/web.php) (dilindungi `permission:manage-mikrotik`).
   - [MikrotikController.php](../../app/Http/Controllers/Web/MikrotikController.php) (`linkCustomer`): menautkan PPPoE ke pelanggan pilihan dalam transaksi DB, otomatis memperbarui `pelanggans.pppoe` bila dicentang (untuk memperbaiki salah ketik), dan menolak jika username bentrok dengan pelanggan lain.
   - Modal interaktif [link-customer-modal.blade.php](../../resources/views/mikrotik/partials/link-customer-modal.blade.php) dengan pencarian real-time, sorotan **Kandidat Mirip**, dan pratinjau perubahan `PPPoE DB -> PPPoE MikroTik`, terpasang di [unmapped.blade.php](../../resources/views/mikrotik/unmapped.blade.php) & [show.blade.php](../../resources/views/mikrotik/show.blade.php).

## Verifikasi
- `MikrotikDashboardUiTest`: **3 passed (35 assertions)**.
- `Bug6SecretsAuditAndLastSeenTest`: **4 passed (30 assertions)**.
