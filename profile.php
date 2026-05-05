<?php
declare(strict_types=1);

require_once __DIR__ . '/config/security.php';
require_once __DIR__ . '/config/database.php';
start_secure_session();
send_security_headers();
require_login();

$pengguna = current_user();

$stmtProfil = db()->prepare('SELECT username, email, nama_lengkap, no_telepon, alamat, foto_url, dibuat_pada FROM users WHERE id_user = :id LIMIT 1');
$stmtProfil->bindValue(':id', (int) ($pengguna['id'] ?? 0), PDO::PARAM_INT);
$stmtProfil->execute();
$profilDb = $stmtProfil->fetch() ?: [];

$dataAutentikasi = [
    'username' => $pengguna['username'] ?? 'user',
    'name' => $pengguna['name'] ?? 'User',
    'role' => $pengguna['role'] ?? 'user',
    'csrf' => csrf_token(),
];

$dataProfil = [
    'nama' => $profilDb['nama_lengkap'] ?? ($pengguna['name'] ?? 'User Tanahara'),
    'username' => $profilDb['username'] ?? ($pengguna['username'] ?? 'user'),
    'email' => $profilDb['email'] ?? ($pengguna['email'] ?? ''),
    'telp' => $profilDb['no_telepon'] ?? '',
    'lokasi' => $profilDb['alamat'] ?? '',
    'fotoUrl' => $profilDb['foto_url'] ?? '',
    'role' => ($pengguna['role'] ?? 'user') === 'vendor' ? 'Vendor' : 'User',
    'joinDate' => isset($profilDb['dibuat_pada']) ? date('F Y', strtotime((string) $profilDb['dibuat_pada'])) : 'April 2026',
    'avatar' => ($pengguna['role'] ?? 'user') === 'vendor' ? '🛡️' : '👨‍🌾',
];

ob_start();
include __DIR__ . '/templates/profile_template.html';
$kontenHtml = ob_get_clean();

$daftarPengganti = [
    'automatic_tanahara_biomat_dashboard.html' => 'dashboard.php',
    'profile.html' => 'profile.php',
    'login.html' => 'login.php',
];
$kontenHtml = str_replace(array_keys($daftarPengganti), array_values($daftarPengganti), $kontenHtml);

$skripInjeksi = "<script>window.TANAHARA_AUTH = " . json_encode($dataAutentikasi, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . ";window.TANAHARA_PROFILE = " . json_encode($dataProfil, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . ";</script>\n";
$kontenHtml = str_replace('<script src="assets/js/profile.js"></script>', $skripInjeksi . '<script src="assets/js/profile.js"></script>', $kontenHtml);

echo $kontenHtml;
