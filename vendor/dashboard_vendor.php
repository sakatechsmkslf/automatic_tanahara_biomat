<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/security.php';
start_secure_session();
send_security_headers();
require_login('vendor');

$pengguna = current_user();
$dataAutentikasi = [
    'username' => $pengguna['username'] ?? 'vendor',
    'name' => $pengguna['name'] ?? 'Vendor',
    'role' => $pengguna['role'] ?? 'vendor',
    'csrf' => csrf_token(),
];

ob_start();
include __DIR__ . '/../templates/vendor/dashboard_vendor_template.html';
$kontenHtml = ob_get_clean();

$daftarPengganti = [
    '../login.html' => '../login.php',
    'login.html' => '../login.php',
];
$kontenHtml = str_replace(array_keys($daftarPengganti), array_values($daftarPengganti), $kontenHtml);

$skripInjeksi = "<script>window.TANAHARA_AUTH = " . json_encode($dataAutentikasi, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . ";</script>\n";
$kontenHtml = str_replace('<script src="../assets/js/vendor.js"></script>', $skripInjeksi . '<script src="../assets/js/vendor.js"></script>', $kontenHtml);

echo $kontenHtml;
