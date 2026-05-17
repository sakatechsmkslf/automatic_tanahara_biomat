<?php
declare(strict_types=1);

require_once __DIR__ . '/config/security.php';
start_secure_session();
send_security_headers();

if (is_logged_in()) {
    $user = current_user();
    redirect(($user['role'] ?? 'user') === 'vendor' ? '/vendor/dashboard_vendor.php' : '/dashboard.php');
}

redirect('/login.php');
