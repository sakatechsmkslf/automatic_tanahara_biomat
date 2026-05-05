<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/security.php';
require_once __DIR__ . '/../config/database.php';

start_secure_session();
send_security_headers();

header('Content-Type: application/json; charset=UTF-8');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['berhasil' => false, 'pesan' => 'Metode tidak diizinkan.']);
    exit;
}

if (!is_logged_in()) {
    http_response_code(401);
    echo json_encode(['berhasil' => false, 'pesan' => 'Sesi login tidak valid.']);
    exit;
}

$tokenCsrf = (string) ($_POST['csrf_token'] ?? '');
if (!verify_csrf($tokenCsrf)) {
    http_response_code(419);
    echo json_encode(['berhasil' => false, 'pesan' => 'Token keamanan tidak valid.']);
    exit;
}

$pengguna = current_user();
$idPengguna = (int) ($pengguna['id'] ?? 0);

$usernameBaru = trim((string) ($_POST['username'] ?? ''));
$namaLengkap = trim((string) ($_POST['nama'] ?? ''));
$email = trim((string) ($_POST['email'] ?? ''));
$noTelepon = trim((string) ($_POST['telp'] ?? ''));
$alamat = trim((string) ($_POST['lokasi'] ?? ''));
$passwordBaru = (string) ($_POST['password_baru'] ?? '');
$konfirmasiPasswordBaru = (string) ($_POST['konfirmasi_password_baru'] ?? '');

if ($idPengguna <= 0) {
    http_response_code(400);
    echo json_encode(['berhasil' => false, 'pesan' => 'Data pengguna tidak valid.']);
    exit;
}

if ($namaLengkap === '' || mb_strlen($namaLengkap) > 120) {
    http_response_code(422);
    echo json_encode(['berhasil' => false, 'pesan' => 'Nama lengkap wajib diisi dan maksimal 120 karakter.']);
    exit;
}

if ($usernameBaru === '' || mb_strlen($usernameBaru) > 50 || !preg_match('/^[A-Za-z0-9_\.\-]{3,50}$/', $usernameBaru)) {
    http_response_code(422);
    echo json_encode(['berhasil' => false, 'pesan' => 'Username wajib diisi, 3-50 karakter, dan hanya boleh huruf, angka, titik, strip, atau underscore.']);
    exit;
}

if ($email === '' || mb_strlen($email) > 120 || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
    http_response_code(422);
    echo json_encode(['berhasil' => false, 'pesan' => 'Format email tidak valid.']);
    exit;
}

if (mb_strlen($noTelepon) > 25) {
    http_response_code(422);
    echo json_encode(['berhasil' => false, 'pesan' => 'Nomor telepon maksimal 25 karakter.']);
    exit;
}

if ($noTelepon !== '' && !preg_match('/^[0-9+\-\s()]{8,25}$/', $noTelepon)) {
    http_response_code(422);
    echo json_encode(['berhasil' => false, 'pesan' => 'Format nomor telepon tidak valid.']);
    exit;
}

if (mb_strlen($alamat) > 200) {
    http_response_code(422);
    echo json_encode(['berhasil' => false, 'pesan' => 'Alamat maksimal 200 karakter.']);
    exit;
}

if ($passwordBaru !== '' || $konfirmasiPasswordBaru !== '') {
    if (mb_strlen($passwordBaru) < 8 || mb_strlen($passwordBaru) > 72) {
        http_response_code(422);
        echo json_encode(['berhasil' => false, 'pesan' => 'Password baru minimal 8 karakter dan maksimal 72 karakter.']);
        exit;
    }

    $passwordKuat = preg_match('/[A-Z]/', $passwordBaru)
        && preg_match('/[a-z]/', $passwordBaru)
        && preg_match('/[0-9]/', $passwordBaru)
        && preg_match('/[^A-Za-z0-9]/', $passwordBaru);

    if (!$passwordKuat) {
        http_response_code(422);
        echo json_encode(['berhasil' => false, 'pesan' => 'Password harus mengandung huruf besar, huruf kecil, angka, dan simbol.']);
        exit;
    }

    if (!hash_equals($passwordBaru, $konfirmasiPasswordBaru)) {
        http_response_code(422);
        echo json_encode(['berhasil' => false, 'pesan' => 'Konfirmasi password tidak cocok.']);
        exit;
    }
}

$pdo = db();

$cekEmail = $pdo->prepare('SELECT id_user FROM users WHERE email = :email AND id_user <> :id_user LIMIT 1');
$cekEmail->bindValue(':email', $email, PDO::PARAM_STR);
$cekEmail->bindValue(':id_user', $idPengguna, PDO::PARAM_INT);
$cekEmail->execute();

if ($cekEmail->fetch()) {
    http_response_code(409);
    echo json_encode(['berhasil' => false, 'pesan' => 'Email sudah digunakan akun lain.']);
    exit;
}

$cekUsername = $pdo->prepare('SELECT id_user FROM users WHERE username = :username AND id_user <> :id_user LIMIT 1');
$cekUsername->bindValue(':username', $usernameBaru, PDO::PARAM_STR);
$cekUsername->bindValue(':id_user', $idPengguna, PDO::PARAM_INT);
$cekUsername->execute();

if ($cekUsername->fetch()) {
    http_response_code(409);
    echo json_encode(['berhasil' => false, 'pesan' => 'Username sudah digunakan akun lain.']);
    exit;
}

$fotoUrlBaru = null;
if (isset($_FILES['foto_profile']) && is_array($_FILES['foto_profile']) && ($_FILES['foto_profile']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
    $fileFoto = $_FILES['foto_profile'];

    if (($fileFoto['error'] ?? UPLOAD_ERR_OK) !== UPLOAD_ERR_OK) {
        http_response_code(422);
        echo json_encode(['berhasil' => false, 'pesan' => 'Gagal mengunggah foto profil.']);
        exit;
    }

    $ukuranMaksimal = 2 * 1024 * 1024;
    if ((int) ($fileFoto['size'] ?? 0) > $ukuranMaksimal) {
        http_response_code(422);
        echo json_encode(['berhasil' => false, 'pesan' => 'Ukuran foto maksimal 2 MB.']);
        exit;
    }

    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $tipeMime = $finfo->file((string) $fileFoto['tmp_name']);
    $petaEkstensi = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/webp' => 'webp',
    ];

    if (!isset($petaEkstensi[$tipeMime])) {
        http_response_code(422);
        echo json_encode(['berhasil' => false, 'pesan' => 'Format foto harus JPG, PNG, atau WEBP.']);
        exit;
    }

    $namaFileFoto = 'profil_' . $idPengguna . '_' . date('YmdHis') . '_' . bin2hex(random_bytes(4)) . '.' . $petaEkstensi[$tipeMime];
    $direktoriTujuan = dirname(__DIR__) . '/assets/images';
    if (!is_dir($direktoriTujuan)) {
        mkdir($direktoriTujuan, 0755, true);
    }

    $pathTujuan = $direktoriTujuan . '/' . $namaFileFoto;
    if (!move_uploaded_file((string) $fileFoto['tmp_name'], $pathTujuan)) {
        http_response_code(500);
        echo json_encode(['berhasil' => false, 'pesan' => 'Tidak dapat menyimpan foto profil.']);
        exit;
    }

    $fotoUrlBaru = 'assets/images/' . $namaFileFoto;
}

$pdo->beginTransaction();

try {
    if ($passwordBaru !== '' && $fotoUrlBaru !== null) {
        $hashPasswordBaru = password_hash($passwordBaru, PASSWORD_BCRYPT);
        $sql = 'UPDATE users SET username = :username, nama_lengkap = :nama_lengkap, email = :email, no_telepon = :no_telepon, alamat = :alamat, foto_url = :foto_url, password_hash = :password_hash, diubah_pada = NOW() WHERE id_user = :id_user LIMIT 1';
        $stmt = $pdo->prepare($sql);
        $stmt->bindValue(':foto_url', $fotoUrlBaru, PDO::PARAM_STR);
        $stmt->bindValue(':password_hash', $hashPasswordBaru, PDO::PARAM_STR);
    } elseif ($passwordBaru !== '') {
        $hashPasswordBaru = password_hash($passwordBaru, PASSWORD_BCRYPT);
        $sql = 'UPDATE users SET username = :username, nama_lengkap = :nama_lengkap, email = :email, no_telepon = :no_telepon, alamat = :alamat, password_hash = :password_hash, diubah_pada = NOW() WHERE id_user = :id_user LIMIT 1';
        $stmt = $pdo->prepare($sql);
        $stmt->bindValue(':password_hash', $hashPasswordBaru, PDO::PARAM_STR);
    } elseif ($fotoUrlBaru !== null) {
        $sql = 'UPDATE users SET username = :username, nama_lengkap = :nama_lengkap, email = :email, no_telepon = :no_telepon, alamat = :alamat, foto_url = :foto_url, diubah_pada = NOW() WHERE id_user = :id_user LIMIT 1';
        $stmt = $pdo->prepare($sql);
        $stmt->bindValue(':foto_url', $fotoUrlBaru, PDO::PARAM_STR);
    } else {
        $sql = 'UPDATE users SET username = :username, nama_lengkap = :nama_lengkap, email = :email, no_telepon = :no_telepon, alamat = :alamat, diubah_pada = NOW() WHERE id_user = :id_user LIMIT 1';
        $stmt = $pdo->prepare($sql);
    }

    $stmt->bindValue(':username', $usernameBaru, PDO::PARAM_STR);
    $stmt->bindValue(':nama_lengkap', $namaLengkap, PDO::PARAM_STR);
    $stmt->bindValue(':email', $email, PDO::PARAM_STR);
    $stmt->bindValue(':no_telepon', $noTelepon, PDO::PARAM_STR);
    $stmt->bindValue(':alamat', $alamat, PDO::PARAM_STR);
    $stmt->bindValue(':id_user', $idPengguna, PDO::PARAM_INT);
    $stmt->execute();

    $ambilUlang = $pdo->prepare('SELECT username, nama_lengkap, email, no_telepon, alamat, foto_url, dibuat_pada FROM users WHERE id_user = :id_user LIMIT 1');
    $ambilUlang->bindValue(':id_user', $idPengguna, PDO::PARAM_INT);
    $ambilUlang->execute();
    $profilBaru = $ambilUlang->fetch();

    if (!$profilBaru) {
        throw new RuntimeException('Data profil tidak ditemukan setelah pembaruan.');
    }

    $_SESSION['auth_user']['username'] = (string) $profilBaru['username'];
    $_SESSION['auth_user']['name'] = (string) $profilBaru['nama_lengkap'];
    $_SESSION['auth_user']['email'] = (string) $profilBaru['email'];

    $pdo->commit();

    $peranAkun = (string) ($_SESSION['auth_user']['role'] ?? 'user');
    $dataProfilRespon = [
        'username' => (string) $profilBaru['username'],
        'nama' => (string) $profilBaru['nama_lengkap'],
        'email' => (string) $profilBaru['email'],
        'telp' => (string) ($profilBaru['no_telepon'] ?? ''),
        'lokasi' => (string) ($profilBaru['alamat'] ?? ''),
        'fotoUrl' => (string) ($profilBaru['foto_url'] ?? ''),
        'role' => $peranAkun === 'vendor' ? 'Vendor' : 'User',
        'joinDate' => date('F Y', strtotime((string) $profilBaru['dibuat_pada'])),
        'avatar' => $peranAkun === 'vendor' ? '🛡️' : '👨‍🌾',
    ];

    echo json_encode([
        'berhasil' => true,
        'pesan' => 'Profil berhasil diperbarui.',
        'profil' => $dataProfilRespon,
    ]);
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }

    http_response_code(500);
    echo json_encode([
        'berhasil' => false,
        'pesan' => 'Terjadi kesalahan saat menyimpan profil.',
    ]);
}
