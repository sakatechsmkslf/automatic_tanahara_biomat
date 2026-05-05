-- phpMyAdmin SQL Dump
-- version 5.2.2
-- https://www.phpmyadmin.net/
--
-- Host: localhost:3306
-- Waktu pembuatan: 23 Apr 2026 pada 01.30
-- Versi server: 8.4.3
-- Versi PHP: 8.3.16

SET SQL_MODE = "NO_AUTO_VALUE_ON_ZERO";
START TRANSACTION;
SET time_zone = "+00:00";


/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;
/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;
/*!40101 SET NAMES utf8mb4 */;

--
-- Database: `tanahara`
--

-- --------------------------------------------------------

--
-- Struktur dari tabel `data_sensor`
--

CREATE TABLE `data_sensor` (
  `id_data_sensor` bigint UNSIGNED NOT NULL,
  `id_sensor_terpasang` bigint UNSIGNED NOT NULL,
  `nilai_raw` decimal(12,4) DEFAULT NULL,
  `nilai_olah` decimal(12,4) NOT NULL,
  `satuan` varchar(20) NOT NULL,
  `status_nilai` enum('normal','warning','kritis') NOT NULL DEFAULT 'normal',
  `waktu_baca_perangkat` datetime NOT NULL,
  `waktu_terima_server` datetime NOT NULL,
  `sumber_data` enum('api_perangkat','input_manual','simulasi') NOT NULL DEFAULT 'api_perangkat',
  `catatan` varchar(200) DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

--
-- Dumping data untuk tabel `data_sensor`
--

INSERT INTO `data_sensor` (`id_data_sensor`, `id_sensor_terpasang`, `nilai_raw`, `nilai_olah`, `satuan`, `status_nilai`, `waktu_baca_perangkat`, `waktu_terima_server`, `sumber_data`, `catatan`) VALUES
(1, 1, 1420.0000, 34.0000, '%', 'warning', '2026-04-22 07:55:00', '2026-04-22 07:55:01', 'api_perangkat', 'Tanah agak kering'),
(2, 2, 31.2000, 31.2000, 'C', 'normal', '2026-04-22 07:55:00', '2026-04-22 07:55:01', 'api_perangkat', NULL),
(3, 3, 6.7000, 6.8000, 'pH', 'normal', '2026-04-22 07:55:00', '2026-04-22 07:55:01', 'api_perangkat', NULL),
(4, 1, 1380.0000, 38.0000, '%', 'warning', '2026-04-22 08:00:00', '2026-04-22 08:00:01', 'api_perangkat', 'Masih butuh siram'),
(5, 2, 31.0000, 31.0000, 'C', 'normal', '2026-04-22 08:00:00', '2026-04-22 08:00:01', 'api_perangkat', NULL),
(6, 3, 6.6000, 6.7000, 'pH', 'normal', '2026-04-22 08:00:00', '2026-04-22 08:00:01', 'api_perangkat', NULL),
(7, 4, 1680.0000, 52.0000, '%', 'normal', '2026-04-22 08:00:00', '2026-04-22 08:00:02', 'api_perangkat', NULL),
(8, 5, 30.5000, 30.5000, 'C', 'normal', '2026-04-22 08:00:00', '2026-04-22 08:00:02', 'api_perangkat', NULL),
(9, 6, 7.9000, 7.9000, 'pH', 'kritis', '2026-04-22 08:00:00', '2026-04-22 08:00:02', 'api_perangkat', 'pH terlalu basa'),
(10, 4, 1600.0000, 55.0000, '%', 'normal', '2026-04-22 08:05:00', '2026-04-22 08:05:01', 'api_perangkat', NULL),
(11, 5, 30.8000, 30.8000, 'C', 'normal', '2026-04-22 08:05:00', '2026-04-22 08:05:01', 'api_perangkat', NULL),
(12, 6, 7.6000, 7.6000, 'pH', 'warning', '2026-04-22 08:05:00', '2026-04-22 08:05:01', 'api_perangkat', 'Mulai mendekati normal'),
(13, 7, 1710.0000, 49.0000, '%', 'normal', '2026-04-21 19:10:00', '2026-04-21 19:10:01', 'api_perangkat', NULL),
(14, 8, 30.2000, 30.2000, 'C', 'normal', '2026-04-21 19:10:00', '2026-04-21 19:10:01', 'api_perangkat', NULL),
(15, 9, 6.9000, 6.9000, 'pH', 'normal', '2026-04-21 19:10:00', '2026-04-21 19:10:01', 'api_perangkat', NULL),
(16, 10, 1800.0000, 44.0000, '%', 'normal', '2026-04-22 06:00:00', '2026-04-22 06:00:02', 'api_perangkat', NULL),
(17, 11, 29.9000, 29.9000, 'C', 'normal', '2026-04-22 06:00:00', '2026-04-22 06:00:02', 'api_perangkat', NULL),
(18, 12, 6.1000, 6.1000, 'pH', 'normal', '2026-04-22 06:00:00', '2026-04-22 06:00:02', 'api_perangkat', NULL),
(19, 1, 1365.0000, 39.0000, '%', 'warning', '2026-04-22 08:10:00', '2026-04-22 08:10:01', 'api_perangkat', NULL),
(20, 2, 31.3000, 31.3000, 'C', 'normal', '2026-04-22 08:10:00', '2026-04-22 08:10:01', 'api_perangkat', NULL),
(21, 3, 6.5000, 6.6000, 'pH', 'normal', '2026-04-22 08:10:00', '2026-04-22 08:10:01', 'api_perangkat', NULL),
(22, 4, 1580.0000, 57.0000, '%', 'normal', '2026-04-22 08:10:00', '2026-04-22 08:10:01', 'api_perangkat', NULL),
(23, 5, 30.9000, 30.9000, 'C', 'normal', '2026-04-22 08:10:00', '2026-04-22 08:10:01', 'api_perangkat', NULL),
(24, 6, 7.5000, 7.5000, 'pH', 'warning', '2026-04-22 08:10:00', '2026-04-22 08:10:01', 'api_perangkat', NULL);

-- --------------------------------------------------------

--
-- Struktur dari tabel `jenis_sensor`
--

CREATE TABLE `jenis_sensor` (
  `id_jenis_sensor` bigint UNSIGNED NOT NULL,
  `kode_sensor` varchar(40) NOT NULL,
  `nama_sensor` varchar(80) NOT NULL,
  `satuan_default` varchar(20) NOT NULL,
  `nilai_min_normal` decimal(10,2) DEFAULT NULL,
  `nilai_maks_normal` decimal(10,2) DEFAULT NULL,
  `dibuat_pada` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `diubah_pada` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

--
-- Dumping data untuk tabel `jenis_sensor`
--

INSERT INTO `jenis_sensor` (`id_jenis_sensor`, `kode_sensor`, `nama_sensor`, `satuan_default`, `nilai_min_normal`, `nilai_maks_normal`, `dibuat_pada`, `diubah_pada`) VALUES
(1, 'YL69', 'Sensor Kelembaban Tanah YL-69', '%', 40.00, 75.00, '2026-04-22 07:00:00', '2026-04-22 07:00:00'),
(2, 'DHT22', 'Sensor Suhu DHT-22', 'C', 20.00, 38.00, '2026-04-22 07:00:00', '2026-04-22 07:00:00'),
(3, 'PH4502C', 'Sensor pH PH-4502C + Probe BNC', 'pH', 6.00, 7.50, '2026-04-22 07:00:00', '2026-04-22 07:00:00');

-- --------------------------------------------------------

--
-- Struktur dari tabel `konfigurasi_sistem`
--

CREATE TABLE `konfigurasi_sistem` (
  `id_konfigurasi` bigint UNSIGNED NOT NULL,
  `kunci_konfigurasi` varchar(80) NOT NULL,
  `nilai_konfigurasi` varchar(255) NOT NULL,
  `tipe_nilai` enum('int','decimal','string','boolean','json') NOT NULL,
  `deskripsi` varchar(200) DEFAULT NULL,
  `id_user_pengubah` bigint UNSIGNED NOT NULL,
  `diubah_pada` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

--
-- Dumping data untuk tabel `konfigurasi_sistem`
--

INSERT INTO `konfigurasi_sistem` (`id_konfigurasi`, `kunci_konfigurasi`, `nilai_konfigurasi`, `tipe_nilai`, `deskripsi`, `id_user_pengubah`, `diubah_pada`) VALUES
(1, 'ambang_kelembaban_min', '40', 'int', 'Batas minimal kelembaban tanah (%)', 1, '2026-04-22 06:50:00'),
(2, 'ambang_kelembaban_max', '75', 'int', 'Batas maksimal kelembaban tanah (%)', 1, '2026-04-22 06:50:00'),
(3, 'ambang_ph_min', '6.0', 'decimal', 'Batas bawah pH ideal', 1, '2026-04-22 06:51:00'),
(4, 'ambang_ph_max', '7.5', 'decimal', 'Batas atas pH ideal', 1, '2026-04-22 06:51:00'),
(5, 'interval_kirim_detik', '30', 'int', 'Interval kirim data sensor (detik)', 1, '2026-04-22 06:52:00'),
(6, 'mode_sistem', 'otomatis', 'string', 'Mode operasi sistem', 1, '2026-04-22 06:52:00'),
(7, 'fitur_input_pertumbuhan', 'true', 'boolean', 'Aktifkan input data pertumbuhan dari user', 1, '2026-04-22 06:53:00');

-- --------------------------------------------------------

--
-- Struktur dari tabel `log_pertumbuhan`
--

CREATE TABLE `log_pertumbuhan` (
  `id_log_pertumbuhan` bigint UNSIGNED NOT NULL,
  `id_user` bigint UNSIGNED NOT NULL,
  `id_perangkat` bigint UNSIGNED DEFAULT NULL,
  `tanggal_pengamatan` date NOT NULL,
  `hari_ke` int UNSIGNED NOT NULL,
  `tinggi_tanaman_cm` decimal(8,2) NOT NULL,
  `jumlah_daun` int UNSIGNED NOT NULL,
  `warna_daun` enum('hijau-segar','hijau-tua','hijau-muda','kuning','kecoklatan') NOT NULL,
  `fase_tanaman` enum('vegetatif-awal','vegetatif-aktif','generatif','dorman') NOT NULL,
  `catatan` text,
  `dibuat_pada` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `diubah_pada` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

--
-- Dumping data untuk tabel `log_pertumbuhan`
--

INSERT INTO `log_pertumbuhan` (`id_log_pertumbuhan`, `id_user`, `id_perangkat`, `tanggal_pengamatan`, `hari_ke`, `tinggi_tanaman_cm`, `jumlah_daun`, `warna_daun`, `fase_tanaman`, `catatan`, `dibuat_pada`, `diubah_pada`) VALUES
(1, 2, 1, '2026-04-08', 7, 4.20, 2, 'hijau-muda', 'vegetatif-awal', 'Baru berkecambah', '2026-04-08 16:00:00', '2026-04-08 16:00:00'),
(2, 2, 1, '2026-04-15', 14, 9.50, 5, 'hijau-segar', 'vegetatif-awal', 'Pertumbuhan baik', '2026-04-15 16:00:00', '2026-04-15 16:00:00'),
(3, 2, 1, '2026-04-22', 21, 14.00, 8, 'hijau-segar', 'vegetatif-aktif', 'Daun lebar, sehat', '2026-04-22 16:00:00', '2026-04-22 16:00:00'),
(4, 3, 2, '2026-04-10', 7, 3.80, 2, 'hijau-muda', 'vegetatif-awal', 'Adaptasi awal', '2026-04-10 17:00:00', '2026-04-10 17:00:00'),
(5, 3, 2, '2026-04-17', 14, 8.10, 4, 'kuning', 'vegetatif-awal', 'Ada daun menguning', '2026-04-17 17:00:00', '2026-04-17 17:00:00'),
(6, 3, 2, '2026-04-22', 19, 11.30, 6, 'hijau-segar', 'vegetatif-aktif', 'Membaik setelah koreksi pH', '2026-04-22 17:00:00', '2026-04-22 17:00:00'),
(7, 4, 4, '2026-04-09', 7, 4.00, 2, 'hijau-muda', 'vegetatif-awal', 'Normal', '2026-04-09 15:30:00', '2026-04-09 15:30:00'),
(8, 4, 4, '2026-04-16', 14, 8.80, 5, 'hijau-segar', 'vegetatif-awal', 'Pertumbuhan stabil', '2026-04-16 15:30:00', '2026-04-16 15:30:00'),
(9, 3, 2, '2026-04-22', 20, 18.00, 9, 'kuning', 'generatif', 'Oke baik testing', '2026-04-22 18:57:12', '2026-04-22 18:57:12');

-- --------------------------------------------------------

--
-- Struktur dari tabel `perangkat_iot`
--

CREATE TABLE `perangkat_iot` (
  `id_perangkat` bigint UNSIGNED NOT NULL,
  `id_user_pemilik` bigint UNSIGNED NOT NULL,
  `kode_perangkat` varchar(60) NOT NULL,
  `nama_perangkat` varchar(100) NOT NULL,
  `lokasi_perangkat` varchar(150) DEFAULT NULL,
  `esp_chip_id` varchar(80) DEFAULT NULL,
  `firmware_versi` varchar(40) DEFAULT NULL,
  `status_perangkat` enum('online','offline','maintenance') NOT NULL DEFAULT 'offline',
  `terakhir_online` datetime DEFAULT NULL,
  `dibuat_pada` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `diubah_pada` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

--
-- Dumping data untuk tabel `perangkat_iot`
--

INSERT INTO `perangkat_iot` (`id_perangkat`, `id_user_pemilik`, `kode_perangkat`, `nama_perangkat`, `lokasi_perangkat`, `esp_chip_id`, `firmware_versi`, `status_perangkat`, `terakhir_online`, `dibuat_pada`, `diubah_pada`) VALUES
(1, 2, 'DEV-ANDI-001', 'Biomat Bed Andi A', 'Sukolilo - Bed A', 'ESP32-A1B2C3', 'v1.0.3', 'online', '2026-04-22 08:01:00', '2026-04-21 10:00:00', '2026-04-22 08:01:00'),
(2, 3, 'DEV-SINTA-001', 'Biomat Bed Sinta A', 'Pati - Bed A', 'ESP32-D4E5F6', 'v1.0.3', 'online', '2026-04-22 08:02:00', '2026-04-21 10:05:00', '2026-04-22 08:02:00'),
(3, 2, 'DEV-ANDI-002', 'Biomat Bed Andi B', 'Sukolilo - Bed B', 'ESP32-G7H8I9', 'v1.0.2', 'offline', '2026-04-21 19:20:00', '2026-04-21 10:10:00', '2026-04-22 07:00:00'),
(4, 4, 'DEV-BUDI-001', 'Biomat Bed Budi A', 'Kudus - Bed A', 'ESP32-K1L2M3', 'v1.0.4', 'maintenance', '2026-04-22 06:10:00', '2026-04-21 10:15:00', '2026-04-22 06:15:00');

-- --------------------------------------------------------

--
-- Struktur dari tabel `roles`
--

CREATE TABLE `roles` (
  `id_role` bigint UNSIGNED NOT NULL,
  `nama_role` varchar(30) NOT NULL,
  `deskripsi` varchar(150) DEFAULT NULL,
  `dibuat_pada` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `diubah_pada` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

--
-- Dumping data untuk tabel `roles`
--

INSERT INTO `roles` (`id_role`, `nama_role`, `deskripsi`, `dibuat_pada`, `diubah_pada`) VALUES
(1, 'vendor', 'Akses penuh seluruh sistem', '2026-04-22 08:00:00', '2026-04-22 08:00:00'),
(2, 'user', 'Akses data milik sendiri', '2026-04-22 08:00:00', '2026-04-22 08:00:00');

-- --------------------------------------------------------

--
-- Struktur dari tabel `sensor_terpasang`
--

CREATE TABLE `sensor_terpasang` (
  `id_sensor_terpasang` bigint UNSIGNED NOT NULL,
  `id_perangkat` bigint UNSIGNED NOT NULL,
  `id_jenis_sensor` bigint UNSIGNED NOT NULL,
  `label_sensor` varchar(80) NOT NULL,
  `pin_mcu` varchar(20) DEFAULT NULL,
  `kalibrasi_offset` decimal(10,4) NOT NULL DEFAULT '0.0000',
  `kalibrasi_skala` decimal(10,4) NOT NULL DEFAULT '1.0000',
  `aktif` tinyint(1) NOT NULL DEFAULT '1',
  `dibuat_pada` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `diubah_pada` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

--
-- Dumping data untuk tabel `sensor_terpasang`
--

INSERT INTO `sensor_terpasang` (`id_sensor_terpasang`, `id_perangkat`, `id_jenis_sensor`, `label_sensor`, `pin_mcu`, `kalibrasi_offset`, `kalibrasi_skala`, `aktif`, `dibuat_pada`, `diubah_pada`) VALUES
(1, 1, 1, 'Kelembaban Bed Andi A', 'GPIO34', 0.0000, 1.0000, 1, '2026-04-21 10:30:00', '2026-04-22 07:30:00'),
(2, 1, 2, 'Suhu Bed Andi A', 'GPIO27', 0.0000, 1.0000, 1, '2026-04-21 10:30:00', '2026-04-22 07:30:00'),
(3, 1, 3, 'pH Bed Andi A', 'GPIO35', -0.1200, 1.0150, 1, '2026-04-21 10:30:00', '2026-04-22 07:30:00'),
(4, 2, 1, 'Kelembaban Bed Sinta A', 'GPIO34', 0.0000, 1.0000, 1, '2026-04-21 10:35:00', '2026-04-22 07:31:00'),
(5, 2, 2, 'Suhu Bed Sinta A', 'GPIO27', 0.0000, 1.0000, 1, '2026-04-21 10:35:00', '2026-04-22 07:31:00'),
(6, 2, 3, 'pH Bed Sinta A', 'GPIO35', 0.0800, 0.9980, 1, '2026-04-21 10:35:00', '2026-04-22 07:31:00'),
(7, 3, 1, 'Kelembaban Bed Andi B', 'GPIO34', 0.0000, 1.0000, 1, '2026-04-21 10:36:00', '2026-04-21 19:20:00'),
(8, 3, 2, 'Suhu Bed Andi B', 'GPIO27', 0.0000, 1.0000, 1, '2026-04-21 10:36:00', '2026-04-21 19:20:00'),
(9, 3, 3, 'pH Bed Andi B', 'GPIO35', -0.0400, 1.0020, 1, '2026-04-21 10:36:00', '2026-04-21 19:20:00'),
(10, 4, 1, 'Kelembaban Bed Budi A', 'GPIO34', 0.0000, 1.0000, 1, '2026-04-21 10:37:00', '2026-04-22 06:10:00'),
(11, 4, 2, 'Suhu Bed Budi A', 'GPIO27', 0.0000, 1.0000, 1, '2026-04-21 10:37:00', '2026-04-22 06:10:00'),
(12, 4, 3, 'pH Bed Budi A', 'GPIO35', 0.0200, 1.0010, 1, '2026-04-21 10:37:00', '2026-04-22 06:10:00');

-- --------------------------------------------------------

--
-- Struktur dari tabel `token_api_perangkat`
--

CREATE TABLE `token_api_perangkat` (
  `id_token` bigint UNSIGNED NOT NULL,
  `id_perangkat` bigint UNSIGNED NOT NULL,
  `token_hash` varchar(255) NOT NULL,
  `token_label` varchar(80) DEFAULT NULL,
  `berlaku_sampai` datetime DEFAULT NULL,
  `aktif` tinyint(1) NOT NULL DEFAULT '1',
  `dibuat_pada` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `diubah_pada` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

--
-- Dumping data untuk tabel `token_api_perangkat`
--

INSERT INTO `token_api_perangkat` (`id_token`, `id_perangkat`, `token_hash`, `token_label`, `berlaku_sampai`, `aktif`, `dibuat_pada`, `diubah_pada`) VALUES
(1, 1, '6f7e0c4d83d8b5a7e6f4c2a1d9b8e7f60123456789abcdef0123456789abcdef', 'token-andi-bed-a', '2027-04-22 00:00:00', 1, '2026-04-22 07:10:00', '2026-04-22 07:10:00'),
(2, 2, '9b4a2f1d88c7e6b5a4d3c2b1f0e9d80123456789abcdef0123456789abcdef01', 'token-sinta-bed-a', '2027-04-22 00:00:00', 1, '2026-04-22 07:11:00', '2026-04-22 07:11:00'),
(3, 3, '111122223333444455556666777788889999aaaabbbbccccddddeeeeffff0000', 'token-andi-bed-b', '2027-04-22 00:00:00', 0, '2026-04-22 07:12:00', '2026-04-22 07:12:00'),
(4, 4, 'abcd22223333444455556666777788889999aaaabbbbccccddddeeeeffff1234', 'token-budi-bed-a', '2027-04-22 00:00:00', 1, '2026-04-22 07:13:00', '2026-04-22 07:13:00');

-- --------------------------------------------------------

--
-- Struktur dari tabel `uji_error_sensor`
--

CREATE TABLE `uji_error_sensor` (
  `id_uji_error` bigint UNSIGNED NOT NULL,
  `id_sensor_terpasang` bigint UNSIGNED NOT NULL,
  `id_user_penguji` bigint UNSIGNED NOT NULL,
  `metode_uji` varchar(80) NOT NULL,
  `nilai_rujukan` decimal(12,4) NOT NULL,
  `nilai_terbaca` decimal(12,4) NOT NULL,
  `error_absolut` decimal(12,4) NOT NULL,
  `error_persen` decimal(8,4) NOT NULL,
  `status_lulus` tinyint(1) NOT NULL,
  `catatan` text,
  `waktu_uji` datetime NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

--
-- Dumping data untuk tabel `uji_error_sensor`
--

INSERT INTO `uji_error_sensor` (`id_uji_error`, `id_sensor_terpasang`, `id_user_penguji`, `metode_uji`, `nilai_rujukan`, `nilai_terbaca`, `error_absolut`, `error_persen`, `status_lulus`, `catatan`, `waktu_uji`) VALUES
(1, 3, 1, 'Larutan Buffer pH 7.0', 7.0000, 6.8000, 0.2000, 2.8571, 1, 'Masih dalam toleransi', '2026-04-22 09:00:00'),
(2, 3, 1, 'Larutan Buffer pH 4.0', 4.0000, 4.1800, 0.1800, 4.5000, 1, 'Kalibrasi offset kecil diperlukan', '2026-04-22 09:10:00'),
(3, 6, 1, 'Larutan Buffer pH 7.0', 7.0000, 7.6000, 0.6000, 8.5714, 0, 'Gagal, sensor perlu kalibrasi ulang', '2026-04-22 09:20:00'),
(4, 12, 1, 'Larutan Buffer pH 4.0', 4.0000, 4.0700, 0.0700, 1.7500, 1, 'Lulus uji', '2026-04-22 09:30:00');

-- --------------------------------------------------------

--
-- Struktur dari tabel `users`
--

CREATE TABLE `users` (
  `id_user` bigint UNSIGNED NOT NULL,
  `id_role` bigint UNSIGNED NOT NULL,
  `username` varchar(50) NOT NULL,
  `email` varchar(120) NOT NULL,
  `password_hash` varchar(255) NOT NULL,
  `nama_lengkap` varchar(120) NOT NULL,
  `no_telepon` varchar(25) DEFAULT NULL,
  `alamat` varchar(200) DEFAULT NULL,
  `foto_url` varchar(255) DEFAULT NULL,
  `status_akun` enum('aktif','nonaktif','ditangguhkan') NOT NULL DEFAULT 'aktif',
  `terakhir_login` datetime DEFAULT NULL,
  `dibuat_pada` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `diubah_pada` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

--
-- Dumping data untuk tabel `users`
--

INSERT INTO `users` (`id_user`, `id_role`, `username`, `email`, `password_hash`, `nama_lengkap`, `no_telepon`, `alamat`, `foto_url`, `status_akun`, `terakhir_login`, `dibuat_pada`, `diubah_pada`) VALUES
(1, 1, 'vendor01', 'vendor@tanahara.id', '$2y$10$JULOVdTA4pX4xafee.lI8e0uKRM/eOoON56Y.T9ikTtZvsKuTrNNm', 'Vendor Tanahara', '081200000001', 'Kantor Pusat Tanahara', 'uploads/foto/vendor01.jpg', 'aktif', '2026-04-22 07:50:00', '2026-04-21 07:00:00', '2026-04-22 11:10:12'),
(2, 2, 'andi', 'andi@tanahara.id', '$2y$10$VZbJbq8zFfzvhzDIrugyi.8.J5Gog4lVQLFhHNtJYC6WPFkF1NnJO', 'Andi Pratama', '081234567890', 'Sukolilo, Jawa Timur', 'uploads/foto/andi.jpg', 'aktif', '2026-04-22 07:45:00', '2026-04-21 09:00:00', '2026-04-22 11:10:12'),
(3, 2, 'saiful', 'saiful@tanahara.id', '$2y$10$vbb1o4Z7B8751TzChgmdyOB4NZ5aaSXvUl10whHPbU/yYVWyvefji', 'Ahmad Saiful', '082177318796', 'Sidomukti, Margoyoso , Pati, Jawa Tengah', 'assets/images/profil_3_20260422112708_ea797428.jpg', 'aktif', '2026-04-22 07:40:00', '2026-04-21 09:30:00', '2026-04-22 18:30:31'),
(4, 2, 'budi', 'budi@tanahara.id', '$2y$10$EGa97U.LCxdplzOTgp.4vu65rW/R7dNYhp5ue.Wdta0XzlV.xsOwC', 'Budi Santoso', '081377788899', 'Kudus, Jawa Tengah', 'uploads/foto/budi.jpg', 'aktif', '2026-04-21 19:40:00', '2026-04-21 10:00:00', '2026-04-22 11:10:12');

--
-- Indexes for dumped tables
--

--
-- Indeks untuk tabel `data_sensor`
--
ALTER TABLE `data_sensor`
  ADD PRIMARY KEY (`id_data_sensor`),
  ADD KEY `idx_data_sensor_sensor_waktu` (`id_sensor_terpasang`,`waktu_terima_server`),
  ADD KEY `idx_data_sensor_waktu` (`waktu_terima_server`);

--
-- Indeks untuk tabel `jenis_sensor`
--
ALTER TABLE `jenis_sensor`
  ADD PRIMARY KEY (`id_jenis_sensor`),
  ADD UNIQUE KEY `uk_jenis_sensor_kode` (`kode_sensor`);

--
-- Indeks untuk tabel `konfigurasi_sistem`
--
ALTER TABLE `konfigurasi_sistem`
  ADD PRIMARY KEY (`id_konfigurasi`),
  ADD UNIQUE KEY `uk_konfigurasi_kunci` (`kunci_konfigurasi`),
  ADD KEY `fk_konfigurasi_user` (`id_user_pengubah`);

--
-- Indeks untuk tabel `log_pertumbuhan`
--
ALTER TABLE `log_pertumbuhan`
  ADD PRIMARY KEY (`id_log_pertumbuhan`),
  ADD KEY `idx_log_pertumbuhan_user_tanggal_hari` (`id_user`,`tanggal_pengamatan`,`hari_ke`),
  ADD KEY `fk_log_perangkat` (`id_perangkat`);

--
-- Indeks untuk tabel `perangkat_iot`
--
ALTER TABLE `perangkat_iot`
  ADD PRIMARY KEY (`id_perangkat`),
  ADD UNIQUE KEY `uk_perangkat_kode` (`kode_perangkat`),
  ADD KEY `idx_perangkat_owner_status_online` (`id_user_pemilik`,`status_perangkat`,`terakhir_online`);

--
-- Indeks untuk tabel `roles`
--
ALTER TABLE `roles`
  ADD PRIMARY KEY (`id_role`),
  ADD UNIQUE KEY `uk_roles_nama_role` (`nama_role`);

--
-- Indeks untuk tabel `sensor_terpasang`
--
ALTER TABLE `sensor_terpasang`
  ADD PRIMARY KEY (`id_sensor_terpasang`),
  ADD KEY `idx_sensor_perangkat_jenis_aktif` (`id_perangkat`,`id_jenis_sensor`,`aktif`),
  ADD KEY `fk_sensor_jenis` (`id_jenis_sensor`);

--
-- Indeks untuk tabel `token_api_perangkat`
--
ALTER TABLE `token_api_perangkat`
  ADD PRIMARY KEY (`id_token`),
  ADD UNIQUE KEY `uk_token_hash` (`token_hash`),
  ADD KEY `idx_token_perangkat_aktif` (`id_perangkat`,`aktif`);

--
-- Indeks untuk tabel `uji_error_sensor`
--
ALTER TABLE `uji_error_sensor`
  ADD PRIMARY KEY (`id_uji_error`),
  ADD KEY `idx_uji_sensor_waktu` (`id_sensor_terpasang`,`waktu_uji`),
  ADD KEY `fk_uji_penguji` (`id_user_penguji`);

--
-- Indeks untuk tabel `users`
--
ALTER TABLE `users`
  ADD PRIMARY KEY (`id_user`),
  ADD UNIQUE KEY `uk_users_username` (`username`),
  ADD UNIQUE KEY `uk_users_email` (`email`),
  ADD KEY `idx_users_role_status_created` (`id_role`,`status_akun`,`dibuat_pada`);

--
-- AUTO_INCREMENT untuk tabel yang dibuang
--

--
-- AUTO_INCREMENT untuk tabel `data_sensor`
--
ALTER TABLE `data_sensor`
  MODIFY `id_data_sensor` bigint UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=25;

--
-- AUTO_INCREMENT untuk tabel `jenis_sensor`
--
ALTER TABLE `jenis_sensor`
  MODIFY `id_jenis_sensor` bigint UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=4;

--
-- AUTO_INCREMENT untuk tabel `konfigurasi_sistem`
--
ALTER TABLE `konfigurasi_sistem`
  MODIFY `id_konfigurasi` bigint UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=8;

--
-- AUTO_INCREMENT untuk tabel `log_pertumbuhan`
--
ALTER TABLE `log_pertumbuhan`
  MODIFY `id_log_pertumbuhan` bigint UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=10;

--
-- AUTO_INCREMENT untuk tabel `perangkat_iot`
--
ALTER TABLE `perangkat_iot`
  MODIFY `id_perangkat` bigint UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=5;

--
-- AUTO_INCREMENT untuk tabel `roles`
--
ALTER TABLE `roles`
  MODIFY `id_role` bigint UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=3;

--
-- AUTO_INCREMENT untuk tabel `sensor_terpasang`
--
ALTER TABLE `sensor_terpasang`
  MODIFY `id_sensor_terpasang` bigint UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=13;

--
-- AUTO_INCREMENT untuk tabel `token_api_perangkat`
--
ALTER TABLE `token_api_perangkat`
  MODIFY `id_token` bigint UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=5;

--
-- AUTO_INCREMENT untuk tabel `uji_error_sensor`
--
ALTER TABLE `uji_error_sensor`
  MODIFY `id_uji_error` bigint UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=5;

--
-- AUTO_INCREMENT untuk tabel `users`
--
ALTER TABLE `users`
  MODIFY `id_user` bigint UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=5;

--
-- Ketidakleluasaan untuk tabel pelimpahan (Dumped Tables)
--

--
-- Ketidakleluasaan untuk tabel `data_sensor`
--
ALTER TABLE `data_sensor`
  ADD CONSTRAINT `fk_data_sensor_sensor` FOREIGN KEY (`id_sensor_terpasang`) REFERENCES `sensor_terpasang` (`id_sensor_terpasang`) ON DELETE CASCADE ON UPDATE CASCADE;

--
-- Ketidakleluasaan untuk tabel `konfigurasi_sistem`
--
ALTER TABLE `konfigurasi_sistem`
  ADD CONSTRAINT `fk_konfigurasi_user` FOREIGN KEY (`id_user_pengubah`) REFERENCES `users` (`id_user`) ON DELETE RESTRICT ON UPDATE CASCADE;

--
-- Ketidakleluasaan untuk tabel `log_pertumbuhan`
--
ALTER TABLE `log_pertumbuhan`
  ADD CONSTRAINT `fk_log_perangkat` FOREIGN KEY (`id_perangkat`) REFERENCES `perangkat_iot` (`id_perangkat`) ON DELETE SET NULL ON UPDATE CASCADE,
  ADD CONSTRAINT `fk_log_user` FOREIGN KEY (`id_user`) REFERENCES `users` (`id_user`) ON DELETE RESTRICT ON UPDATE CASCADE;

--
-- Ketidakleluasaan untuk tabel `perangkat_iot`
--
ALTER TABLE `perangkat_iot`
  ADD CONSTRAINT `fk_perangkat_users` FOREIGN KEY (`id_user_pemilik`) REFERENCES `users` (`id_user`) ON DELETE RESTRICT ON UPDATE CASCADE;

--
-- Ketidakleluasaan untuk tabel `sensor_terpasang`
--
ALTER TABLE `sensor_terpasang`
  ADD CONSTRAINT `fk_sensor_jenis` FOREIGN KEY (`id_jenis_sensor`) REFERENCES `jenis_sensor` (`id_jenis_sensor`) ON DELETE RESTRICT ON UPDATE CASCADE,
  ADD CONSTRAINT `fk_sensor_perangkat` FOREIGN KEY (`id_perangkat`) REFERENCES `perangkat_iot` (`id_perangkat`) ON DELETE CASCADE ON UPDATE CASCADE;

--
-- Ketidakleluasaan untuk tabel `token_api_perangkat`
--
ALTER TABLE `token_api_perangkat`
  ADD CONSTRAINT `fk_token_perangkat` FOREIGN KEY (`id_perangkat`) REFERENCES `perangkat_iot` (`id_perangkat`) ON DELETE CASCADE ON UPDATE CASCADE;

--
-- Ketidakleluasaan untuk tabel `uji_error_sensor`
--
ALTER TABLE `uji_error_sensor`
  ADD CONSTRAINT `fk_uji_penguji` FOREIGN KEY (`id_user_penguji`) REFERENCES `users` (`id_user`) ON DELETE RESTRICT ON UPDATE CASCADE,
  ADD CONSTRAINT `fk_uji_sensor` FOREIGN KEY (`id_sensor_terpasang`) REFERENCES `sensor_terpasang` (`id_sensor_terpasang`) ON DELETE CASCADE ON UPDATE CASCADE;

--
-- Ketidakleluasaan untuk tabel `users`
--
ALTER TABLE `users`
  ADD CONSTRAINT `fk_users_roles` FOREIGN KEY (`id_role`) REFERENCES `roles` (`id_role`) ON DELETE RESTRICT ON UPDATE CASCADE;
COMMIT;

/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
