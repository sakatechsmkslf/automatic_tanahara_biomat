<?php
declare(strict_types=1);

require_once __DIR__ . '/response.php';
require_once __DIR__ . '/../../../config/database.php';

function api_get_bearer_token(): ?string
{
    $authorization = (string) ($_SERVER['HTTP_AUTHORIZATION'] ?? '');

    if ($authorization === '' && function_exists('getallheaders')) {
        $headers = getallheaders();
        foreach (['Authorization', 'authorization'] as $headerName) {
            if (!empty($headers[$headerName])) {
                $authorization = (string) $headers[$headerName];
                break;
            }
        }
    }

    if ($authorization === '' && !empty($_SERVER['REDIRECT_HTTP_AUTHORIZATION'])) {
        $authorization = (string) $_SERVER['REDIRECT_HTTP_AUTHORIZATION'];
    }

    if ($authorization === '' && !empty($_SERVER['Authorization'])) {
        $authorization = (string) $_SERVER['Authorization'];
    }

    if ($authorization === '') {
        return null;
    }

    if (!preg_match('/^Bearer\s+(.*?)$/i', $authorization, $matches)) {
        return null;
    }

    $token = trim((string) ($matches[1] ?? ''));
    return $token !== '' ? $token : null;
}

function api_validate_device_token(string $token): ?array
{
    $hashedToken = hash('sha256', $token);

    $stmt = db()->prepare(
        'SELECT t.id_token, t.token_hash, t.aktif, t.berlaku_sampai, p.id_perangkat, p.kode_perangkat, p.id_user_pemilik, p.status_perangkat
        FROM token_api_perangkat t
        INNER JOIN perangkat_iot p ON p.id_perangkat = t.id_perangkat
        WHERE t.aktif = 1
            AND (t.berlaku_sampai IS NULL OR t.berlaku_sampai >= NOW())
            AND t.token_hash IN (:token_plain, :token_hash)
        ORDER BY t.id_token DESC
        LIMIT 1'
    );
    $stmt->bindValue(':token_plain', $token, PDO::PARAM_STR);
    $stmt->bindValue(':token_hash', $hashedToken, PDO::PARAM_STR);
    $stmt->execute();

    $row = $stmt->fetch();
    if (!$row) {
        return null;
    }

    return [
        'id_token' => (int) $row['id_token'],
        'id_perangkat' => (int) $row['id_perangkat'],
        'kode_perangkat' => (string) $row['kode_perangkat'],
        'id_user_pemilik' => (int) $row['id_user_pemilik'],
        'status_perangkat' => (string) $row['status_perangkat'],
    ];
}

function api_require_device_token(): array
{
    $token = api_get_bearer_token();

    if ($token === null) {
        api_error('Token perangkat tidak ditemukan.', 401, 'UNAUTHORIZED');
    }

    $device = api_validate_device_token($token);

    if ($device === null) {
        api_error('Token perangkat tidak valid atau kadaluarsa.', 401, 'UNAUTHORIZED');
    }

    return $device;
}
