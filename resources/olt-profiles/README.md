# Panduan Penambahan Profil Vendor OLT Baru

Semua driver OLT bersifat **profile-driven** menggunakan file YAML di folder `resources/olt-profiles/`.
Satu merek + keluarga firmware baru cukup ditambahkan sebagai satu file `.yaml` tanpa menulis kelas driver PHP baru (kecuali untuk logika khusus melalui `driver_class`).

---

## Mengapa YAML?
- Mudah dibaca dan diberi komentar oleh network engineer (`# device-capture:YYYY-MM-DD`).
- Murni data deklaratif (tidak mengeksekusi kode PHP arbitrer saat profil ditambahkan).
- Parser `symfony/yaml` sudah tersedia bawaan Laravel/Symfony tanpa dependency tambahan.

---

## Struktur Folder Profil

```text
resources/olt-profiles/
├── README.md                  # Panduan ini
├── _template.yaml             # Kerangka kosong untuk membuat profil baru (diabaikan loader)
├── <vendor>_<family>.yaml     # Profil vendor nyata (isi hanya setelah capture perangkat / referensi valid)
└── fake/
    └── demo_fake.yaml         # Profil contoh simulasi & test ONLY (otomatis diblokir di production)
```

---

## Langkah Menambah Merek / Model Baru

1. **Ambil Data Nyata dari Perangkat (Read-Only):**
   Jalankan probe pada OLT yang terdaftar (pastikan `OLT_MOCK_MODE=false` hanya untuk OLT target di jaringan manajemen):
   ```bash
   php artisan olt:probe <kode_olt> --walk=1.3.6.1.4.1.<enterprise_id> --max=500
   php artisan olt:probe <kode_olt> --cmd="show version"
   ```
   Hasil mentah tersimpan dengan masking otomatis di `storage/app/olt-probe/`.

2. **Salin Template Profil:**
   Salin `resources/olt-profiles/_template.yaml` menjadi misalnya `zte_c320_v2.yaml` atau `huawei_ma5608t.yaml`.

3. **Isi Metadata & Aturan Kecocokan (`match`):**
   - Isi `id`, `name`, `vendor`, `family`, `models`, `firmware_range`.
   - Wajib isi `source` (URL dokumentasi MIB resmi atau `"device-capture:YYYY-MM-DD"`). Profil yang memiliki OID/command CLI tanpa `source` akan **ditolak validator**.
   - Selama belum diuji penuh di perangkat nyata, set `verified: false` (UI akan menandainya **Eksperimental**).

4. **Petakan OID SNMP (`snmp.oids`) & CLI Parser (`cli.commands`):**
   - Gunakan regex named-group `(?<nama>...)` untuk parser CLI.
   - Isi `status_map.onu` memetakan nilai vendor ke salah satu dari `online`, `offline`, `los`, `dying_gasp`, `unknown`.
   - Biarkan operasi tulis (`provision_onu`, `reboot_onu`, `unregister_onu`, `apply_service_config`) bernilai `null` selama `OLT_WRITE_ENABLED=false` dan fitur belum terverifikasi.

5. **Validasi & Uji Profil:**
   ```bash
   php artisan olt:profile:validate
   ```
   Tambahkan fixture teks/SNMP hasil capture (yang sudah dimask) ke `tests/Feature/` untuk memastikan regex parser dan mapping status bekerja akurat.

---

## Contoh Profil Demo (`fake/demo_fake.yaml` — Khusus Test / Simulasi)

> File contoh [`fake/demo_fake.yaml`](fake/demo_fake.yaml) memakai `is_fake: true` dan OID enterprise fiktif `1.3.6.1.4.1.999999.1.*` semata-mata untuk test & `MockOltDriver`, dan **selalu ditolak di `APP_ENV=production`**. Untuk vendor nyata, wajib `is_fake: false` dan isi OID/perintah asli dari `olt:probe` beserta `source`.

```yaml
id: demo_fake
name: "Demo Fake OLT (Simulasi Test Only)"
vendor: DEMO
family: FAKE_GPON
models: [FAKE-OLT-1, FAKE-OLT-2]
firmware_range: "v1.0 - v2.9"
is_fake: true          # WAJIB false untuk profil perangkat nyata
verified: false        # True hanya setelah uji baca/tulis pada perangkat nyata
source: "test-fixture:simulation-only"

match:
  sys_object_id_prefix: "1.3.6.1.4.1.999999.1"
  sys_descr_regex: "/DEMO-FAKE-OLT/i"

protocols:
  onu_list: snmp
  alarms: cli
  provision_onu: null  # Operasi tulis dimatikan selama OLT_WRITE_ENABLED=false

port_format:
  pon_template: "gpon-olt_{frame}/{slot}/{port}"
  onu_template: "gpon-onu_{frame}/{slot}/{port}:{onu_id}"
  default_frame: 1
```
