# 📊 Analisis Perbandingan: YL-69 vs Soil Tester (Soil Meter)
## Pengukuran Kelembaban Tanah pada Projek Tanahara

---

## 1. Pengenalan Kedua Alat

### 🔌 Sensor YL-69 (Digunakan di Projek Tanahara)
| Aspek | Detail |
|:---|:---|
| **Tipe** | Sensor resistif berbasis PCB dengan dua probe logam |
| **Output** | Analog (0–4095 pada ESP32 12-bit ADC) |
| **Tegangan Operasi** | 3.3V – 5V |
| **Harga** | Rp 5.000 – Rp 15.000 |
| **Koneksi** | Ke mikrokontroler (Arduino/ESP32) via pin AO (Analog Output) |
| **Penggunaan** | Proyek IoT, sistem irigasi otomatis, monitoring jarak jauh |

### 🧪 Soil Tester / Soil Meter (Alat Komersial)
| Aspek | Detail |
|:---|:---|
| **Tipe** | Meter analog mandiri dengan probe logam (Metal Electrode Head) |
| **Output** | Jarum penunjuk pada skala dial (1–8 untuk moisture, 3–8 untuk pH) |
| **Tegangan Operasi** | Tidak memerlukan baterai (galvanic cell) |
| **Harga** | Rp 50.000 – Rp 250.000 (tergantung merek) |
| **Koneksi** | Standalone — baca langsung di dial |
| **Penggunaan** | Pengecekan cepat manual oleh petani/tukang kebun |

---

## 2. Prinsip Kerja — Keduanya Serupa!

> [!IMPORTANT]
> Kedua alat ini pada dasarnya menggunakan **prinsip yang sama**: mengukur **konduktivitas listrik** (resistansi) antara dua probe logam yang ditancapkan ke tanah.

```mermaid
graph LR
    A["Probe ditancapkan ke tanah"] --> B["Arus listrik mengalir antar probe"]
    B --> C{"Air dalam tanah?"}
    C -->|Banyak air| D["Resistansi RENDAH → Kelembaban TINGGI"]
    C -->|Sedikit air| E["Resistansi TINGGI → Kelembaban RENDAH"]
```

**Perbedaan utama:**
- **YL-69**: Menggunakan sumber tegangan dari mikrokontroler, hasilnya berupa nilai ADC digital (0–4095)
- **Soil Tester**: Menggunakan prinsip sel galvanik (seperti baterai kecil yang dihasilkan oleh reaksi elektrokimia tanah), jarum bergerak tanpa baterai

---

## 3. Analisis Kode Tanahara — Bagaimana YL-69 Membaca Data

Berikut adalah bagian kritis dari firmware [esp32_tanahara.ino](file:///c:/laragon/www/tanahara/arduino/esp32_tanahara/esp32_tanahara.ino):

### Konstanta Kalibrasi (Baris 40–41)
```cpp
const int YL69_DRY = 4095;  // Nilai ADC saat tanah KERING (udara)
const int YL69_WET = 1200;  // Nilai ADC saat tanah BASAH (air)
```

### Pembacaan & Konversi (Baris 397–399)
```cpp
int rawMoist = analogRead(PIN_YL69);
float moist = constrain(map(rawMoist, YL69_DRY, YL69_WET, 0, 100), 0, 100);
Serial.printf("[YL69] Raw=%d Moist=%.0f%%\n", rawMoist, moist);
```

> [!WARNING]
> ### Masalah Utama: **Kalibrasi yang Terlalu Sederhana**
> 
> Kode di atas menggunakan **linear mapping** sederhana dari 2 titik saja:
> - `4095` (kering/udara) → 0%
> - `1200` (basah/air murni) → 100%
> 
> Padahal hubungan antara resistansi tanah dan kelembaban **TIDAK LINEAR**! Ini adalah sumber utama perbedaan besar antara pembacaan YL-69 dan Soil Tester.

---

## 4. Kenapa Selisih Bacaannya Banyak? 🤔

Ada **6 faktor utama** yang menyebabkan selisih besar:

### Faktor 1: ⚡ Kalibrasi 2 Titik yang Tidak Akurat

```
                    Realita (kurva non-linear)
Kelembaban (%)      ╱
100 ──────────── ·····
                ╱·····
               ╱ ·····  ← SELISIH BESAR di area tengah!
              ╱  ·····
             ╱   ·····
50 ──────── ╱····╱
           ╱   ╱
          ╱   ╱    Linear mapping (kode saat ini)
         ╱   ╱
        ╱   ╱
0 ─────╱───╱─────────
      4095 1200      Nilai ADC
```

Kode saat ini mengasumsikan hubungan **garis lurus** antara ADC 4095 dan 1200, padahal kenyataannya hubungannya berupa **kurva**. Di area tengah (40–60%), selisihnya bisa **15–25%** dari nilai sebenarnya!

### Faktor 2: 🧂 Pengaruh Salinitas & Komposisi Tanah

| Faktor | Dampak pada YL-69 | Dampak pada Soil Tester |
|:---|:---|:---|
| **Garam/pupuk dalam tanah** | Sangat mempengaruhi (bacaan lebih basah dari sebenarnya) | Juga terpengaruh, tapi sedikit lebih stabil |
| **Jenis tanah (pasir vs liat)** | Bacaan sangat berbeda untuk kelembaban yang sama | Sedikit lebih konsisten |
| **Suhu tanah** | ADC berfluktuasi ±5–10% | Jarum lebih stabil |

### Faktor 3: 🔩 Korosi Probe YL-69

> [!CAUTION]
> YL-69 menggunakan probe **PCB tembaga berlapis tipis** yang sangat rentan terhadap korosi. Setelah beberapa minggu ditancapkan di tanah basah:
> - Lapisan tembaga terkelupas
> - Resistansi probe berubah drastis
> - Bacaan **drift** (bergeser) semakin jauh dari nilai asli

Soil Tester menggunakan **Metal Electrode Head** (probe logam solid) yang jauh lebih tahan korosi.

### Faktor 4: 📏 Kedalaman & Area Pengukuran

- **YL-69**: Probe pendek (~3.5cm), mengukur area **sangat kecil** di permukaan
- **Soil Tester**: Probe panjang (~20cm), mengukur **volume tanah yang jauh lebih besar** di kedalaman

Kelembaban tanah tidak merata! Permukaan bisa kering sementara bagian dalam masih basah. Ini menyebabkan bacaan berbeda jauh.

### Faktor 5: 🔌 Noise Elektrik dari ESP32

Dari analisis kode, ESP32 Tanahara menjalankan:
- WiFi (menghasilkan noise RF)
- Relay pompa (menghasilkan spike tegangan saat ON/OFF)
- Sensor pH & DHT22 (berbagi sumber daya ADC)

Semua ini **mengganggu pembacaan ADC** sensor YL-69. Meskipun kode sudah menerapkan stabilisasi pompa 3 detik (`PUMP_STABILIZE_MS = 3000`), noise WiFi tetap ada sepanjang waktu.

### Faktor 6: 🎯 Satuan & Skala yang Berbeda

- **YL-69 di Tanahara**: Menampilkan persentase 0–100% (hasil konversi linear)
- **Soil Tester**: Menggunakan skala 1–8 (WET–DRY) yang bersifat **relatif/kualitatif**

Perbandingan langsung antara kedua skala ini **tidak valid** tanpa tabel konversi yang dikalibrasi.

---

## 5. Mana yang Lebih Akurat? 🏆

### Tabel Perbandingan Lengkap

| Kriteria | YL-69 (Tanahara) | Soil Tester (Komersial) | Pemenang |
|:---|:---|:---|:---|
| **Akurasi absolut** | Rendah (±15–25% tanpa kalibrasi) | Rendah-Sedang (±10–15%) | ⚖️ **Soil Tester** |
| **Konsistensi bacaan** | Berfluktuasi (noise ADC) | Lebih stabil (mekanik) | ⚖️ **Soil Tester** |
| **Ketahanan probe** | Cepat korosi (minggu–bulan) | Tahan lama (tahun) | ⚖️ **Soil Tester** |
| **Otomasi & IoT** | ✅ Bisa otomatis & kirim data | ❌ Manual saja | ⚖️ **YL-69** |
| **Monitoring 24/7** | ✅ Real-time via dashboard | ❌ Tidak bisa | ⚖️ **YL-69** |
| **Integrasi sistem** | ✅ Trigger pompa otomatis | ❌ Tidak bisa | ⚖️ **YL-69** |
| **Biaya** | Murah (Rp 10.000) | Sedang (Rp 100.000+) | ⚖️ **YL-69** |
| **Kemudahan pakai** | Perlu programming | Tinggal tancap | ⚖️ **Soil Tester** |

### Kesimpulan Akurasi

> [!NOTE]
> **Untuk akurasi pembacaan kelembaban secara absolut**, Soil Tester analog komersial **sedikit lebih unggul** karena:
> 1. Probe logam solid yang lebih tahan korosi
> 2. Tidak terpengaruh noise elektrik
> 3. Kedalaman probe yang lebih representatif
> 
> **TETAPI**, kedua alat ini **sama-sama BUKAN alat presisi ilmiah**. Keduanya mengukur konduktivitas listrik, bukan kadar air volumetrik yang sebenarnya. Untuk pengukuran presisi, diperlukan sensor **kapasitif** (seperti sensor kelembaban tanah kapasitif v1.2/v2.0) atau metode **gravimetri** (menimbang tanah sebelum dan sesudah dikeringkan).
> 
> **Untuk proyek IoT seperti Tanahara**, YL-69 tetap merupakan pilihan yang **valid dan praktis** karena yang dibutuhkan adalah **tren** (semakin kering / semakin basah), bukan nilai absolut yang presisi.

---

## 6. Rekomendasi Perbaikan untuk Projek Tanahara 🛠️

### A. Perbaikan Software (Kode)

**1. Gunakan Multi-Point Calibration:**
```cpp
// Ganti linear mapping dengan lookup table
// Kalibrasi di 5 titik: kering, agak kering, sedang, agak basah, basah
const int CAL_POINTS = 5;
int calADC[CAL_POINTS]  = {4095, 3200, 2400, 1800, 1200};
int calPCT[CAL_POINTS]  = {0,    25,   50,   75,   100};

float bacaKelembaban(int rawADC) {
    for (int i = 0; i < CAL_POINTS - 1; i++) {
        if (rawADC <= calADC[i] && rawADC >= calADC[i+1]) {
            return map(rawADC, calADC[i], calADC[i+1], 
                       calPCT[i], calPCT[i+1]);
        }
    }
    return constrain(rawADC, 0, 100);
}
```

**2. Tambahkan Rata-Rata (Moving Average) seperti pada sensor pH:**
```cpp
// Baca 20 sampel, buang 4 teratas & 4 terbawah, rata-ratakan sisanya
float bacaYL69() {
    const int N = 20, TRIM = 4;
    int buf[N];
    for (int i = 0; i < N; i++) {
        buf[i] = analogRead(PIN_YL69);
        delay(10);
    }
    // Sort
    for (int i = 0; i < N - 1; i++)
        for (int j = i + 1; j < N; j++)
            if (buf[i] > buf[j]) { int t = buf[i]; buf[i] = buf[j]; buf[j] = t; }
    // Trimmed mean
    long sum = 0;
    for (int i = TRIM; i < N - TRIM; i++) sum += buf[i];
    return sum / (float)(N - 2 * TRIM);
}
```

### B. Perbaikan Hardware

| Perbaikan | Detail | Estimasi Biaya |
|:---|:---|:---|
| **Ganti ke sensor kapasitif** | Gunakan "Capacitive Soil Moisture Sensor v1.2" — anti korosi, lebih stabil | Rp 15.000–25.000 |
| **Tambahkan kapasitor filter** | Pasang kapasitor 100µF di pin VCC sensor untuk meredam noise | Rp 500 |
| **Pisahkan power supply** | Sensor dan relay gunakan power supply berbeda | Rp 20.000 |
| **Coating probe YL-69** | Lapisi probe dengan nail polish/epoxy (sisakan ujung) | Rp 5.000 |

### C. Perbaikan Metode Pengukuran

> [!TIP]
> **Cara Kalibrasi YL-69 yang Benar:**
> 1. Siapkan tanah yang **sama** dengan tanah di pot/lahan
> 2. Keringkan tanah sepenuhnya → catat nilai ADC → ini titik 0%
> 3. Tambahkan air sedikit demi sedikit (10ml, 20ml, 30ml, dst.)
> 4. Di setiap tahap, catat nilai ADC **dan** timbang tanah
> 5. Hitung kelembaban aktual = (berat basah - berat kering) / berat kering × 100%
> 6. Masukkan pasangan [ADC, kelembaban aktual] ke lookup table di kode

---

## 7. Perbandingan dengan Konteks Projek Tanahara

```mermaid
graph TB
    subgraph "Sistem Tanahara (IoT)"
        YL69["🔌 Sensor YL-69<br/>Pin 35 (ADC)"] --> ESP32["📡 ESP32"]
        DHT22["🌡️ DHT-22<br/>Suhu & Kelembaban Udara"] --> ESP32
        PH["🧪 PH4502C<br/>pH Tanah"] --> ESP32
        ESP32 --> RELAY["⚡ Relay Pompa<br/>Pin 26"]
        ESP32 -->|WiFi HTTPS| SERVER["☁️ tanahara.my.id"]
        SERVER --> DASHBOARD["📊 Dashboard Web"]
    end
    
    subgraph "Soil Tester (Manual)"
        PROBE["🔩 Metal Electrode"] --> DIAL["🎯 Dial Analog<br/>Skala 1-8"]
        DIAL --> MANUSIA["👤 Baca Manual"]
    end
    
    style YL69 fill:#ff6b6b,color:#fff
    style PROBE fill:#4ecdc4,color:#fff
```

### Kelebihan Utama Projek Tanahara vs Soil Tester Manual

1. **Monitoring 24/7** — Data dikirim otomatis setiap 5 detik (`CYCLE_INTERVAL = 5000`)
2. **Penyiraman Otomatis** — Pompa menyala otomatis saat 3x kering berturut-turut
3. **Safety Gate pH** — Tidak menyiram jika pH di luar range 6.0–7.5
4. **Dashboard Online** — Data historis bisa dianalisis kapan saja
5. **Multi-Sensor** — Gabungan kelembaban tanah, suhu, kelembaban udara, dan pH

> [!IMPORTANT]
> ### Kesimpulan Akhir
> 
> **Soil Tester memang sedikit lebih akurat untuk bacaan sesaat**, tetapi **tidak bisa menggantikan sistem IoT seperti Tanahara** yang memberikan monitoring kontinu, otomasi, dan data historis.
> 
> Selisih besar yang kamu alami kemungkinan besar disebabkan oleh:
> 1. **Kalibrasi linear 2-titik** yang terlalu sederhana di kode
> 2. **Korosi probe** YL-69 setelah pemakaian lama
> 3. **Kedalaman pengukuran** yang berbeda (YL-69 dangkal vs Soil Tester dalam)
> 4. **Noise elektrik** dari WiFi & relay di board ESP32
> 
> Dengan perbaikan kalibrasi dan upgrade ke sensor kapasitif, akurasi Tanahara bisa **mendekati atau bahkan melebihi** Soil Tester komersial.
