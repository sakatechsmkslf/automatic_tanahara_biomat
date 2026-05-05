<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/security.php';
require_once __DIR__ . '/../config/database.php';

start_secure_session();
send_security_headers();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect('/tanahara/login.php');
}

if (!verify_csrf($_POST['csrf_token'] ?? null)) {
    http_response_code(419);
    set_flash('error', 'Token keamanan tidak valid. Silakan coba lagi.');
    redirect('/tanahara/login.php');
}

if (!login_attempt_allowed()) {
    $sisaDetik = max(1, (int) (($_SESSION['login_locked_until'] ?? time()) - time()));
    set_flash('error', 'Terlalu banyak percobaan login. Coba lagi dalam ' . $sisaDetik . ' detik.');
    redirect('/tanahara/login.php');
}

$username = trim((string) ($_POST['username'] ?? ''));
$kataSandi = (string) ($_POST['password'] ?? '');
$ingatSaya = isset($_POST['remember']) && $_POST['remember'] === '1';

$_SESSION['old_username'] = $username;

if ($username === '' || $kataSandi === '') {
    increase_login_attempt();
    set_flash('error', 'Username dan password wajib diisi.');
    redirect('/tanahara/login.php');
}

if (mb_strlen($username) > 50 || mb_strlen($kataSandi) > 255) {
    increase_login_attempt();
    set_flash('error', 'Input login tidak valid.');
    redirect('/tanahara/login.php');
}

$sqlLogin = "
    SELECT
        u.id_user,
        u.username,
        u.nama_lengkap,
        u.email,
        u.password_hash,
        u.status_akun,
        r.nama_role
    FROM users u
    INNER JOIN roles r ON r.id_role = u.id_role
    WHERE u.username = :username
    LIMIT 1
";

$stmtLogin = db()->prepare($sqlLogin);
$stmtLogin->bindValue(':username', $username, PDO::PARAM_STR);
$stmtLogin->execute();
$pengguna = $stmtLogin->fetch();

$kredensialValid = false;
if ($pengguna && $pengguna['status_akun'] === 'aktif') {
    $kredensialValid = password_verify($kataSandi, (string) $pengguna['password_hash']);
}

if (!$kredensialValid) {
    increase_login_attempt();
    set_flash('error', 'Username atau password salah.');
    redirect('/tanahara/login.php');
}

session_regenerate_id(true);
clear_login_attempts();
unset($_SESSION['old_username']);

$_SESSION['auth_user'] = [
    'id' => (int) $pengguna['id_user'],
    'username' => (string) $pengguna['username'],
    'name' => (string) $pengguna['nama_lengkap'],
    'email' => (string) $pengguna['email'],
    'role' => (string) $pengguna['nama_role'],
    'login_at' => date('Y-m-d H:i:s'),
];

if ($ingatSaya) {
    refresh_session_cookie(60 * 60 * 24 * 7);
} else {
    refresh_session_cookie();
}

$targetArah = $_SESSION['auth_user']['role'] === 'vendor'
    ? '/tanahara/vendor/dashboard_vendor.php'
    : '/tanahara/dashboard.php';

redirect($targetArah);
