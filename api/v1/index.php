<?php

declare(strict_types=1);

require_once __DIR__ . '/../../config/app.php';
require_once __DIR__ . '/../../config/security.php';
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/_core/response.php';
require_once __DIR__ . '/_core/auth.php';

send_security_headers();

function api_route_path(): string
{
    $uriPath = (string) parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH);
    $base = rtrim(APP_BASE_URL, '/') . '/api/v1';

    if ($uriPath !== '' && str_starts_with($uriPath, $base)) {
        $path = substr($uriPath, strlen($base));
        return $path === '' ? '/' : $path;
    }

    $fallback = $_GET['route'] ?? '/';
    $fallback = is_string($fallback) ? $fallback : '/';
    return str_starts_with($fallback, '/') ? $fallback : '/' . $fallback;
}

function api_method_is(string $method): bool
{
    return strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET') === strtoupper($method);
}

function api_is_valid_device_code(string $kodePerangkat): bool
{
    return (bool) preg_match('/^(DEV|STG|PRD)-[A-Z0-9]{3,12}-[0-9]{3}$/', $kodePerangkat);
}

function api_upsert_config(string $key, string $value, string $type, string $description, int $userId): void
{
    $stmt = db()->prepare(
        'INSERT INTO konfigurasi_sistem (kunci_konfigurasi, nilai_konfigurasi, tipe_nilai, deskripsi, id_user_pengubah, diubah_pada)
         VALUES (:kunci, :nilai, :tipe, :deskripsi, :id_user, NOW())
         ON DUPLICATE KEY UPDATE
             nilai_konfigurasi = VALUES(nilai_konfigurasi),
             tipe_nilai = VALUES(tipe_nilai),
             deskripsi = VALUES(deskripsi),
             id_user_pengubah = VALUES(id_user_pengubah),
             diubah_pada = NOW()'
    );
    $stmt->bindValue(':kunci', $key, PDO::PARAM_STR);
    $stmt->bindValue(':nilai', $value, PDO::PARAM_STR);
    $stmt->bindValue(':tipe', $type, PDO::PARAM_STR);
    $stmt->bindValue(':deskripsi', $description, PDO::PARAM_STR);
    $stmt->bindValue(':id_user', $userId, PDO::PARAM_INT);
    $stmt->execute();
}

function api_is_valid_datetime(string $value): bool
{
    if (!preg_match('/^\d{4}-\d{2}-\d{2}\s\d{2}:\d{2}:\d{2}$/', $value)) {
        return false;
    }

    $dateTime = DateTime::createFromFormat('Y-m-d H:i:s', $value);
    return $dateTime instanceof DateTime && $dateTime->format('Y-m-d H:i:s') === $value;
}

function api_require_vendor_session(): array
{
    start_secure_session();
    $user = current_user();

    if ($user === null) {
        api_error('Session login vendor dibutuhkan.', 401, 'UNAUTHORIZED');
    }

    if (($user['role'] ?? '') !== 'vendor') {
        api_error('Akses hanya untuk role vendor.', 403, 'FORBIDDEN');
    }

    return [
        'id' => (int) ($user['id'] ?? 0),
        'username' => (string) ($user['username'] ?? ''),
        'name' => (string) ($user['name'] ?? ''),
    ];
}

function api_require_user_or_vendor_session(): array
{
    start_secure_session();
    $user = current_user();

    if ($user === null) {
        api_error('Session login dibutuhkan.', 401, 'UNAUTHORIZED');
    }

    $role = (string) ($user['role'] ?? '');
    if (!in_array($role, ['user', 'vendor'], true)) {
        api_error('Role tidak berhak mengakses endpoint ini.', 403, 'FORBIDDEN');
    }

    return [
        'id' => (int) ($user['id'] ?? 0),
        'username' => (string) ($user['username'] ?? ''),
        'name' => (string) ($user['name'] ?? ''),
        'role' => $role,
    ];
}

function api_verify_csrf_from_request(?array $body = null): void
{
    $csrfHeader = trim((string) ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? ''));
    $csrfBody = trim((string) (($body ?? [])['csrf_token'] ?? ''));
    $csrf = $csrfHeader !== '' ? $csrfHeader : $csrfBody;

    if (!verify_csrf($csrf)) {
        api_error('Token CSRF tidak valid.', 403, 'FORBIDDEN');
    }
}

function api_is_valid_date_ymd(string $value): bool
{
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) {
        return false;
    }

    $date = DateTime::createFromFormat('Y-m-d', $value);
    return $date instanceof DateTime && $date->format('Y-m-d') === $value;
}

function api_get_config_value(string $key): ?string
{
    $stmt = db()->prepare('SELECT nilai_konfigurasi FROM konfigurasi_sistem WHERE kunci_konfigurasi = :kunci LIMIT 1');
    $stmt->bindValue(':kunci', $key, PDO::PARAM_STR);
    $stmt->execute();
    $value = $stmt->fetchColumn();

    return $value === false ? null : (string) $value;
}

function api_get_request_payload(): array
{
    $contentType = strtolower((string) ($_SERVER['CONTENT_TYPE'] ?? $_SERVER['HTTP_CONTENT_TYPE'] ?? ''));

    if ($contentType !== '' && (str_contains($contentType, 'multipart/form-data') || str_contains($contentType, 'application/x-www-form-urlencoded'))) {
        return $_POST;
    }

    return api_get_json_body();
}

function api_store_user_photo_upload(?array $file, int $userId): ?string
{
    if (!is_array($file) || (($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE)) {
        return null;
    }

    if (($file['error'] ?? UPLOAD_ERR_OK) !== UPLOAD_ERR_OK) {
        api_error('Gagal mengunggah foto user.', 422, 'VALIDATION_ERROR');
    }

    $maxSize = 2 * 1024 * 1024;
    if ((int) ($file['size'] ?? 0) > $maxSize) {
        api_error('Ukuran foto maksimal 2 MB.', 422, 'VALIDATION_ERROR');
    }

    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $mimeType = $finfo->file((string) ($file['tmp_name'] ?? ''));
    $extensionMap = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/webp' => 'webp',
    ];

    if (!isset($extensionMap[$mimeType])) {
        api_error('Format foto harus JPG, PNG, atau WEBP.', 422, 'VALIDATION_ERROR');
    }

    $baseDir = dirname(__DIR__, 2) . '/assets/images';
    if (!is_dir($baseDir) && !mkdir($baseDir, 0755, true) && !is_dir($baseDir)) {
        api_error('Direktori penyimpanan foto tidak tersedia.', 500, 'INTERNAL_SERVER_ERROR');
    }

    $filename = 'user_' . $userId . '_' . date('YmdHis') . '_' . bin2hex(random_bytes(4)) . '.' . $extensionMap[$mimeType];
    $targetPath = $baseDir . '/' . $filename;

    if (!move_uploaded_file((string) ($file['tmp_name'] ?? ''), $targetPath)) {
        api_error('Tidak dapat menyimpan foto user.', 500, 'INTERNAL_SERVER_ERROR');
    }

    return 'assets/images/' . $filename;
}

function api_update_vendor_user_record(int $idUser, array $body): void
{
    if ($idUser <= 0) {
        api_error('id_user tidak valid.', 422, 'VALIDATION_ERROR');
    }

    $fields = [];
    $binds = [];
    $allowedRoles = ['user', 'vendor'];

    if (array_key_exists('username', $body)) {
        $username = trim((string) $body['username']);
        if ($username === '') {
            api_error('username tidak boleh kosong.', 422, 'VALIDATION_ERROR');
        }
        $fields[] = 'username = :username';
        $binds[':username'] = [$username, PDO::PARAM_STR];
    }

    if (array_key_exists('email', $body)) {
        $email = trim((string) $body['email']);
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            api_error('email tidak valid.', 422, 'VALIDATION_ERROR');
        }
        $fields[] = 'email = :email';
        $binds[':email'] = [$email, PDO::PARAM_STR];
    }

    if (array_key_exists('nama_lengkap', $body)) {
        $namaLengkap = trim((string) $body['nama_lengkap']);
        if ($namaLengkap === '') {
            api_error('nama_lengkap tidak boleh kosong.', 422, 'VALIDATION_ERROR');
        }
        $fields[] = 'nama_lengkap = :nama_lengkap';
        $binds[':nama_lengkap'] = [$namaLengkap, PDO::PARAM_STR];
    }

    if (array_key_exists('no_telepon', $body)) {
        $noTelepon = trim((string) $body['no_telepon']);
        $fields[] = 'no_telepon = :no_telepon';
        $binds[':no_telepon'] = [$noTelepon !== '' ? $noTelepon : null, $noTelepon !== '' ? PDO::PARAM_STR : PDO::PARAM_NULL];
    }

    if (array_key_exists('alamat', $body)) {
        $alamat = trim((string) $body['alamat']);
        $fields[] = 'alamat = :alamat';
        $binds[':alamat'] = [$alamat !== '' ? $alamat : null, $alamat !== '' ? PDO::PARAM_STR : PDO::PARAM_NULL];
    }

    $fotoUpload = api_store_user_photo_upload($_FILES['foto_profile'] ?? null, $idUser);
    if ($fotoUpload !== null) {
        $fields[] = 'foto_url = :foto_url';
        $binds[':foto_url'] = [$fotoUpload, PDO::PARAM_STR];
    } elseif (array_key_exists('foto_url', $body)) {
        $fotoUrl = trim((string) $body['foto_url']);
        $fields[] = 'foto_url = :foto_url';
        $binds[':foto_url'] = [$fotoUrl !== '' ? $fotoUrl : null, $fotoUrl !== '' ? PDO::PARAM_STR : PDO::PARAM_NULL];
    }

    if (array_key_exists('status_akun', $body)) {
        $statusAkun = trim((string) $body['status_akun']);
        if (!in_array($statusAkun, ['aktif', 'nonaktif', 'ditangguhkan'], true)) {
            api_error('status_akun tidak valid.', 422, 'VALIDATION_ERROR');
        }
        $fields[] = 'status_akun = :status_akun';
        $binds[':status_akun'] = [$statusAkun, PDO::PARAM_STR];
    }

    if (array_key_exists('nama_role', $body)) {
        $role = trim((string) $body['nama_role']);
        if (!in_array($role, $allowedRoles, true)) {
            api_error('nama_role tidak valid.', 422, 'VALIDATION_ERROR');
        }
        $stmtRole = db()->prepare('SELECT id_role FROM roles WHERE nama_role = :nama_role LIMIT 1');
        $stmtRole->bindValue(':nama_role', $role, PDO::PARAM_STR);
        $stmtRole->execute();
        $idRole = (int) $stmtRole->fetchColumn();
        if ($idRole <= 0) {
            api_error('Role tidak ditemukan.', 422, 'VALIDATION_ERROR');
        }
        $fields[] = 'id_role = :id_role';
        $binds[':id_role'] = [$idRole, PDO::PARAM_INT];
    }

    if (array_key_exists('password', $body)) {
        $password = (string) $body['password'];
        if ($password !== '') {
            if (mb_strlen($password) < 6) {
                api_error('password minimal 6 karakter.', 422, 'VALIDATION_ERROR');
            }
            $fields[] = 'password_hash = :password_hash';
            $binds[':password_hash'] = [password_hash($password, PASSWORD_DEFAULT), PDO::PARAM_STR];
        }
    }

    if ($fields === []) {
        api_error('Tidak ada field yang diperbarui.', 422, 'VALIDATION_ERROR');
    }

    $stmtDup = db()->prepare('SELECT id_user FROM users WHERE (username = :username OR email = :email) AND id_user <> :id_user LIMIT 1');
    $dupUsername = trim((string) ($body['username'] ?? ''));
    $dupEmail = trim((string) ($body['email'] ?? ''));
    $stmtDup->bindValue(':username', $dupUsername !== '' ? $dupUsername : '__noop__', PDO::PARAM_STR);
    $stmtDup->bindValue(':email', $dupEmail !== '' ? $dupEmail : '__noop__', PDO::PARAM_STR);
    $stmtDup->bindValue(':id_user', $idUser, PDO::PARAM_INT);
    $stmtDup->execute();
    if ($stmtDup->fetch()) {
        api_error('username atau email sudah dipakai user lain.', 409, 'CONFLICT');
    }

    $stmtUpdate = db()->prepare('UPDATE users SET ' . implode(', ', $fields) . ', diubah_pada = NOW() WHERE id_user = :id_user LIMIT 1');
    foreach ($binds as $key => [$value, $type]) {
        $stmtUpdate->bindValue($key, $value, $type);
    }
    $stmtUpdate->bindValue(':id_user', $idUser, PDO::PARAM_INT);
    $stmtUpdate->execute();

    if ($stmtUpdate->rowCount() <= 0) {
        api_error('User tidak ditemukan atau tidak ada perubahan.', 404, 'NOT_FOUND');
    }

    api_success(['id_user' => $idUser], 'User berhasil diperbarui.');
}

function api_save_ph_session(array $session): void
{
    $idSesi = trim((string) ($session['id_sesi'] ?? ''));
    if ($idSesi === '') {
        api_error('ID sesi kalibrasi tidak valid.', 500, 'INTERNAL_SERVER_ERROR');
    }

    $key = 'calibration_ph_session_' . $idSesi;

    // Simpan state sesi dalam format ringkas agar tetap muat pada nilai_konfigurasi VARCHAR(255).
    $compact = [
        'i' => $idSesi,
        'k' => (string) ($session['kode_perangkat'] ?? ''),
        's' => (int) ($session['id_sensor_terpasang'] ?? 0),
        'u' => (int) ($session['id_user_penguji'] ?? 0),
        'm' => (string) ($session['metode'] ?? 'dua_titik'),
        'st' => (string) ($session['status'] ?? 'started'),
        'b4' => isset($session['buffer_4_id']) && $session['buffer_4_id'] !== null ? (int) $session['buffer_4_id'] : null,
        'b7' => isset($session['buffer_7_id']) && $session['buffer_7_id'] !== null ? (int) $session['buffer_7_id'] : null,
        'wm' => (string) ($session['waktu_mulai'] ?? ''),
        'ws' => isset($session['waktu_selesai']) && $session['waktu_selesai'] !== null ? (string) $session['waktu_selesai'] : null,
        'sl' => isset($session['status_lulus_final']) && $session['status_lulus_final'] !== null ? (int) $session['status_lulus_final'] : null,
    ];

    $value = json_encode($compact, JSON_UNESCAPED_SLASHES);

    if (!is_string($value) || $value === '') {
        api_error('Gagal menyimpan sesi kalibrasi.', 500, 'INTERNAL_SERVER_ERROR');
    }

    if (strlen($value) > 255) {
        api_error('Data sesi kalibrasi terlalu panjang untuk skema konfigurasi saat ini.', 500, 'INTERNAL_SERVER_ERROR');
    }

    api_upsert_config(
        $key,
        $value,
        'json',
        'State sesi kalibrasi pH',
        (int) $compact['u']
    );
}

function api_load_ph_session(string $idSesi): ?array
{
    $key = 'calibration_ph_session_' . $idSesi;
    $raw = api_get_config_value($key);

    if ($raw === null || $raw === '') {
        return null;
    }

    $decoded = json_decode($raw, true);
    if (!is_array($decoded)) {
        return null;
    }

    // Dukung format compact (baru) dan format lama agar backward-compatible.
    if (array_key_exists('i', $decoded) && array_key_exists('s', $decoded) && array_key_exists('u', $decoded)) {
        return [
            'id_sesi' => (string) ($decoded['i'] ?? $idSesi),
            'kode_perangkat' => (string) ($decoded['k'] ?? ''),
            'id_sensor_terpasang' => (int) ($decoded['s'] ?? 0),
            'id_user_penguji' => (int) ($decoded['u'] ?? 0),
            'metode' => (string) ($decoded['m'] ?? 'dua_titik'),
            'status' => (string) ($decoded['st'] ?? 'started'),
            'buffer_4_id' => array_key_exists('b4', $decoded) ? $decoded['b4'] : null,
            'buffer_7_id' => array_key_exists('b7', $decoded) ? $decoded['b7'] : null,
            'waktu_mulai' => (string) ($decoded['wm'] ?? ''),
            'waktu_selesai' => array_key_exists('ws', $decoded) ? $decoded['ws'] : null,
            'catatan' => '',
            'catatan_finish' => '',
            'status_lulus_final' => array_key_exists('sl', $decoded) ? $decoded['sl'] : null,
        ];
    }

    return $decoded;
}

function api_calibration_error(float $nilaiRujukan, float $nilaiTerbaca): array
{
    $errorAbsolut = abs($nilaiTerbaca - $nilaiRujukan);
    $errorPersen = $nilaiRujukan == 0.0 ? 0.0 : ($errorAbsolut / abs($nilaiRujukan)) * 100.0;

    return [
        'error_absolut' => round($errorAbsolut, 4),
        'error_persen' => round($errorPersen, 4),
    ];
}

function api_get_device_by_code(string $kodePerangkat): ?array
{
    $stmt = db()->prepare(
        'SELECT id_perangkat, id_user_pemilik, kode_perangkat, status_perangkat
         FROM perangkat_iot
         WHERE kode_perangkat = :kode
         LIMIT 1'
    );
    $stmt->bindValue(':kode', strtoupper(trim($kodePerangkat)), PDO::PARAM_STR);
    $stmt->execute();
    $row = $stmt->fetch();

    if (!$row) {
        return null;
    }

    return [
        'id_perangkat' => (int) $row['id_perangkat'],
        'id_user_pemilik' => (int) $row['id_user_pemilik'],
        'kode_perangkat' => (string) $row['kode_perangkat'],
        'status_perangkat' => (string) $row['status_perangkat'],
    ];
}

try {
    $path = api_route_path();

    if ($path === '/' && api_method_is('GET')) {
        api_success([
            'service' => 'Tanahara API v1',
            'version' => 'v1',
            'time' => date('c'),
            'endpoints' => [
                'GET /health',
                'GET /db/ping',
                'POST /devices/register',
                'POST /devices/auth',
                'POST /vendor/login',
                'POST /vendor/logout',
                'GET /vendor/me',
                'GET /vendor/dashboard/overview',
                'GET /vendor/system/users',
                'GET /vendor/system/devices',
                'PATCH /vendor/system/devices/{kode_perangkat}/status',
                'GET /vendor/reports/summary',
                'GET /vendor/effectiveness-tests',
                'POST /vendor/effectiveness-tests',
                'DELETE /vendor/effectiveness-tests/{id}',
                'GET /devices/protected',
                'POST /devices/telemetry',
                'GET /devices/{kode_perangkat}/status',
                'GET /devices/{kode_perangkat}/sensors',
                'POST /devices/{kode_perangkat}/sensors/attach',
                'PATCH /devices/{kode_perangkat}/sensors/{id_sensor_terpasang}',
                'POST /actuators/relay/state',
                'POST /actuators/pump/state',
                'POST /sensors/readings',
                'GET /sensors/readings',
                'GET /sensors/latest',
                'POST /growth',
                'GET /growth',
                'GET /dashboard/summary',
                'POST /calibrations/ph/start',
                'POST /calibrations/ph/buffer-4',
                'POST /calibrations/ph/buffer-7',
                'POST /calibrations/ph/finish',
                'GET /calibrations/ph/history',
            ],
        ], 'API v1 aktif.');
    }

    if ($path === '/health' && api_method_is('GET')) {
        api_success([
            'status' => 'ok',
            'api' => 'v1',
            'time' => date('c'),
        ], 'Layanan API sehat.');
    }

    if ($path === '/db/ping' && api_method_is('GET')) {
        $result = db()->query('SELECT 1 AS ok')->fetch();

        if (!$result) {
            api_error('Koneksi database gagal diverifikasi.', 500, 'INTERNAL_SERVER_ERROR');
        }

        api_success([
            'database' => DB_NAME,
            'connected' => true,
        ], 'Koneksi database aktif.');
    }

    if ($path === '/growth' && api_method_is('POST')) {
        $auth = api_require_user_or_vendor_session();
        $body = api_get_json_body();
        api_verify_csrf_from_request($body);

        $tanggal = trim((string) ($body['tanggal'] ?? ''));
        $hari = (int) ($body['hari'] ?? 0);
        $tinggi = $body['tinggi'] ?? null;
        $daun = (int) ($body['daun'] ?? -1);
        $warna = trim((string) ($body['warna'] ?? ''));
        $fase = trim((string) ($body['fase'] ?? ''));
        $catatan = trim((string) ($body['catatan'] ?? ''));
        $idPerangkat = isset($body['id_perangkat']) ? (int) $body['id_perangkat'] : 0;
        $idUserInput = isset($body['id_user']) ? (int) $body['id_user'] : 0;

        if (!api_is_valid_date_ymd($tanggal)) {
            api_error('tanggal wajib format Y-m-d.', 422, 'VALIDATION_ERROR');
        }

        if ($hari <= 0 || $hari > 10000) {
            api_error('hari harus bernilai 1 sampai 10000.', 422, 'VALIDATION_ERROR');
        }

        if (!is_numeric($tinggi) || (float) $tinggi < 0 || (float) $tinggi > 1000) {
            api_error('tinggi harus numerik antara 0 sampai 1000.', 422, 'VALIDATION_ERROR');
        }

        if ($daun < 0 || $daun > 100000) {
            api_error('daun harus bernilai 0 sampai 100000.', 422, 'VALIDATION_ERROR');
        }

        $warnaValid = ['hijau-segar', 'hijau-tua', 'hijau-muda', 'kuning', 'kecoklatan'];
        if (!in_array($warna, $warnaValid, true)) {
            api_error('warna tidak valid.', 422, 'VALIDATION_ERROR');
        }

        $faseValid = ['vegetatif-awal', 'vegetatif-aktif', 'generatif', 'dorman'];
        if (!in_array($fase, $faseValid, true)) {
            api_error('fase tidak valid.', 422, 'VALIDATION_ERROR');
        }

        if (mb_strlen($catatan) > 1000) {
            api_error('catatan maksimal 1000 karakter.', 422, 'VALIDATION_ERROR');
        }

        $idUserFinal = (int) $auth['id'];
        if ((string) $auth['role'] === 'vendor' && $idUserInput > 0) {
            $stmtCheckUser = db()->prepare('SELECT id_user FROM users WHERE id_user = :id_user LIMIT 1');
            $stmtCheckUser->bindValue(':id_user', $idUserInput, PDO::PARAM_INT);
            $stmtCheckUser->execute();
            if (!$stmtCheckUser->fetch()) {
                api_error('id_user tidak ditemukan.', 422, 'VALIDATION_ERROR');
            }
            $idUserFinal = $idUserInput;
        }

        if ($idPerangkat > 0) {
            $stmtDevice = db()->prepare('SELECT id_perangkat, id_user_pemilik FROM perangkat_iot WHERE id_perangkat = :id_perangkat LIMIT 1');
            $stmtDevice->bindValue(':id_perangkat', $idPerangkat, PDO::PARAM_INT);
            $stmtDevice->execute();
            $rowDevice = $stmtDevice->fetch();

            if (!$rowDevice) {
                api_error('id_perangkat tidak ditemukan.', 422, 'VALIDATION_ERROR');
            }

            if ((string) $auth['role'] === 'user' && (int) $rowDevice['id_user_pemilik'] !== (int) $auth['id']) {
                api_error('User tidak berhak menulis log pada perangkat ini.', 403, 'FORBIDDEN');
            }
        }

        $stmtInsert = db()->prepare(
            'INSERT INTO log_pertumbuhan
            (id_user, id_perangkat, tanggal_pengamatan, hari_ke, tinggi_tanaman_cm, jumlah_daun, warna_daun, fase_tanaman, catatan, dibuat_pada, diubah_pada)
            VALUES (:id_user, :id_perangkat, :tanggal, :hari, :tinggi, :daun, :warna, :fase, :catatan, NOW(), NOW())'
        );
        $stmtInsert->bindValue(':id_user', $idUserFinal, PDO::PARAM_INT);
        $stmtInsert->bindValue(':id_perangkat', $idPerangkat > 0 ? $idPerangkat : null, $idPerangkat > 0 ? PDO::PARAM_INT : PDO::PARAM_NULL);
        $stmtInsert->bindValue(':tanggal', $tanggal, PDO::PARAM_STR);
        $stmtInsert->bindValue(':hari', $hari, PDO::PARAM_INT);
        $stmtInsert->bindValue(':tinggi', (float) $tinggi);
        $stmtInsert->bindValue(':daun', $daun, PDO::PARAM_INT);
        $stmtInsert->bindValue(':warna', $warna, PDO::PARAM_STR);
        $stmtInsert->bindValue(':fase', $fase, PDO::PARAM_STR);
        $stmtInsert->bindValue(':catatan', $catatan !== '' ? $catatan : null, $catatan !== '' ? PDO::PARAM_STR : PDO::PARAM_NULL);
        $stmtInsert->execute();

        api_success([
            'id_log_pertumbuhan' => (int) db()->lastInsertId(),
            'id_user' => $idUserFinal,
            'id_perangkat' => $idPerangkat > 0 ? $idPerangkat : null,
            'tanggal' => $tanggal,
            'hari' => $hari,
            'tinggi' => round((float) $tinggi, 2),
            'daun' => $daun,
            'warna' => $warna,
            'fase' => $fase,
            'catatan' => $catatan !== '' ? $catatan : null,
        ], 'Data pertumbuhan berhasil disimpan.', 201);
    }

    if ($path === '/growth' && api_method_is('GET')) {
        $auth = api_require_user_or_vendor_session();

        $limit = (int) ($_GET['limit'] ?? 50);
        $page = (int) ($_GET['page'] ?? 1);

        if ($limit <= 0 || $limit > 200) {
            api_error('limit harus di antara 1 sampai 200.', 422, 'VALIDATION_ERROR');
        }
        if ($page <= 0) {
            api_error('page minimal 1.', 422, 'VALIDATION_ERROR');
        }

        $where = [];
        $params = [];

        $idUserQuery = isset($_GET['id_user']) ? (int) $_GET['id_user'] : 0;
        if ((string) $auth['role'] === 'user') {
            $idUserQuery = (int) $auth['id'];
        }
        if ($idUserQuery > 0) {
            $where[] = 'lp.id_user = :id_user';
            $params[':id_user'] = [$idUserQuery, PDO::PARAM_INT];
        }

        $idPerangkat = isset($_GET['id_perangkat']) ? (int) $_GET['id_perangkat'] : 0;
        if ($idPerangkat > 0) {
            if ((string) $auth['role'] === 'user') {
                $stmtDeviceOwner = db()->prepare('SELECT id_user_pemilik FROM perangkat_iot WHERE id_perangkat = :id_perangkat LIMIT 1');
                $stmtDeviceOwner->bindValue(':id_perangkat', $idPerangkat, PDO::PARAM_INT);
                $stmtDeviceOwner->execute();
                $owner = $stmtDeviceOwner->fetchColumn();
                if ($owner === false || (int) $owner !== (int) $auth['id']) {
                    api_error('User tidak berhak mengakses perangkat ini.', 403, 'FORBIDDEN');
                }
            }

            $where[] = 'lp.id_perangkat = :id_perangkat';
            $params[':id_perangkat'] = [$idPerangkat, PDO::PARAM_INT];
        }

        $dari = trim((string) ($_GET['dari'] ?? ''));
        if ($dari !== '') {
            if (!api_is_valid_date_ymd($dari)) {
                api_error('dari tidak valid. Gunakan format Y-m-d.', 422, 'VALIDATION_ERROR');
            }
            $where[] = 'lp.tanggal_pengamatan >= :dari';
            $params[':dari'] = [$dari, PDO::PARAM_STR];
        }

        $sampai = trim((string) ($_GET['sampai'] ?? ''));
        if ($sampai !== '') {
            if (!api_is_valid_date_ymd($sampai)) {
                api_error('sampai tidak valid. Gunakan format Y-m-d.', 422, 'VALIDATION_ERROR');
            }
            $where[] = 'lp.tanggal_pengamatan <= :sampai';
            $params[':sampai'] = [$sampai, PDO::PARAM_STR];
        }

        $whereSql = $where !== [] ? ('WHERE ' . implode(' AND ', $where)) : '';
        $offset = ($page - 1) * $limit;

        $stmtCount = db()->prepare(
            'SELECT COUNT(*)
             FROM log_pertumbuhan lp
             ' . $whereSql
        );
        foreach ($params as $key => [$value, $type]) {
            $stmtCount->bindValue($key, $value, $type);
        }
        $stmtCount->execute();
        $total = (int) $stmtCount->fetchColumn();

        $stmtData = db()->prepare(
            'SELECT lp.id_log_pertumbuhan, lp.id_user, lp.id_perangkat, lp.tanggal_pengamatan, lp.hari_ke,
                    lp.tinggi_tanaman_cm, lp.jumlah_daun, lp.warna_daun, lp.fase_tanaman, lp.catatan,
                    lp.dibuat_pada, lp.diubah_pada, p.kode_perangkat
             FROM log_pertumbuhan lp
             LEFT JOIN perangkat_iot p ON p.id_perangkat = lp.id_perangkat
             ' . $whereSql . '
             ORDER BY lp.tanggal_pengamatan ASC, lp.hari_ke ASC, lp.id_log_pertumbuhan ASC
             LIMIT :limit OFFSET :offset'
        );
        foreach ($params as $key => [$value, $type]) {
            $stmtData->bindValue($key, $value, $type);
        }
        $stmtData->bindValue(':limit', $limit, PDO::PARAM_INT);
        $stmtData->bindValue(':offset', $offset, PDO::PARAM_INT);
        $stmtData->execute();

        $items = [];
        foreach ($stmtData->fetchAll() as $row) {
            $items[] = [
                'id_log_pertumbuhan' => (int) $row['id_log_pertumbuhan'],
                'id_user' => (int) $row['id_user'],
                'id_perangkat' => $row['id_perangkat'] !== null ? (int) $row['id_perangkat'] : null,
                'kode_perangkat' => $row['kode_perangkat'] !== null ? (string) $row['kode_perangkat'] : null,
                'hari_ke' => (int) $row['hari_ke'],
                'tanggal_pengamatan' => (string) $row['tanggal_pengamatan'],
                'tinggi_tanaman_cm' => (float) $row['tinggi_tanaman_cm'],
                'jumlah_daun' => (int) $row['jumlah_daun'],
                'warna_daun' => (string) $row['warna_daun'],
                'fase_tanaman' => (string) $row['fase_tanaman'],
                'catatan' => $row['catatan'] !== null ? (string) $row['catatan'] : null,
                'dibuat_pada' => (string) $row['dibuat_pada'],
                'diubah_pada' => (string) $row['diubah_pada'],
            ];
        }

        api_success([
            'items' => $items,
            'meta' => [
                'page' => $page,
                'limit' => $limit,
                'total' => $total,
                'total_page' => (int) ceil($total / max(1, $limit)),
            ],
        ], 'Data pertumbuhan berhasil diambil.');
    }

    if ($path === '/dashboard/summary' && api_method_is('GET')) {
        $auth = api_require_user_or_vendor_session();

        $kodePerangkat = strtoupper(trim((string) ($_GET['kode_perangkat'] ?? '')));
        $where = [];
        $params = [];

        if ($kodePerangkat !== '') {
            $where[] = 'p.kode_perangkat = :kode_perangkat';
            $params[':kode_perangkat'] = [$kodePerangkat, PDO::PARAM_STR];
        }

        if ((string) $auth['role'] === 'user') {
            $where[] = 'p.id_user_pemilik = :id_user';
            $params[':id_user'] = [(int) $auth['id'], PDO::PARAM_INT];
        }

        $whereSql = $where !== [] ? ('WHERE ' . implode(' AND ', $where)) : '';

        $stmtDevice = db()->prepare(
            'SELECT p.id_perangkat, p.id_user_pemilik, p.kode_perangkat, p.nama_perangkat, p.status_perangkat, p.firmware_versi, p.terakhir_online
             FROM perangkat_iot p
             ' . $whereSql . '
             ORDER BY p.terakhir_online DESC, p.id_perangkat DESC
             LIMIT 1'
        );
        foreach ($params as $key => [$value, $type]) {
            $stmtDevice->bindValue($key, $value, $type);
        }
        $stmtDevice->execute();
        $device = $stmtDevice->fetch();

        if (!$device) {
            api_error('Perangkat tidak ditemukan untuk ringkasan dashboard.', 404, 'NOT_FOUND');
        }

        $kode = (string) $device['kode_perangkat'];
        $configKeys = [
            'telemetry_baterai_' . $kode,
            'telemetry_tegangan_' . $kode,
            'telemetry_wifi_' . $kode,
            'actuator_relay_1_' . $kode,
            'actuator_pump_' . $kode,
            'actuator_pump_durasi_' . $kode,
        ];
        $placeholders = implode(',', array_fill(0, count($configKeys), '?'));
        $stmtConfig = db()->prepare('SELECT kunci_konfigurasi, nilai_konfigurasi FROM konfigurasi_sistem WHERE kunci_konfigurasi IN (' . $placeholders . ')');
        foreach ($configKeys as $i => $key) {
            $stmtConfig->bindValue($i + 1, $key, PDO::PARAM_STR);
        }
        $stmtConfig->execute();

        $cfg = [];
        foreach ($stmtConfig->fetchAll() as $rowCfg) {
            $cfg[(string) $rowCfg['kunci_konfigurasi']] = (string) $rowCfg['nilai_konfigurasi'];
        }

        $stmtSensor = db()->prepare(
            'SELECT ds.nilai_olah, ds.satuan, ds.status_nilai, js.kode_sensor
             FROM data_sensor ds
             INNER JOIN sensor_terpasang st ON st.id_sensor_terpasang = ds.id_sensor_terpasang
             INNER JOIN jenis_sensor js ON js.id_jenis_sensor = st.id_jenis_sensor
             WHERE st.id_perangkat = :id_perangkat
             ORDER BY ds.waktu_terima_server DESC, ds.id_data_sensor DESC'
        );
        $stmtSensor->bindValue(':id_perangkat', (int) $device['id_perangkat'], PDO::PARAM_INT);
        $stmtSensor->execute();

        $sensorMap = [];
        foreach ($stmtSensor->fetchAll() as $sensorRow) {
            $kodeSensor = (string) $sensorRow['kode_sensor'];
            if (array_key_exists($kodeSensor, $sensorMap)) {
                continue;
            }
            $sensorMap[$kodeSensor] = (float) $sensorRow['nilai_olah'];
        }

        api_success([
            'device' => [
                'id_perangkat' => (int) $device['id_perangkat'],
                'kode_perangkat' => $kode,
                'nama_perangkat' => (string) $device['nama_perangkat'],
                'status_perangkat' => (string) $device['status_perangkat'],
                'terakhir_online' => (string) ($device['terakhir_online'] ?? ''),
                'firmware_versi' => (string) ($device['firmware_versi'] ?? ''),
                'baterai_9v_persen' => isset($cfg['telemetry_baterai_' . $kode]) ? (float) $cfg['telemetry_baterai_' . $kode] : null,
                'tegangan_baterai' => isset($cfg['telemetry_tegangan_' . $kode]) ? (float) $cfg['telemetry_tegangan_' . $kode] : null,
                'kualitas_wifi_dbm' => isset($cfg['telemetry_wifi_' . $kode]) ? (int) $cfg['telemetry_wifi_' . $kode] : null,
            ],
            'sensor' => $sensorMap,
            'actuator' => [
                'relay_1' => isset($cfg['actuator_relay_1_' . $kode]) ? (int) $cfg['actuator_relay_1_' . $kode] : null,
                'pump_state' => isset($cfg['actuator_pump_' . $kode]) ? (int) $cfg['actuator_pump_' . $kode] : null,
                'pump_durasi_detik' => isset($cfg['actuator_pump_durasi_' . $kode]) ? (int) $cfg['actuator_pump_durasi_' . $kode] : null,
            ],
        ], 'Ringkasan dashboard berhasil diambil.');
    }

    if ($path === '/vendor/login' && api_method_is('POST')) {
        start_secure_session();
        $body = api_get_json_body();
        $username = trim((string) ($body['username'] ?? ''));
        $password = (string) ($body['password'] ?? '');

        if ($username === '' || $password === '') {
            api_error('username dan password wajib diisi.', 422, 'VALIDATION_ERROR');
        }

        $stmt = db()->prepare(
            'SELECT u.id_user, u.username, u.nama_lengkap, u.email, u.password_hash, u.status_akun, r.nama_role
             FROM users u
             INNER JOIN roles r ON r.id_role = u.id_role
             WHERE u.username = :username
             LIMIT 1'
        );
        $stmt->bindValue(':username', $username, PDO::PARAM_STR);
        $stmt->execute();
        $row = $stmt->fetch();

        $isValid = $row
            && (string) ($row['status_akun'] ?? '') === 'aktif'
            && (string) ($row['nama_role'] ?? '') === 'vendor'
            && password_verify($password, (string) ($row['password_hash'] ?? ''));

        if (!$isValid) {
            api_error('Login vendor gagal. Periksa username/password.', 401, 'UNAUTHORIZED');
        }

        session_regenerate_id(true);
        clear_login_attempts();

        $_SESSION['auth_user'] = [
            'id' => (int) $row['id_user'],
            'username' => (string) $row['username'],
            'name' => (string) $row['nama_lengkap'],
            'email' => (string) $row['email'],
            'role' => (string) $row['nama_role'],
            'login_at' => date('Y-m-d H:i:s'),
        ];

        api_success([
            'user' => [
                'id' => (int) $row['id_user'],
                'username' => (string) $row['username'],
                'name' => (string) $row['nama_lengkap'],
                'role' => (string) $row['nama_role'],
            ],
            'csrf' => csrf_token(),
            'session' => 'Login berhasil. Simpan cookie session untuk request berikutnya.',
        ], 'Login vendor berhasil.');
    }

    if ($path === '/vendor/logout' && api_method_is('POST')) {
        start_secure_session();
        api_verify_csrf_from_request();
        $_SESSION = [];

        if (ini_get('session.use_cookies')) {
            $params = session_get_cookie_params();
            setcookie(session_name(), '', time() - 42000, $params['path'], $params['domain'], (bool) $params['secure'], (bool) $params['httponly']);
        }

        session_destroy();
        api_success([], 'Logout vendor berhasil.');
    }

    if ($path === '/vendor/me' && api_method_is('GET')) {
        $vendor = api_require_vendor_session();
        api_success([
            'user' => $vendor,
            'csrf' => csrf_token(),
        ], 'Session vendor aktif.');
    }

    if ($path === '/vendor/dashboard/overview' && api_method_is('GET')) {
        api_require_vendor_session();

        $deviceStats = db()->query(
            'SELECT
                COUNT(*) AS total,
                SUM(status_perangkat = "online") AS online,
                SUM(status_perangkat = "offline") AS offline,
                SUM(status_perangkat = "maintenance") AS maintenance
             FROM perangkat_iot'
        )->fetch();

        $userStats = db()->query(
            'SELECT
                COUNT(*) AS total,
                SUM(status_akun = "aktif") AS aktif
             FROM users'
        )->fetch();

        $sensorStats = db()->query(
            'SELECT COUNT(*) AS total_24h
             FROM data_sensor
             WHERE waktu_terima_server >= DATE_SUB(NOW(), INTERVAL 24 HOUR)'
        )->fetch();

        $calibrationStats = db()->query(
            'SELECT COUNT(*) AS total_7d
             FROM uji_error_sensor
             WHERE waktu_uji >= DATE_SUB(NOW(), INTERVAL 7 DAY)'
        )->fetch();

        api_success([
            'devices' => [
                'total' => (int) ($deviceStats['total'] ?? 0),
                'online' => (int) ($deviceStats['online'] ?? 0),
                'offline' => (int) ($deviceStats['offline'] ?? 0),
                'maintenance' => (int) ($deviceStats['maintenance'] ?? 0),
            ],
            'users' => [
                'total' => (int) ($userStats['total'] ?? 0),
                'aktif' => (int) ($userStats['aktif'] ?? 0),
            ],
            'sensors' => [
                'readings_24h' => (int) ($sensorStats['total_24h'] ?? 0),
            ],
            'calibrations' => [
                'count_7d' => (int) ($calibrationStats['total_7d'] ?? 0),
            ],
            'server_time' => date('Y-m-d H:i:s'),
        ], 'Ringkasan dashboard vendor berhasil diambil.');
    }

    if ($path === '/vendor/system/users' && api_method_is('GET')) {
        api_require_vendor_session();

        $limit = (int) ($_GET['limit'] ?? 20);
        $page = (int) ($_GET['page'] ?? 1);
        if ($limit <= 0 || $limit > 200) {
            api_error('limit harus di antara 1 sampai 200.', 422, 'VALIDATION_ERROR');
        }
        if ($page <= 0) {
            api_error('page minimal 1.', 422, 'VALIDATION_ERROR');
        }

        $search = trim((string) ($_GET['search'] ?? ''));
        $where = [];
        $params = [];

        if ($search !== '') {
            $where[] = '(u.username LIKE :search OR u.nama_lengkap LIKE :search OR u.email LIKE :search)';
            $params[':search'] = ['%' . $search . '%', PDO::PARAM_STR];
        }

        $whereSql = $where !== [] ? ('WHERE ' . implode(' AND ', $where)) : '';
        $offset = ($page - 1) * $limit;

        $stmtCount = db()->prepare(
            'SELECT COUNT(*)
             FROM users u
             INNER JOIN roles r ON r.id_role = u.id_role
             ' . $whereSql
        );
        foreach ($params as $key => [$value, $type]) {
            $stmtCount->bindValue($key, $value, $type);
        }
        $stmtCount->execute();
        $total = (int) $stmtCount->fetchColumn();

        $stmt = db()->prepare(
            'SELECT u.id_user, u.username, u.nama_lengkap, u.email, u.no_telepon, u.alamat, u.foto_url, u.status_akun, r.nama_role, u.dibuat_pada
             FROM users u
             INNER JOIN roles r ON r.id_role = u.id_role
             ' . $whereSql . '
             ORDER BY u.id_user DESC
             LIMIT :limit OFFSET :offset'
        );
        foreach ($params as $key => [$value, $type]) {
            $stmt->bindValue($key, $value, $type);
        }
        $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
        $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
        $stmt->execute();

        $items = [];
        foreach ($stmt->fetchAll() as $row) {
            $items[] = [
                'id_user' => (int) $row['id_user'],
                'username' => (string) $row['username'],
                'nama_lengkap' => (string) $row['nama_lengkap'],
                'email' => (string) $row['email'],
                'no_telepon' => (string) ($row['no_telepon'] ?? ''),
                'alamat' => (string) ($row['alamat'] ?? ''),
                'foto_url' => (string) ($row['foto_url'] ?? ''),
                'status_akun' => (string) $row['status_akun'],
                'nama_role' => (string) $row['nama_role'],
                'dibuat_pada' => (string) $row['dibuat_pada'],
            ];
        }

        api_success([
            'items' => $items,
            'meta' => [
                'page' => $page,
                'limit' => $limit,
                'total' => $total,
                'total_page' => (int) ceil($total / max(1, $limit)),
            ],
        ], 'Data user sistem berhasil diambil.');
    }

    if ($path === '/vendor/system/users' && api_method_is('POST')) {
        api_require_vendor_session();
        $body = api_get_request_payload();
        api_verify_csrf_from_request($body);

        $username = trim((string) ($body['username'] ?? ''));
        $email = trim((string) ($body['email'] ?? ''));
        $password = (string) ($body['password'] ?? '');
        $namaLengkap = trim((string) ($body['nama_lengkap'] ?? ''));
        $noTelepon = trim((string) ($body['no_telepon'] ?? ''));
        $alamat = trim((string) ($body['alamat'] ?? ''));
        $fotoUrl = trim((string) ($body['foto_url'] ?? ''));
        $statusAkun = trim((string) ($body['status_akun'] ?? 'aktif'));
        $role = trim((string) ($body['nama_role'] ?? 'user'));

        if ($username === '' || $email === '' || $password === '' || $namaLengkap === '') {
            api_error('username, email, password, dan nama_lengkap wajib diisi.', 422, 'VALIDATION_ERROR');
        }

        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            api_error('Format email tidak valid.', 422, 'VALIDATION_ERROR');
        }

        if (mb_strlen($password) < 6) {
            api_error('password minimal 6 karakter.', 422, 'VALIDATION_ERROR');
        }

        if (!in_array($statusAkun, ['aktif', 'nonaktif', 'ditangguhkan'], true)) {
            api_error('status_akun tidak valid.', 422, 'VALIDATION_ERROR');
        }

        if (!in_array($role, ['user', 'vendor'], true)) {
            api_error('nama_role tidak valid.', 422, 'VALIDATION_ERROR');
        }

        $fotoUrl = api_store_user_photo_upload($_FILES['foto_profile'] ?? null, 0);
        if ($fotoUrl === null && array_key_exists('foto_url', $body)) {
            $fotoUrl = trim((string) $body['foto_url']);
        }

        $stmtRole = db()->prepare('SELECT id_role FROM roles WHERE nama_role = :nama_role LIMIT 1');
        $stmtRole->bindValue(':nama_role', $role, PDO::PARAM_STR);
        $stmtRole->execute();
        $idRole = (int) $stmtRole->fetchColumn();
        if ($idRole <= 0) {
            api_error('Role tidak ditemukan.', 422, 'VALIDATION_ERROR');
        }

        $stmtExists = db()->prepare('SELECT id_user FROM users WHERE username = :username OR email = :email LIMIT 1');
        $stmtExists->bindValue(':username', $username, PDO::PARAM_STR);
        $stmtExists->bindValue(':email', $email, PDO::PARAM_STR);
        $stmtExists->execute();
        if ($stmtExists->fetch()) {
            api_error('username atau email sudah terdaftar.', 409, 'CONFLICT');
        }

        $stmt = db()->prepare(
            'INSERT INTO users (id_role, username, email, password_hash, nama_lengkap, no_telepon, alamat, foto_url, status_akun, dibuat_pada, diubah_pada)
             VALUES (:id_role, :username, :email, :password_hash, :nama_lengkap, :no_telepon, :alamat, :foto_url, :status_akun, NOW(), NOW())'
        );
        $stmt->bindValue(':id_role', $idRole, PDO::PARAM_INT);
        $stmt->bindValue(':username', $username, PDO::PARAM_STR);
        $stmt->bindValue(':email', $email, PDO::PARAM_STR);
        $stmt->bindValue(':password_hash', password_hash($password, PASSWORD_DEFAULT), PDO::PARAM_STR);
        $stmt->bindValue(':nama_lengkap', $namaLengkap, PDO::PARAM_STR);
        $stmt->bindValue(':no_telepon', $noTelepon !== '' ? $noTelepon : null, $noTelepon !== '' ? PDO::PARAM_STR : PDO::PARAM_NULL);
        $stmt->bindValue(':alamat', $alamat !== '' ? $alamat : null, $alamat !== '' ? PDO::PARAM_STR : PDO::PARAM_NULL);
        $stmt->bindValue(':foto_url', $fotoUrl !== '' ? $fotoUrl : null, $fotoUrl !== '' ? PDO::PARAM_STR : PDO::PARAM_NULL);
        $stmt->bindValue(':status_akun', $statusAkun, PDO::PARAM_STR);
        $stmt->execute();

        api_success([
            'id_user' => (int) db()->lastInsertId(),
        ], 'User berhasil dibuat.', 201);
    }
    if (preg_match('#^/vendor/system/users/(\d+)$#', $path, $matches) && api_method_is('POST')) {
        api_require_vendor_session();
        $body = api_get_request_payload();
        api_verify_csrf_from_request($body);

        $methodOverride = strtoupper(trim((string) ($body['_method'] ?? ($_SERVER['HTTP_X_HTTP_METHOD_OVERRIDE'] ?? ''))));
        if ($methodOverride !== 'PATCH') {
            api_error('Metode tidak diizinkan.', 405, 'METHOD_NOT_ALLOWED');
        }

        api_update_vendor_user_record((int) ($matches[1] ?? 0), $body);
    }

    if (preg_match('#^/vendor/system/users/(\d+)$#', $path, $matches) && api_method_is('PATCH')) {
        api_require_vendor_session();
        $body = api_get_request_payload();
        api_verify_csrf_from_request($body);
        api_update_vendor_user_record((int) ($matches[1] ?? 0), $body);
    }

    if (preg_match('#^/vendor/system/users/(\d+)$#', $path, $matches) && api_method_is('DELETE')) {
        $vendor = api_require_vendor_session();
        api_verify_csrf_from_request();

        $idUser = (int) ($matches[1] ?? 0);
        if ($idUser <= 0) {
            api_error('id_user tidak valid.', 422, 'VALIDATION_ERROR');
        }

        // Cegah penghapusan akun vendor utama (id_user = 1 atau akun sendiri)
        if ($idUser === (int) $vendor['id']) {
            api_error('Tidak dapat menghapus akun Anda sendiri.', 403, 'FORBIDDEN');
        }

        $stmtCheck = db()->prepare(
            'SELECT u.id_user, r.nama_role FROM users u
             INNER JOIN roles r ON r.id_role = u.id_role
             WHERE u.id_user = :id_user LIMIT 1'
        );
        $stmtCheck->bindValue(':id_user', $idUser, PDO::PARAM_INT);
        $stmtCheck->execute();
        $userRow = $stmtCheck->fetch();

        if (!$userRow) {
            api_error('User tidak ditemukan.', 404, 'NOT_FOUND');
        }

        // Cegah hapus vendor utama (id_user = 1)
        if ($idUser === 1) {
            api_error('Tidak dapat menghapus akun vendor utama.', 403, 'FORBIDDEN');
        }

        $stmtDelete = db()->prepare('DELETE FROM users WHERE id_user = :id_user LIMIT 1');
        $stmtDelete->bindValue(':id_user', $idUser, PDO::PARAM_INT);
        $stmtDelete->execute();

        if ($stmtDelete->rowCount() <= 0) {
            api_error('Gagal menghapus user.', 500, 'INTERNAL_SERVER_ERROR');
        }

        api_success(['id_user' => $idUser], 'User berhasil dihapus.');
    }

    if ($path === '/vendor/system/devices' && api_method_is('GET')) {
        api_require_vendor_session();

        $page = max(1, (int) ($_GET['page'] ?? 1));
        $limit = max(1, min(100, (int) ($_GET['limit'] ?? 20)));
        $offset = ($page - 1) * $limit;
        $search = trim((string) ($_GET['search'] ?? ''));
        $statusFilter = trim((string) ($_GET['status'] ?? ''));

        $where = [];
        $params = [];

        if ($search !== '') {
            $where[] = '(p.kode_perangkat LIKE :search OR p.nama_perangkat LIKE :search OR u.nama_lengkap LIKE :search)';
            $params[':search'] = ['%' . $search . '%', PDO::PARAM_STR];
        }

        if (in_array($statusFilter, ['online', 'offline', 'maintenance'], true)) {
            $where[] = 'p.status_perangkat = :status';
            $params[':status'] = [$statusFilter, PDO::PARAM_STR];
        }

        $whereSql = $where !== [] ? ('WHERE ' . implode(' AND ', $where)) : '';

        $stmtCount = db()->prepare(
            'SELECT COUNT(*)
             FROM perangkat_iot p
             INNER JOIN users u ON u.id_user = p.id_user_pemilik
             ' . $whereSql
        );
        foreach ($params as $key => [$value, $type]) {
            $stmtCount->bindValue($key, $value, $type);
        }
        $stmtCount->execute();
        $total = (int) $stmtCount->fetchColumn();

        $stmt = db()->prepare(
            'SELECT p.id_perangkat, p.kode_perangkat, p.nama_perangkat, p.lokasi_perangkat, p.status_perangkat,
                    p.terakhir_online, p.firmware_versi, p.id_user_pemilik AS id_user, u.nama_lengkap
             FROM perangkat_iot p
             INNER JOIN users u ON u.id_user = p.id_user_pemilik
             ' . $whereSql . '
             ORDER BY p.id_perangkat DESC
             LIMIT :limit OFFSET :offset'
        );
        foreach ($params as $key => [$value, $type]) {
            $stmt->bindValue($key, $value, $type);
        }
        $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
        $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
        $stmt->execute();

        $items = [];
        foreach ($stmt->fetchAll() as $row) {
            $items[] = [
                'id_perangkat' => (int) $row['id_perangkat'],
                'kode_perangkat' => (string) $row['kode_perangkat'],
                'nama_perangkat' => (string) $row['nama_perangkat'],
                'lokasi_perangkat' => (string) ($row['lokasi_perangkat'] ?? ''),
                'status_perangkat' => (string) $row['status_perangkat'],
                'terakhir_online' => (string) ($row['terakhir_online'] ?? ''),
                'firmware_versi' => (string) ($row['firmware_versi'] ?? ''),
                'id_user_pemilik' => (int) $row['id_user'],
                'nama_pemilik' => (string) $row['nama_lengkap'],
            ];
        }

        api_success([
            'items' => $items,
            'meta' => [
                'page' => $page,
                'limit' => $limit,
                'total' => $total,
                'total_page' => (int) ceil($total / max(1, $limit)),
            ],
        ], 'Data perangkat sistem berhasil diambil.');
    }

    if (preg_match('#^/vendor/system/devices/([A-Z0-9\-]+)/status$#', $path, $matches) && api_method_is('PATCH')) {
        api_require_vendor_session();
        $kodePerangkat = strtoupper((string) ($matches[1] ?? ''));
        $body = api_get_json_body();
        api_verify_csrf_from_request($body);
        $status = trim((string) ($body['status_perangkat'] ?? ''));

        if (!in_array($status, ['online', 'offline', 'maintenance'], true)) {
            api_error('status_perangkat tidak valid.', 422, 'VALIDATION_ERROR');
        }

        $stmtCheck = db()->prepare('SELECT id_perangkat FROM perangkat_iot WHERE kode_perangkat = :kode LIMIT 1');
        $stmtCheck->bindValue(':kode', $kodePerangkat, PDO::PARAM_STR);
        $stmtCheck->execute();
        if (!$stmtCheck->fetch()) {
            api_error('Perangkat tidak ditemukan.', 404, 'NOT_FOUND');
        }

        $stmt = db()->prepare('UPDATE perangkat_iot SET status_perangkat = :status, diubah_pada = NOW() WHERE kode_perangkat = :kode');
        $stmt->bindValue(':status', $status, PDO::PARAM_STR);
        $stmt->bindValue(':kode', $kodePerangkat, PDO::PARAM_STR);
        $stmt->execute();

        api_success([
            'kode_perangkat' => $kodePerangkat,
            'status_perangkat' => $status,
        ], 'Status perangkat berhasil diperbarui.');
    }

    if ($path === '/vendor/reports/summary' && api_method_is('GET')) {
        api_require_vendor_session();

        $kodePerangkat = strtoupper(trim((string) ($_GET['kode_perangkat'] ?? '')));
        $dari = trim((string) ($_GET['dari'] ?? ''));
        $sampai = trim((string) ($_GET['sampai'] ?? ''));

        $where = [];
        $params = [];

        if ($kodePerangkat !== '') {
            $where[] = 'p.kode_perangkat = :kode_perangkat';
            $params[':kode_perangkat'] = [$kodePerangkat, PDO::PARAM_STR];
        }

        if ($dari !== '') {
            if (!api_is_valid_datetime($dari)) {
                api_error('dari tidak valid. Gunakan format Y-m-d H:i:s.', 422, 'VALIDATION_ERROR');
            }
            $where[] = 'ds.waktu_terima_server >= :dari';
            $params[':dari'] = [$dari, PDO::PARAM_STR];
        }

        if ($sampai !== '') {
            if (!api_is_valid_datetime($sampai)) {
                api_error('sampai tidak valid. Gunakan format Y-m-d H:i:s.', 422, 'VALIDATION_ERROR');
            }
            $where[] = 'ds.waktu_terima_server <= :sampai';
            $params[':sampai'] = [$sampai, PDO::PARAM_STR];
        }

        $whereSql = $where !== [] ? ('WHERE ' . implode(' AND ', $where)) : '';

        $sqlSensor =
            'SELECT js.kode_sensor, js.nama_sensor,
                    COUNT(*) AS total_data,
                    AVG(ds.nilai_olah) AS rata_nilai,
                    MIN(ds.nilai_olah) AS min_nilai,
                    MAX(ds.nilai_olah) AS max_nilai,
                    MAX(ds.waktu_terima_server) AS terakhir_data
             FROM data_sensor ds
             INNER JOIN sensor_terpasang st ON st.id_sensor_terpasang = ds.id_sensor_terpasang
             INNER JOIN jenis_sensor js ON js.id_jenis_sensor = st.id_jenis_sensor
             INNER JOIN perangkat_iot p ON p.id_perangkat = st.id_perangkat
             ' . $whereSql . '
             GROUP BY js.kode_sensor, js.nama_sensor
             ORDER BY js.kode_sensor ASC';

        $stmtSensor = db()->prepare($sqlSensor);
        foreach ($params as $key => [$value, $type]) {
            $stmtSensor->bindValue($key, $value, $type);
        }
        $stmtSensor->execute();

        $sensorItems = [];
        foreach ($stmtSensor->fetchAll() as $row) {
            $sensorItems[] = [
                'kode_sensor' => (string) $row['kode_sensor'],
                'nama_sensor' => (string) $row['nama_sensor'],
                'total_data' => (int) $row['total_data'],
                'rata_nilai' => $row['rata_nilai'] !== null ? round((float) $row['rata_nilai'], 4) : null,
                'min_nilai' => $row['min_nilai'] !== null ? (float) $row['min_nilai'] : null,
                'max_nilai' => $row['max_nilai'] !== null ? (float) $row['max_nilai'] : null,
                'terakhir_data' => (string) ($row['terakhir_data'] ?? ''),
            ];
        }

        $sqlCalibration =
            'SELECT p.kode_perangkat,
                    COUNT(*) AS total_uji,
                    SUM(u.status_lulus = 1) AS total_lulus,
                    AVG(u.error_persen) AS rata_error_persen,
                    MAX(u.waktu_uji) AS terakhir_uji
             FROM uji_error_sensor u
             INNER JOIN sensor_terpasang st ON st.id_sensor_terpasang = u.id_sensor_terpasang
             INNER JOIN jenis_sensor js ON js.id_jenis_sensor = st.id_jenis_sensor
             INNER JOIN perangkat_iot p ON p.id_perangkat = st.id_perangkat
             WHERE js.kode_sensor = "PH4502C"' . ($kodePerangkat !== '' ? ' AND p.kode_perangkat = :kode_perangkat_cal' : '') . '
             GROUP BY p.kode_perangkat
             ORDER BY terakhir_uji DESC';

        $stmtCalibration = db()->prepare($sqlCalibration);
        if ($kodePerangkat !== '') {
            $stmtCalibration->bindValue(':kode_perangkat_cal', $kodePerangkat, PDO::PARAM_STR);
        }
        $stmtCalibration->execute();

        $calibrationItems = [];
        foreach ($stmtCalibration->fetchAll() as $row) {
            $calibrationItems[] = [
                'kode_perangkat' => (string) $row['kode_perangkat'],
                'total_uji' => (int) $row['total_uji'],
                'total_lulus' => (int) $row['total_lulus'],
                'rata_error_persen' => $row['rata_error_persen'] !== null ? round((float) $row['rata_error_persen'], 4) : null,
                'terakhir_uji' => (string) ($row['terakhir_uji'] ?? ''),
            ];
        }

        api_success([
            'sensor_summary' => $sensorItems,
            'calibration_summary' => $calibrationItems,
            'filter' => [
                'kode_perangkat' => $kodePerangkat !== '' ? $kodePerangkat : null,
                'dari' => $dari !== '' ? $dari : null,
                'sampai' => $sampai !== '' ? $sampai : null,
            ],
        ], 'Ringkasan laporan vendor berhasil diambil.');
    }

    if ($path === '/devices/register' && api_method_is('POST')) {
        api_require_vendor_session();
        $body = api_get_json_body();
        api_verify_csrf_from_request($body);

        $kodePerangkat = strtoupper(trim((string) ($body['kode_perangkat'] ?? '')));
        $namaPerangkat = trim((string) ($body['nama_perangkat'] ?? ''));
        $idUserPemilik = (int) ($body['id_user_pemilik'] ?? 0);
        $lokasi = trim((string) ($body['lokasi_perangkat'] ?? ''));
        $espChipId = trim((string) ($body['esp_chip_id'] ?? ''));
        $firmware = trim((string) ($body['firmware_versi'] ?? ''));

        if ($kodePerangkat === '' || $namaPerangkat === '' || $idUserPemilik <= 0) {
            api_error('kode_perangkat, nama_perangkat, dan id_user_pemilik wajib diisi.', 422, 'VALIDATION_ERROR');
        }

        if (!api_is_valid_device_code($kodePerangkat)) {
            api_error('Format kode_perangkat tidak valid. Gunakan format ENV-OWNER-SEQ.', 422, 'VALIDATION_ERROR');
        }

        $stmtUser = db()->prepare('SELECT id_user FROM users WHERE id_user = :id_user LIMIT 1');
        $stmtUser->bindValue(':id_user', $idUserPemilik, PDO::PARAM_INT);
        $stmtUser->execute();

        if (!$stmtUser->fetch()) {
            api_error('id_user_pemilik tidak ditemukan.', 422, 'VALIDATION_ERROR');
        }

        $stmtExists = db()->prepare('SELECT id_perangkat FROM perangkat_iot WHERE kode_perangkat = :kode LIMIT 1');
        $stmtExists->bindValue(':kode', $kodePerangkat, PDO::PARAM_STR);
        $stmtExists->execute();

        if ($stmtExists->fetch()) {
            api_error('kode_perangkat sudah terdaftar.', 409, 'CONFLICT');
        }

        db()->beginTransaction();

        $stmtInsertDevice = db()->prepare(
            'INSERT INTO perangkat_iot
            (id_user_pemilik, kode_perangkat, nama_perangkat, lokasi_perangkat, esp_chip_id, firmware_versi, status_perangkat, terakhir_online)
            VALUES (:id_user, :kode, :nama, :lokasi, :chip, :firmware, :status, NULL)'
        );
        $stmtInsertDevice->bindValue(':id_user', $idUserPemilik, PDO::PARAM_INT);
        $stmtInsertDevice->bindValue(':kode', $kodePerangkat, PDO::PARAM_STR);
        $stmtInsertDevice->bindValue(':nama', $namaPerangkat, PDO::PARAM_STR);
        $stmtInsertDevice->bindValue(':lokasi', $lokasi !== '' ? $lokasi : null, $lokasi !== '' ? PDO::PARAM_STR : PDO::PARAM_NULL);
        $stmtInsertDevice->bindValue(':chip', $espChipId !== '' ? $espChipId : null, $espChipId !== '' ? PDO::PARAM_STR : PDO::PARAM_NULL);
        $stmtInsertDevice->bindValue(':firmware', $firmware !== '' ? $firmware : null, $firmware !== '' ? PDO::PARAM_STR : PDO::PARAM_NULL);
        $stmtInsertDevice->bindValue(':status', 'offline', PDO::PARAM_STR);
        $stmtInsertDevice->execute();

        $idPerangkat = (int) db()->lastInsertId();
        $plainToken = bin2hex(random_bytes(32));
        $storedToken = hash('sha256', $plainToken);

        $stmtInsertToken = db()->prepare(
            'INSERT INTO token_api_perangkat (id_perangkat, token_hash, token_label, berlaku_sampai, aktif)
             VALUES (:id_perangkat, :token_hash, :token_label, DATE_ADD(NOW(), INTERVAL 365 DAY), 1)'
        );
        $stmtInsertToken->bindValue(':id_perangkat', $idPerangkat, PDO::PARAM_INT);
        $stmtInsertToken->bindValue(':token_hash', $storedToken, PDO::PARAM_STR);
        $stmtInsertToken->bindValue(':token_label', 'token-' . strtolower($kodePerangkat), PDO::PARAM_STR);
        $stmtInsertToken->execute();

        $stmtProvision = db()->prepare(
            'INSERT INTO sensor_terpasang
            (id_perangkat, id_jenis_sensor, label_sensor, pin_mcu, kalibrasi_offset, kalibrasi_skala, aktif)
            SELECT
                :id_perangkat,
                js.id_jenis_sensor,
                CASE js.kode_sensor
                    WHEN "YL69" THEN "Kelembaban Sensor"
                    WHEN "DHT22" THEN "Suhu Sensor"
                    WHEN "DHT22_HUM" THEN "Kelembaban Udara Sensor"
                    WHEN "PH4502C" THEN "pH Sensor"
                    ELSE "Sensor "
                END,
                CASE js.kode_sensor
                    WHEN "YL69" THEN "GPIO34"
                    WHEN "DHT22" THEN "GPIO27"
                    WHEN "DHT22_HUM" THEN "GPIO27"
                    WHEN "PH4502C" THEN "GPIO35"
                    ELSE NULL
                END,
                0.0000,
                1.0000,
                1
            FROM jenis_sensor js
            WHERE js.kode_sensor IN ("YL69", "DHT22", "PH4502C", "DHT22_HUM")
              AND NOT EXISTS (
                  SELECT 1
                  FROM sensor_terpasang st
                WHERE st.id_perangkat = :id_perangkat_check
                    AND st.id_jenis_sensor = js.id_jenis_sensor
              )'
        );
        $stmtProvision->bindValue(':id_perangkat', $idPerangkat, PDO::PARAM_INT);
        $stmtProvision->bindValue(':id_perangkat_check', $idPerangkat, PDO::PARAM_INT);
        $stmtProvision->execute();

        $stmtCountProvision = db()->prepare('SELECT COUNT(*) FROM sensor_terpasang WHERE id_perangkat = :id_perangkat AND aktif = 1');
        $stmtCountProvision->bindValue(':id_perangkat', $idPerangkat, PDO::PARAM_INT);
        $stmtCountProvision->execute();
        $jumlahSensorProvisioned = (int) $stmtCountProvision->fetchColumn();

        db()->commit();

        api_success([
            'id_perangkat' => $idPerangkat,
            'kode_perangkat' => $kodePerangkat,
            'token' => $plainToken,
            'sensor_terpasang_aktif' => $jumlahSensorProvisioned,
            'token_note' => 'Simpan token ini. Token hanya ditampilkan sekali saat register.',
        ], 'Perangkat berhasil didaftarkan.', 201);
    }

    if ($path === '/devices/auth' && api_method_is('POST')) {
        $body = api_get_json_body();
        $kodePerangkat = strtoupper(trim((string) ($body['kode_perangkat'] ?? '')));
        $token = trim((string) ($body['token'] ?? ''));

        if ($kodePerangkat === '' || $token === '') {
            api_error('kode_perangkat dan token wajib diisi.', 422, 'VALIDATION_ERROR');
        }

        $stmt = db()->prepare(
            'SELECT p.id_perangkat, p.kode_perangkat, p.id_user_pemilik, p.status_perangkat
             FROM perangkat_iot p
             INNER JOIN token_api_perangkat t ON t.id_perangkat = p.id_perangkat
             WHERE p.kode_perangkat = :kode
               AND t.aktif = 1
               AND (t.berlaku_sampai IS NULL OR t.berlaku_sampai >= NOW())
               AND t.token_hash IN (:token_plain, :token_hash)
             ORDER BY t.id_token DESC
             LIMIT 1'
        );
        $stmt->bindValue(':kode', $kodePerangkat, PDO::PARAM_STR);
        $stmt->bindValue(':token_plain', $token, PDO::PARAM_STR);
        $stmt->bindValue(':token_hash', hash('sha256', $token), PDO::PARAM_STR);
        $stmt->execute();
        $row = $stmt->fetch();

        if (!$row) {
            api_error('Token perangkat tidak valid atau kadaluarsa.', 401, 'UNAUTHORIZED');
        }

        api_success([
            'id_perangkat' => (int) $row['id_perangkat'],
            'kode_perangkat' => (string) $row['kode_perangkat'],
            'id_user_pemilik' => (int) $row['id_user_pemilik'],
            'status_perangkat' => (string) $row['status_perangkat'],
        ], 'Autentikasi perangkat berhasil.');
    }

    if ($path === '/devices/telemetry' && api_method_is('POST')) {
        $device = api_require_device_token();
        $body = api_get_json_body();

        $status = trim((string) ($body['status_perangkat'] ?? 'online'));
        $firmware = trim((string) ($body['firmware_versi'] ?? ''));
        $battery = $body['baterai_9v_persen'] ?? null;
        $voltage = $body['tegangan_baterai'] ?? null;
        $wifi = $body['kualitas_wifi_dbm'] ?? null;

        $statusValid = ['online', 'offline', 'maintenance'];
        if (!in_array($status, $statusValid, true)) {
            api_error('status_perangkat tidak valid.', 422, 'VALIDATION_ERROR');
        }

        if ($battery !== null && (!is_numeric($battery) || (float) $battery < 0 || (float) $battery > 100)) {
            api_error('baterai_9v_persen harus bernilai 0 sampai 100.', 422, 'VALIDATION_ERROR');
        }

        if ($voltage !== null && (!is_numeric($voltage) || (float) $voltage < 0 || (float) $voltage > 20)) {
            api_error('tegangan_baterai tidak valid.', 422, 'VALIDATION_ERROR');
        }

        if ($wifi !== null && (!is_numeric($wifi) || (int) $wifi < -120 || (int) $wifi > 0)) {
            api_error('kualitas_wifi_dbm tidak valid.', 422, 'VALIDATION_ERROR');
        }

        $stmt = db()->prepare(
            'UPDATE perangkat_iot
             SET status_perangkat = :status,
                 firmware_versi = COALESCE(NULLIF(:firmware, ""), firmware_versi),
                 terakhir_online = NOW()
             WHERE id_perangkat = :id_perangkat'
        );
        $stmt->bindValue(':status', $status, PDO::PARAM_STR);
        $stmt->bindValue(':firmware', $firmware, PDO::PARAM_STR);
        $stmt->bindValue(':id_perangkat', (int) $device['id_perangkat'], PDO::PARAM_INT);
        $stmt->execute();

        $ownerId = (int) $device['id_user_pemilik'];
        $kode = (string) $device['kode_perangkat'];

        if ($battery !== null) {
            api_upsert_config('telemetry_baterai_' . $kode, (string) ((float) $battery), 'decimal', 'Persentase baterai perangkat ' . $kode, $ownerId);
        }

        if ($voltage !== null) {
            api_upsert_config('telemetry_tegangan_' . $kode, (string) ((float) $voltage), 'decimal', 'Tegangan baterai perangkat ' . $kode, $ownerId);
        }

        if ($wifi !== null) {
            api_upsert_config('telemetry_wifi_' . $kode, (string) ((int) $wifi), 'int', 'Kualitas sinyal WiFi perangkat ' . $kode, $ownerId);
        }

        api_success([
            'kode_perangkat' => $kode,
            'status_perangkat' => $status,
            'terakhir_online' => date('Y-m-d H:i:s'),
        ], 'Telemetry perangkat berhasil disimpan.');
    }

    if ($path === '/devices/protected' && api_method_is('GET')) {
        $device = api_require_device_token();

        api_success([
            'perangkat' => $device,
        ], 'Akses endpoint terlindungi berhasil.');
    }

    if (preg_match('#^/devices/([A-Z0-9\-]+)/sensors$#', $path, $matches) && api_method_is('GET')) {
        $kodePerangkat = strtoupper((string) ($matches[1] ?? ''));
        $token = api_get_bearer_token();
        $tokenDevice = null;

        if ($token !== null) {
            $tokenDevice = api_validate_device_token($token);
            if ($tokenDevice === null) {
                api_error('Token perangkat tidak valid atau kadaluarsa.', 401, 'UNAUTHORIZED');
            }
            if ((string) $tokenDevice['kode_perangkat'] !== $kodePerangkat) {
                api_error('Token tidak berhak mengakses perangkat lain.', 403, 'FORBIDDEN');
            }
        } else {
            $auth = api_require_user_or_vendor_session();
        }

        $stmt = db()->prepare(
            'SELECT p.id_perangkat, p.id_user_pemilik, p.kode_perangkat, st.id_sensor_terpasang, st.label_sensor, st.pin_mcu, st.kalibrasi_offset,
                    st.kalibrasi_skala, st.aktif, js.id_jenis_sensor, js.kode_sensor, js.nama_sensor, js.satuan_default
             FROM perangkat_iot p
             INNER JOIN sensor_terpasang st ON st.id_perangkat = p.id_perangkat
             INNER JOIN jenis_sensor js ON js.id_jenis_sensor = st.id_jenis_sensor
             WHERE p.kode_perangkat = :kode
             ORDER BY st.id_sensor_terpasang ASC'
        );
        $stmt->bindValue(':kode', $kodePerangkat, PDO::PARAM_STR);
        $stmt->execute();
        $rows = $stmt->fetchAll();

        if ($rows === []) {
            $stmtDevice = db()->prepare('SELECT id_perangkat FROM perangkat_iot WHERE kode_perangkat = :kode LIMIT 1');
            $stmtDevice->bindValue(':kode', $kodePerangkat, PDO::PARAM_STR);
            $stmtDevice->execute();
            $deviceRow = $stmtDevice->fetch();
            if (!$deviceRow) {
                api_error('Perangkat tidak ditemukan.', 404, 'NOT_FOUND');
            }

            if ($tokenDevice === null && isset($auth) && (string) $auth['role'] === 'user') {
                $stmtOwner = db()->prepare('SELECT id_user_pemilik FROM perangkat_iot WHERE kode_perangkat = :kode LIMIT 1');
                $stmtOwner->bindValue(':kode', $kodePerangkat, PDO::PARAM_STR);
                $stmtOwner->execute();
                $ownerId = $stmtOwner->fetchColumn();
                if ($ownerId === false || (int) $ownerId !== (int) $auth['id']) {
                    api_error('User tidak berhak mengakses perangkat ini.', 403, 'FORBIDDEN');
                }
            }

            api_success([
                'kode_perangkat' => $kodePerangkat,
                'items' => [],
                'count' => 0,
            ], 'Sensor terpasang berhasil diambil.');
        }

        $items = [];
        if ($tokenDevice === null && isset($auth) && (string) $auth['role'] === 'user') {
            $ownerId = (int) ($rows[0]['id_user_pemilik'] ?? 0);
            if ($ownerId !== (int) $auth['id']) {
                api_error('User tidak berhak mengakses perangkat ini.', 403, 'FORBIDDEN');
            }
        }

        foreach ($rows as $row) {
            $items[] = [
                'id_sensor_terpasang' => (int) $row['id_sensor_terpasang'],
                'id_jenis_sensor' => (int) $row['id_jenis_sensor'],
                'kode_sensor' => (string) $row['kode_sensor'],
                'nama_sensor' => (string) $row['nama_sensor'],
                'satuan_default' => (string) $row['satuan_default'],
                'label_sensor' => (string) $row['label_sensor'],
                'pin_mcu' => $row['pin_mcu'] !== null ? (string) $row['pin_mcu'] : null,
                'kalibrasi_offset' => (float) $row['kalibrasi_offset'],
                'kalibrasi_skala' => (float) $row['kalibrasi_skala'],
                'aktif' => (int) $row['aktif'],
            ];
        }

        api_success([
            'kode_perangkat' => $kodePerangkat,
            'items' => $items,
            'count' => count($items),
        ], 'Sensor terpasang berhasil diambil.');
    }

    if (preg_match('#^/devices/([A-Z0-9\-]+)/sensors/attach$#', $path, $matches) && api_method_is('POST')) {
        $deviceToken = api_require_device_token();
        $kodePerangkat = strtoupper((string) ($matches[1] ?? ''));

        if ((string) $deviceToken['kode_perangkat'] !== $kodePerangkat) {
            api_error('Token tidak berhak mengubah perangkat lain.', 403, 'FORBIDDEN');
        }

        $body = api_get_json_body();
        $kodeSensor = strtoupper(trim((string) ($body['kode_sensor'] ?? '')));
        $labelSensor = trim((string) ($body['label_sensor'] ?? ''));
        $pinMcu = trim((string) ($body['pin_mcu'] ?? ''));
        $aktif = $body['aktif'] ?? 1;
        $offset = $body['kalibrasi_offset'] ?? 0;
        $skala = $body['kalibrasi_skala'] ?? 1;

        if ($kodeSensor === '') {
            api_error('kode_sensor wajib diisi.', 422, 'VALIDATION_ERROR');
        }

        if (!in_array($aktif, [0, 1, '0', '1', true, false], true)) {
            api_error('aktif harus bernilai 0 atau 1.', 422, 'VALIDATION_ERROR');
        }

        if (!is_numeric($offset) || !is_numeric($skala)) {
            api_error('kalibrasi_offset dan kalibrasi_skala harus numerik.', 422, 'VALIDATION_ERROR');
        }

        $stmtDevice = db()->prepare('SELECT id_perangkat FROM perangkat_iot WHERE kode_perangkat = :kode LIMIT 1');
        $stmtDevice->bindValue(':kode', $kodePerangkat, PDO::PARAM_STR);
        $stmtDevice->execute();
        $rowDevice = $stmtDevice->fetch();

        if (!$rowDevice) {
            api_error('Perangkat tidak ditemukan.', 404, 'NOT_FOUND');
        }

        $idPerangkat = (int) $rowDevice['id_perangkat'];

        $stmtJenis = db()->prepare('SELECT id_jenis_sensor, nama_sensor FROM jenis_sensor WHERE kode_sensor = :kode_sensor LIMIT 1');
        $stmtJenis->bindValue(':kode_sensor', $kodeSensor, PDO::PARAM_STR);
        $stmtJenis->execute();
        $rowJenis = $stmtJenis->fetch();

        if (!$rowJenis) {
            api_error('kode_sensor tidak ditemukan.', 422, 'VALIDATION_ERROR');
        }

        $idJenis = (int) $rowJenis['id_jenis_sensor'];

        $stmtExists = db()->prepare('SELECT id_sensor_terpasang FROM sensor_terpasang WHERE id_perangkat = :id_perangkat AND id_jenis_sensor = :id_jenis LIMIT 1');
        $stmtExists->bindValue(':id_perangkat', $idPerangkat, PDO::PARAM_INT);
        $stmtExists->bindValue(':id_jenis', $idJenis, PDO::PARAM_INT);
        $stmtExists->execute();

        if ($stmtExists->fetch()) {
            api_error('Sensor dengan kode ini sudah terpasang pada perangkat.', 409, 'CONFLICT');
        }

        if ($labelSensor === '') {
            $labelSensor = (string) $rowJenis['nama_sensor'];
        }

        $stmtInsert = db()->prepare(
            'INSERT INTO sensor_terpasang
            (id_perangkat, id_jenis_sensor, label_sensor, pin_mcu, kalibrasi_offset, kalibrasi_skala, aktif)
            VALUES (:id_perangkat, :id_jenis, :label, :pin, :offset, :skala, :aktif)'
        );
        $stmtInsert->bindValue(':id_perangkat', $idPerangkat, PDO::PARAM_INT);
        $stmtInsert->bindValue(':id_jenis', $idJenis, PDO::PARAM_INT);
        $stmtInsert->bindValue(':label', $labelSensor, PDO::PARAM_STR);
        $stmtInsert->bindValue(':pin', $pinMcu !== '' ? $pinMcu : null, $pinMcu !== '' ? PDO::PARAM_STR : PDO::PARAM_NULL);
        $stmtInsert->bindValue(':offset', (float) $offset);
        $stmtInsert->bindValue(':skala', (float) $skala);
        $stmtInsert->bindValue(':aktif', in_array($aktif, [1, '1', true], true) ? 1 : 0, PDO::PARAM_INT);
        $stmtInsert->execute();

        api_success([
            'id_sensor_terpasang' => (int) db()->lastInsertId(),
            'kode_perangkat' => $kodePerangkat,
            'kode_sensor' => $kodeSensor,
        ], 'Sensor berhasil dipasang.', 201);
    }

    if (preg_match('#^/devices/([A-Z0-9\-]+)/sensors/(\d+)$#', $path, $matches) && api_method_is('PATCH')) {
        $deviceToken = api_require_device_token();
        $kodePerangkat = strtoupper((string) ($matches[1] ?? ''));
        $idSensorTerpasang = (int) ($matches[2] ?? 0);

        if ((string) $deviceToken['kode_perangkat'] !== $kodePerangkat) {
            api_error('Token tidak berhak mengubah perangkat lain.', 403, 'FORBIDDEN');
        }

        if ($idSensorTerpasang <= 0) {
            api_error('id_sensor_terpasang tidak valid.', 422, 'VALIDATION_ERROR');
        }

        $body = api_get_json_body();

        $stmtCheck = db()->prepare(
            'SELECT st.id_sensor_terpasang
             FROM sensor_terpasang st
             INNER JOIN perangkat_iot p ON p.id_perangkat = st.id_perangkat
             WHERE st.id_sensor_terpasang = :id_sensor
               AND p.kode_perangkat = :kode
             LIMIT 1'
        );
        $stmtCheck->bindValue(':id_sensor', $idSensorTerpasang, PDO::PARAM_INT);
        $stmtCheck->bindValue(':kode', $kodePerangkat, PDO::PARAM_STR);
        $stmtCheck->execute();

        if (!$stmtCheck->fetch()) {
            api_error('Sensor terpasang tidak ditemukan pada perangkat ini.', 404, 'NOT_FOUND');
        }

        $fields = [];
        $binds = [];

        if (array_key_exists('label_sensor', $body)) {
            $label = trim((string) $body['label_sensor']);
            if ($label === '') {
                api_error('label_sensor tidak boleh kosong.', 422, 'VALIDATION_ERROR');
            }
            $fields[] = 'label_sensor = :label_sensor';
            $binds[':label_sensor'] = [$label, PDO::PARAM_STR];
        }

        if (array_key_exists('pin_mcu', $body)) {
            $pin = trim((string) $body['pin_mcu']);
            $fields[] = 'pin_mcu = :pin_mcu';
            $binds[':pin_mcu'] = [$pin !== '' ? $pin : null, $pin !== '' ? PDO::PARAM_STR : PDO::PARAM_NULL];
        }

        if (array_key_exists('aktif', $body)) {
            $aktif = $body['aktif'];
            if (!in_array($aktif, [0, 1, '0', '1', true, false], true)) {
                api_error('aktif harus bernilai 0 atau 1.', 422, 'VALIDATION_ERROR');
            }
            $fields[] = 'aktif = :aktif';
            $binds[':aktif'] = [in_array($aktif, [1, '1', true], true) ? 1 : 0, PDO::PARAM_INT];
        }

        if (array_key_exists('kalibrasi_offset', $body)) {
            if (!is_numeric($body['kalibrasi_offset'])) {
                api_error('kalibrasi_offset harus numerik.', 422, 'VALIDATION_ERROR');
            }
            $fields[] = 'kalibrasi_offset = :kalibrasi_offset';
            $binds[':kalibrasi_offset'] = [(float) $body['kalibrasi_offset'], PDO::PARAM_STR];
        }

        if (array_key_exists('kalibrasi_skala', $body)) {
            if (!is_numeric($body['kalibrasi_skala'])) {
                api_error('kalibrasi_skala harus numerik.', 422, 'VALIDATION_ERROR');
            }
            $fields[] = 'kalibrasi_skala = :kalibrasi_skala';
            $binds[':kalibrasi_skala'] = [(float) $body['kalibrasi_skala'], PDO::PARAM_STR];
        }

        if ($fields === []) {
            api_error('Tidak ada field yang diperbarui.', 422, 'VALIDATION_ERROR');
        }

        $sql = 'UPDATE sensor_terpasang SET ' . implode(', ', $fields) . ' WHERE id_sensor_terpasang = :id_sensor';
        $stmtUpdate = db()->prepare($sql);
        foreach ($binds as $key => [$value, $type]) {
            $stmtUpdate->bindValue($key, $value, $type);
        }
        $stmtUpdate->bindValue(':id_sensor', $idSensorTerpasang, PDO::PARAM_INT);
        $stmtUpdate->execute();

        api_success([
            'id_sensor_terpasang' => $idSensorTerpasang,
            'kode_perangkat' => $kodePerangkat,
        ], 'Sensor terpasang berhasil diperbarui.');
    }

    if (preg_match('#^/devices/([A-Z0-9\-]+)/status$#', $path, $matches) && api_method_is('GET')) {
        $kodePerangkat = strtoupper((string) ($matches[1] ?? ''));
        $token = api_get_bearer_token();
        $tokenDevice = null;

        if ($token !== null) {
            $tokenDevice = api_validate_device_token($token);
            if ($tokenDevice === null) {
                api_error('Token perangkat tidak valid atau kadaluarsa.', 401, 'UNAUTHORIZED');
            }
            if ((string) $tokenDevice['kode_perangkat'] !== $kodePerangkat) {
                api_error('Token tidak berhak mengakses perangkat lain.', 403, 'FORBIDDEN');
            }
        } else {
            $auth = api_require_user_or_vendor_session();
        }

        $stmt = db()->prepare(
            'SELECT id_perangkat, id_user_pemilik, kode_perangkat, nama_perangkat, lokasi_perangkat, esp_chip_id, firmware_versi, status_perangkat, terakhir_online
             FROM perangkat_iot
             WHERE kode_perangkat = :kode
             LIMIT 1'
        );
        $stmt->bindValue(':kode', $kodePerangkat, PDO::PARAM_STR);
        $stmt->execute();
        $row = $stmt->fetch();

        if (!$row) {
            api_error('Perangkat tidak ditemukan.', 404, 'NOT_FOUND');
        }

        if ($tokenDevice === null && isset($auth) && (string) $auth['role'] === 'user' && (int) $row['id_user_pemilik'] !== (int) $auth['id']) {
            api_error('User tidak berhak mengakses perangkat ini.', 403, 'FORBIDDEN');
        }

        $keys = [
            'telemetry_baterai_' . $kodePerangkat,
            'telemetry_tegangan_' . $kodePerangkat,
            'telemetry_wifi_' . $kodePerangkat,
            'actuator_relay_1_' . $kodePerangkat,
            'actuator_pump_' . $kodePerangkat,
            'actuator_pump_durasi_' . $kodePerangkat,
        ];

        $placeholders = implode(',', array_fill(0, count($keys), '?'));
        $stmtConfig = db()->prepare(
            "SELECT kunci_konfigurasi, nilai_konfigurasi FROM konfigurasi_sistem WHERE kunci_konfigurasi IN ($placeholders)"
        );
        foreach ($keys as $index => $key) {
            $stmtConfig->bindValue($index + 1, $key, PDO::PARAM_STR);
        }
        $stmtConfig->execute();

        $config = [];
        foreach ($stmtConfig->fetchAll() as $cfg) {
            $config[(string) $cfg['kunci_konfigurasi']] = (string) $cfg['nilai_konfigurasi'];
        }

        api_success([
            'id_perangkat' => (int) $row['id_perangkat'],
            'kode_perangkat' => (string) $row['kode_perangkat'],
            'nama_perangkat' => (string) $row['nama_perangkat'],
            'lokasi_perangkat' => (string) ($row['lokasi_perangkat'] ?? ''),
            'esp_chip_id' => (string) ($row['esp_chip_id'] ?? ''),
            'firmware_versi' => (string) ($row['firmware_versi'] ?? ''),
            'status_perangkat' => (string) $row['status_perangkat'],
            'terakhir_online' => (string) ($row['terakhir_online'] ?? ''),
            'telemetry' => [
                'baterai_9v_persen' => $config['telemetry_baterai_' . $kodePerangkat] ?? null,
                'tegangan_baterai' => $config['telemetry_tegangan_' . $kodePerangkat] ?? null,
                'kualitas_wifi_dbm' => $config['telemetry_wifi_' . $kodePerangkat] ?? null,
            ],
            'actuator' => [
                'relay_1' => $config['actuator_relay_1_' . $kodePerangkat] ?? null,
                'pump_state' => $config['actuator_pump_' . $kodePerangkat] ?? null,
                'pump_durasi_detik' => $config['actuator_pump_durasi_' . $kodePerangkat] ?? null,
            ],
        ], 'Status perangkat berhasil diambil.');
    }

    if ($path === '/actuators/relay/state' && api_method_is('POST')) {
        $body = api_get_json_body();
        $kodeDariBody = strtoupper(trim((string) ($body['kode_perangkat'] ?? '')));

        $token = api_get_bearer_token();
        if ($token !== null) {
            $device = api_validate_device_token($token);
            if ($device === null) {
                api_error('Token perangkat tidak valid atau kadaluarsa.', 401, 'UNAUTHORIZED');
            }
        } else {
            $auth = api_require_user_or_vendor_session();
            if ($kodeDariBody === '') {
                api_error('kode_perangkat wajib diisi.', 422, 'VALIDATION_ERROR');
            }

            $resolvedDevice = api_get_device_by_code($kodeDariBody);
            if ($resolvedDevice === null) {
                api_error('Perangkat tidak ditemukan.', 404, 'NOT_FOUND');
            }

            if ($auth['role'] === 'user' && (int) $resolvedDevice['id_user_pemilik'] !== (int) $auth['id']) {
                api_error('Anda tidak memiliki akses ke perangkat ini.', 403, 'FORBIDDEN');
            }

            $device = $resolvedDevice;
        }

        $relay = $body['relay_1'] ?? ($body['state'] ?? null);
        if (!in_array($relay, [0, 1, '0', '1', true, false], true)) {
            api_error('relay_1 harus bernilai 0 atau 1.', 422, 'VALIDATION_ERROR');
        }

        $relayState = in_array($relay, [1, '1', true], true) ? '1' : '0';
        $kode = (string) $device['kode_perangkat'];
        $ownerId = (int) $device['id_user_pemilik'];

        api_upsert_config('actuator_relay_1_' . $kode, $relayState, 'boolean', 'Status relay perangkat ' . $kode, $ownerId);

        api_success([
            'kode_perangkat' => $kode,
            'relay_1' => (int) $relayState,
        ], 'Status relay berhasil disimpan.');
    }

    if ($path === '/actuators/pump/state' && api_method_is('POST')) {
        $body = api_get_json_body();
        $kodeDariBody = strtoupper(trim((string) ($body['kode_perangkat'] ?? '')));

        $token = api_get_bearer_token();
        if ($token !== null) {
            $device = api_validate_device_token($token);
            if ($device === null) {
                api_error('Token perangkat tidak valid atau kadaluarsa.', 401, 'UNAUTHORIZED');
            }
        } else {
            $auth = api_require_user_or_vendor_session();
            if ($kodeDariBody === '') {
                api_error('kode_perangkat wajib diisi.', 422, 'VALIDATION_ERROR');
            }

            $resolvedDevice = api_get_device_by_code($kodeDariBody);
            if ($resolvedDevice === null) {
                api_error('Perangkat tidak ditemukan.', 404, 'NOT_FOUND');
            }

            if ($auth['role'] === 'user' && (int) $resolvedDevice['id_user_pemilik'] !== (int) $auth['id']) {
                api_error('Anda tidak memiliki akses ke perangkat ini.', 403, 'FORBIDDEN');
            }

            $device = $resolvedDevice;
        }

        $pump = $body['pump_state'] ?? ($body['state'] ?? null);
        $durasi = $body['durasi_detik'] ?? 0;

        if (!in_array($pump, [0, 1, '0', '1', true, false], true)) {
            api_error('pump_state harus bernilai 0 atau 1.', 422, 'VALIDATION_ERROR');
        }

        if (!is_numeric($durasi) || (int) $durasi < 0 || (int) $durasi > 3600) {
            api_error('durasi_detik harus bernilai 0 sampai 3600.', 422, 'VALIDATION_ERROR');
        }

        $pumpState = in_array($pump, [1, '1', true], true) ? '1' : '0';
        $kode = (string) $device['kode_perangkat'];
        $ownerId = (int) $device['id_user_pemilik'];

        api_upsert_config('actuator_pump_' . $kode, $pumpState, 'boolean', 'Status pompa perangkat ' . $kode, $ownerId);
        api_upsert_config('actuator_pump_durasi_' . $kode, (string) ((int) $durasi), 'int', 'Durasi pompa perangkat ' . $kode, $ownerId);

        api_success([
            'kode_perangkat' => $kode,
            'pump_state' => (int) $pumpState,
            'durasi_detik' => (int) $durasi,
        ], 'Status pompa berhasil disimpan.');
    }

    if ($path === '/sensors/readings' && api_method_is('POST')) {
        $device = api_require_device_token();
        $body = api_get_json_body();

        $kodeBody = strtoupper(trim((string) ($body['kode_perangkat'] ?? '')));
        $kodeToken = (string) $device['kode_perangkat'];

        if ($kodeBody !== '' && $kodeBody !== $kodeToken) {
            api_error('kode_perangkat tidak sesuai dengan token perangkat.', 422, 'VALIDATION_ERROR');
        }

        $sensorPayload = $body['sensors'] ?? null;
        if (!is_array($sensorPayload) || count($sensorPayload) === 0) {
            api_error('sensors wajib berupa array dan tidak boleh kosong.', 422, 'VALIDATION_ERROR');
        }

        $stmtInstalled = db()->prepare(
            'SELECT st.id_sensor_terpasang, js.kode_sensor, js.satuan_default, js.nilai_min_normal, js.nilai_maks_normal
            FROM sensor_terpasang st
            INNER JOIN jenis_sensor js ON js.id_jenis_sensor = st.id_jenis_sensor
            WHERE st.id_perangkat = :id_perangkat
                AND st.aktif = 1'
        );
        $stmtInstalled->bindValue(':id_perangkat', (int) $device['id_perangkat'], PDO::PARAM_INT);
        $stmtInstalled->execute();

        $installedSensors = [];
        foreach ($stmtInstalled->fetchAll() as $sensorRow) {
            $installedSensors[(string) $sensorRow['kode_sensor']] = [
                'id_sensor_terpasang' => (int) $sensorRow['id_sensor_terpasang'],
                'satuan_default' => (string) $sensorRow['satuan_default'],
                'nilai_min_normal' => $sensorRow['nilai_min_normal'] !== null ? (float) $sensorRow['nilai_min_normal'] : null,
                'nilai_maks_normal' => $sensorRow['nilai_maks_normal'] !== null ? (float) $sensorRow['nilai_maks_normal'] : null,
            ];
        }

        if ($installedSensors === []) {
            api_error('Tidak ada sensor aktif yang terpasang untuk perangkat ini.', 422, 'VALIDATION_ERROR');
        }

        $statusValid = ['normal', 'warning', 'kritis'];
        $created = 0;
        $validatedItems = [];

        $stmtInsert = db()->prepare(
            'INSERT INTO data_sensor
            (id_sensor_terpasang, nilai_raw, nilai_olah, satuan, status_nilai, waktu_baca_perangkat, waktu_terima_server, sumber_data, catatan)
            VALUES (:id_sensor_terpasang, :nilai_raw, :nilai_olah, :satuan, :status_nilai, :waktu_baca_perangkat, NOW(), :sumber_data, :catatan)'
        );

        foreach ($sensorPayload as $index => $item) {
            if (!is_array($item)) {
                api_error('Item sensors pada index ' . $index . ' harus berupa object.', 422, 'VALIDATION_ERROR');
            }

            $kodeSensor = strtoupper(trim((string) ($item['kode_sensor'] ?? '')));
            if ($kodeSensor === '' || !isset($installedSensors[$kodeSensor])) {
                api_error('kode_sensor pada index ' . $index . ' tidak terpasang di perangkat ini.', 422, 'VALIDATION_ERROR');
            }

            $nilaiOlah = $item['nilai_olah'] ?? null;
            if (!is_numeric($nilaiOlah)) {
                api_error('nilai_olah pada index ' . $index . ' harus numerik.', 422, 'VALIDATION_ERROR');
            }

            $nilaiRaw = $item['nilai_raw'] ?? null;
            if ($nilaiRaw !== null && !is_numeric($nilaiRaw)) {
                api_error('nilai_raw pada index ' . $index . ' harus numerik bila diisi.', 422, 'VALIDATION_ERROR');
            }

            $sensorRef = $installedSensors[$kodeSensor];
            $satuan = trim((string) ($item['satuan'] ?? ''));
            if ($satuan === '') {
                $satuan = (string) $sensorRef['satuan_default'];
            }

            $statusNilai = trim((string) ($item['status_nilai'] ?? ''));
            if ($statusNilai === '') {
                $statusNilai = 'normal';
                $min = $sensorRef['nilai_min_normal'];
                $max = $sensorRef['nilai_maks_normal'];
                $nilai = (float) $nilaiOlah;

                if ($min !== null && $nilai < $min) {
                    $statusNilai = ($min - $nilai) > max(0.1, abs($min) * 0.2) ? 'kritis' : 'warning';
                } elseif ($max !== null && $nilai > $max) {
                    $statusNilai = ($nilai - $max) > max(0.1, abs($max) * 0.2) ? 'kritis' : 'warning';
                }
            }

            if (!in_array($statusNilai, $statusValid, true)) {
                api_error('status_nilai pada index ' . $index . ' tidak valid.', 422, 'VALIDATION_ERROR');
            }

            $waktuBaca = trim((string) ($item['waktu_baca_perangkat'] ?? ''));
            if ($waktuBaca === '') {
                $waktuBaca = date('Y-m-d H:i:s');
            }

            if (!api_is_valid_datetime($waktuBaca)) {
                api_error('waktu_baca_perangkat pada index ' . $index . ' tidak valid. Gunakan format Y-m-d H:i:s.', 422, 'VALIDATION_ERROR');
            }

            $sumber = trim((string) ($item['sumber_data'] ?? 'api_perangkat'));
            if (!in_array($sumber, ['api_perangkat', 'input_manual', 'simulasi'], true)) {
                api_error('sumber_data pada index ' . $index . ' tidak valid.', 422, 'VALIDATION_ERROR');
            }

            $catatan = trim((string) ($item['catatan'] ?? ''));
            if (mb_strlen($catatan) > 200) {
                api_error('catatan pada index ' . $index . ' maksimal 200 karakter.', 422, 'VALIDATION_ERROR');
            }

            $validatedItems[] = [
                'id_sensor_terpasang' => (int) $sensorRef['id_sensor_terpasang'],
                'nilai_raw' => $nilaiRaw,
                'nilai_olah' => (float) $nilaiOlah,
                'satuan' => $satuan,
                'status_nilai' => $statusNilai,
                'waktu_baca_perangkat' => $waktuBaca,
                'sumber_data' => $sumber,
                'catatan' => $catatan,
            ];
        }

        db()->beginTransaction();

        foreach ($validatedItems as $item) {
            $stmtInsert->bindValue(':id_sensor_terpasang', (int) $item['id_sensor_terpasang'], PDO::PARAM_INT);
            if ($item['nilai_raw'] === null || $item['nilai_raw'] === '') {
                $stmtInsert->bindValue(':nilai_raw', null, PDO::PARAM_NULL);
            } else {
                $stmtInsert->bindValue(':nilai_raw', (float) $item['nilai_raw']);
            }
            $stmtInsert->bindValue(':nilai_olah', (float) $item['nilai_olah']);
            $stmtInsert->bindValue(':satuan', (string) $item['satuan'], PDO::PARAM_STR);
            $stmtInsert->bindValue(':status_nilai', (string) $item['status_nilai'], PDO::PARAM_STR);
            $stmtInsert->bindValue(':waktu_baca_perangkat', (string) $item['waktu_baca_perangkat'], PDO::PARAM_STR);
            $stmtInsert->bindValue(':sumber_data', (string) $item['sumber_data'], PDO::PARAM_STR);
            $itemCatatan = trim((string) $item['catatan']);
            $stmtInsert->bindValue(':catatan', $itemCatatan !== '' ? $itemCatatan : null, $itemCatatan !== '' ? PDO::PARAM_STR : PDO::PARAM_NULL);
            $stmtInsert->execute();
            $created++;
        }

        db()->commit();

        $stmtDevice = db()->prepare('UPDATE perangkat_iot SET terakhir_online = NOW(), status_perangkat = :status WHERE id_perangkat = :id_perangkat');
        $stmtDevice->bindValue(':status', 'online', PDO::PARAM_STR);
        $stmtDevice->bindValue(':id_perangkat', (int) $device['id_perangkat'], PDO::PARAM_INT);
        $stmtDevice->execute();

        api_success([
            'kode_perangkat' => $kodeToken,
            'jumlah_diproses' => $created,
        ], 'Data sensor berhasil disimpan.', 201);
    }

    if ($path === '/sensors/readings' && api_method_is('GET')) {
        $auth = api_require_user_or_vendor_session();

        $limit = (int) ($_GET['limit'] ?? 50);
        $page = (int) ($_GET['page'] ?? 1);

        if ($limit <= 0 || $limit > 200) {
            api_error('limit harus di antara 1 sampai 200.', 422, 'VALIDATION_ERROR');
        }

        if ($page <= 0) {
            api_error('page minimal 1.', 422, 'VALIDATION_ERROR');
        }

        $where = [];
        $params = [];

        if ((string) $auth['role'] === 'user') {
            $where[] = 'p.id_user_pemilik = :id_user_auth';
            $params[':id_user_auth'] = [(int) $auth['id'], PDO::PARAM_INT];
        }

        $idPerangkat = isset($_GET['id_perangkat']) ? (int) $_GET['id_perangkat'] : 0;
        if ($idPerangkat > 0) {
            $where[] = 'st.id_perangkat = :id_perangkat';
            $params[':id_perangkat'] = [$idPerangkat, PDO::PARAM_INT];
        }

        $kodePerangkat = strtoupper(trim((string) ($_GET['kode_perangkat'] ?? '')));
        if ($kodePerangkat !== '') {
            $where[] = 'p.kode_perangkat = :kode_perangkat';
            $params[':kode_perangkat'] = [$kodePerangkat, PDO::PARAM_STR];
        }

        $kodeSensor = strtoupper(trim((string) ($_GET['kode_sensor'] ?? '')));
        if ($kodeSensor !== '') {
            $where[] = 'js.kode_sensor = :kode_sensor';
            $params[':kode_sensor'] = [$kodeSensor, PDO::PARAM_STR];
        }

        $waktuAwal = trim((string) ($_GET['waktu_awal'] ?? ''));
        if ($waktuAwal !== '') {
            if (!api_is_valid_datetime($waktuAwal)) {
                api_error('waktu_awal tidak valid. Gunakan format Y-m-d H:i:s.', 422, 'VALIDATION_ERROR');
            }
            $where[] = 'ds.waktu_terima_server >= :waktu_awal';
            $params[':waktu_awal'] = [$waktuAwal, PDO::PARAM_STR];
        }

        $waktuAkhir = trim((string) ($_GET['waktu_akhir'] ?? ''));
        if ($waktuAkhir !== '') {
            if (!api_is_valid_datetime($waktuAkhir)) {
                api_error('waktu_akhir tidak valid. Gunakan format Y-m-d H:i:s.', 422, 'VALIDATION_ERROR');
            }
            $where[] = 'ds.waktu_terima_server <= :waktu_akhir';
            $params[':waktu_akhir'] = [$waktuAkhir, PDO::PARAM_STR];
        }

        $whereSql = $where !== [] ? ('WHERE ' . implode(' AND ', $where)) : '';
        $offset = ($page - 1) * $limit;

        $countSql =
            'SELECT COUNT(*)
             FROM data_sensor ds
             INNER JOIN sensor_terpasang st ON st.id_sensor_terpasang = ds.id_sensor_terpasang
             INNER JOIN jenis_sensor js ON js.id_jenis_sensor = st.id_jenis_sensor
             INNER JOIN perangkat_iot p ON p.id_perangkat = st.id_perangkat
             ' . $whereSql;

        $stmtCount = db()->prepare($countSql);
        foreach ($params as $key => [$value, $paramType]) {
            $stmtCount->bindValue($key, $value, $paramType);
        }
        $stmtCount->execute();
        $total = (int) $stmtCount->fetchColumn();

        $dataSql =
            'SELECT ds.id_data_sensor, ds.id_sensor_terpasang, ds.nilai_raw, ds.nilai_olah, ds.satuan, ds.status_nilai,
                    ds.waktu_baca_perangkat, ds.waktu_terima_server, ds.sumber_data, ds.catatan,
                    js.kode_sensor, js.nama_sensor, p.id_perangkat, p.kode_perangkat
             FROM data_sensor ds
             INNER JOIN sensor_terpasang st ON st.id_sensor_terpasang = ds.id_sensor_terpasang
             INNER JOIN jenis_sensor js ON js.id_jenis_sensor = st.id_jenis_sensor
             INNER JOIN perangkat_iot p ON p.id_perangkat = st.id_perangkat
             ' . $whereSql . '
             ORDER BY ds.waktu_terima_server DESC, ds.id_data_sensor DESC
             LIMIT :limit OFFSET :offset';

        $stmtData = db()->prepare($dataSql);
        foreach ($params as $key => [$value, $paramType]) {
            $stmtData->bindValue($key, $value, $paramType);
        }
        $stmtData->bindValue(':limit', $limit, PDO::PARAM_INT);
        $stmtData->bindValue(':offset', $offset, PDO::PARAM_INT);
        $stmtData->execute();

        $rows = [];
        foreach ($stmtData->fetchAll() as $row) {
            $rows[] = [
                'id_data_sensor' => (int) $row['id_data_sensor'],
                'id_perangkat' => (int) $row['id_perangkat'],
                'kode_perangkat' => (string) $row['kode_perangkat'],
                'id_sensor_terpasang' => (int) $row['id_sensor_terpasang'],
                'kode_sensor' => (string) $row['kode_sensor'],
                'nama_sensor' => (string) $row['nama_sensor'],
                'nilai_raw' => $row['nilai_raw'] !== null ? (float) $row['nilai_raw'] : null,
                'nilai_olah' => (float) $row['nilai_olah'],
                'satuan' => (string) $row['satuan'],
                'status_nilai' => (string) $row['status_nilai'],
                'waktu_baca_perangkat' => (string) $row['waktu_baca_perangkat'],
                'waktu_terima_server' => (string) $row['waktu_terima_server'],
                'sumber_data' => (string) $row['sumber_data'],
                'catatan' => $row['catatan'] !== null ? (string) $row['catatan'] : null,
            ];
        }

        api_success([
            'items' => $rows,
            'meta' => [
                'page' => $page,
                'limit' => $limit,
                'total' => $total,
                'total_page' => (int) ceil($total / max(1, $limit)),
            ],
        ], 'Data sensor berhasil diambil.');
    }

    if ($path === '/sensors/latest' && api_method_is('GET')) {
        $auth = api_require_user_or_vendor_session();

        $where = [];
        $params = [];

        if ((string) $auth['role'] === 'user') {
            $where[] = 'p.id_user_pemilik = :id_user_auth';
            $params[':id_user_auth'] = [(int) $auth['id'], PDO::PARAM_INT];
        }

        $idPerangkat = isset($_GET['id_perangkat']) ? (int) $_GET['id_perangkat'] : 0;
        if ($idPerangkat > 0) {
            $where[] = 'p.id_perangkat = :id_perangkat';
            $params[':id_perangkat'] = [$idPerangkat, PDO::PARAM_INT];
        }

        $kodePerangkat = strtoupper(trim((string) ($_GET['kode_perangkat'] ?? '')));
        if ($kodePerangkat !== '') {
            $where[] = 'p.kode_perangkat = :kode_perangkat';
            $params[':kode_perangkat'] = [$kodePerangkat, PDO::PARAM_STR];
        }

        $whereSql = $where !== [] ? ('WHERE ' . implode(' AND ', $where)) : '';

        $sql =
            'SELECT ds.id_data_sensor, ds.id_sensor_terpasang, ds.nilai_raw, ds.nilai_olah, ds.satuan, ds.status_nilai,
                    ds.waktu_baca_perangkat, ds.waktu_terima_server, ds.sumber_data, ds.catatan,
                    js.kode_sensor, js.nama_sensor, p.id_perangkat, p.kode_perangkat
             FROM data_sensor ds
             INNER JOIN sensor_terpasang st ON st.id_sensor_terpasang = ds.id_sensor_terpasang
             INNER JOIN jenis_sensor js ON js.id_jenis_sensor = st.id_jenis_sensor
             INNER JOIN perangkat_iot p ON p.id_perangkat = st.id_perangkat
             ' . $whereSql . '
             ORDER BY ds.waktu_terima_server DESC, ds.id_data_sensor DESC';

        $stmt = db()->prepare($sql);
        foreach ($params as $key => [$value, $paramType]) {
            $stmt->bindValue($key, $value, $paramType);
        }
        $stmt->execute();

        $bySensor = [];
        foreach ($stmt->fetchAll() as $row) {
            $key = (string) $row['kode_perangkat'] . '|' . (string) $row['kode_sensor'];
            if (isset($bySensor[$key])) {
                continue;
            }

            $bySensor[$key] = [
                'id_data_sensor' => (int) $row['id_data_sensor'],
                'id_perangkat' => (int) $row['id_perangkat'],
                'kode_perangkat' => (string) $row['kode_perangkat'],
                'id_sensor_terpasang' => (int) $row['id_sensor_terpasang'],
                'kode_sensor' => (string) $row['kode_sensor'],
                'nama_sensor' => (string) $row['nama_sensor'],
                'nilai_raw' => $row['nilai_raw'] !== null ? (float) $row['nilai_raw'] : null,
                'nilai_olah' => (float) $row['nilai_olah'],
                'satuan' => (string) $row['satuan'],
                'status_nilai' => (string) $row['status_nilai'],
                'waktu_baca_perangkat' => (string) $row['waktu_baca_perangkat'],
                'waktu_terima_server' => (string) $row['waktu_terima_server'],
                'sumber_data' => (string) $row['sumber_data'],
                'catatan' => $row['catatan'] !== null ? (string) $row['catatan'] : null,
            ];
        }

        api_success([
            'items' => array_values($bySensor),
            'count' => count($bySensor),
        ], 'Data sensor terbaru berhasil diambil.');
    }

    if ($path === '/vendor/effectiveness-tests' && api_method_is('GET')) {
        api_require_vendor_session();

        $limit = (int) ($_GET['limit'] ?? 50);
        $page = (int) ($_GET['page'] ?? 1);

        if ($limit <= 0 || $limit > 200) {
            api_error('limit harus di antara 1 sampai 200.', 422, 'VALIDATION_ERROR');
        }

        if ($page <= 0) {
            api_error('page minimal 1.', 422, 'VALIDATION_ERROR');
        }

        $where = ['1=1'];
        $params = [];

        $idPerangkat = isset($_GET['id_perangkat']) ? (int) $_GET['id_perangkat'] : 0;
        if ($idPerangkat > 0) {
            $where[] = 'ue.id_perangkat = :id_perangkat';
            $params[':id_perangkat'] = [$idPerangkat, PDO::PARAM_INT];
        }

        $kodePerangkat = strtoupper(trim((string) ($_GET['kode_perangkat'] ?? '')));
        if ($kodePerangkat !== '') {
            $where[] = 'p.kode_perangkat = :kode_perangkat';
            $params[':kode_perangkat'] = [$kodePerangkat, PDO::PARAM_STR];
        }

        $whereSql = 'WHERE ' . implode(' AND ', $where);
        $offset = ($page - 1) * $limit;

        $stmtCount = db()->prepare(
            'SELECT COUNT(*)
             FROM uji_efektivitas ue
             INNER JOIN perangkat_iot p ON p.id_perangkat = ue.id_perangkat
             ' . $whereSql
        );
        foreach ($params as $key => [$value, $type]) {
            $stmtCount->bindValue($key, $value, $type);
        }
        $stmtCount->execute();
        $total = (int) $stmtCount->fetchColumn();

        $stmtData = db()->prepare(
            'SELECT ue.*, p.kode_perangkat, p.nama_perangkat
             FROM uji_efektivitas ue
             INNER JOIN perangkat_iot p ON p.id_perangkat = ue.id_perangkat
             ' . $whereSql . '
             ORDER BY ue.tanggal_uji DESC, ue.id DESC
             LIMIT :limit OFFSET :offset'
        );
        foreach ($params as $key => [$value, $type]) {
            $stmtData->bindValue($key, $value, $type);
        }
        $stmtData->bindValue(':limit', $limit, PDO::PARAM_INT);
        $stmtData->bindValue(':offset', $offset, PDO::PARAM_INT);
        $stmtData->execute();

        $items = [];
        foreach ($stmtData->fetchAll() as $row) {
            $items[] = [
                'id' => (int) $row['id'],
                'id_perangkat' => (int) $row['id_perangkat'],
                'kode_perangkat' => (string) $row['kode_perangkat'],
                'nama_perangkat' => (string) $row['nama_perangkat'],
                'tanggal_uji' => (string) $row['tanggal_uji'],
                'soil_moisture_standar' => (float) $row['soil_moisture_standar'],
                'soil_moisture_iot' => (float) $row['soil_moisture_iot'],
                'soil_moisture_error' => (float) $row['soil_moisture_error'],
                'soil_moisture_status' => (string) $row['soil_moisture_status'],
                'dibuat_pada' => (string) $row['dibuat_pada'],
            ];
        }

        api_success([
            'items' => $items,
            'meta' => [
                'page' => $page,
                'limit' => $limit,
                'total' => $total,
                'total_page' => (int) ceil($total / max(1, $limit)),
            ],
        ], 'Data uji efektivitas berhasil diambil.');
    }

    if ($path === '/vendor/effectiveness-tests' && api_method_is('POST')) {
        $vendor = api_require_vendor_session();
        $body = api_get_json_body();
        api_verify_csrf_from_request($body);

        $idPerangkat = (int) ($body['id_perangkat'] ?? 0);
        $kodePerangkat = trim((string) ($body['kode_perangkat'] ?? ''));
        $tanggalUji = trim((string) ($body['tanggal_uji'] ?? date('Y-m-d')));
        $moistureStandar = $body['soil_moisture_standar'] ?? null;
        $moistureIot = $body['soil_moisture_iot'] ?? null;

        if ($idPerangkat <= 0 && $kodePerangkat === '') {
            api_error('id_perangkat atau kode_perangkat wajib diisi.', 422, 'VALIDATION_ERROR');
        }

        if (!api_is_valid_date_ymd($tanggalUji)) {
            api_error('tanggal_uji harus format Y-m-d.', 422, 'VALIDATION_ERROR');
        }

        $deviceRow = null;
        if ($idPerangkat > 0) {
            $stmtDevice = db()->prepare('SELECT id_perangkat, kode_perangkat FROM perangkat_iot WHERE id_perangkat = :id_perangkat LIMIT 1');
            $stmtDevice->bindValue(':id_perangkat', $idPerangkat, PDO::PARAM_INT);
            $stmtDevice->execute();
            $deviceRow = $stmtDevice->fetch();
        }

        if (!$deviceRow && $kodePerangkat !== '') {
            $deviceRow = api_get_device_by_code($kodePerangkat);
        }

        if (!$deviceRow) {
            api_error('Perangkat tidak ditemukan.', 404, 'NOT_FOUND');
        }
        $idPerangkat = (int) $deviceRow['id_perangkat'];

        // Calculate moisture error: abs((standard - iot) / standard) * 100
        $moistureError = 0.0;
        $moistureStatus = 'success';
        if ($moistureStandar !== null && is_numeric($moistureStandar) && $moistureIot !== null && is_numeric($moistureIot)) {
            $ms = (float) $moistureStandar;
            $mi = (float) $moistureIot;
            if ($ms != 0) {
                $moistureError = abs(($ms - $mi) / $ms) * 100;
            }
            $moistureStatus = $moistureError < 5 ? 'success' : 'fail';
        }

        $stmtInsert = db()->prepare(
            'INSERT INTO uji_efektivitas
             (id_perangkat, tanggal_uji, soil_moisture_standar, soil_moisture_iot, soil_moisture_error, soil_moisture_status)
             VALUES (:id_perangkat, :tanggal_uji, :ms_standar, :ms_iot, :ms_error, :ms_status)'
        );
        $stmtInsert->bindValue(':id_perangkat', $idPerangkat, PDO::PARAM_INT);
        $stmtInsert->bindValue(':tanggal_uji', $tanggalUji, PDO::PARAM_STR);
        $stmtInsert->bindValue(':ms_standar', $moistureStandar !== null && is_numeric($moistureStandar) ? (float) $moistureStandar : 0.0);
        $stmtInsert->bindValue(':ms_iot', $moistureIot !== null && is_numeric($moistureIot) ? (float) $moistureIot : 0.0);
        $stmtInsert->bindValue(':ms_error', round($moistureError, 2));
        $stmtInsert->bindValue(':ms_status', $moistureStatus, PDO::PARAM_STR);
        $stmtInsert->execute();

        $id = (int) db()->lastInsertId();

        api_success([
            'id' => $id,
            'id_perangkat' => $idPerangkat,
            'tanggal_uji' => $tanggalUji,
            'soil_moisture_error' => round($moistureError, 2),
            'soil_moisture_status' => $moistureStatus,
        ], 'Data uji efektivitas berhasil disimpan.', 201);
    }

    if (preg_match('#^/vendor/effectiveness-tests/(\d+)$#', $path, $matches) && api_method_is('DELETE')) {
        api_require_vendor_session();
        api_verify_csrf_from_request();

        $id = (int) ($matches[1] ?? 0);
        if ($id <= 0) {
            api_error('ID tidak valid.', 422, 'VALIDATION_ERROR');
        }

        $stmtDelete = db()->prepare('DELETE FROM uji_efektivitas WHERE id = :id LIMIT 1');
        $stmtDelete->bindValue(':id', $id, PDO::PARAM_INT);
        $stmtDelete->execute();

        if ($stmtDelete->rowCount() <= 0) {
            api_error('Data uji efektivitas tidak ditemukan.', 404, 'NOT_FOUND');
        }

        api_success(['id' => $id], 'Data uji efektivitas berhasil dihapus.');
    }

    if ($path === '/calibrations/ph/start' && api_method_is('POST')) {
        $vendor = api_require_vendor_session();
        $body = api_get_json_body();

        $kodePerangkat = strtoupper(trim((string) ($body['kode_perangkat'] ?? '')));
        $idSensorTerpasang = (int) ($body['id_sensor_terpasang'] ?? 0);
        $metode = trim((string) ($body['metode'] ?? 'dua_titik'));
        $catatan = trim((string) ($body['catatan'] ?? ''));

        if ($kodePerangkat === '' || $idSensorTerpasang <= 0) {
            api_error('kode_perangkat dan id_sensor_terpasang wajib diisi.', 422, 'VALIDATION_ERROR');
        }

        if (!in_array($metode, ['dua_titik'], true)) {
            api_error('metode kalibrasi tidak valid.', 422, 'VALIDATION_ERROR');
        }

        if (mb_strlen($catatan) > 200) {
            api_error('catatan maksimal 200 karakter.', 422, 'VALIDATION_ERROR');
        }

        $stmtSensor = db()->prepare(
            'SELECT st.id_sensor_terpasang, p.id_perangkat
             FROM sensor_terpasang st
             INNER JOIN perangkat_iot p ON p.id_perangkat = st.id_perangkat
             INNER JOIN jenis_sensor js ON js.id_jenis_sensor = st.id_jenis_sensor
             WHERE st.id_sensor_terpasang = :id_sensor
               AND p.kode_perangkat = :kode_perangkat
               AND js.kode_sensor = "PH4502C"
             LIMIT 1'
        );
        $stmtSensor->bindValue(':id_sensor', $idSensorTerpasang, PDO::PARAM_INT);
        $stmtSensor->bindValue(':kode_perangkat', $kodePerangkat, PDO::PARAM_STR);
        $stmtSensor->execute();

        if (!$stmtSensor->fetch()) {
            api_error('Sensor pH tidak ditemukan pada perangkat tersebut.', 422, 'VALIDATION_ERROR');
        }

        $idSesi = 'CAL-' . date('YmdHis') . '-' . str_pad((string) random_int(0, 9999), 4, '0', STR_PAD_LEFT);
        $session = [
            'id_sesi' => $idSesi,
            'kode_perangkat' => $kodePerangkat,
            'id_sensor_terpasang' => $idSensorTerpasang,
            'id_user_penguji' => (int) $vendor['id'],
            'metode' => $metode,
            'status' => 'started',
            'buffer_4_id' => null,
            'buffer_7_id' => null,
            'waktu_mulai' => date('Y-m-d H:i:s'),
            'waktu_selesai' => null,
            'catatan' => $catatan,
            'catatan_finish' => '',
            'status_lulus_final' => null,
        ];

        api_save_ph_session($session);

        api_success([
            'id_sesi' => $idSesi,
            'kode_perangkat' => $kodePerangkat,
            'id_sensor_terpasang' => $idSensorTerpasang,
            'status' => 'started',
        ], 'Sesi kalibrasi dimulai.', 201);
    }

    if ($path === '/calibrations/ph/buffer-4' && api_method_is('POST')) {
        $vendor = api_require_vendor_session();
        $body = api_get_json_body();

        $idSesi = trim((string) ($body['id_sesi'] ?? ''));
        $nilaiRujukan = $body['nilai_rujukan'] ?? 4.0;
        $nilaiTerbaca = $body['nilai_terbaca'] ?? null;
        $waktuUji = trim((string) ($body['waktu_uji'] ?? date('Y-m-d H:i:s')));
        $catatan = trim((string) ($body['catatan'] ?? 'Buffer pH 4.0'));

        if ($idSesi === '' || $nilaiTerbaca === null || !is_numeric($nilaiTerbaca)) {
            api_error('id_sesi dan nilai_terbaca wajib diisi.', 422, 'VALIDATION_ERROR');
        }

        if (!is_numeric($nilaiRujukan) || abs((float) $nilaiRujukan - 4.0) > 0.0001) {
            api_error('nilai_rujukan untuk buffer-4 harus 4.0.', 422, 'VALIDATION_ERROR');
        }

        if (!api_is_valid_datetime($waktuUji)) {
            api_error('waktu_uji tidak valid. Gunakan format Y-m-d H:i:s.', 422, 'VALIDATION_ERROR');
        }

        $session = api_load_ph_session($idSesi);
        if ($session === null) {
            api_error('Sesi kalibrasi tidak ditemukan.', 404, 'NOT_FOUND');
        }

        if ((int) ($session['id_user_penguji'] ?? 0) !== (int) $vendor['id']) {
            api_error('Sesi kalibrasi ini bukan milik vendor login saat ini.', 403, 'FORBIDDEN');
        }

        if ((string) ($session['status'] ?? '') === 'finished') {
            api_error('Sesi kalibrasi sudah selesai.', 409, 'CONFLICT');
        }

        if (($session['buffer_4_id'] ?? null) !== null) {
            api_error('Buffer pH 4.0 sudah pernah disimpan untuk sesi ini.', 409, 'CONFLICT');
        }

        $error = api_calibration_error(4.0, (float) $nilaiTerbaca);
        $statusLulus = $error['error_persen'] <= 5.0 ? 1 : 0;

        $stmtInsert = db()->prepare(
            'INSERT INTO uji_error_sensor
            (id_sensor_terpasang, id_user_penguji, metode_uji, nilai_rujukan, nilai_terbaca, error_absolut, error_persen, status_lulus, catatan, waktu_uji)
            VALUES (:id_sensor, :id_user, :metode, :nilai_rujukan, :nilai_terbaca, :error_absolut, :error_persen, :status_lulus, :catatan, :waktu_uji)'
        );
        $stmtInsert->bindValue(':id_sensor', (int) $session['id_sensor_terpasang'], PDO::PARAM_INT);
        $stmtInsert->bindValue(':id_user', (int) $vendor['id'], PDO::PARAM_INT);
        $stmtInsert->bindValue(':metode', 'Larutan Buffer pH 4.0', PDO::PARAM_STR);
        $stmtInsert->bindValue(':nilai_rujukan', 4.0);
        $stmtInsert->bindValue(':nilai_terbaca', (float) $nilaiTerbaca);
        $stmtInsert->bindValue(':error_absolut', (float) $error['error_absolut']);
        $stmtInsert->bindValue(':error_persen', (float) $error['error_persen']);
        $stmtInsert->bindValue(':status_lulus', $statusLulus, PDO::PARAM_INT);
        $stmtInsert->bindValue(':catatan', $catatan, PDO::PARAM_STR);
        $stmtInsert->bindValue(':waktu_uji', $waktuUji, PDO::PARAM_STR);
        $stmtInsert->execute();

        $session['buffer_4_id'] = (int) db()->lastInsertId();
        api_save_ph_session($session);

        api_success([
            'id_sesi' => $idSesi,
            'id_uji_error' => $session['buffer_4_id'],
            'error_absolut' => $error['error_absolut'],
            'error_persen' => $error['error_persen'],
            'status_lulus' => (bool) $statusLulus,
        ], 'Data buffer pH 4.0 tersimpan.', 201);
    }

    if ($path === '/calibrations/ph/buffer-7' && api_method_is('POST')) {
        $vendor = api_require_vendor_session();
        $body = api_get_json_body();

        $idSesi = trim((string) ($body['id_sesi'] ?? ''));
        $nilaiRujukan = $body['nilai_rujukan'] ?? 7.0;
        $nilaiTerbaca = $body['nilai_terbaca'] ?? null;
        $waktuUji = trim((string) ($body['waktu_uji'] ?? date('Y-m-d H:i:s')));
        $catatan = trim((string) ($body['catatan'] ?? 'Buffer pH 7.0'));

        if ($idSesi === '' || $nilaiTerbaca === null || !is_numeric($nilaiTerbaca)) {
            api_error('id_sesi dan nilai_terbaca wajib diisi.', 422, 'VALIDATION_ERROR');
        }

        if (!is_numeric($nilaiRujukan) || abs((float) $nilaiRujukan - 7.0) > 0.0001) {
            api_error('nilai_rujukan untuk buffer-7 harus 7.0.', 422, 'VALIDATION_ERROR');
        }

        if (!api_is_valid_datetime($waktuUji)) {
            api_error('waktu_uji tidak valid. Gunakan format Y-m-d H:i:s.', 422, 'VALIDATION_ERROR');
        }

        $session = api_load_ph_session($idSesi);
        if ($session === null) {
            api_error('Sesi kalibrasi tidak ditemukan.', 404, 'NOT_FOUND');
        }

        if ((int) ($session['id_user_penguji'] ?? 0) !== (int) $vendor['id']) {
            api_error('Sesi kalibrasi ini bukan milik vendor login saat ini.', 403, 'FORBIDDEN');
        }

        if ((string) ($session['status'] ?? '') === 'finished') {
            api_error('Sesi kalibrasi sudah selesai.', 409, 'CONFLICT');
        }

        if (($session['buffer_7_id'] ?? null) !== null) {
            api_error('Buffer pH 7.0 sudah pernah disimpan untuk sesi ini.', 409, 'CONFLICT');
        }

        $error = api_calibration_error(7.0, (float) $nilaiTerbaca);
        $statusLulus = $error['error_persen'] <= 5.0 ? 1 : 0;

        $stmtInsert = db()->prepare(
            'INSERT INTO uji_error_sensor
            (id_sensor_terpasang, id_user_penguji, metode_uji, nilai_rujukan, nilai_terbaca, error_absolut, error_persen, status_lulus, catatan, waktu_uji)
            VALUES (:id_sensor, :id_user, :metode, :nilai_rujukan, :nilai_terbaca, :error_absolut, :error_persen, :status_lulus, :catatan, :waktu_uji)'
        );
        $stmtInsert->bindValue(':id_sensor', (int) $session['id_sensor_terpasang'], PDO::PARAM_INT);
        $stmtInsert->bindValue(':id_user', (int) $vendor['id'], PDO::PARAM_INT);
        $stmtInsert->bindValue(':metode', 'Larutan Buffer pH 7.0', PDO::PARAM_STR);
        $stmtInsert->bindValue(':nilai_rujukan', 7.0);
        $stmtInsert->bindValue(':nilai_terbaca', (float) $nilaiTerbaca);
        $stmtInsert->bindValue(':error_absolut', (float) $error['error_absolut']);
        $stmtInsert->bindValue(':error_persen', (float) $error['error_persen']);
        $stmtInsert->bindValue(':status_lulus', $statusLulus, PDO::PARAM_INT);
        $stmtInsert->bindValue(':catatan', $catatan, PDO::PARAM_STR);
        $stmtInsert->bindValue(':waktu_uji', $waktuUji, PDO::PARAM_STR);
        $stmtInsert->execute();

        $session['buffer_7_id'] = (int) db()->lastInsertId();
        api_save_ph_session($session);

        api_success([
            'id_sesi' => $idSesi,
            'id_uji_error' => $session['buffer_7_id'],
            'error_absolut' => $error['error_absolut'],
            'error_persen' => $error['error_persen'],
            'status_lulus' => (bool) $statusLulus,
        ], 'Data buffer pH 7.0 tersimpan.', 201);
    }

    if ($path === '/calibrations/ph/finish' && api_method_is('POST')) {
        $vendor = api_require_vendor_session();
        $body = api_get_json_body();

        $idSesi = trim((string) ($body['id_sesi'] ?? ''));
        $statusLulusInput = $body['status_lulus'] ?? null;
        $catatanFinish = trim((string) ($body['catatan'] ?? ''));

        if ($idSesi === '') {
            api_error('id_sesi wajib diisi.', 422, 'VALIDATION_ERROR');
        }

        if ($statusLulusInput !== null && !in_array($statusLulusInput, [0, 1, '0', '1', true, false], true)) {
            api_error('status_lulus harus bernilai boolean.', 422, 'VALIDATION_ERROR');
        }

        if (mb_strlen($catatanFinish) > 200) {
            api_error('catatan maksimal 200 karakter.', 422, 'VALIDATION_ERROR');
        }

        $session = api_load_ph_session($idSesi);
        if ($session === null) {
            api_error('Sesi kalibrasi tidak ditemukan.', 404, 'NOT_FOUND');
        }

        if ((int) ($session['id_user_penguji'] ?? 0) !== (int) $vendor['id']) {
            api_error('Sesi kalibrasi ini bukan milik vendor login saat ini.', 403, 'FORBIDDEN');
        }

        if ((string) ($session['status'] ?? '') === 'finished') {
            api_error('Sesi kalibrasi sudah selesai.', 409, 'CONFLICT');
        }

        $idBuffer4 = (int) ($session['buffer_4_id'] ?? 0);
        $idBuffer7 = (int) ($session['buffer_7_id'] ?? 0);

        if ($idBuffer4 <= 0 || $idBuffer7 <= 0) {
            api_error('Buffer pH 4.0 dan pH 7.0 harus diisi sebelum finish.', 422, 'VALIDATION_ERROR');
        }

        $stmtCheck = db()->prepare(
            'SELECT id_uji_error, nilai_rujukan, nilai_terbaca, status_lulus
             FROM uji_error_sensor
             WHERE id_uji_error IN (:id4, :id7)
             ORDER BY id_uji_error ASC'
        );
        $stmtCheck->bindValue(':id4', $idBuffer4, PDO::PARAM_INT);
        $stmtCheck->bindValue(':id7', $idBuffer7, PDO::PARAM_INT);
        $stmtCheck->execute();
        $rows = $stmtCheck->fetchAll();

        if (count($rows) !== 2) {
            api_error('Data buffer kalibrasi tidak lengkap.', 422, 'VALIDATION_ERROR');
        }

        $r4 = null;
        $r7 = null;
        $autoLulus = true;
        foreach ($rows as $row) {
            $nilaiRujukan = (float) $row['nilai_rujukan'];
            $nilaiTerbaca = (float) $row['nilai_terbaca'];
            $autoLulus = $autoLulus && ((int) $row['status_lulus'] === 1);

            if (abs($nilaiRujukan - 4.0) < 0.0001) {
                $r4 = $nilaiTerbaca;
            } elseif (abs($nilaiRujukan - 7.0) < 0.0001) {
                $r7 = $nilaiTerbaca;
            }
        }

        if ($r4 === null || $r7 === null) {
            api_error('Nilai buffer 4.0/7.0 tidak valid.', 422, 'VALIDATION_ERROR');
        }

        $delta = $r7 - $r4;
        if (abs($delta) < 0.0001) {
            api_error('Gagal hitung kalibrasi: nilai terbaca buffer 4 dan 7 terlalu mirip.', 422, 'VALIDATION_ERROR');
        }

        $kalibrasiSkala = round(3.0 / $delta, 4);
        $kalibrasiOffset = round(4.0 - ($kalibrasiSkala * $r4), 4);

        $statusLulusFinal = $statusLulusInput === null
            ? $autoLulus
            : in_array($statusLulusInput, [1, '1', true], true);

        $stmtUpdateSensor = db()->prepare(
            'UPDATE sensor_terpasang
             SET kalibrasi_offset = :offset,
                 kalibrasi_skala = :skala,
                 diubah_pada = NOW()
             WHERE id_sensor_terpasang = :id_sensor'
        );
        $stmtUpdateSensor->bindValue(':offset', $kalibrasiOffset);
        $stmtUpdateSensor->bindValue(':skala', $kalibrasiSkala);
        $stmtUpdateSensor->bindValue(':id_sensor', (int) $session['id_sensor_terpasang'], PDO::PARAM_INT);
        $stmtUpdateSensor->execute();

        $session['status'] = 'finished';
        $session['waktu_selesai'] = date('Y-m-d H:i:s');
        $session['catatan_finish'] = $catatanFinish;
        $session['status_lulus_final'] = $statusLulusFinal ? 1 : 0;
        api_save_ph_session($session);

        api_success([
            'id_sesi' => $idSesi,
            'status_lulus' => $statusLulusFinal,
            'kalibrasi_offset' => $kalibrasiOffset,
            'kalibrasi_skala' => $kalibrasiSkala,
            'waktu_selesai' => $session['waktu_selesai'],
        ], 'Kalibrasi selesai.');
    }

    if ($path === '/calibrations/ph/history' && api_method_is('GET')) {
        api_require_vendor_session();

        $limit = (int) ($_GET['limit'] ?? 50);
        $page = (int) ($_GET['page'] ?? 1);

        if ($limit <= 0 || $limit > 200) {
            api_error('limit harus di antara 1 sampai 200.', 422, 'VALIDATION_ERROR');
        }

        if ($page <= 0) {
            api_error('page minimal 1.', 422, 'VALIDATION_ERROR');
        }

        $where = ['js.kode_sensor = "PH4502C"'];
        $params = [];

        $idSensorTerpasang = isset($_GET['id_sensor_terpasang']) ? (int) $_GET['id_sensor_terpasang'] : 0;
        if ($idSensorTerpasang > 0) {
            $where[] = 'u.id_sensor_terpasang = :id_sensor_terpasang';
            $params[':id_sensor_terpasang'] = [$idSensorTerpasang, PDO::PARAM_INT];
        }

        $kodePerangkat = strtoupper(trim((string) ($_GET['kode_perangkat'] ?? '')));
        if ($kodePerangkat !== '') {
            $where[] = 'p.kode_perangkat = :kode_perangkat';
            $params[':kode_perangkat'] = [$kodePerangkat, PDO::PARAM_STR];
        }

        $dari = trim((string) ($_GET['dari'] ?? ''));
        if ($dari !== '') {
            if (!api_is_valid_datetime($dari)) {
                api_error('dari tidak valid. Gunakan format Y-m-d H:i:s.', 422, 'VALIDATION_ERROR');
            }
            $where[] = 'u.waktu_uji >= :dari';
            $params[':dari'] = [$dari, PDO::PARAM_STR];
        }

        $sampai = trim((string) ($_GET['sampai'] ?? ''));
        if ($sampai !== '') {
            if (!api_is_valid_datetime($sampai)) {
                api_error('sampai tidak valid. Gunakan format Y-m-d H:i:s.', 422, 'VALIDATION_ERROR');
            }
            $where[] = 'u.waktu_uji <= :sampai';
            $params[':sampai'] = [$sampai, PDO::PARAM_STR];
        }

        $whereSql = 'WHERE ' . implode(' AND ', $where);
        $offset = ($page - 1) * $limit;

        $countSql =
            'SELECT COUNT(*)
             FROM uji_error_sensor u
             INNER JOIN sensor_terpasang st ON st.id_sensor_terpasang = u.id_sensor_terpasang
             INNER JOIN jenis_sensor js ON js.id_jenis_sensor = st.id_jenis_sensor
             INNER JOIN perangkat_iot p ON p.id_perangkat = st.id_perangkat
             ' . $whereSql;

        $stmtCount = db()->prepare($countSql);
        foreach ($params as $key => [$value, $type]) {
            $stmtCount->bindValue($key, $value, $type);
        }
        $stmtCount->execute();
        $total = (int) $stmtCount->fetchColumn();

        $dataSql =
            'SELECT u.id_uji_error, u.id_sensor_terpasang, u.id_user_penguji, u.metode_uji,
                    u.nilai_rujukan, u.nilai_terbaca, u.error_absolut, u.error_persen,
                    u.status_lulus, u.catatan, u.waktu_uji,
                    p.id_perangkat, p.kode_perangkat
             FROM uji_error_sensor u
             INNER JOIN sensor_terpasang st ON st.id_sensor_terpasang = u.id_sensor_terpasang
             INNER JOIN jenis_sensor js ON js.id_jenis_sensor = st.id_jenis_sensor
             INNER JOIN perangkat_iot p ON p.id_perangkat = st.id_perangkat
             ' . $whereSql . '
             ORDER BY u.waktu_uji DESC, u.id_uji_error DESC
             LIMIT :limit OFFSET :offset';

        $stmtData = db()->prepare($dataSql);
        foreach ($params as $key => [$value, $type]) {
            $stmtData->bindValue($key, $value, $type);
        }
        $stmtData->bindValue(':limit', $limit, PDO::PARAM_INT);
        $stmtData->bindValue(':offset', $offset, PDO::PARAM_INT);
        $stmtData->execute();

        $items = [];
        foreach ($stmtData->fetchAll() as $row) {
            $items[] = [
                'id_uji_error' => (int) $row['id_uji_error'],
                'id_perangkat' => (int) $row['id_perangkat'],
                'kode_perangkat' => (string) $row['kode_perangkat'],
                'id_sensor_terpasang' => (int) $row['id_sensor_terpasang'],
                'id_user_penguji' => (int) $row['id_user_penguji'],
                'metode_uji' => (string) $row['metode_uji'],
                'nilai_rujukan' => (float) $row['nilai_rujukan'],
                'nilai_terbaca' => (float) $row['nilai_terbaca'],
                'error_absolut' => (float) $row['error_absolut'],
                'error_persen' => (float) $row['error_persen'],
                'status_lulus' => (int) $row['status_lulus'] === 1,
                'catatan' => $row['catatan'] !== null ? (string) $row['catatan'] : null,
                'waktu_uji' => (string) $row['waktu_uji'],
            ];
        }

        api_success([
            'items' => $items,
            'meta' => [
                'page' => $page,
                'limit' => $limit,
                'total' => $total,
                'total_page' => (int) ceil($total / max(1, $limit)),
            ],
        ], 'Riwayat kalibrasi pH berhasil diambil.');
    }

    if ($path === '/growth' && api_method_is('POST')) {
        $user = api_require_user_or_vendor_session();
        $body = api_get_json_body();
        api_verify_csrf_from_request($body);

        $tanggal = trim((string) ($body['tanggal'] ?? ''));
        $hari = (int) ($body['hari'] ?? 0);
        $tinggi = (float) ($body['tinggi'] ?? 0);
        $daun = (int) ($body['daun'] ?? 0);
        $warna = trim((string) ($body['warna'] ?? ''));
        $fase = trim((string) ($body['fase'] ?? ''));
        $catatan = trim((string) ($body['catatan'] ?? ''));
        $idPerangkat = (int) ($body['id_perangkat'] ?? 0);
        $idUserOverride = (int) ($body['id_user'] ?? 0);

        $isVendor = ($user['role'] === 'vendor');

        if ($tanggal === '' || $hari <= 0 || $tinggi <= 0 || $daun <= 0 || $warna === '' || $fase === '' || $idPerangkat <= 0) {
            api_error('Semua field wajib (tanggal, hari, tinggi, daun, warna, fase, id_perangkat) harus diisi.', 422, 'VALIDATION_ERROR');
        }

        $validWarna = ['hijau-segar', 'hijau-tua', 'hijau-muda', 'kuning', 'kecoklatan'];
        if (!in_array($warna, $validWarna, true)) {
            api_error('Warna daun tidak valid.', 422, 'VALIDATION_ERROR');
        }

        $validFase = ['vegetatif-awal', 'vegetatif-aktif', 'generatif', 'dorman'];
        if (!in_array($fase, $validFase, true)) {
            api_error('Fase tanaman tidak valid.', 422, 'VALIDATION_ERROR');
        }

        $stmtDev = db()->prepare('SELECT id_user_pemilik FROM perangkat_iot WHERE id_perangkat = :id LIMIT 1');
        $stmtDev->bindValue(':id', $idPerangkat, PDO::PARAM_INT);
        $stmtDev->execute();
        $dev = $stmtDev->fetch();

        if (!$dev) {
            api_error('Perangkat tidak ditemukan.', 404, 'NOT_FOUND');
        }

        if (!$isVendor && (int) $dev['id_user_pemilik'] !== (int) $user['id']) {
            api_error('Perangkat ini bukan milik Anda.', 403, 'FORBIDDEN');
        }

        $finalIdUser = $user['id'];
        if ($isVendor && $idUserOverride > 0) {
            $finalIdUser = $idUserOverride;
        }

        $stmtInsert = db()->prepare(
            'INSERT INTO log_pertumbuhan (id_user, id_perangkat, hari_ke, tanggal_pengamatan, tinggi_tanaman_cm, jumlah_daun, warna_daun, fase_tanaman, catatan)
             VALUES (:id_user, :id_perangkat, :hari, :tanggal, :tinggi, :daun, :warna, :fase, :catatan)'
        );
        $stmtInsert->bindValue(':id_user', $finalIdUser, PDO::PARAM_INT);
        $stmtInsert->bindValue(':id_perangkat', $idPerangkat, PDO::PARAM_INT);
        $stmtInsert->bindValue(':hari', $hari, PDO::PARAM_INT);
        $stmtInsert->bindValue(':tanggal', $tanggal, PDO::PARAM_STR);
        $stmtInsert->bindValue(':tinggi', $tinggi);
        $stmtInsert->bindValue(':daun', $daun, PDO::PARAM_INT);
        $stmtInsert->bindValue(':warna', $warna, PDO::PARAM_STR);
        $stmtInsert->bindValue(':fase', $fase, PDO::PARAM_STR);
        $stmtInsert->bindValue(':catatan', $catatan !== '' ? $catatan : null, PDO::PARAM_STR);
        $stmtInsert->execute();

        $idLog = (int) db()->lastInsertId();

        api_success([
            'id_log_pertumbuhan' => $idLog,
            'id_user' => $finalIdUser,
            'id_perangkat' => $idPerangkat,
            'hari' => $hari,
            'tanggal' => $tanggal,
            'tinggi' => $tinggi,
            'daun' => $daun,
            'warna' => $warna,
            'fase' => $fase,
            'catatan' => $catatan
        ], 'Data pertumbuhan berhasil disimpan.', 201);
    }

    if ($path === '/growth' && api_method_is('GET')) {
        $user = api_require_user_or_vendor_session();
        $isVendor = ($user['role'] === 'vendor');

        $page = max(1, (int) ($_GET['page'] ?? 1));
        $limit = max(1, min(200, (int) ($_GET['limit'] ?? 50)));
        $idPerangkat = (int) ($_GET['id_perangkat'] ?? 0);
        
        $where = ['1=1'];
        $params = [];

        if (!$isVendor) {
            $where[] = 'l.id_user = :user_id';
            $params[':user_id'] = [(int) $user['id'], PDO::PARAM_INT];
        } else {
            $idUserFilter = (int) ($_GET['id_user'] ?? 0);
            if ($idUserFilter > 0) {
                $where[] = 'l.id_user = :user_id';
                $params[':user_id'] = [$idUserFilter, PDO::PARAM_INT];
            }
        }

        if ($idPerangkat > 0) {
            $where[] = 'l.id_perangkat = :id_perangkat';
            $params[':id_perangkat'] = [$idPerangkat, PDO::PARAM_INT];
        }

        $dari = trim((string) ($_GET['dari'] ?? ''));
        if ($dari !== '') {
            $where[] = 'l.tanggal_pengamatan >= :dari';
            $params[':dari'] = [$dari, PDO::PARAM_STR];
        }

        $sampai = trim((string) ($_GET['sampai'] ?? ''));
        if ($sampai !== '') {
            $where[] = 'l.tanggal_pengamatan <= :sampai';
            $params[':sampai'] = [$sampai, PDO::PARAM_STR];
        }

        $whereSql = 'WHERE ' . implode(' AND ', $where);
        $offset = ($page - 1) * $limit;

        $countSql = 'SELECT COUNT(*) FROM log_pertumbuhan l ' . $whereSql;
        $stmtCount = db()->prepare($countSql);
        foreach ($params as $key => [$value, $type]) {
            $stmtCount->bindValue($key, $value, $type);
        }
        $stmtCount->execute();
        $total = (int) $stmtCount->fetchColumn();

        $dataSql = 
            'SELECT l.*, p.kode_perangkat 
             FROM log_pertumbuhan l
             INNER JOIN perangkat_iot p ON p.id_perangkat = l.id_perangkat
             ' . $whereSql . '
             ORDER BY l.tanggal_pengamatan ASC, l.hari_ke ASC
             LIMIT :limit OFFSET :offset';

        $stmtData = db()->prepare($dataSql);
        foreach ($params as $key => [$value, $type]) {
            $stmtData->bindValue($key, $value, $type);
        }
        $stmtData->bindValue(':limit', $limit, PDO::PARAM_INT);
        $stmtData->bindValue(':offset', $offset, PDO::PARAM_INT);
        $stmtData->execute();

        $items = [];
        foreach ($stmtData->fetchAll() as $row) {
            $items[] = [
                'id_log_pertumbuhan' => (int) $row['id_log_pertumbuhan'],
                'id_user' => (int) $row['id_user'],
                'id_perangkat' => (int) $row['id_perangkat'],
                'kode_perangkat' => (string) $row['kode_perangkat'],
                'hari' => (int) $row['hari_ke'],
                'tanggal' => (string) $row['tanggal_pengamatan'],
                'tinggi' => (float) $row['tinggi_tanaman_cm'],
                'daun' => (int) $row['jumlah_daun'],
                'warna' => (string) $row['warna_daun'],
                'fase' => (string) $row['fase_tanaman'],
                'catatan' => $row['catatan'] !== null ? (string) $row['catatan'] : null
            ];
        }

        api_success([
            'items' => $items,
            'meta' => [
                'page' => $page,
                'limit' => $limit,
                'total' => $total,
                'total_page' => (int) ceil($total / max(1, $limit)),
            ],
        ], 'Data pertumbuhan berhasil diambil.');
    }

    api_error('Endpoint tidak ditemukan.', 404, 'NOT_FOUND');
} catch (PDOException $exception) {
    try {
        if (db()->inTransaction()) {
            db()->rollBack();
        }
    } catch (Throwable $rollbackException) {
    }
    api_error('Terjadi kesalahan database.', 500, 'INTERNAL_SERVER_ERROR');
} catch (Throwable $exception) {
    try {
        if (db()->inTransaction()) {
            db()->rollBack();
        }
    } catch (Throwable $rollbackException) {
    }
    api_error('Terjadi kesalahan server.', 500, 'INTERNAL_SERVER_ERROR');
}
