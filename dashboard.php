<?php
declare(strict_types=1);

require_once __DIR__ . '/config/security.php';
require_once __DIR__ . '/config/database.php';
start_secure_session();
send_security_headers();
require_login('user');

$pengguna = current_user();
$dataAutentikasi = [
    'id' => $pengguna['id'] ?? 0,
    'username' => $pengguna['username'] ?? 'user',
    'name' => $pengguna['name'] ?? 'User',
    'role' => $pengguna['role'] ?? 'user',
    'csrf' => csrf_token(),
];

$stmtPertumbuhan = db()->prepare(
    'SELECT hari_ke, tanggal_pengamatan, tinggi_tanaman_cm, jumlah_daun, warna_daun, fase_tanaman, catatan
     FROM log_pertumbuhan
     WHERE id_user = :id_user
     ORDER BY hari_ke ASC, tanggal_pengamatan ASC'
);
$stmtPertumbuhan->bindValue(':id_user', (int) ($pengguna['id'] ?? 0), PDO::PARAM_INT);
$stmtPertumbuhan->execute();

$dataPertumbuhan = [];
foreach ($stmtPertumbuhan->fetchAll() as $baris) {
    $dataPertumbuhan[] = [
        'hari' => (int) ($baris['hari_ke'] ?? 0),
        'tanggal' => (string) ($baris['tanggal_pengamatan'] ?? ''),
        'tinggi' => (float) ($baris['tinggi_tanaman_cm'] ?? 0),
        'daun' => (int) ($baris['jumlah_daun'] ?? 0),
        'warna' => (string) ($baris['warna_daun'] ?? 'hijau-segar'),
        'fase' => (string) ($baris['fase_tanaman'] ?? 'vegetatif-awal'),
        'catatan' => (string) ($baris['catatan'] ?? '-'),
    ];
}

ob_start();
include __DIR__ . '/templates/dashboard_template.html';
$kontenHtml = ob_get_clean();

$daftarPengganti = [
    'automatic_tanahara_biomat_dashboard.html' => 'dashboard.php',
    'profile.html' => 'profile.php',
    'login.html' => 'login.php',
];
$kontenHtml = str_replace(array_keys($daftarPengganti), array_values($daftarPengganti), $kontenHtml);

$skripInjeksi = "<script>window.TANAHARA_AUTH = " . json_encode($dataAutentikasi, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . ";window.TANAHARA_GROWTH = " . json_encode($dataPertumbuhan, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . ";</script>\n";
$kontenHtml = str_replace('<script src="assets/js/dashboard.js"></script>', $skripInjeksi . '<script src="assets/js/dashboard.js"></script>', $kontenHtml);

echo $kontenHtml;
