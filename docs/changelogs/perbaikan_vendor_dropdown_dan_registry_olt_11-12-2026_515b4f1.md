# Perbaikan Dropdown Vendor OLT & Logging Kegagalan Muat Profil YAML

- **Tanggal:** 11-12-2026
- **Branch:** `main`
- **Commit Kode:** `515b4f1`

## Ringkasan Perubahan
- **[OltProfileRegistry.php](../../app/Services/Olt/Profiles/OltProfileRegistry.php):** mencatat `Log::warning(...)` jika pemuatan file YAML gagal (mis. `symfony/yaml` belum terpasang di produksi), serta menambahkan fallback aman ke `resource_path('olt-profiles')` bila `config('olt.profiles_path')` menyimpan path Windows dari cache lintas OS.
- **[OltDriverFactory.php](../../app/Services/OltDriverFactory.php):** menyertakan vendor OLT ISP umum (`ZTE`, `Huawei`, `FiberHome`, `VSOL`, `CDATA`, `Hioso`, `BDCOM`, `Generic`) di `getSupportedVendors()` agar dropdown Vendor tidak kosong menjadi `GENERIC` saja.

## Verifikasi
- `OltProfileRegistryAndValidatorTest`: **4 passed (19 assertions)**.
- `OltProfileVerifyCommandTest`: **4 passed (25 assertions)**.
