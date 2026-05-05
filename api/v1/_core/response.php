<?php
declare(strict_types=1);

function api_send_json(int $statusCode, array $payload): never
{
    http_response_code($statusCode);
    header('Content-Type: application/json; charset=UTF-8');
    echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function api_success(array $data = [], string $message = 'OK', int $statusCode = 200): never
{
    api_send_json($statusCode, [
        'berhasil' => true,
        'pesan' => $message,
        'data' => $data,
    ]);
}

function api_error(string $message, int $statusCode, string $errorCode, array $details = []): never
{
    $payload = [
        'berhasil' => false,
        'pesan' => $message,
        'error_kode' => $errorCode,
    ];

    if ($details !== []) {
        $payload['detail'] = $details;
    }

    api_send_json($statusCode, $payload);
}

function api_get_json_body(): array
{
    $raw = file_get_contents('php://input');

    if ($raw === false || trim($raw) === '') {
        return [];
    }

    $decoded = json_decode($raw, true);

    if (!is_array($decoded)) {
        api_error('Format JSON tidak valid.', 400, 'BAD_REQUEST');
    }

    return $decoded;
}
