# 🌱 Dokumentasi API Tanahara v1

> Sistem monitoring tanaman cerdas berbasis IoT (ESP32).  
> Base URL: `/api/v1`  
> Swagger UI: [`/docs/swagger.html`](swagger.html)

---

## Daftar Isi

1. [Autentikasi](#1-autentikasi)
2. [Format Response](#2-format-response)
3. [Kode Status HTTP](#3-kode-status-http)
4. [Endpoint: General](#4-endpoint-general)
5. [Endpoint: Auth Vendor](#5-endpoint-auth-vendor)
6. [Endpoint: Manajemen User](#6-endpoint-manajemen-user)
7. [Endpoint: Perangkat IoT](#7-endpoint-perangkat-iot)
8. [Endpoint: Sensor](#8-endpoint-sensor)
9. [Endpoint: Aktuator](#9-endpoint-aktuator)
10. [Endpoint: Pertumbuhan Tanaman](#10-endpoint-pertumbuhan-tanaman)
11. [Endpoint: Dashboard](#11-endpoint-dashboard)
12. [Endpoint: Kalibrasi pH](#12-endpoint-kalibrasi-ph)
13. [Endpoint: Uji Efektivitas](#13-endpoint-uji-efektivitas)
14. [Mapping Komponen Fisik](#14-mapping-komponen-fisik)
15. [Validasi & Enum](#15-validasi--enum)
16. [Panduan Testing](#16-panduan-testing)

---

## 1. Autentikasi

Sistem menggunakan **2 metode autentikasi**:

| Metode | Dipakai Oleh | Cara Kerja |
|--------|-------------|------------|
| **Session Cookie** | Web user & vendor | Login → session cookie otomatis → kirim CSRF token di header `X-CSRF-TOKEN` untuk operasi tulis |
| **Bearer Token** | ESP32 / perangkat IoT | Header `Authorization: Bearer <token>` — token didapat saat register perangkat |

### Alur Login Vendor (Postman)

1. `POST /vendor/login` → dapat session cookie + CSRF token
2. `GET /vendor/me` → ambil CSRF token terbaru
3. Gunakan header `X-CSRF-TOKEN` untuk semua request POST/PATCH/DELETE
4. `POST /vendor/logout` → hapus session

### Alur Auth Perangkat (ESP32)

1. Vendor register perangkat via `POST /devices/register` → dapat **token** (hanya tampil sekali!)
2. ESP32 verifikasi token via `POST /devices/auth`
3. Kirim data dengan header `Authorization: Bearer <token>`

---

## 2. Format Response

### ✅ Sukses

```json
{
  "berhasil": true,
  "pesan": "Operasi berhasil.",
  "data": { }
}
```

### ❌ Gagal

```json
{
  "berhasil": false,
  "pesan": "Penjelasan error.",
  "error_kode": "VALIDATION_ERROR"
}
```

### 📄 Pagination

Endpoint yang mengembalikan daftar data menyertakan objek `meta`:

```json
{
  "data": {
    "items": [],
    "meta": {
      "page": 1,
      "limit": 20,
      "total": 150,
      "total_page": 8
    }
  }
}
```

---

## 3. Kode Status HTTP

| Kode | Makna | Kapan Muncul |
|------|-------|-------------|
| `200` | OK | Berhasil baca/update data |
| `201` | Created | Berhasil membuat data baru |
| `400` | Bad Request | Format JSON tidak valid |
| `401` | Unauthorized | Belum login / token tidak valid |
| `403` | Forbidden | Tidak punya hak akses / CSRF gagal |
| `404` | Not Found | Data atau endpoint tidak ditemukan |
| `409` | Conflict | Data duplikat (username/email/sensor sudah ada) |
| `422` | Validation Error | Input tidak memenuhi validasi |
| `500` | Server Error | Kesalahan internal server/database |

---

## 4. Endpoint: General

### `GET /`  — Info API

Menampilkan informasi dasar API dan daftar semua endpoint yang tersedia.

**Auth:** Tidak perlu  
**Response:** `200` — info versi, waktu server, daftar endpoint

---

### `GET /health` — Health Check

Mengecek apakah layanan API berjalan normal.

**Auth:** Tidak perlu  
**Response:** `200` — status `ok`, waktu server

---

### `GET /db/ping` — Database Ping

Memverifikasi koneksi database MySQL aktif dan responsif.

**Auth:** Tidak perlu  
**Response:** `200` — nama database, status koneksi

---

## 5. Endpoint: Auth Vendor

### `POST /vendor/login` — Login Vendor

Autentikasi vendor dengan username & password. Session cookie dan CSRF token dikembalikan.

**Auth:** Tidak perlu

**Request Body:**
```json
{
  "username": "vendor01",
  "password": "password_vendor"
}
```

**Response:** `200` — data user, CSRF token, instruksi session

---

### `POST /vendor/logout` — Logout Vendor

Menghancurkan session vendor aktif.

**Auth:** Session Vendor  
**Header:** `X-CSRF-TOKEN: <token>`  
**Response:** `200`

---

### `GET /vendor/me` — Info Session Vendor

Mengambil profil vendor yang sedang login beserta CSRF token baru.

**Auth:** Session Vendor  
**Response:** `200` — data user + CSRF token

---

### `GET /vendor/dashboard/overview` — Overview Dashboard

Ringkasan statistik sistem: perangkat, user, pembacaan sensor 24 jam, kalibrasi 7 hari.

**Auth:** Session Vendor

**Response:** `200`
```json
{
  "data": {
    "devices": { "total": 3, "online": 2, "offline": 1, "maintenance": 0 },
    "users": { "total": 4, "aktif": 4 },
    "sensors": { "readings_24h": 120 },
    "calibrations": { "count_7d": 3 },
    "server_time": "2026-05-03 10:00:00"
  }
}
```

---

### `GET /vendor/reports/summary` — Laporan Ringkasan

Statistik sensor (rata-rata, min, max) dan kalibrasi per perangkat.

**Auth:** Session Vendor

**Query Parameters:**

| Parameter | Tipe | Deskripsi |
|-----------|------|-----------|
| `kode_perangkat` | string | Filter berdasarkan kode perangkat |
| `dari` | datetime | Awal rentang waktu (`Y-m-d H:i:s`) |
| `sampai` | datetime | Akhir rentang waktu |

**Response:** `200` — `sensor_summary[]` dan `calibration_summary[]`

---

## 6. Endpoint: Manajemen User

> Semua endpoint di bagian ini **hanya untuk role vendor**.

### `GET /vendor/system/users` — Daftar User

**Auth:** Session Vendor

**Query Parameters:**

| Parameter | Tipe | Default | Deskripsi |
|-----------|------|---------|-----------|
| `page` | int | 1 | Halaman |
| `limit` | int | 20 | Jumlah per halaman (maks 200) |
| `search` | string | — | Cari username/nama/email |

**Response:** `200` — `items[]` + `meta` pagination

---

### `POST /vendor/system/users` — Tambah User

**Auth:** Session Vendor + CSRF  
**Content-Type:** `application/json` atau `multipart/form-data` (jika upload foto)

**Request Body:**

| Field | Tipe | Wajib | Deskripsi |
|-------|------|-------|-----------|
| `username` | string | ✅ | Username unik |
| `email` | string | ✅ | Email valid |
| `password` | string | ✅ | Minimal 6 karakter |
| `nama_lengkap` | string | ✅ | Nama lengkap |
| `no_telepon` | string | — | Nomor telepon |
| `alamat` | string | — | Alamat |
| `nama_role` | string | — | `user` (default) atau `vendor` |
| `status_akun` | string | — | `aktif` (default), `nonaktif`, `ditangguhkan` |
| `foto_profile` | file | — | Foto JPG/PNG/WEBP maks 2MB |

**Response:** `201` — `id_user`

---

### `PATCH /vendor/system/users/{id_user}` — Update User

Update parsial — hanya field yang dikirim yang diubah.

**Auth:** Session Vendor + CSRF  
**Response:** `200` — `id_user`

> **Catatan:** Untuk upload foto via browser, gunakan `POST` dengan `_method=PATCH` dan `multipart/form-data`.

---

### `DELETE /vendor/system/users/{id_user}` — Hapus User

**Auth:** Session Vendor + CSRF  
**Response:** `200` — `id_user`

> ⚠️ Tidak bisa menghapus akun sendiri atau vendor utama (id=1).

---

## 7. Endpoint: Perangkat IoT

### `POST /devices/register` — Registrasi Perangkat Baru

Mendaftarkan perangkat IoT baru. Otomatis membuat API token dan memasang 4 sensor default (YL69, DHT22, DHT22_HUM, PH4502C).

**Auth:** Session Vendor + CSRF

**Request Body:**
```json
{
  "kode_perangkat": "DEV-ANDI-001",
  "nama_perangkat": "Biomat Bed Andi A",
  "id_user_pemilik": 2,
  "lokasi_perangkat": "Sukolilo - Bed A",
  "esp_chip_id": "ESP32-A1B2C3",
  "firmware_versi": "v1.0.3"
}
```

> Format `kode_perangkat`: `ENV-OWNER-SEQ` (contoh: `DEV-ANDI-001`, `STG-TEST-002`)

**Response:** `201`
```json
{
  "data": {
    "id_perangkat": 1,
    "kode_perangkat": "DEV-ANDI-001",
    "token": "a1b2c3d4e5f6...",
    "sensor_terpasang_aktif": 4,
    "token_note": "Simpan token ini. Token hanya ditampilkan sekali saat register."
  }
}
```

**Auto-Provision Sensor Default:**

| Sensor | Pin Default |
|--------|------------|
| YL69 (Kelembaban Tanah) | GPIO34 |
| DHT22 (Suhu) | GPIO27 |
| DHT22_HUM (Kelembaban Udara) | GPIO27 |
| PH4502C (pH) | GPIO35 |

---

### `POST /devices/auth` — Autentikasi Perangkat

Verifikasi token perangkat. Digunakan ESP32 saat boot.

**Auth:** Tidak perlu (token dikirim via body)

**Request Body:**
```json
{
  "kode_perangkat": "DEV-ANDI-001",
  "token": "a1b2c3d4e5f6..."
}
```

**Response:** `200` — info perangkat

---

### `POST /devices/telemetry` — Kirim Telemetry

Mengirim data telemetry perangkat: status, firmware, baterai, tegangan, WiFi.

**Auth:** Bearer Token

**Request Body:**
```json
{
  "status_perangkat": "online",
  "firmware_versi": "v1.0.3",
  "baterai_9v_persen": 88,
  "tegangan_baterai": 8.9,
  "kualitas_wifi_dbm": -61
}
```

**Response:** `200` — kode perangkat, status, waktu terakhir online

---

### `GET /devices/protected` — Test Token

Endpoint test untuk memvalidasi token perangkat.

**Auth:** Bearer Token  
**Response:** `200` — data perangkat terautentikasi

---

### `GET /devices/{kode_perangkat}/status` — Status Detail

Status lengkap perangkat: hardware, telemetry, aktuator.

**Auth:** Bearer Token **atau** Session  
**Response:** `200` — info perangkat + telemetry + actuator

---

### `GET /vendor/system/devices` — Daftar Perangkat (Vendor)

**Auth:** Session Vendor

**Query Parameters:**

| Parameter | Tipe | Deskripsi |
|-----------|------|-----------|
| `page` | int | Halaman (default: 1) |
| `limit` | int | Per halaman (default: 20, maks: 100) |
| `search` | string | Cari kode/nama/pemilik |
| `status` | string | `online`, `offline`, atau `maintenance` |

---

### `PATCH /vendor/system/devices/{kode_perangkat}/status` — Update Status

Mengubah status perangkat secara manual oleh vendor.

**Auth:** Session Vendor + CSRF

**Request Body:**
```json
{
  "status_perangkat": "maintenance"
}
```

---

## 8. Endpoint: Sensor

### `GET /devices/{kode_perangkat}/sensors` — Daftar Sensor Terpasang

Semua sensor yang terpasang pada perangkat, termasuk kalibrasi.

**Auth:** Bearer Token **atau** Session  
**Response:** `200` — `items[]` dengan detail sensor, pin, kalibrasi, status aktif

---

### `POST /devices/{kode_perangkat}/sensors/attach` — Pasang Sensor Baru

Memasang jenis sensor baru ke perangkat.

**Auth:** Bearer Token (device yang sama)

**Request Body:**
```json
{
  "kode_sensor": "YL69",
  "label_sensor": "Kelembaban Cadangan",
  "pin_mcu": "GPIO32",
  "aktif": 1,
  "kalibrasi_offset": 0,
  "kalibrasi_skala": 1
}
```

> ⚠️ Satu jenis sensor hanya bisa dipasang sekali per perangkat.

---

### `PATCH /devices/{kode_perangkat}/sensors/{id_sensor_terpasang}` — Update Sensor

Update parsial: label, pin, kalibrasi, status aktif.

**Auth:** Bearer Token (device yang sama)

---

### `POST /sensors/readings` — Kirim Data Sensor (Batch)

Mengirim satu atau lebih pembacaan sensor. Status nilai dihitung otomatis berdasarkan threshold.

**Auth:** Bearer Token

**Request Body:**
```json
{
  "kode_perangkat": "DEV-ANDI-001",
  "sensors": [
    {
      "kode_sensor": "DHT22",
      "nilai_raw": 31.2,
      "nilai_olah": 31.2,
      "satuan": "C",
      "status_nilai": "normal",
      "waktu_baca_perangkat": "2026-04-23 08:10:00"
    },
    {
      "kode_sensor": "YL69",
      "nilai_raw": 1365,
      "nilai_olah": 39,
      "satuan": "%",
      "waktu_baca_perangkat": "2026-04-23 08:10:00"
    }
  ]
}
```

> `status_nilai` opsional — jika tidak dikirim, dihitung otomatis dari threshold `jenis_sensor`.

**Response:** `201` — `jumlah_diproses`

---

### `GET /sensors/readings` — Riwayat Pembacaan

**Auth:** Session

**Query Parameters:**

| Parameter | Tipe | Deskripsi |
|-----------|------|-----------|
| `page` | int | Halaman (default: 1) |
| `limit` | int | Per halaman (default: 50, maks: 200) |
| `kode_perangkat` | string | Filter perangkat |
| `kode_sensor` | string | Filter jenis sensor |
| `waktu_awal` | datetime | Awal rentang (`Y-m-d H:i:s`) |
| `waktu_akhir` | datetime | Akhir rentang |

---

### `GET /sensors/latest` — Data Sensor Terbaru

Pembacaan terakhir setiap jenis sensor per perangkat. Cocok untuk dashboard real-time.

**Auth:** Session

**Query Parameters:**

| Parameter | Tipe | Deskripsi |
|-----------|------|-----------|
| `kode_perangkat` | string | Filter perangkat |
| `id_perangkat` | int | Filter ID perangkat |

---

## 9. Endpoint: Aktuator

### `POST /actuators/relay/state` — Set Relay

Mengubah status relay (ON=1 / OFF=0).

**Auth:** Bearer Token **atau** Session

**Request Body:**
```json
{
  "kode_perangkat": "DEV-ANDI-001",
  "relay_1": 1
}
```

> `kode_perangkat` wajib jika pakai session. Jika pakai Bearer token, otomatis diambil dari token.

---

### `POST /actuators/pump/state` — Set Pompa

Mengubah status pompa air dengan durasi.

**Auth:** Bearer Token **atau** Session

**Request Body:**
```json
{
  "kode_perangkat": "DEV-ANDI-001",
  "pump_state": 1,
  "durasi_detik": 30
}
```

> `durasi_detik`: 0–3600 detik.

---

## 10. Endpoint: Pertumbuhan Tanaman

### `POST /growth` — Tambah Log Pertumbuhan

Mencatat data pengamatan pertumbuhan tanaman.

**Auth:** Session + CSRF

**Request Body:**
```json
{
  "tanggal": "2026-04-25",
  "hari": 25,
  "tinggi": 16.2,
  "daun": 11,
  "warna": "hijau-segar",
  "fase": "vegetatif-aktif",
  "catatan": "Pertumbuhan normal",
  "id_perangkat": 1
}
```

> Role `user` hanya bisa menulis data sendiri. Role `vendor` bisa set `id_user` untuk user lain.

**Response:** `201` — data pertumbuhan yang tersimpan

---

### `GET /growth` — Riwayat Pertumbuhan

**Auth:** Session

**Query Parameters:**

| Parameter | Tipe | Deskripsi |
|-----------|------|-----------|
| `page` | int | Default: 1 |
| `limit` | int | Default: 50, maks: 200 |
| `id_user` | int | Filter user (vendor only) |
| `id_perangkat` | int | Filter perangkat |
| `dari` | date | Tanggal awal (`Y-m-d`) |
| `sampai` | date | Tanggal akhir |

---

## 11. Endpoint: Dashboard

### `GET /dashboard/summary` — Ringkasan Dashboard

Data ringkasan untuk UI dashboard: info perangkat, telemetry, sensor terbaru, status aktuator.

**Auth:** Session

**Query:** `kode_perangkat` (opsional — jika kosong, ambil perangkat terbaru)

**Response:** `200`
```json
{
  "data": {
    "device": {
      "kode_perangkat": "DEV-ANDI-001",
      "status_perangkat": "online",
      "baterai_9v_persen": 88,
      "kualitas_wifi_dbm": -61
    },
    "sensor": { "DHT22": 31.2, "YL69": 39, "PH4502C": 6.6 },
    "actuator": { "relay_1": 1, "pump_state": 0, "pump_durasi_detik": 12 }
  }
}
```

> Role `user` hanya bisa melihat perangkat miliknya. Role `vendor` bisa lihat semua.

---

## 12. Endpoint: Kalibrasi pH

Proses kalibrasi sensor pH menggunakan metode **dua titik** (buffer pH 4.0 dan pH 7.0).

### Alur Kalibrasi

```
1. START → 2. BUFFER 4.0 → 3. BUFFER 7.0 → 4. FINISH
```

---

### `POST /calibrations/ph/start` — Mulai Sesi

Membuat sesi kalibrasi baru dengan `id_sesi` unik.

**Auth:** Session Vendor

**Request Body:**
```json
{
  "kode_perangkat": "DEV-ANDI-001",
  "id_sensor_terpasang": 3,
  "metode": "dua_titik",
  "catatan": "Kalibrasi periodik"
}
```

**Response:** `201` — simpan `id_sesi` untuk langkah berikutnya

---

### `POST /calibrations/ph/buffer-4` — Catat Buffer pH 4.0

**Auth:** Session Vendor

**Request Body:**
```json
{
  "id_sesi": "CAL-20260423103059-0042",
  "nilai_rujukan": 4.0,
  "nilai_terbaca": 4.18,
  "waktu_uji": "2026-04-23 09:10:00",
  "catatan": "Buffer pH 4.0"
}
```

**Response:** `201` — `error_absolut`, `error_persen`, `status_lulus` (lulus jika error ≤5%)

---

### `POST /calibrations/ph/buffer-7` — Catat Buffer pH 7.0

Sama seperti buffer-4, tapi `nilai_rujukan` harus `7.0`.

---

### `POST /calibrations/ph/finish` — Selesaikan Kalibrasi

Menghitung parameter kalibrasi dan mengupdate sensor.

**Auth:** Session Vendor

**Request Body:**
```json
{
  "id_sesi": "CAL-20260423103059-0042",
  "status_lulus": true,
  "catatan": "Offset disesuaikan"
}
```

**Rumus kalibrasi linear:**
```
kalibrasi_skala  = 3 / (terbaca_buffer7 - terbaca_buffer4)
kalibrasi_offset = 4 - (kalibrasi_skala × terbaca_buffer4)
```

**Response:** `200` — `kalibrasi_offset`, `kalibrasi_skala`, `waktu_selesai`

---

### `GET /calibrations/ph/history` — Riwayat Kalibrasi

**Auth:** Session Vendor

**Query Parameters:**

| Parameter | Tipe | Deskripsi |
|-----------|------|-----------|
| `page` | int | Default: 1 |
| `limit` | int | Default: 50 |
| `kode_perangkat` | string | Filter perangkat |
| `id_sensor_terpasang` | int | Filter sensor |
| `dari` | datetime | Awal rentang (`Y-m-d H:i:s`) |
| `sampai` | datetime | Akhir rentang |

---

## 13. Endpoint: Uji Efektivitas

Membandingkan nilai sensor IoT (YL-69 untuk kelembaban tanah, PH-4502C untuk pH) dengan alat ukur standar (Soil Tester). Error dihitung dengan rumus `|(standar - iot) / standar| × 100%`. Status `success` jika error < 5%, `fail` jika ≥ 5%.

---

### `GET /vendor/effectiveness-tests` — Daftar Uji Efektivitas

**Auth:** Session Vendor

**Query Parameters:**

| Parameter | Tipe | Deskripsi |
|-----------|------|-----------|
| `page` | int | Default: 1 |
| `limit` | int | Default: 50, maks: 200 |
| `id_perangkat` | int | Filter ID perangkat |
| `kode_perangkat` | string | Filter kode perangkat |

**Response:** `200`
```json
{
  "data": {
    "items": [
      {
        "id": 1,
        "id_perangkat": 1,
        "kode_perangkat": "DEV-ANDI-001",
        "nama_perangkat": "Biomat Bed Andi A",
        "tanggal_uji": "2026-05-14",
        "soil_moisture_standar": 65.00,
        "soil_moisture_iot": 62.50,
        "soil_moisture_error": 3.85,
        "soil_moisture_status": "success",
        "ph_standar": 6.80,
        "ph_iot": 7.10,
        "ph_error": 4.41,
        "ph_status": "success",
        "dibuat_pada": "2026-05-14 10:00:00"
      }
    ],
    "meta": {
      "page": 1,
      "limit": 50,
      "total": 1,
      "total_page": 1
    }
  }
}
```

---

### `POST /vendor/effectiveness-tests` — Tambah Uji Efektivitas

Menyimpan hasil uji efektivitas. Error % dan status dihitung otomatis oleh server. Minimal salah satu nilai standar (moisture atau pH) harus diisi.

**Auth:** Session Vendor + CSRF

**Request Body:**
```json
{
  "id_perangkat": 1,
  "tanggal_uji": "2026-05-14",
  "soil_moisture_standar": 65.00,
  "soil_moisture_iot": 62.50,
  "ph_standar": 6.80,
  "ph_iot": 7.10
}
```

**Response:** `201`
```json
{
  "data": {
    "id": 1,
    "id_perangkat": 1,
    "tanggal_uji": "2026-05-14",
    "soil_moisture_error": 3.85,
    "soil_moisture_status": "success",
    "ph_error": 4.41,
    "ph_status": "success"
  }
}
```

---

### `DELETE /vendor/effectiveness-tests/{id}` — Hapus Uji Efektivitas

**Auth:** Session Vendor + CSRF  
**Response:** `200`

---

## 14. Mapping Komponen Fisik

| Komponen Hardware | Jalur API | Kode Sensor / Catatan |
|-------------------|-----------|----------------------|
| ESP32 DevKit | Devices | `perangkat_iot` + `token_api_perangkat` |
| DHT-22 (Suhu) | Sensors | `kode_sensor: DHT22` → GPIO27 |
| DHT-22 (Kelembaban) | Sensors | `kode_sensor: DHT22_HUM` → GPIO27 |
| YL-69 (Kelembaban Tanah) | Sensors | `kode_sensor: YL69` → GPIO34 |
| pH-4502C + Probe BNC | Sensors + Calibrations | `kode_sensor: PH4502C` → GPIO35 |
| Relay 5V 1-Channel | Actuators | `actuator_relay_1` |
| Water Pump DC 2.5-6V | Actuators | `actuator_pump` + `durasi_detik` |
| Baterai 9V | Telemetry | `baterai_9v_persen` + `tegangan_baterai` |

---

## 15. Validasi & Enum

### Format Kode Perangkat

```
Format: ENV-OWNER-SEQ
Contoh: DEV-ANDI-001, STG-TEST-002, PRD-FARM-010
Regex:  /^(DEV|STG|PRD)-[A-Z0-9]{3,12}-[0-9]{3}$/
```

### Enum Warna Daun
`hijau-segar` · `hijau-tua` · `hijau-muda` · `kuning` · `kecoklatan`

### Enum Fase Tanaman
`vegetatif-awal` · `vegetatif-aktif` · `generatif` · `dorman`

### Enum Status Perangkat
`online` · `offline` · `maintenance`

### Enum Status Akun
`aktif` · `nonaktif` · `ditangguhkan`

### Enum Status Nilai Sensor
`normal` · `warning` · `kritis`

### Enum Sumber Data Sensor
`api_perangkat` · `input_manual` · `simulasi`

---

## 16. Panduan Testing

### Prasyarat

- **Base URL:** `http://tanahara.test/api/v1`
- **Postman:** Aktifkan cookie handling
- **Swagger UI:** Buka `/docs/swagger.html`

### Quick Test Checklist

| # | Langkah | Endpoint | Ekspektasi |
|---|---------|----------|------------|
| 1 | Health check | `GET /health` | `200` |
| 2 | Login vendor | `POST /vendor/login` | `200` + cookie |
| 3 | Ambil CSRF | `GET /vendor/me` | `200` + `data.csrf` |
| 4 | Register device | `POST /devices/register` | `201` + token |
| 5 | Auth device | `POST /devices/auth` | `200` |
| 6 | Kirim sensor | `POST /sensors/readings` | `201` |
| 7 | Cek dashboard | `GET /dashboard/summary` | `200` |
| 8 | Kalibrasi pH | start → buffer-4 → buffer-7 → finish | `201`/`200` |

### Skenario Negatif Penting

| Skenario | Ekspektasi |
|----------|------------|
| Request tanpa CSRF token | `403 FORBIDDEN` |
| Login dengan password salah | `401 UNAUTHORIZED` |
| Duplikat `kode_perangkat` | `409 CONFLICT` |
| `warna_daun` tidak valid | `422 VALIDATION_ERROR` |
| User akses perangkat user lain | `403 FORBIDDEN` |
| Buffer-4 dipanggil 2x pada sesi sama | `409 CONFLICT` |
| Finish tanpa buffer lengkap | `422 VALIDATION_ERROR` |

---

> 📝 Untuk dokumentasi interaktif lengkap dengan fitur **Try it out**, buka [Swagger UI](/docs/swagger.html).
