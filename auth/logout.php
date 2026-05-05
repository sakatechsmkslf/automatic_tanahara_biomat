<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/security.php';

start_secure_session();
send_security_headers();

if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !verify_csrf($_POST['csrf_token'] ?? null)) {
    http_response_code(405);
    redirect('/tanahara/login.php');
}

$_SESSION = [];

if (ini_get('session.use_cookies')) {
    $parameterCookie = session_get_cookie_params();
    setcookie(session_name(), '', time() - 42000, $parameterCookie['path'], $parameterCookie['domain'], (bool) $parameterCookie['secure'], (bool) $parameterCookie['httponly']);
}

session_destroy();

redirect('/tanahara/login.php');
