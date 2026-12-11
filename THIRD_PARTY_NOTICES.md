# Third-Party Notices

Dokumen ini mencatat atribusi lisensi untuk sumber referensi teknis dan sampel output pengujian (`third-party-sample`) yang digunakan dalam pengembangan profil eksperimental OLT ZTE.

Seluruh sampel pihak ketiga di bawah **hanya** disimpan sebagai fixture pengujian di `tests/Fixtures/Olt/Zte/` dan **tidak pernah** digunakan sebagai capture perangkat produksi maupun dimuat di runtime aplikasi.

---

## 1. `go-snmp-olt-zte-c320`

- **Repository:** `https://github.com/Cepat-Kilat-Teknologi/go-snmp-olt-zte-c320.git`
- **Commit Hash:** `647d102ad44093da7d8dd23b2bd4be9ad2b69420`
- **Copyright Holder:** Copyright (c) 2025 Cepat Kilat Teknologi
- **License:** MIT License
- **Penggunaan:** Referensi fakta teknis OID `.3902.1082` / `.3902.1012.3.50`, format indeks `0x11010000`, konversi RX power `raw * 0.002 - 30`, prefiks serial `"1,"`, dan praktik `MaxRepetitions > 0` pada `docs/olt/zte-research.md` dan definisi profil YAML.

```text
MIT License

Copyright (c) 2025 Cepat Kilat Teknologi

Permission is hereby granted, free of charge, to any person obtaining a copy
of this software and associated documentation files (the "Software"), to deal
in the Software without restriction, including without limitation the rights
to use, copy, modify, merge, publish, distribute, sublicense, and/or sell
copies of the Software, and to permit persons to whom the Software is
furnished to do so, subject to the following conditions:

The above copyright notice and this permission notice shall be included in all
copies or substantial portions of the Software.

THE SOFTWARE IS PROVIDED "AS IS", WITHOUT WARRANTY OF ANY KIND, EXPRESS OR
IMPLIED, INCLUDING BUT NOT LIMITED TO THE WARRANTIES OF MERCHANTABILITY,
FITNESS FOR A PARTICULAR PURPOSE AND NONINFRINGEMENT. IN NO EVENT SHALL THE
AUTHORS OR COPYRIGHT HOLDERS BE LIABLE FOR ANY CLAIM, DAMAGES OR OTHER
LIABILITY, WHETHER IN AN ACTION OF CONTRACT, TORT OR OTHERWISE, ARISING FROM,
OUT OF OR IN CONNECTION WITH THE SOFTWARE OR THE USE OR OTHER DEALINGS IN THE
SOFTWARE.
```

---

## 2. `KusumaVisionNMS`

- **Repository:** `https://github.com/Masamune21-dev/KusumaVisionNMS.git`
- **Commit Hash:** `fe3425594f5492ede41f8cf644e843459320c732`
- **Copyright Holder:** Copyright (c) 2026 PT BERKAH MEDIA KUSUMA VISION (BMKV)
- **License:** MIT License
- **Penggunaan:** Referensi fakta teknis OID `.3902.1012`, `.3902.1082` (C600), `.3902.1015` (hardware C3xx), format indeks `0x10000000`, strategi pemetaan port `map_via_ifname`, dekode SN biner 8-byte, serta sampel output CLI `third-party-sample` pada test fixture.

```text
MIT License

Copyright (c) 2026 PT BERKAH MEDIA KUSUMA VISION (BMKV)

Permission is hereby granted, free of charge, to any person obtaining a copy
of this software and associated documentation files (the "Software"), to deal
in the Software without restriction, including without limitation the rights
to use, copy, modify, merge, publish, distribute, sublicense, and/or sell
copies of the Software, and to permit persons to whom the Software is
furnished to do so, subject to the following conditions:

The above copyright notice and this permission notice shall be included in all
copies or substantial portions of the Software.

THE SOFTWARE IS PROVIDED "AS IS", WITHOUT WARRANTY OF ANY KIND, EXPRESS OR
IMPLIED, INCLUDING BUT NOT LIMITED TO THE WARRANTIES OF MERCHANTABILITY,
FITNESS FOR A PARTICULAR PURPOSE AND NONINFRINGEMENT. IN NO EVENT SHALL THE
AUTHORS OR COPYRIGHT HOLDERS BE LIABLE FOR ANY CLAIM, DAMAGES OR OTHER
LIABILITY, WHETHER IN AN ACTION OF CONTRACT, TORT OR OTHERWISE, ARISING FROM,
OUT OF OR IN CONNECTION WITH THE SOFTWARE OR THE USE OR OTHER DEALINGS IN THE
SOFTWARE.
```

---

## Daftar File Fixture / Test dengan `third-party-sample`

Seluruh file berikut memuat sampel output CLI dari unit test `KusumaVisionNMS` (`fe3425594f5492ede41f8cf644e843459320c732`, MIT License) dengan header atribusi eksplisit dan **hanya dipakai di test suite**:

1. `tests/Fixtures/Olt/Zte/c320_uncfg.txt` — sampel `show gpon onu uncfg` (sumber: `tests/Unit/ZteUncfgOnuServiceTest.php:13-24`)
2. `tests/Fixtures/Olt/Zte/c300_onu_rx.txt` — sampel `show pon power onu-rx` C300/C320 (sumber: `tests/Unit/ZteOnuRxPowerTest.php:19-20`)
3. `tests/Fixtures/Olt/Zte/c600_onu_rx.txt` — sampel `show pon power onu-rx` C600 (sumber: `tests/Unit/ZteOnuRxPowerTest.php:35-36`)
4. `tests/Fixtures/Olt/Zte/c300_attenuation.txt` — sampel `show pon power attenuation` (sumber: `tests/Unit/ZteOnuDetailTest.php:32-36`)
5. `tests/Fixtures/Olt/Zte/c600_detail_info.txt` — sampel `show gpon onu detail-info` C600 (sumber: `tests/Unit/ZteOnuDetailTest.php:95-117`)
6. `tests/Fixtures/Olt/Zte/c600_show_fan.txt` — sampel `show fan` C600 (sumber: `tests/Unit/FanStatusParserTest.php:70-81`)
7. `tests/Fixtures/Olt/Zte/c600_show_processor.txt` — sampel `show processor` C600 (sumber: `app/Services/ZteCardUplinkService.php:113-199`)
8. `tests/Feature/OltZteProfilesAndEngineTest.php` — memuat fixture di atas untuk pengujian parser CLI dan deteksi `unparsed_lines`.
