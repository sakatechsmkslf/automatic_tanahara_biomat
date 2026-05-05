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

if (!verify_csrf($_POST['csrf_token'] ?? null)) {
    http_response_code(419);
    echo json_encode(['berhasil' => false, 'pesan' => 'Token keamanan tidak valid.']);
    exit;
}

$pengguna = current_user();
$idPengguna = (int) ($pengguna['id'] ?? 0);

$tanggal = trim((string) ($_POST['tanggal'] ?? ''));
$hari = (int) ($_POST['hari'] ?? 0);
$tinggi = (float) ($_POST['tinggi'] ?? 0);
$daun = (int) ($_POST['daun'] ?? 0);
$warna = trim((string) ($_POST['warna'] ?? ''));
$fase = trim((string) ($_POST['fase'] ?? ''));
$catatan = trim((string) ($_POST['catatan'] ?? ''));

$warnaValid = ['hijau-segar', 'hijau-tua', 'hijau-muda', 'kuning', 'kecoklatan'];
$faseValid = ['vegetatif-awal', 'vegetatif-aktif', 'generatif', 'dorman'];

if ($idPengguna <= 0) {
    http_response_code(422);
    echo json_encode(['berhasil' => false, 'pesan' => 'Data pengguna tidak valid.']);
    exit;
}

if (!$tanggal || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $tanggal)) {
    http_response_code(422);
    echo json_encode(['berhasil' => false, 'pesan' => 'Tanggal pengamatan tidak valid.']);
    exit;
}

if ($hari <= 0 || $hari > 10000) {
    http_response_code(422);
    echo json_encode(['berhasil' => false, 'pesan' => 'Hari ke- harus lebih dari 0.']);
    exit;
}

if ($tinggi < 0 || $tinggi > 1000) {
    http_response_code(422);
    echo json_encode(['berhasil' => false, 'pesan' => 'Tinggi tanaman tidak valid.']);
    exit;
}

if ($daun < 0 || $daun > 10000) {
    http_response_code(422);
    echo json_encode(['berhasil' => false, 'pesan' => 'Jumlah daun tidak valid.']);
    exit;
}

if (!in_array($warna, $warnaValid, true)) {
    http_response_code(422);
    echo json_encode(['berhasil' => false, 'pesan' => 'Pilihan warna daun tidak valid.']);
    exit;
}

if (!in_array($fase, $faseValid, true)) {
    http_response_code(422);
    echo json_encode(['berhasil' => false, 'pesan' => 'Pilihan fase tidak valid.']);
    exit;
}

if (mb_strlen($catatan) > 500) {
    http_response_code(422);
    echo json_encode(['berhasil' => false, 'pesan' => 'Catatan maksimal 500 karakter.']);
    exit;
}

$pdo = db();
$idPerangkat = null;
$stmtPerangkat = $pdo->prepare('SELECT id_perangkat FROM perangkat_iot WHERE id_user_pemilik = :id_user ORDER BY id_perangkat ASC LIMIT 1');
$stmtPerangkat->bindValue(':id_user', $idPengguna, PDO::PARAM_INT);
$stmtPerangkat->execute();
$barisPerangkat = $stmtPerangkat->fetch();
if ($barisPerangkat) {
    $idPerangkat = (int) $barisPerangkat['id_perangkat'];
}

$stmtInsert = $pdo->prepare(
    'INSERT INTO log_pertumbuhan
    (id_user, id_perangkat, tanggal_pengamatan, hari_ke, tinggi_tanaman_cm, jumlah_daun, warna_daun, fase_tanaman, catatan)
    VALUES (:id_user, :id_perangkat, :tanggal, :hari, :tinggi, :daun, :warna, :fase, :catatan)'
);

$stmtInsert->bindValue(':id_user', $idPengguna, PDO::PARAM_INT);
if ($idPerangkat === null) {
    $stmtInsert->bindValue(':id_perangkat', null, PDO::PARAM_NULL);
} else {
    $stmtInsert->bindValue(':id_perangkat', $idPerangkat, PDO::PARAM_INT);
}
$stmtInsert->bindValue(':tanggal', $tanggal, PDO::PARAM_STR);
$stmtInsert->bindValue(':hari', $hari, PDO::PARAM_INT);
$stmtInsert->bindValue(':tinggi', $tinggi);
$stmtInsert->bindValue(':daun', $daun, PDO::PARAM_INT);
$stmtInsert->bindValue(':warna', $warna, PDO::PARAM_STR);
$stmtInsert->bindValue(':fase', $fase, PDO::PARAM_STR);
$stmtInsert->bindValue(':catatan', $catatan !== '' ? $catatan : '-', PDO::PARAM_STR);
$stmtInsert->execute();

echo json_encode([
    'berhasil' => true,
    'pesan' => 'Data pertumbuhan berhasil disimpan.',
    'data' => [
        'hari' => $hari,
        'tanggal' => $tanggal,
        'tinggi' => $tinggi,
        'daun' => $daun,
        'warna' => $warna,
        'fase' => $fase,
        'catatan' => $catatan !== '' ? $catatan : '-',
    ],
]);
