# Riset Teknis OLT ZTE (C300 / C320 / C600) — SNMP, CLI, & Arsitektur Polling

> **Status Dokumen:** Riset & dokumentasi murni (tanpa perubahan kode aplikasi dan tanpa pengujian perangkat nyata milik kita).
> **Konvensi Sumber:**
> - `go-snmp` = `go-snmp-olt-zte-c320` commit `647d102ad44093da7d8dd23b2bd4be9ad2b69420` (`647d102`, MIT)
> - `kv-nms` = `KusumaVisionNMS` commit `fe3425594f5492ede41f8cf644e843459320c732` (`fe34255`, MIT)
> - `observium` = `https://mibs.observium.org/`
> - Fakta tanpa bukti di sumber ditulis **`BELUM ADA SUMBER`**.
> - Fakta yang bertentangan antar sumber dicatat keduanya dan ditandai **`perlu dibuktikan di perangkat`**.

---

## 1. Gambaran Keluarga MIB ZTE (Enterprise `1.3.6.1.4.1.3902`)

Dari sumber riset ditemukan **tiga** subtree enterprise ZTE utama ditambah MIB standar RFC:

1. **Standar RFC (`SNMPv2-MIB`, `IF-MIB`, `ENTITY-MIB`):** Info sistem, daftar interface PON/uplink, status operasional port, dan inventaris modul/kartu fisik (`go-snmp:config/oid_generator.go:68-73`, `kv-nms:cmd/kv-snmp-poller/main.go:21-28`).
2. **Subtree `.3902.1012` (`ZXGPON-SERVICE-MIB` / `ZXGPON-ONTMGMT-MIB`):**
   - Dipakai `kv-nms` sebagai tabel utama ONU C300/C320 (`.1012.3.28.*` & `.1012.3.50.*`) (`kv-nms:cmd/kv-snmp-poller/main.go:30-37`, `observium`).
   - Dipakai `go-snmp` pada C320/C300 V2.1.0 khusus untuk `OnuType`, `TxPower`, dan `IPAddress` (`.1012.3.50.*`) (`go-snmp:config/oid_generator.go:27,31,34,36`).
3. **Subtree `.3902.1082` (`ZTE-AN-GPON-SERVICE-MIB` / `zxAnPon`):**
   - Dipakai `go-snmp` sebagai tabel utama ONU C320/C300 **V2.1.0** (`go-snmp:config/oid_generator.go:26,30,32,33,35,37-41`).
   - Dipakai `kv-nms` sebagai tabel utama **ZTE Titan C600 (V1.2.2)** untuk ONU, unconfigured ONU, dan card inventory (`kv-nms:app/Services/Snmp/OltSnmpClient.php:59-139`, `observium`).
4. **Subtree `.3902.1015` (`ZTE-AN-EQUIP-MIB`):**
   - Dipakai `kv-nms` untuk kesehatan hardware C300/C320: CPU/Mem/PhyMem per board (`zxAnCardTable`), suhu chassis, dan status/RPM kipas (`zxAnEnvFan`) (`kv-nms:app/Services/Snmp/OltSnmpClient.php:46-50`, `kv-nms:app/Services/Olt/OltFanStatusService.php:23-29`, `observium`).

---

## 2. Matriks Fitur x Keluarga MIB x Sumber

| Fitur | MIB Standar / `.3902.1012` (C300/C320) | `.3902.1082` (C300/C320 V2.1.0 & C600) | `.3902.1015` (Hardware C300/C320) | Sumber |
| :--- | :--- | :--- | :--- | :--- |
| **Info Sistem** | `sysDescr` `.1.3.6.1.2.1.1.1.0`, `sysObjectID` `.1.2.0`, `sysUpTime` `.1.3.0`, `sysName` `.1.5.0` | Sama (standar RFC). C600 melaporkan `sysObjectID` mengandung `3902.1082.1001.600` | — | `kv-nms:cmd/kv-snmp-poller/main.go:21-24,665-668`, `kv-nms:app/Support/SmartOltSupport.php:182-187` |
| **PON Port & Uplink** | `ifDescr` `.2.2.1.2`, `ifAdminStatus` `.2.2.1.7`, `ifOperStatus` `.2.2.1.8` (`1=up, 2=down, 3=testing, 4=unknown, 5=dormant, 6=notPresent, 7=lowerLayerDown`), `ifName` `.31.1.1.1.1`, `ifHighSpeed` `.31.1.1.1.15`, `entPhysicalDescr` `.47.1.1.1.1.2`, `entPhysicalClass` `.47.1.1.1.1.5` (`3=module`) | Sama (IF-MIB + ENTITY-MIB). Format nama port PON: `gpon-olt_1/s/p` (C300/C320) vs `gpon_olt-1/s/p` (C600) | — | `go-snmp:config/oid_generator.go:68-73`, `kv-nms:cmd/kv-snmp-poller/main.go:26-28,772,967-989`, `kv-nms:app/Support/SmartOltSupport.php:207-219` |
| **Tipe / Model ONU** | `.3902.1012.3.28.1.1.1` (`kv-nms`) **atau** `.3902.1012.3.50.11.2.1.17` (`go-snmp`) — **BERTENTANGAN** | `.3902.1082.500.20.2.1.2.1.8` (C600) | — | `kv-nms:cmd/kv-snmp-poller/main.go:30,44`, `go-snmp:config/oid_generator.go:27,31` |
| **Serial Number ONU** | `.3902.1012.3.28.1.1.5` (8-byte octet string: 4 ASCII vendor + 4 raw hex byte, mis. `5A 54 45 47 ...` -> `ZTEG...`) | `.3902.1082.500.10.2.3.3.1.18` (C320/C300 V2.1.0, string kadang berawalan `"1,"`, `go-snmp`) **vs** `.3902.1082.500.20.2.1.2.1.3` (C600, 8-byte octet, `kv-nms`) — **BERTENTANGAN** | — | `kv-nms:cmd/kv-snmp-poller/main.go:33,45,576-594,850-877`, `go-snmp:config/oid_generator.go:32`, `go-snmp:internal/utils/extractor.go:65-84` |
| **Nama & Description ONU** | Name: `.3902.1012.3.28.1.1.2`; Description: `.3902.1012.3.28.1.1.3` | Name: `.3902.1082.500.10.2.3.3.1.2`; Description: `.3902.1082.500.10.2.3.3.1.3` (sepakat di `go-snmp` C320/C300 V2.1.0 & `kv-nms` C600) | — | `kv-nms:cmd/kv-snmp-poller/main.go:31-32,46-47`, `go-snmp:config/oid_generator.go:30,37` |
| **Admin State ONU** | `.3902.1012.3.28.1.1.17` (`1=active/enable`, `2=disabled`) | `.3902.1082.500.10.2.3.8.1.1` (`1=enable/active`, `2=disable`) | — | `kv-nms:cmd/kv-snmp-poller/main.go:34,48,879-891`, `kv-nms:app/Services/Snmp/OltSnmpClient.php:100-103` |
| **Status / Phase State ONU** | `.3902.1012.3.28.2.1.4`: `0=Logging, 1=LOS, 2=Sync MIB, 3=Working (Online), 4=DyingGasp, 5=Auth Failed, 6=Offline` | `.3902.1082.500.10.2.3.8.1.4`: `1=Logging, 2=LOS, 3=Synchronization, 4=Online/Working, 5=Dying Gasp, 6=Auth Failed, 7=Offline` (`go-snmp` & `kv-nms` C600 mengonfirmasi `2=LOS, 4=Working, 5=DyingGasp, 7=OffLine`) — **BERTENTANGAN ANTAR SUBTREE** | — | `kv-nms:cmd/kv-snmp-poller/main.go:35,49,893-935`, `go-snmp:config/oid_generator.go:35`, `go-snmp:internal/utils/extractor.go:109-134`, `observium` (`zxGponOntPhaseState`) |
| **Last Down Cause / Waktu** | `.3902.1012.3.28.2.1.7`: `0=Normal, 1=LOS, 2=LOSi, 3=LOFi, 4=SFi, 5=LOAi, 6=LOAMi, 7=Deactivated, 8=Manual, 9=DyingGasp` | `.3902.1082.500.10.2.3.8.1.5` (LastOnline 8-byte DateAndTime), `.6` (LastOffline), `.7` (Reason: `1=Unknown, 2=LOS, 3=LOSi, 4=LOFi, 5=sfi, 6=loai, 7=loami, 8=AuthFail, 9=PowerOff, 10=deactiveSucc, 11=deactiveFail, 12=Reboot, 13=Shutdown` di `go-snmp`). Di C600 `kv-nms` mencatat tidak ada tabel last-down-cause terpisah (`null`). — **BERTENTANGAN** | — | `kv-nms:cmd/kv-snmp-poller/main.go:36,479-486,937-965`, `go-snmp:config/oid_generator.go:38-40`, `go-snmp:internal/utils/converter.go:52-90`, `go-snmp:internal/utils/extractor.go:138-175` |
| **RX Power ONU (Sisi ONT)** | `.3902.1012.3.50.12.1.1.10` (indeks `{ifIndex}.{onuId}.{onuPort}`, umumnya `.1`). Konversi multi-skala `kv-nms`: `raw in [1..65534]` -> `signed16(raw) * 0.002 - 30` (mis. `5300 -> -19.400 dBm`, `64032 -> -1504 -> -33.008 dBm`); `raw in [-50000..-3000]` -> `raw / 1000`; `raw in [-500..-5]` -> `raw / 10`; sentinel: `65535`, `-32768`, `<= -80000`, `>= 2147480000` | `.3902.1082.500.20.2.2.2.1.10` (indeks `{ifIndex}.{onuId}.{onuPort}`). Sepakat di `go-snmp` (C320/C300 V2.1.0, rumus `raw * 0.002 - 30`) dan `kv-nms` (C600, sentinel `65535`, raw `5300..6900 -> -19.4..-16.2 dBm`) | — | `kv-nms:cmd/kv-snmp-poller/main.go:37,50,991-1021`, `kv-nms:app/Services/Snmp/OltSnmpClient.php:80-86`, `go-snmp:config/oid_generator.go:33`, `go-snmp:internal/utils/extractor.go:88-105` |
| **TX Power ONU** | `.3902.1012.3.50.12.1.1.14` (dipakai `go-snmp` pada TYPE space dengan suffix `.1`, formula sama `ConvertAndMultiply`) | Untuk `.1082` murni: **BELUM ADA SUMBER** | — | `go-snmp:config/oid_generator.go:34`, `go-snmp:internal/utils/extractor.go:88-105` |
| **RX Power Sisi OLT (Upstream)** | Via SNMP `.1012`: **BELUM ADA SUMBER** (tersedia via CLI `show pon power attenuation`) | `.3902.1082.500.1.2.4.2.1.2` (`zxAnPonRxOpticalPower`, indeks `{ifIndex}.{onuId}`, satuan milli-dBm dibagi `1000`, sentinel `-80000` = no signal; tercatat di komentar `kv-nms` untuk C600, belum dipakai di poller) | — | `kv-nms:app/Services/Snmp/OltSnmpClient.php:84-85`, `kv-nms:app/Services/ZteOnuDetailService.php:28,163-173` |
| **Jarak Optik ONU (Distance)** | Via SNMP `.1012`: **BELUM ADA SUMBER** (tersedia via CLI `show gpon onu detail-info`) | `.3902.1082.500.10.2.3.10.1.2` (integer meter, `go-snmp` C320/C300 V2.1.0). Untuk C600 via SNMP: **BELUM ADA SUMBER** (via CLI `ONU Distance: 2809m`) | — | `go-snmp:config/oid_generator.go:41`, `go-snmp:internal/utils/extractor.go:178-186`, `kv-nms:tests/Unit/ZteOnuDetailTest.php:28,116` |
| **Unconfigured ONU (`uncfg`)** | Kandidat `.3902.1012.3.13.3.1.2` (`kv-nms`) + CLI `show gpon onu uncfg` (terverifikasi live di C320) | C600 SNMP: `.3902.1082.500.2.2.11.2.1.2` (SN 8-byte), `.8` (model), `.10` (firmware), indeks `{PON-ifIndex}.{entry}`. Kandidat lain di `kv-nms`: `.1082.500.10.2.1.1/.2`, `.1082.500.10.1.1.1` | — | `kv-nms:app/Services/Snmp/OltSnmpClient.php:52-57,109-123`, `kv-nms:app/Services/ZteUncfgOnuService.php:8-29` |
| **Suhu, Kipas, CPU/Mem, & Card** | — | Card C600 `zxAnCardTable` `.3902.1082.10.1.2.4.1.{2,4,5,7,26,31}` indeks `{rack}.{shelf}.{slot}`. CPU/Mem SNMP C600 bernilai `0` -> pakai CLI `show processor`. Fan C600 -> pakai CLI `show fan`. Suhu chassis SNMP C600: **BELUM ADA SUMBER** | C300/C320: Suhu `.1015.2.1.3.2.0`; Fan base `.1015.2.1.3.10.10` (mode `.1.0`, tabel `.10.1.{2..7}.{idx}`, `.7`=RPM); Card CPU `.1015.2.1.1.3.1.9`, Mem `.11`, PhyMem `.19` (indeks `{rack}.{shelf}.{slot}`) | `kv-nms:app/Services/Olt/OltFanStatusService.php:22-29,207-260`, `kv-nms:app/Services/Snmp/OltSnmpClient.php:46-50,125-160`, `kv-nms:app/Services/ZteCardUplinkService.php:62-80,113-169`, `observium` (`ZTE-AN-EQUIP-MIB`) |
| **Alarm / Trap** | Tabel SNMP *active alarms* ZTE: **BELUM ADA SUMBER**. Kedua repo menghasilkan alarm dari evaluasi perubahan status polling + (di `go-snmp`) SNMP Trap UDP yang diverifikasi ulang via SNMP GET. | Sama: tabel SNMP *active alarms* **BELUM ADA SUMBER** | — | `go-snmp:docs/SNMP_TRAP_WEBHOOK.md:5-80`, `kv-nms:app/Jobs/PollOltJob.php:49` |

---

## 3. Format Indeks (Bit-Packing / Encoding) & Contoh Dekode

ZTE memakai **dua skema encoding `ifIndex` 32-bit yang berbeda** bergantung pada subtree MIB:

### A. Skema 1 — Subtree `.3902.1012` (`TYPE space` / C300 & C320 `.1012.3.28.*` & `.1012.3.50.*`)
- **Formula Encoding (`shelf` implisit):**
  $$\text{ifIndex}_{1012} = \texttt{0x10000000} \mid (\text{slot} \ll 16) \mid (\text{port} \ll 8)$$
  Atau dalam desimal: `268435456 + (slot * 65536) + (port * 256)`.
- **Formula Dekode:**
  - `slot = (ifIndex >> 16) & 0xFF`
  - `port = (ifIndex >> 8) & 0xFF`
- **Contoh Dekode:**
  - Slot 1, PON 1: `0x10000000 + 1*0x10000 + 1*0x100 = 0x10010100 = 268501248`
  - Slot 2, PON 1: `0x10000000 + 2*0x10000 + 1*0x100 = 0x10020100 = 268566784`
  - Slot 3, PON 1: `0x10000000 + 3*0x10000 + 1*0x100 = 0x10030100 = 268632320`
- **Peringatan Tabrakan Indeks:** Pada C300/C320, nilai prefix tabel ONU `.1012` **bertabrakan** dengan `ifIndex` mentah IF-MIB (contoh: prefix ONU slot 1 bisa sama dengan `ifIndex` IF-MIB port slot 2). Oleh karena itu `kv-nms` memetakan port dengan key `onuPortPrefixIndex(slot, port)` dan mengambil `slot`/`port` dari `ifName`/`ifDescr` terlebih dulu, bukan langsung menyamakan `ifIndex` IF-MIB dengan indeks tabel ONU `.1012`.
- **Sumber:** `go-snmp:config/oid_generator.go:18-24,48-53,96`, `kv-nms:cmd/kv-snmp-poller/main.go:800-827`.

### B. Skema 2 — Subtree `.3902.1082` (`ONU-ID space` pada C300/C320 V2.1.0 & ZTE Titan C600)
- **Formula Encoding (`shelf = 1`):**
  $$\text{ifIndex}_{1082} = \texttt{0x11010000} + (\text{slot} \times \texttt{0x100}) + \text{port}$$
  Atau dalam desimal: `285278208 + (slot * 256) + port`.
- **Formula Dekode:**
  - `slot = (ifIndex >> 8) & 0xFF`
  - `port = ifIndex & 0xFF`
- **Contoh Dekode:**
  - Slot 1, PON 1: `0x11010000 + 1*0x100 + 1 = 0x11010101 = 285278465`
  - Slot 2, PON 1: `0x11010000 + 2*0x100 + 1 = 0x11010201 = 285278721`
  - Slot 3, PON 1: `0x11010000 + 3*0x100 + 1 = 0x11010301 = 285278977`
  - Slot 5, PON 16: `0x11010000 + 5*0x100 + 16 = 0x11010510 = 285279504`
- **Catatan C600:** Di ZTE C600, `ifIndex` pada tabel ONU `.1082` identik dengan `ifIndex` IF-MIB port GPON sehingga tidak ada tabrakan prefix seperti `.1012`.
- **Sumber:** `go-snmp:config/oid_generator.go:15-24,46-52,94`, `kv-nms:cmd/kv-snmp-poller/main.go:425-428,804-808`.

### C. Suffix Baris ONU & Tabel Hardware
- **Tabel atribut ONU:** `{baseOID}.{ifIndex}.{onuId}` (2 segmen indeks, `onuId` 1..128) (`kv-nms:cmd/kv-snmp-poller/main.go:725-740`, `go-snmp:internal/usecase/onu.go:25`).
- **Tabel RX/TX Power ONU:** `{baseOID}.{ifIndex}.{onuId}.{onuPort}` (3 segmen indeks, `onuPort` umumnya `1`) (`kv-nms:cmd/kv-snmp-poller/main.go:742-758`, `go-snmp:internal/usecase/onu.go:34,272`).
- **Tabel Card (`zxAnCardTable`):** `{baseOID}.{rack}.{shelf}.{slot}` (umumnya `1.1.{slot}`) (`kv-nms:app/Services/Snmp/OltSnmpClient.php:44,125`).

---

## 4. Daftar Command CLI ZTE Read-Only & Perbedaan Antar Keluarga

| Command CLI | Kegunaan | Format Output Ringkas | Perbedaan C300/C320 vs C600 | Sumber |
| :--- | :--- | :--- | :--- | :--- |
| `terminal length 0` | Mematikan paging `--More--` per sesi | Kosong / prompt kembali | Sama pada C300/C320 & C600 | `kv-nms:app/Services/ZteOnuDetailService.php:26`, `ZteUncfgOnuService.php:29` |
| `show gpon onu uncfg` | Daftar ONU belum teregistrasi | Tabel kolom `OnuIndex`, `Sn`, `State` (baris `gpon-onu_1/s/p:seq SN state`) | Terverifikasi live di C320; **tidak tersedia** di C600 (C600 pakai SNMP `.1082.500.2.2.11.2.1.2`) | `kv-nms:app/Services/ZteUncfgOnuService.php:8-54`, `OltSnmpClient.php:109-117` |
| `show gpon onu detail-info <iface>` | Detail identitas, status, jarak, uptime, & histori sesi ONU | Key-value `Key : Value` diikuti tabel histori `idx Authpass Time OfflineTime Cause` | C300/C320: `<iface>` = `gpon-onu_1/s/p:id`, field `SN:`, `Last down cause:`. C600: `<iface>` = `gpon_onu-1/s/p:id` (dash/underscore ditukar, tetap 3-tier), field `Serial number:`, `Name`/`Description` disensor `********` di CLI, `last_down_cause` diambil dari tabel histori sesi | `kv-nms:app/Services/ZteOnuDetailService.php:23-29,93-220`, `kv-nms:tests/Unit/ZteOnuDetailTest.php:18-120`, `SmartOltSupport.php:203-219` |
| `show pon power onu-rx <olt-iface>` | RX power semua ONU dalam 1 port PON | Baris `<onu-iface> <nilai>(dbm)` | C300/C320: `gpon-olt_1/s/p` -> `gpon-onu_1/s/p:id`; C600: `gpon_olt-1/s/p` -> `gpon_onu-1/s/p:id` | `kv-nms:app/Services/ZteOnuRxPowerService.php:17-55` |
| `show pon power attenuation <onu-iface>` | RX/TX kedua sisi (OLT & ONU) + redaman (dB) | Baris `up Rx :... Tx:... <att>` dan `down Tx :... Rx:... <att>` | Ejaan `<onu-iface>` mengikuti model (`gpon-onu_` vs `gpon_onu-`) | `kv-nms:app/Services/ZteOnuDetailService.php:28,163-182` |
| `show card` | Daftar line card / switch card di chassis | Tabel rack/shelf/slot/cfgType/realType/ports/status | Dipakai di C300/C320; di C600 formatnya sulit diparse stabil sehingga `kv-nms` memakai SNMP `zxAnCardTable` `.1082.10.1.2.4.1` | `kv-nms:app/Services/ZteCardUplinkService.php:62-80` |
| `show processor` | Beban CPU% & memori per board | Baris `PFU-1/3/0 N/A 37% 27% 24% 37% 2048 1012 50.586%` | Khusus C600 (karena CPU/Mem SNMP `.1082` terbaca `0`); C300/C320 memakai SNMP `.1015.2.1.1.3.1.{9,11,19}` | `kv-nms:app/Services/ZteCardUplinkService.php:113-199` |
| `show fan` | Status, mode, dan kecepatan kipas | Header `Fan speed mode:` + tabel `Index Status Speed` (`%`) | Khusus C600; C300/C320 memakai SNMP `zxAnEnvFan` `.1015.2.1.3.10.10` (satuan RPM) | `kv-nms:app/Services/Olt/OltFanStatusService.php:15,182-340` |
| `show version` / `show gpon onu state` | Versi firmware / ringkasan state per PON | Tidak dipakai sebagai parser utama di kedua repo | **BELUM ADA SUMBER** (kedua repo memakai SNMP `sysDescr` + tabel ONU SNMP untuk state massal) | — |

---

## 5. Sampel Output Nyata (`third-party-sample`)

> **Peringatan Penting:** Seluruh cuplikan di bawah adalah **`third-party-sample`** yang berasal dari unit test fixture repositori `KusumaVisionNMS` (`fe34255`, **MIT License**). Ini **BUKAN** capture dari perangkat OLT milik kita dan hanya digunakan untuk memahami struktur format output ZTE.

### Sampel A — `show gpon onu uncfg` pada C320 (`third-party-sample`)
- **Sumber:** `kv-nms` (`fe34255`), `tests/Unit/ZteUncfgOnuServiceTest.php:13-24`, lisensi MIT.
```text
OnuIndex                 Sn                  State
---------------------------------------------------------------------
gpon-onu_1/2/2:1         ZTEGCD7D2FD6        unknown
```

### Sampel B — `show pon power onu-rx` C300 vs C600 (`third-party-sample`)
- **Sumber:** `kv-nms` (`fe34255`), `tests/Unit/ZteOnuRxPowerTest.php:19-20,35-36`, lisensi MIT.
```text
# C300/C320:
gpon-onu_1/3/1:5      -20.53(dbm)
# C600:
gpon_onu-1/3/1:5      -21.55(dbm)
```

### Sampel C — `show pon power attenuation` & `show gpon onu detail-info` C600 (`third-party-sample`)
- **Sumber:** `kv-nms` (`fe34255`), `tests/Unit/ZteOnuDetailTest.php:32-36,95-117`, lisensi MIT.
```text
# Attenuation (C300/C320):
            OLT                  ONU              Attenuation
 -------------------------------------------------------------
 up      Rx :-20.850(dbm)      Tx:2.868(dbm)        23.718(dB)
 down    Tx :4.230(dbm)        Rx:-18.210(dbm)      22.440(dB)

# C600 detail-info (catatan: Name/Description bertanda ******** di CLI):
ONU interface:          gpon_onu-1/5/10:30
  Name:                 ********
  Type:                 EG8021V5
  Admin state:          enable
  Phase state:          DyingGasp
  Serial number:        HWTC190A7EB8
  ONU Distance:         2809m
```

### Sampel D — `show fan` C600 (`third-party-sample`)
- **Sumber:** `kv-nms` (`fe34255`), `tests/Unit/FanStatusParserTest.php:70-81`, lisensi MIT.
```text
[shelf 1 LCC]:
Fan speed mini level: 1
Fan speed mode: auto
Index      Status      Speed
  0    work normally   44%
```

---

## 6. Strategi Polling, Deteksi Model, & Penanganan Kegagalan (Perbandingan dengan Desain Kita)

| Aspek | `go-snmp-olt-zte-c320` (`647d102`) | `KusumaVisionNMS` (`fe34255`) | Perbandingan dengan Desain Kita (`feat/olt-framework`) |
| :--- | :--- | :--- | :--- |
| **Strategi Walk / Batch** | `BulkWalk` per PON (`MaxRepetitions=20`, **tidak boleh 0** karena terbukti hang ~45s di C300 V2.1.0), lalu batch `SNMP GET` (`MaxOids=60`) per ONU (`pkg/snmp/snmp.go:43-59,113-114`, `internal/usecase/onu.go:246-277`). | Go binary poller (`BulkWalkAll` dengan `MaxRepetitions=10`, fallback otomatis ke `WalkAll`) melakukan walk penuh per kolom tabel ONU lalu menggabungkan di memori (`cmd/kv-snmp-poller/main.go:329-511,596-620`). | Desain kita (`ProfileDrivenSnmpDriver::pollAllOnus`) sudah memilih pendekatan **batch walk per tabel** (lebih mirip `kv-nms`, hemat round-trip). Hal penting yang perlu kita adopsi nanti: pastikan `MaxRepetitions > 0` jika memakai GETBULK, dan pisahkan jadwal poll RX power dari poll status untuk OLT berjumlah ribuan ONU. |
| **Caching & Anti-Stampede** | Redis cache per `(olt, board, pon)` + `singleflight.Group` + *background refresh* ketika sisa TTL < 20% + `PreWarmCache` saat startup (`internal/usecase/onu.go:88-130,215-239`, `prewarm.go:13-65`). | Snapshot JSON per OLT di kolom `last_test_result`, `WithoutOverlapping` middleware per OLT pada `PollOltJob` (timeout 600s), memoize decode JSON per request (`app/Jobs/PollOltJob.php:35-47`, `OnuInventoryService.php:156-173`). | Kita sudah memakai `Cache::lock` per OLT dan `withoutOverlapping()` di scheduler. Memisahkan interval RX power (`isRxPollDue`) adalah ide bagus agar polling status tetap cepat. |
| **Penanganan Serial 8-byte** | `ExtractSerialNumber` menghapus prefiks `"1,"` (`internal/utils/extractor.go:65-84`). | `walkHex` **wajib** memaksa 8-byte octet string menjadi hex berspasi sebelum dekode (`4 ASCII + 4 hex byte`) karena 4 byte terakhir yang kebetulan karakter printable ASCII bisa rusak bila dibaca sebagai teks (`cmd/kv-snmp-poller/main.go:576-594,850-877`). | **Pelajaran krusial:** pada profil ZTE nanti, pembacaan kolom SN biner 8-byte (`.1012.3.28.1.1.5` & `.1082.500.20.2.1.2.1.3`) tidak boleh mengandalkan string mentah tanpa mode hex/octet! |
| **Deteksi Model / Versi** | Konfigurasi manual `OLT_BOARDS` (slot:pons); deteksi uplink/kartu otomatis via `IF-MIB` + `ENTITY-MIB` (`config/oid_generator.go:61-73`). | Deteksi vendor & C600 dari `sysDescr` + `sysObjectID` (`3902.1082.1001.600` = C600) (`cmd/kv-snmp-poller/main.go:654-668`, `SmartOltSupport.php:26-40,166-188`). | Cocok langsung dengan `OltProfileRegistry` kita (`match.sys_object_id_prefix` & `match.sys_descr_regex`). |
| **Penanganan Kegagalan** | Retry + timeout terkonfigurasi (`5s`, `2 retries`), trap diverifikasi ulang via SNMP GET sebelum kirim notifikasi (`docs/SNMP_TRAP_WEBHOOK.md:72-80`). | Jika poll Go dengan RX timeout, ulangi tanpa RX (mempertahankan RX lama); kolom opsional C600 (`walkOpt`) tidak membatalkan seluruh poll; fallback PHP SNMP jika Go poller mengembalikan 0 ONU pada C600 (`app/Jobs/PollOltJob.php:78-148`, `main.go:438-454`). | `ProfileDrivenSnmpDriver` kita sudah memisahkan kolom opsional; pertahankan RX lama saat walk RX gagal agar tidak menimpa data valid dengan `null`. |

---

## 7. Urutan Langkah Provisioning ONU (Dokumentasi Fase Tulis Nanti — TIDAK Diimplementasikan)

### A. ZTE C300 / C320 (`kv-nms:app/Services/ZteProvisioningScriptBuilder.php:41-163`)
1. Masuk mode konfigurasi: `conf t`
2. Registrasi fisik di port OLT:
   - `interface gpon-olt_1/{slot}/{port}`
   - `onu {onu_id} type {onu_type} sn {SN}` *(nama `onu_type` case-sensitive di ZTE)* -> `exit`
3. Konfigurasi interface ONU (T-CONT, GEM, VLAN):
   - `interface gpon-onu_1/{slot}/{port}:{onu_id}`
   - `name {nama}` & `description {desc}`
   - `tcont 1 name 1 profile {tcont_profile}` -> `gemport 1 name 1 tcont 1` -> `encrypt 1 enable downstream`
   - *(Khusus mode bridge)* `switchport mode hybrid vport 1`
   - `service-port 1 vport 1 user-vlan {vlan} vlan {vlan}` -> `exit`
4. Manajemen layanan di `pon-onu-mng gpon-onu_1/{slot}/{port}:{onu_id}`:
   - `service {name} [type internet] gemport 1 [cos 0 vlan {vlan}]`
   - Opsional TR-069 (`tr069-mgmt 1 state unlock` & `acs ...`)
   - *(Jika bukan bridge)* `wan-ip 1 mode {pppoe|dhcp|static} ... host 1` + `wan-ip 1 ping-response enable traceroute-response enable`
   - Opsional remote ONT (`security-mgmt ...`) -> `exit`

### B. ZTE C600 Titan — Model B / TR-069 (`kv-nms:app/Services/ZteC600ProvisioningScriptBuilder.php:88-144`)
1. `configure terminal`
2. `interface gpon_olt-1/{slot}/{port}` -> `onu {id} type {model} sn {SN}` -> `exit`
3. `interface gpon_onu-1/{slot}/{port}:{id}` -> `name`, `description`, `tcont 1` (internet) & `tcont 2` (mgmt), `gemport 1` & `gemport 2` -> `exit`
4. `pon-onu-mng gpon_onu-1/{slot}/{port}:{id}` -> `mgmt-ip ...`, opsional `security-mgmt`, `service vlan{data}` & `service vlan{mgmt}`, `veip 1 port 1232 ipv4 host {host}`, `wan 2 service tr069`, `tr069-mgmt 1 state unlock acs ... tag pri {p} vlan {mgmt}` -> `exit`
5. `interface vport-1/{slot}/{port}.{id}:1` -> `service-port 1 user-vlan {data} vlan {data}` + opsional `qos traffic-policy {policy} direction egress` -> `exit`
6. `end` -> `write` *(di C600, `write` **wajib** di mode privileged-exec `ZXAN#`, bukan di `ZXAN(config)#`)*.
   *(Catatan `kv-nms`: konfigurasi WAN PPPoE/DHCP/Static langsung di C600 **BELUM ADA SUMBER** karena tidak ditemukan di running-config C600 referensi.)*

---

## 8. Pertentangan Antar Sumber & Daftar "BELUM ADA SUMBER"

### A. Pertentangan Antar Sumber (Wajib Dibuktikan di Perangkat!)

| # | Aspek | Versi Sumber 1 | Versi Sumber 2 | Kemungkinan Penyebab | Status |
| :--- | :--- | :--- | :--- | :--- | :--- |
| 1 | **Subtree utama ONU pada ZTE C300/C320** | `go-snmp` (`647d102`): memakai `.3902.1082.500.*` untuk Name/SN/Status/RX/Distance & `.1012.3.50.*` hanya untuk Type/TX/IP (`config/oid_generator.go:26-41`) | `kv-nms` (`fe34255`): memakai `.3902.1012.3.28.*` + `.1012.3.50.12.1.1.10` untuk semua C300/C320, dan `.3902.1082.500.*` khusus C600 (`cmd/kv-snmp-poller/main.go:30-50`) | Perbedaan versi firmware C300/C320 (v1.2.x/v2.0.x pakai `.1012`, sementara v2.1.0 memunculkan/menggunakan `.1082.500.*` bersama `.1012`) | **perlu dibuktikan di perangkat** |
| 2 | **Enum Phase State ONU (nilai Online/Working)** | `.1012.3.28.2.1.4` (`kv-nms` C300/C320): `0=Logging, 1=LOS, 2=SyncMIB, 3=Working, 4=DyingGasp, 5=AuthFail, 6=Offline` (`main.go:893-915`) | `.1082.500.10.2.3.8.1.4` (`go-snmp` C320/C300 V2.1.0 & `kv-nms` C600): `1=Logging, 2=LOS, 3=Sync, 4=Online/Working, 5=DyingGasp, 6=AuthFail, 7=Offline` (`extractor.go:116-133`, `main.go:919-935`) | Pergeseran offset +1 antara MIB lama `.1012` (0-based) dan MIB baru `.1082` (1-based) | **perlu dibuktikan di perangkat** |
| 3 | **OID & Format Serial Number pada `.1082`** | `go-snmp`: `.1082.500.10.2.3.3.1.18` (string, kadang berprefiks `"1,"`) (`oid_generator.go:32`, `extractor.go:65-84`) | `kv-nms` C600: `.1082.500.20.2.1.2.1.3` (8-byte octet biner: 4 ASCII + 4 raw byte) (`OltSnmpClient.php:69`, `main.go:45,850-877`) | Perbedaan tabel C300/C320 V2.1.0 vs platform Titan C600 V1.2.2 | **perlu dibuktikan di perangkat** |
| 4 | **OID Tipe/Model ONU pada `.1012`** | `kv-nms`: `.1012.3.28.1.1.1` (`main.go:30`) | `go-snmp`: `.1012.3.50.11.2.1.17` (`oid_generator.go:31`) | Tabel registrasi `.28` vs tabel remote/OMCI `.50.11` | **perlu dibuktikan di perangkat** |
| 5 | **Enum `LastDownCause`** | `kv-nms` (`.1012.3.28.2.1.7`): `0=Normal, 1=LOS .. 9=DyingGasp` (`main.go:937-965`) | `go-snmp` (`.1082.500.10.2.3.8.1.7`): `1=Unknown, 2=LOS .. 9=PowerOff .. 13=Shutdown` (`extractor.go:138-175`); C600 tidak punya tabel terpisah (`OltSnmpClient.php:107`) | Perbedaan definisi MIB `.1012` vs `.1082` dan versi firmware | **perlu dibuktikan di perangkat** |
| 6 | **Rumus Skala RX Power ONU** | `go-snmp`: selalu `raw * 0.002 - 30` (`extractor.go:88-105`) | `kv-nms`: 3 cabang tergantung rentang raw (`signed16*0.002-30` untuk `1..65534`, `/1000` untuk `-50000..-3000`, `/10` untuk `-500..-5`) + sentinel `65535`/`-32768`/`-80000` (`main.go:991-1021`) | Firmware/card ZTE berbeda ada yang memakai unsigned16 offset -30 dBm, ada yang milli-dBm, ada yang 0.1 dBm | **perlu dibuktikan di perangkat** |
| 7 | **Penamaan Interface CLI** | C300/C320: `gpon-olt_1/s/p`, `gpon-onu_1/s/p:id` | C600: `gpon_olt-1/s/p`, `gpon_onu-1/s/p:id` (dash & underscore terbalik, tetap 3-tier) (`SmartOltSupport.php:203-219`) | Perbedaan CLI OS ZXA10 C3xx vs Titan C600 | **perlu dibuktikan di perangkat** |

### B. Daftar "BELUM ADA SUMBER"
1. OID SNMP **RX power sisi OLT (upstream)** pada subtree `.3902.1012` (C300/C320 v1/v2.0).
2. OID SNMP **TX power ONU** pada subtree `.3902.1082` murni (C600).
3. OID SNMP **jarak optik ONU (distance)** pada subtree `.3902.1012` maupun C600 `.1082`.
4. OID SNMP **suhu chassis & power supply** untuk ZTE Titan C600.
5. OID SNMP **tabel alarm aktif OLT** untuk C300, C320, maupun C600.
6. Format output terverifikasi untuk CLI **`show version`** dan **`show gpon onu state`** (kedua repo mengambil info ini lewat SNMP).
7. Template provisioning CLI **WAN PPPoE/DHCP/Static langsung** di ZTE C600 (sumber hanya punya Model B TR-069/VEIP).

---

## 9. Rekomendasi Urutan Pengisian Profil & Checklist Pembuktian di OLT Asli

### A. Urutan Pengisian Profil YAML (dari Paling Pasti Bersumber)
1. **Tahap 1 — Profil Read-Only Inti (Paling Pasti):**
   - `sysDescr` / `sysObjectID` / `IF-MIB` (`ifName`, `ifDescr`, `ifOperStatus`) untuk identifikasi model & port PON.
   - Pisahkan **3 keluarga profil YAML**:
     1) `zte_c3xx_mib1012.yaml` (C300/C320 subtree `.1012`, enum `3=Working`, index `0x10000000 | slot<<16 | port<<8`)
     2) `zte_c3xx_v21_mib1082.yaml` (C300/C320 V2.1.0 subtree `.1082` + `.1012.3.50`, enum `4=Working`, index `0x11010000 + slot*256 + port`)
     3) `zte_c600_titan.yaml` (C600 subtree `.1082.500.20.2.1.2.1` + `.10.2.3.*`, `sysObjectID` prefix `1.3.6.1.4.1.3902.1082.1001.600`)
   - Fitur awal: daftar ONU (`type`, `name`, `description`, `serial_number`), `phase_state`, `admin_state`, dan `rx_power` ONU.
2. **Tahap 2 — Metrik Tambahan & Hardware:**
   - `last_down_cause`, `distance` (jika subtree menjawab), `uncfg` (CLI `show gpon onu uncfg` di C3xx / SNMP `.1082.500.2.2.11.2.1.2` di C600), dan `zxAnEnvFan` + `zxAnCardTable` (`.1015` di C3xx / `.1082` + CLI `show fan`/`show processor` di C600).
3. **Tahap 3 — Operasi Tulis (`OLT_WRITE_ENABLED=false` tetap mati sampai lolos uji):**
   - Baru diisi setelah profil baca terverifikasi 100% dan diuji di 1 port/ONU lab.

### B. Checklist Pembuktian di OLT Asli (lewat `olt:probe` & `olt:profile:verify`)
Saat nanti mendapat akses read-only ke OLT ZTE asli, hal berikut **wajib dibuktikan** sebelum profil diberi `verified: true`:
1. Jalankan `php artisan olt:probe <kode_olt>` untuk menangkap `sysDescr`, `sysObjectID`, dan `ifName`/`ifDescr` guna memastikan apakah perangkat masuk keluarga C3xx `.1012`, C3xx V2.1.0 `.1082`, atau C600 Titan.
2. Walk terbatas pada `.1.3.6.1.4.1.3902.1012.3.28.2.1.4` **dan** `.1.3.6.1.4.1.3902.1082.500.10.2.3.8.1.4` (`--max=50`) untuk memastikan subtree mana yang merespons dan memverifikasi apakah ONU online bernilai `3` atau `4`.
3. Bandingkan 2–3 ONU sampel (1 online, 1 LOS/offline) antara hasil SNMP walk RX power dengan `show pon power onu-rx` / `show pon power attenuation` via CLI untuk mengonfirmasi rumus skala (`signed16*0.002-30` vs `/1000` vs `/10`) dan nilai sentinel offline (`65535` vs `-80000`).
4. Verifikasi encoding `ifIndex` (cocokkan hasil dekode slot/port terhadap `ifName` aktual) dan pastikan tidak terjadi salah ikat slot pada C300/C320.
5. Cek format nilai mentah Serial Number SNMP (apakah 8-byte biner hex atau string dengan prefiks `"1,"`).
6. Jika ingin menambah hardware monitoring, uji walk terbatas pada `.1.3.6.1.4.1.3902.1015.2.1.3.10.10` (fan/suhu C3xx) atau `show fan` & `show processor` (C600).
