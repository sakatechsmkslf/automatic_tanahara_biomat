# Dokumentasi Sistem — Tanahara Biomat IoT

## Automatic Smart Farming — Monitoring & Irigasi Otomatis

---

# DAFTAR ISI

1. [Gambaran Umum Sistem](#1-gambaran-umum-sistem)
2. [Arsitektur Hardware](#2-arsitektur-hardware)
3. [Risiko Hardware & Rekomendasi](#3-risiko-hardware--rekomendasi)
4. [Sensor & Cara Pembacaan](#4-sensor--cara-pembacaan)
5. [Logika Kontrol Pompa (3 Layer)](#5-logika-kontrol-pompa-3-layer)
6. [Fitur Keamanan](#6-fitur-keamanan)
7. [Alur Data & Komunikasi API](#7-alur-data--komunikasi-api)
8. [Perilaku Sistem dalam Berbagai Skenario](#8-perilaku-sistem-dalam-berbagai-skenario)
9. [Fitur Web Dashboard](#9-fitur-web-dashboard)
10. [Pertanyaan Umum (Client FAQ)](#10-pertanyaan-umum-client-faq)

---

# 1. GAMBARAN UMUM SISTEM

Tanahara Biomat adalah sistem **IoT Smart Farming** yang memonitor kondisi tanah, suhu, kelembaban udara, dan pH air, serta secara otomatis mengendalikan irigasi (pompa air) berdasarkan data sensor **real-time**.

## Diagram Sistem

```
┌─────────────────────────────────────────────────────────────┐
│                        LAPANGAN                              │
│  ┌──────────┐  ┌──────────┐  ┌──────────┐  ┌──────────┐    │
│  │ YL-69    │  │ DHT-22   │  │ PH-4502C │  │ Relay    │    │
│  │ (Tanah)  │  │ (Udara)  │  │ (Air)    │  │ 5V       │    │
│  └────┬─────┘  └────┬─────┘  └────┬─────┘  └────┬─────┘    │
│       │             │             │             │          │
│       └──────┬──────┴──────┬──────┘             │          │
│              │             │                    │          │
│         ┌────▼─────────────▼────┐          ┌────▼────┐     │
│         │      ESP-32          │          │ Water   │     │
│         │   (Otak Sistem)      │─────────►│ Pump    │     │
│         └──────────┬───────────┘          │ DC      │     │
│                    │                      └─────────┘     │
└────────────────────┼───────────────────────────────────────┘
                     │ WiFi (HTTPS)
                     ▼
┌──────────────────────────────────────────────────────────────┐
│                       SERVER                                  │
│  https://tanahara.my.id                                       │
│  ┌──────────┐    ┌──────────┐    ┌───────────────────┐       │
│  │ Database │◄──►│ API v1   │◄──►│ Web Dashboard     │       │
│  │ MySQL    │    │ index.php│    │ (dashboard.php)    │       │
│  └──────────┘    └──────────┘    └───────────────────┘       │
└──────────────────────────────────────────────────────────────┘
```

## Komponen Utama

| Komponen | Fungsi |
|---|---|
| **ESP32** | Mikrokontroler utama, membaca sensor, kontrol relay, komunikasi WiFi/HTTPS ke server |
| **YL-69** | Sensor kelembaban tanah (resistif) — output 0-4095 analog |
| **DHT-22** | Sensor suhu & kelembaban udara — digital single-bus protocol |
| **PH-4502C + Probe BNC** | Sensor pH air — output analog 0-5V (di-divert ke 0-3.3V untuk ESP32) |
| **Relay 5V 1 Channel** | Aktif LOW — pensaklar pompa air |
| **Water Pump DC 2.5-6V** | Pompa air irigasi |
| **Baterai 9V Rechargeable (Type-C)** | Sumber daya portabel |

---

# 2. ARSITEKTUR HARDWARE

## Pin Mapping ESP32

| Pin ESP32 | Terhubung ke | Keterangan |
|---|---|---|
| GPIO34 | PH-4502C (PO/analog out) | ADC input pH |
| GPIO35 | YL-69 (AO) | ADC input kelembaban tanah |
| GPIO27 | DHT-22 (DATA) | Digital input DHT |
| GPIO26 | Relay 5V (IN) | Output kontrol relay (Aktif LOW) |
| 3.3V | DHT-22 VCC | Catu daya DHT |
| 5V/VIN | Relay VCC, PH-4502C VCC | Catu daya 5V |
| GND | Semua sensor & relay | Ground bersama |

## Pin Relay Aktif LOW

Relay menggunakan logika **Aktif LOW**:
- `digitalWrite(PIN_RELAY, LOW)` → Relay ON (pompa menyala)
- `digitalWrite(PIN_RELAY, HIGH)` → Relay OFF (pompa mati)

## Catu Daya

> **⚠️ KRITIS**: Sistem menggunakan baterai 9V Li-ion rechargeable (type-C) sebagai sumber daya utama. Contoh: DAWEIKALA D-9V 6800mAh (klaim) — meskipun klaim kapasitas besar, baterai ini memiliki **PCM (Protection Circuit Module)** internal yang memutus output otomatis jika arus melebihi ~400-500mA. Selain itu, regulator boost internal (3.7V→9V) juga memiliki batas arus output. Water pump DC menarik 500mA-1A saat startup, sehingga PCM akan **cutoff** dan ESP32 mati total tiap kali pompa menyala. Baterai 9V hanya cocok untuk alat konsumsi rendah (<300mA) seperti multimeter, mikrofon wireless — **tidak cocok** untuk sistem dengan pump DC. **Klaim 6800mAh** adalah kapasitas di level cell 3.7V (setara ~400-600mAh di 9V), tidak cukup untuk operasi pump 24/7.

Detail konsumsi daya:

| Komponen | Tegangan | Arus (rata-rata) |
|---|---|---|
| ESP32 (aktif, WiFi) | 3.3V (regulasi internal dari 9V) | ~200mA |
| DHT-22 | 3.3V | ~1mA |
| YL-69 | 3.3V | ~5mA |
| PH-4502C | 5V (dari VIN ESP32) | ~10mA |
| Relay 5V | 5V (dari VIN ESP32) | ~70mA (coil) |
| Water Pump | 2.5-6V | 200mA-1A (tergantung beban) |

## Regulasi Tegangan ESP32

Board ESP32 memiliki regulator internal yang mengubah tegangan input (VIN) menjadi 3.3V. Input VIN yang aman:
- **Minimum**: 4.5V (agar regulator 3.3V stabil)
- **Maksimum**: 12V (batas regulator AMS1117)
- **Dari baterai 9V**: 9V → regulator step-down internal → 3.3V dan 5V

Namun regulator onboard **tidak didesain untuk supply arus tinggi ke relay+pump secara simultan**. Ini adalah keterbatasan hardware.

---

# 3. RISIKO HARDWARE & REKOMENDASI

## 3.1 Risiko Teridentifikasi

### R1 — Power Tidak Stabil Saat Pump Start / PCM Cutoff
**Gejala**: ESP32 crash (`LoadProhibitedI`) atau **mati total tanpa reset** saat relay ON.
**Penyebab 1 (crash)**: Motor pump menarik arus startup tinggi (sampai 1A) → tegangan VIN ESP32 drop → memory ESP32 corrupt.
**Penyebab 2 (mati total)**: Baterai 9V Li-ion memiliki **PCM (Protection Circuit Module)** yang memutus output jika arus >500mA. Saat pump start, arus >500mA → PCM cutoff → ESP32 kehilangan daya total → restart siklus penuh.
**Frekuensi**: Setiap kali pump ON dengan baterai 9V Li-ion rechargeable (DAWEIKALA D-9V, dll). Tidak bisa dihindari dengan software — **wajib ganti power bank 5V/2A**.

### R2 — Relay 5V Tidak Aktual ON
**Gejala**: Relay tidak "klik" meskipun ESP32 sudah set pin LOW.
**Penyebab**: Tegangan VIN drop di bawah 4.5V saat pump menyala → regulator 5V internal tidak bisa supply 5V yang cukup untuk coil relay.
**Dampak**: Pompa tidak menyala meskipun sistem menganggapnya ON.

### R3 — DHT-22 Gagal Baca (DHT Fail)
**Gejala**: Serial monitor menampilkan `[DHT] Fail #1, #2, ...` berturut-turut.
**Penyebab**: Noise elektrik dari motor pump mengganggu timing protokol single-bus DHT saat pump menyala.
**Penanganan**: Firmware auto-reinit setelah 10x gagal (`dht.begin()`). Biasanya pulih sendiri setelah beberapa siklus.

### R4 — Pump Mendapat Tegangan Berlebih
**Risiko**: Water pump DC 2.5-6V diberi tegangan 9V langsung dari baterai.
**Dampak**: Pump overheat, umur pendek, bahkan rusak permanen dalam beberapa jam.

### R5 — Baterai 9V Cepat Habis + PCM Cutoff
Baterai 9V Li-ion (DAWEIKALA D-9V 6800mAh dkk.) tidak didesain untuk arus >500mA.
- **Klaim 6800mAh**: Kapasitas di level cell 3.7V. Di output 9V, kapasitas riil ~400-600mAh.
- Arus pump startup: **>500mA → PCM cutoff**, baterai mati total.
- Arus pump running: ~300-500mA → batas maks PCM & regulator boost internal.
- Tanpa pump (idle, ESP32 saja): ~200mA → tahan ±2-3 jam.
- **Dengan pump aktif**: Tidak dapat berfungsi sama sekali — PCM cutoff tiap pump start.
- **Baterai ini cocok untuk**: Multimeter, gitar elektrik, mikrofon wireless (arus <100mA kontinyu).

> **Kesimpulan**: Baterai 9V rechargeable **tidak layak** untuk sistem dengan pump DC. Produk ini membutuhkan power bank 5V/2A minimal (power bank HP standar, output USB, tanpa proteksi overcurrent yang memutus).

### R6 — ESP32 Restart Loop Akibat Baterai 9V Li-ion
**Gejala**: ESP32 restart terus-menerus tiap kali pompa ON. Serial monitor menunjukkan boot log berulang (rst:0x1 POWERON_RESET).
**Penyebab**: PCM baterai cutoff → ESP32 mati → PCM pulih → ESP32 boot → pump ON → PCM cutoff lagi → loop tak terbatas.
**Dampak**: ESP32 tidak pernah stabil, data sensor tidak pernah terkirim, pompa ON/OFF cepat dalam hitungan detik.
**Solusi**: **Satu-satunya**: ganti power bank 5V/2A. Tidak ada solusi software.

## 3.2 Rekomendasi Hardware (Prioritas)

| Prioritas | Rekomendasi | Mengatasi Risiko |
|---|---|---|---|
| **🔴 KRITIS** | **Ganti baterai 9V Li-ion dengan Power Bank 5V/2A** (power bank HP standar, output USB 5V) | R1, R2, R5, R6 — PCM cutoff tidak akan terjadi |
| **🟢 WAJIB** | Tambah **Kapasitor Elektrolit 1000µF / 25V** di VCC ESP32 (antara VIN dan GND) | R1 (redaman spike startup pump) |
| **🟢 WAJIB** | Pump harus disupply dari **output Power Bank 5V** (bukan dari regulator ESP32) | R4, R1 |
| **🟡 SARAN** | Regulator **LM2596 Step-Down** untuk pisahkan supply pump dari ESP32 | R1, R2 |
| **🟡 SARAN** | Gunakan **MOSFET IRF520** sebagai driver relay/modul relay optocoupler | R2 |
| **🔵 BAIK** | Tambah heatsink kecil di regulator ESP32 jika dipakai outdoor | R1 (regulator overheat) |

## 3.3 Skema Power yang Direkomendasikan

```
Power Bank 5V/2A
    │
    ├────► ESP32 (VIN pin)  ──► ESP32 3.3V internal
    │      (Parallel kapasitor 1000µF ke GND)
    │
    ├────► Relay 5V (VCC)   ──► Pump 5V (via Relay NO/COM)
    │
    └────► PH-4502C (VCC)
           DHT-22 lewat 3.3V dari ESP32 (aman)
```

## 3.4 Status Keamanan Kode

| Aspek | Status | Keterangan |
|---|---|---|
| **Watchdog Timer** | ✅ Aman | 10 detik timeout, reset sebelum HTTP |
| **HTTP Timeout** | ✅ Aman | Dibatasi 8 detik per request |
| **Safety Pump OFF** | ✅ Aman | Pump mati jika server tidak terjangkau >60 detik |
| **Stabilisasi Pump** | ✅ Aman | 3 detik async, loop skip sensor |
| **Histeresis Moisture** | ✅ Aman | 40% ON, 50% OFF — cegah relay cepat rusak |
| **pH Anti-Noise** | ✅ Aman | Skip baca pH saat pump ON |
| **Boot Wait** | ✅ Aman | Pump tidak bisa ON di cycle pertama |
| **Brownout Detector** | ✅ Aman (disabled) | Sengaja dimatikan agar tidak restart |
| **Power Supply** | ⚠️ **Bermasalah** | Baterai 9V tidak cukup untuk pump. Wajib ganti power bank |

---

# 4. SENSOR & CARA PEMBACAAN

## 4.1 YL-69 — Kelembaban Tanah

| Aspek | Detail |
|---|---|
| **Pin ESP32** | GPIO35 (ADC 12-bit) |
| **Range Raw** | 0 - 4095 |
| **DRY (kering udara)** | 4095 |
| **WET (basah air)** | 1200 |
| **Rumus konversi** | `map(raw, 4095, 1200, 0, 100)` lalu `constrain(0, 100)` |
| **Satuan output** | Persentase (%) |
| **Filter firmware** | 20 sampel, sorting, buang 4 teratas & 4 terbawah, rata-rata 12 tengah |
| **0%** | Benar-benar kering (udara) |
| **100%** | Benar-benar basah (terendam air) |

### Threshold Dashboard

| Range | Status |
|---|---|
| < 20% | 🟥 Kritis Kering |
| 20% - 40% | 🟧 Kering |
| 40% - 70% | 🟩 Optimal |
| 70% - 85% | 🟦 Basah |
| > 85% | 🟪 Kritis Basah |

### Interpretasi untuk Pengguna

> **Nilai persentase**: Makin besar angkanya → makin basah tanahnya.
> Jika nilai 0-20%: tanah sangat kering, pompa akan nyala.
> Jika 40-70%: kondisi ideal, pompa mati.
> Jika >85%: tanah terlalu basah (overwatering).

## 4.2 DHT-22 — Suhu & Kelembaban Udara

| Aspek | Detail |
|---|---|
| **Pin ESP32** | GPIO27 |
| **Library** | Adafruit DHT sensor library |
| **Suhu** | `dht.readTemperature()` — Celsius |
| **Humidity** | `dht.readHumidity()` — % RH |
| **Akurasi suhu** | ±0.5°C |
| **Akurasi humidity** | ±2% RH |
| **Range suhu** | -40°C s/d 80°C |
| **Range humidity** | 0% s/d 100% |

### Error Handling

Jika `isnan(temp)` atau `isnan(hum)`:
- Increment `dhtFails`
- Set temp=0, hum=0
- Jika 10x gagal berturut → `dht.begin()` (re-init sensor)

**⚠️ DHT Fail sering terjadi saat pompa baru menyala** karena noise elektrik dari motor pump. Normal, DHT akan pulih dalam beberapa siklus.

### Threshold Dashboard (Suhu)

| Range | Status |
|---|---|
| < 20°C | 🟦 Dingin |
| 20°C - 25°C | 🟩 Optimal |
| 25°C - 40°C | 🟨 Normal Fermentasi |
| 40°C - 50°C | 🟧 Termofilik |
| > 50°C | 🟥 Kritis Panas |

## 4.3 PH-4502C — pH Air (dengan Probe BNC)

| Aspek | Detail |
|---|---|
| **Pin ESP32** | GPIO34 (ADC 12-bit) |
| **Range Raw** | 0 - 4095 |
| **Konversi voltase** | `avg_adc * (3.3 / 4095.0)` |
| **Filter firmware** | 20 sampel @ 10ms, sorting, trim 4, rata-rata 12 tengah |
| **Rumus pH** | `pH = (slope * voltage) + intercept` |
| **Kalibrasi 2-titik** | Buffer pH 7.0 dan pH 4.0 |
| **Slope** | `(7.0 - 4.0) / (V7 - V4)` |
| **Intercept** | `7.0 - (slope * V7)` |
| **Konstrain** | 0.0 - 14.0 |
| **Proteksi noise pump** | Saat pump ON, return `lastGoodPh` (nilai terakhir sebelum pump nyala) |

### Nilai Kalibrasi Saat Ini (Default)

| Parameter | Nilai |
|---|---|
| volt_ph7 | 2.59 V |
| volt_ph4 | 3.30 V |
| Slope | -4.2254 |
| Intercept | 17.9437 |

> **Catatan**: Kalibrasi dapat dilakukan ulang dari Vendor Panel → endpoint `/calibrations/ph/`. Setelah kalibrasi, nilai `offset` dan `skala` baru disimpan di database.

### Threshold Dashboard

| Range | Status | Bahaya untuk Tanaman |
|---|---|---|
| < 5.0 | 🟥 Sangat Asam | Toksik, akar rusak |
| 5.0 - 6.0 | 🟧 Asam | Kurang optimal |
| 6.0 - 7.5 | 🟩 Netral | **Aman untuk irigasi** |
| 7.5 - 8.5 | 🟧 Basa | Kurang optimal |
| > 8.5 | 🟥 Sangat Basa | Toksik |

---

# 5. LOGIKA KONTROL POMPA (3 LAYER)

Sistem memiliki **3 layer kontrol** yang bekerja secara independen namun saling melengkapi. Layer dengan prioritas tertinggi adalah yang paling dekat dengan hardware (ESP32 firmware).

## Layer 1: ESP32 Firmware (Local Automation)

**Prioritas**: Tertinggi (final authority)
**Siklus**: Setiap 5 detik
**Ketergantungan**: Tidak perlu WiFi/server

### Fungsi: `autoPompa(moist)`

```
autoPompa(moist):
  ── CEK OFF ──
  JIKA pump ON DAN moist >= 50%:
      → Matikan pump
      → Reset semua counter
      → KELUAR

  ── CEK ON ──
  JIKA pump OFF DAN moist < 40%:
      → dryCount++ 
      → Serial.log("Kering #N/3")
      → JIKA dryCount >= 3:
          → pumpAuto = true
          → Hidupkan pump
          → Serial.log("POMPA ON 3x kering berturut")
      → KELUAR

  ── RESET COUNTER ──
  JIKA pump OFF DAN dryCount > 0 DAN moist >= 40%:
      → dryCount = 0 (basah, reset)
```

### Flowchart Lokal

```
        ┌─────────────────────┐
        │  Start Cycle (5s)   │
        └─────────┬───────────┘
                  ▼
        ┌─────────────────────┐
        │  Read YL-69         │
        │  moist = %          │
        └─────────┬───────────┘
                  ▼
        ┌─────────────────────┐
        │  pumpIsOn?          │
        └─────────┬───────────┘
             YES  │  NO
             ▼    ▼
     ┌──────────┐  ┌──────────────────┐
     │moist≥50%?│  │ moist < 40%?     │
     └──┬────┬──┘  └──┬───────┬───────┘
    YES │    │ NO   YES│      NO│
       ▼    │      ┌──▼──┐   ┌──▼────────┐
  ┌────────┐│      │dry  │   │ dryCount>0?│
  │ OFF    ││      │Count│   └──┬────┬────┘
  │ Pump   ││      │ ++  │   YES│    │NO
  └────────┘│      └──┬──┘      ▼    │
            │     ┌───▼───┐  ┌──────┐ │
            │     │count  │  │reset │ │
            │     │>= 3?  │  │to 0  │ │
            │     └──┬──┬─┘  └──────┘ │
            │    YES │  │NO           │
            │     ┌──▼┐ │             │
            │     │ON │ │             │
            │     │Pump│ │            │
            │     └────┘ │            │
            ▼            ▼            ▼
         (selesai)   (selesai)    (selesai)
```

## Layer 2: Web Dashboard (Browser Automation)

**Prioritas**: Menengah
**Siklus**: Setiap 5 detik (smart polling)
**Ketergantungan**: Browser harus terbuka

### Fungsi: `evaluateAutomation()`

```
evaluateAutomation():
  ── Cek pH ──
  JIKA pH < 6.0 ATAU pH > 7.5:
      → Tampilkan alert "pH tidak aman"
      → JIKA pump ON → KIRIM perintah OFF ke server
      → BERHENTI (jangan siram)

  ── Cek Kelembaban ──  
  BACA 3 data kelembaban terakhir → rata-rata

  JIKA rata-rata < 40% (KERING) selama 3x polling (15 detik):
      → KIRIM perintah ON ke server (POST /actuators/pump/state)
      → Hitung +1 penyiraman hari ini (localStorage)
      
  JIKA rata-rata >= 70% (BASAH):
      → KIRIM perintah OFF ke server

  ── Histeresis ──
  ON di 40%, OFF di 70% → mencegah relay ON/OFF berulang
```

### Perbedaan Layer 1 vs Layer 2

| Aspek | Layer 1 (ESP32) | Layer 2 (Dashboard) |
|---|---|---|
| **ON threshold** | 40% (3x kering) | 40% (3x polling, +pH aman) |
| **OFF threshold** | 50% | 70% |
| **Kecepatan reaksi** | Langsung (5 detik) | ~5-10 detik (via server) |
| **Tanpa WiFi** | ✅ Tetap jalan | ❌ Tidak bisa |
| **Cek pH** | ❌ Tidak | ✅ Ya (pengaman) |
| **Hitungan penyiraman** | ❌ Tidak | ✅ Ya (localStorage) |

## Layer 3: Server / Vendor Manual Control

**Prioritas**: Terendah (dapat di-override oleh Layer 1)
**Akses**: Via Web Dashboard atau API langsung

### Endpoint

```
POST /api/v1/actuators/pump/state
  Body: { pump_state: 1, durasi_detik: 0 }
  
POST /api/v1/actuators/relay/state  
  Body: { relay_1: 1 }
```

### Catatan

Server hanya menyimpan state di database dan **tidak langsung mengontrol relay**. ESP32 membaca state ini setiap siklus via `cekPompa()` dan diteruskan ke `autoPompa()` sebagai informasi (tidak langsung dieksekusi — firmware adalah final authority).

## Mekanisme Start Pump

Ketika pump akan ON:
1. `digitalWrite(PIN_RELAY, LOW)` → relay aktif LOW, pump mulai
2. `pumpStabilizeUntil = millis() + 3000` → waktu stabilisasi 3 detik
3. `pumpJustStarted = true` → flag stabilisasi aktif
4. Selama 3 detik:
   - Loop tetap berjalan (watchdog direset tiap iterasi)
   - Semua sensor reading dan autoPompa dilewati (return)
   - pH tidak dibaca (skip otomatis via `bacaPH()`)

## Mekanisme Stop Pump

Pump dapat berhenti melalui 4 mekanisme:

| Mekanisme | Sumber | Waktu reaksi |
|---|---|---|
| **Timer Auto-Off** | ESP32 (`cekAutoOff()`) | Sesuai `durasi_detik` dari server |
| **Auto Moisture OFF** | ESP32 (`autoPompa()`) | Saat moist >= 50% |
| **Dashboard OFF** | Dashboard JS | Saat moist >= 70% atau pH tidak aman |
| **Safety Timeout** | ESP32 | Server tidak terjangkau >60 detik |

---

# 6. FITUR KEAMANAN

## 6.1 Firmware ESP32

| Fitur | Lokasi | Detail |
|---|---|---|
| **Watchdog Timer** | `loop()` | Reset hardware jika loop hang >10 detik. Di-reset tiap iterasi loop + sebelum HTTP call |
| **HTTP Timeout** | `kirimSensor()`, `cekPompa()` | 8 detik per request (jika server lambat, tidak akan blocking >8 detik) |
| **Safety Pump OFF** | `loop()` (akhir) | Jika `millis() - lastServerOK > 60000ms` dan pump ON → force OFF. Mencegah pump menyala terus jika server hilang |
| **Histeresis Moisture** | `autoPompa()` | OFF di 50%, ON butuh 3x kering <40%. Cegah relay ON/OFF berulang dalam waktu singkat (relay rusak) |
| **Stabilisasi Pump** | `setPompa()` + `loop()` | 3 detik setelah pump ON, semua sensor dan autoPompa dilewati. Anti-noise |
| **pH Skip Saat Pump ON** | `bacaPH()` | Return `lastGoodPh` (nilai sebelum pump nyala). Pump DC cause voltage drop yang bikin pembacaan pH tidak akurat |
| **Boot Wait** | `setPompa()` | `if (nyala && cycle < 1) return;` — pump tidak bisa ON di siklus pertama. Biar sensor dan WiFi stabil dulu |
| **Brownout Detector OFF** | `setup()` | `WRITE_PERI_REG(RTC_CNTL_BROWN_OUT_REG, 0)` — dimatikan agar tidak restart tiap kali pump start (yang menyebabkan voltage drop) |
| **DHT Auto Reinit** | `loop()` | 10x gagal → `dht.begin()` + delay 2 detik. Recovery otomatis |
| **WiFi Auto Reconnect** | `loop()` | Jika WiFi putus, reconnect (3 detik delay). Auto pump tetap jalan lokal |
| **Local Autonomy** | `autoPompa()` | ESP32 tetap kontrol pump berdasarkan sensor walau WiFi/server mati total |

## 6.2 Backend Server

| Fitur | Detail |
|---|---|
| **Login Rate Limiting** | 5x gagal → lockout 5 menit |
| **CSRF Token** | Setiap request state-modifying wajib `X-CSRF-Token` |
| **Session Security** | HttpOnly, Secure, SameSite=Lax; regenerate session ID tiap login |
| **Security Headers** | X-Frame-Options, X-Content-Type-Options, Referrer-Policy, Permissions-Policy |
| **Input Validation** | Device code regex (`DEV-ATIN-001` format), numeric bounds, string lengths, enum whitelist (warna, fase, status) |
| **Photo Upload** | Max 2MB, JPG/PNG/WEBP only, random filename, non-webroot |
| **Duplicate Prevention** | Username/email unique; duplicate sensor attach blocked; duplicate buffer save blocked |
| **Protected Files** | `.htaccess` block direct access to `/config`, `/.git`, `/docs`, `/arduino`, `*.sql`, `*.env` |

## 6.3 Web Dashboard

| Fitur | Detail |
|---|---|
| **pH Safety Gate** | Jika pH < 6.0 atau > 7.5, dashboard auto-block irigasi (alert "JANGAN SIRAM") |
| **Concurrent Request Guard** | `isFetching` flag — cegah double API call |
| **Smart Polling** | Berhenti polling jika tab browser tidak aktif (pakai `document.hidden`) |

---

# 7. ALUR DATA & KOMUNIKASI API

## Siklus 5 Detik ESP32

```
┌──────────────────────────────────────────────────┐
│                  LOOP (5 detik)                    │
│                                                    │
│  1. esp_task_wdt_reset()    ← watchdog reset      │
│  2. cekAutoOff()            ← cek timer pump      │
│  3. Jika pumpJustStarted:   ← stabilisasi 3 detik  │
│       Jika belum stabil → return (skip cycle)      │
│                                                    │
│  4. Cek WiFi (reconnect jika putus)                │
│  5. Baca YL-69 (moisture %)                       │
│  6. Baca DHT-22 (temp, hum)                       │
│  7. Baca PH-4502C (pH value)                      │
│                                                    │
│  8. JIKA WiFi OK:                                  │
│       esp_task_wdt_reset()                         │
│       kirimSensor()  → POST /sensors/readings     │
│       esp_task_wdt_reset()                         │
│       cekPompa()     → GET /devices/{kode}/status  │
│                                                    │
│  9. autoPompa(moist)  ← final authority pump       │
│                                                    │
│ 10. Safety check: server timeout >60s? → OFF pump │
│                                                    │
│ 11. Kembali ke langkah 1 (tunggu 5 detik)          │
└──────────────────────────────────────────────────┘
```

## Format Data HTTPS

### POST /sensors/readings

```json
{
  "kode_perangkat": "DEV-ATIN-001",
  "sensors": [
    { "kode_sensor": "YL69",       "nilai_olah": 73, "nilai_raw": 1969 },
    { "kode_sensor": "DHT22",      "nilai_olah": 28.6 },
    { "kode_sensor": "DHT22_HUM",  "nilai_olah": 59.9 },
    { "kode_sensor": "PH4502C",    "nilai_olah": 6.97 }
  ]
}
```

Response: `201 Created`

### GET /devices/{kode}/status

Response:
```json
{
  "berhasil": true,
  "data": {
    "device": { "nama": "...", "status": "online" },
    "telemetri": { "wifi_dbm": -64 },
    "actuator": {
      "pump_state": 1,
      "relay_1": 1,
      "pump_durasi_detik": 0
    }
  }
}
```

### POST /actuators/pump/state (dari Dashboard)

```json
{
  "kode_perangkat": "DEV-ATIN-001",
  "pump_state": 1,
  "durasi_detik": 0
}
```

> `durasi_detik = 0` artinya mode kontinyu (pump ON sampai ada perintah OFF atau auto-condition terpenuhi).

---

# 8. PERILAKU SISTEM DALAM BERBAGAI SKENARIO

## Skenario A: Tanah Kering → Pompa ON

### Kondisi: YL-69 membaca 13% (kering)

| Waktu | Kejadian | Serial Monitor |
|---|---|---|
| T+0s | Cycle 1: moist=13% < 40% → dryCount=1 | `[AUTO] Kering #1/3` |
| T+5s | Cycle 2: moist=13% → dryCount=2 | `[AUTO] Kering #2/3` |
| T+10s | Cycle 3: moist=13% → dryCount=3 → **PUMP ON** | `[AUTO] >>> POMPA ON (3x kering berturut)` |
| T+10s | Stabilisasi 3 detik (skip sensor) | `[POMPA] Stabilisasi daya 3 detik...` |
| T+13s | Stabilisasi selesai, pompa jalan kontinyu | `pumpIsOn = true` |
| T+15s | Cycle lanjut: baca sensor (tapi pH skip karena pump ON) | Normal cycle |

**Mengapa ada delay 15 detik?** Ini disengaja — untuk memastikan tanah benar-benar kering (bukan noise sensor). Fitur, bukan bug.

## Skenario B: Tanah Basah → Pompa OFF

### Kondisi: YL-69 membaca 52% (basah), pump ON

| Waktu | Kejadian |
|---|---|
| T+0s | autoPompa: moist=52% >= 50% → **PUMP OFF** |
| T+0s | Counter reset, pumpAuto=false |
| Serial: `[AUTO] >>> POMPA OFF (basah >=50%)` |

## Skenario C: Perpindahan Basah → Kering

### Kondisi: Tanah basah (55%) lalu mengering (13%)

| Waktu | Kejadian |
|---|---|
| T+0s | moist=55% → tidak masuk kondisi ON (≥40%), tidak OFF (pump sudah OFF) |
| T+5s | moist=30% → dryCount=1 |
| T+10s | moist=25% → dryCount=2 |
| T+15s | moist=13% → dryCount=3 → **PUMP ON** |

Total delay dari basah ke pumping: ~15-20 detik (tergantung pembacaan sensor).

**⚠️ Di awal booting**, ada delay tambahan: siklus pertama pump tidak bisa ON (boot wait). Cycle 1 tidak dihitung dryCount.

## Skenario D: WiFi Putus

### Kondisi: Server tidak terjangkau

| Waktu | Kejadian |
|---|---|
| T+0s | WiFi.putus → reconnect (3 detik) → gagal |
| Serial: `[WiFi] Masih terputus, auto pump tetap jalan` |
| T+5s | **autoPompa tetap berjalan** (baca sensor lokal, kontrol relay lokal) |
| T+60s | Safety timeout: jika pump ON → **force OFF** |
| Serial: `[SAFETY] Server timeout — pompa OFF` |

**Penting**: Safety timeout 60 detik mencegah pump menyala terus jika ESP32 kehilangan koneksi server selamanya. Jika pump harus tetap jalan walau tanpa server, nilai `SAFETY_TIMEOUT` dapat ditingkatkan di kode.

## Skenario E: Sensor YL-69 Rusak / Kabel Lepas

### Kondisi: YL-69 membaca 0 atau 4095 terus

| Situasi | Pembacaan | Efek |
|---|---|---|
| Kabel putus (open) | 4095 (kering) | Sistem anggap kering → pompa ON. Safety timeout akan matikan setelah 60 detik jika server tidak update |
| Short ke GND | 0 (basah) | Sistem anggap basah → pompa OFF terus |

**Tidak ada proteksi** untuk sensor rusak selain safety timeout. Disarankan maintenance rutin.

## Skenario F: pH Tidak Aman (Asam/Basa)

### Kondisi: pH < 6.0 atau > 7.5

- **ESP32 tetap mengirim data pH ke server**
- **autoPompa ESP32 tetap jalan** (tidak cek pH)
- **Dashboard menampilkan alert "pH Tidak Aman"**
- **Dashboard auto-irigasi tidak akan mengirim perintah ON** (pH safety gate)
- Jika pump sedang ON dan pH menjadi tidak aman, dashboard akan kirim perintah OFF

## Skenario G: Baterai Lemah

### Kondisi: Tegangan baterai turun

- ESP32 mungkin restart / crash dengan `LoadProhibitedI` (lihat bagian risiko hardware)
- Relay mungkin tidak aktif (tegangan <4.5V untuk coil relay 5V)
- DHT-22 gagal baca (voltage drop)
- **Solusi**: Ganti power bank 5V/2A (lihat rekomendasi hardware)

## Skenario H: Server Down / Maintenance

### Kondisi: API tidak bisa diakses

| Dampak | Ya/Tidak |
|---|---|
| ESP32 baca sensor? | ✅ Ya (lokal) |
| ESP32 kontrol pump? | ✅ Ya (via autoPompa) |
| Dashboard lihat data? | ❌ Tidak (data tidak masuk) |
| Dashboard kontrol pump? | ❌ Tidak (API down) |
| Data hilang? | ❌ Tidak (data akan masuk saat server kembali) |

**Tidak ada buffering data lokal** di ESP32. Data yang tidak terkirim saat server down akan hilang. Namun pump tetap berfungsi normal karena kontrol lokal tetap jalan.

## Skenario I: Pompa Menyala Terus Menerus (tidak mati)

### Kemungkinan penyebab:

| Penyebab | Penjelasan | Solusi |
|---|---|---|
| **durasi_detik=0** | Mode kontinyu — pump ON sampai ada perintah OFF | Dashboard akan kirim OFF saat moist >= 70% |
| **Sensor YL-69 macet di nilai kering** | Sensor rusak atau kabel lepas | Cek koneksi sensor |
| **Safety timeout non-aktif** | Timer 60 detik override? | Jika memang ingin pump ON terus tanpa batas, set `SAFETY_TIMEOUT` lebih besar |
| **Loop crash** | Jika watchdog reset berulang | Cek power supply |

---

# 9. FITUR WEB DASHBOARD

Dashboard diakses via `https://tanahara.my.id/dashboard.php`

## Tab 1: Dashboard Sensor

### Komponen Visual

| Komponen | Deskripsi |
|---|---|
| **Toggle System ON/OFF** | Master switch — mati: semua polling & automasi berhenti |
| **Alert Panel** | Status automasi, peringatan pH, kondisi tanah |
| **pH Alert** | Peringatan visual terpisah jika pH tidak aman untuk irigasi |
| **Card YL-69** | Progress bar kelembaban tanah + status teks |
| **Card DHT-22** | Suhu + kelembaban udara |
| **Card PH-4502C** | Nilai pH dengan indikator warna |
| **Stats Row** | 4 card: jumlah penyiraman hari ini, kualitas WiFi, humidity udara, pH stat |
| **Chart Kelembaban** | Line chart 24 jam (Chart.js) |
| **Chart pH** | Line chart 24 jam (Chart.js) |
| **Sidebar** | Info device (kode, firmware, status, last online), nilai sensor, status Blynk |

### Smart Polling

- Interval: 5 detik
- Otomatis pause saat tab browser tidak aktif (`visibilitychange` event)
- Flag `isFetching` mencegah double request

## Tab 2: Pertumbuhan Tanaman

| Komponen | Deskripsi |
|---|---|
| **Summary Cards (4)** | Tinggi (cm), jumlah daun, warna daun (dengan dot), fase pertumbuhan |
| **Form Input** | Date, day number, tinggi, daun, warna (5 opsi), fase (4 opsi), notes |
| **Chart Pertumbuhan** | Dual-axis: tinggi tanaman + jumlah daun per hari |
| **Tabel Log** | DataTable dengan pagination, search, sorting |

### Opsi Warna Daun

Hijau Muda, Hijau Tua, Hijau Kekuningan, Kuning, Coklat

### Opsi Fase Pertumbuhan

Vegetatif Awal, Vegetatif Akhir, Generatif, Panen

---

# 10. PERTANYAAN UMUM (CLIENT FAQ)

### Q: Apakah sistem bisa jalan tanpa internet?
**A**: Ya, untuk sementara. ESP32 tetap membaca sensor dan mengontrol pompa secara lokal (tanpa server). Namun data tidak masuk ke dashboard, dan safety timeout akan mematikan pompa setelah 60 detik tanpa koneksi server.

### Q: Berapa lama pump menyala?
**A**: Tidak ada batas waktu tetap. Pompa menyala kontinyu sampai tanah mencapai tingkat kelembaban optimal (≥50% menurut ESP32, atau ≥70% menurut dashboard). Waktu bervariasi tergantung seberapa kering tanah dan seberapa deras air.

### Q: Kenapa ada delay 15 detik sebelum pompa nyala?
**A**: Sistem menunggu 3 kali pembacaan kering berturut-turut (setiap 5 detik) untuk memastikan tanah benar-benar kering, bukan noise sensor sesaat.

### Q: Kenapa pH tidak terbaca saat pompa menyala?
**A**: Pompa DC menyebabkan voltage drop dan noise elektrik yang membuat pembacaan pH tidak akurat. Sistem menggunakan nilai pH terakhir sebelum pompa menyala sebagai pengganti.

### Q: Apakah relay cepat rusak?
**A**: Dilindungi oleh hysteresis (ON di 40%, OFF di 50%/70%), jadi relay tidak ON/OFF dalam waktu singkat. Juga ada stabilisasi 3 detik setelah start untuk mengurangi stress.

### Q: Berapa lama baterai bertahan?
**A**: Baterai 9V standar hanya bertahan 1-4 jam dengan pump aktif. **Sangat disarankan** menggunakan power bank 5V/2A untuk operasi 24/7.

### Q: Apakah data bisa hilang?
**A**: Jika server down, data sensor yang tidak terkirim akan hilang (ESP32 tidak memiliki penyimpanan lokal untuk buffering). Namun pump tetap berfungsi normal.

### Q: Apakah aman jika sensor YL-69 rusak?
**A**: Jika sensor rusak dan membaca 4095 (kering) terus, pompa akan menyala. Safety timeout 60 detik akan mematikan jika server tidak update. Jika membaca 0 (basah) terus, pompa tidak akan pernah menyala.

### Q: Bisakah kontrol pompa dari jarak jauh?
**A**: Bisa, melalui Web Dashboard. Namun perintah dari dashboard adalah "permintaan" — keputusan akhir tetap di ESP32 firmware (local automation).

### Q: Kenapa ESP32 sering restart / mati total saat pompa nyala?
**A**: Baterai 9V Li-ion rechargeable memiliki **PCM (protection circuit)** yang memutus output jika arus >500mA. Pompa DC menarik 500mA-1A saat start → PCM cutoff → ESP32 mati total. Setelah beberapa detik PCM pulih → ESP32 boot → pompa ON lagi → PCM cutoff lagi. Siklus berulang terus. **Solusi: ganti power bank 5V/2A** (output USB, mampu supply arus 2A kontinyu tanpa cutoff).

---

# APPENDIX: KODE REFERENSI

## Versi Firmware

| Parameter | Nilai |
|---|---|
| **Nama file** | `esp32_tanahara.ino` |
| **Version** | v1.4.1 |
| **Board** | ESP32 Dev Module |
| **IDE** | Arduino IDE / PlatformIO |

## Konfigurasi Awal (Wajib Set)

```cpp
const char* WIFI_SSID      = "...";      // Nama WiFi
const char* WIFI_PASS      = "...";      // Password WiFi
const char* KODE_PERANGKAT = "DEV-xxx";  // Kode device dari server
const char* DEVICE_TOKEN   = "xxx...";   // Token dari server
```

## Kalibrasi pH

```cpp
const float volt_ph7 = 2.59;   // ADC Voltage saat probe di pH 7.0
const float volt_ph4 = 3.30;   // ADC Voltage saat probe di pH 4.0
```

> Kedua nilai ini didapat dari proses kalibrasi 2-titik (buffer 7.0 dan 4.0). Update jika kalibrasi ulang.

## Penyusunan Kode

| Bagian | Baris | Fungsi |
|---|---|---|
| Konfigurasi | 13-18 | WiFi, API, token |
| Pin definitions | 23-27 | GPIO mapping |
| Kalibrasi pH | 34-41 | Two-point calibration |
| Auto pump constants | 44-46 | Hysteresis thresholds |
| State variables | 51-70 | System state |
| setup() | 75-122 | Inisialisasi |
| bacaPH() | 127-154 | pH reading with filtering |
| setPompa() | 159-192 | Relay control |
| cekAutoOff() | 197-208 | Timer-based auto-off |
| autoPompa() | 213-242 | **Jantung logika pompa** |
| kirimSensor() | 247-295 | HTTP POST sensor data |
| cekPompa() | 300-340 | HTTP GET server status |
| loop() | 345-409 | Main cycle |
