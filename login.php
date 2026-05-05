<?php

declare(strict_types=1);

require_once __DIR__ . '/config/security.php';
start_secure_session();
send_security_headers();

if (is_logged_in()) {
    $user = current_user();
    redirect(($user['role'] ?? 'user') === 'vendor' ? '/tanahara/vendor/dashboard_vendor.php' : '/tanahara/dashboard.php');
}

$error = get_flash('error');
$oldUsername = (string) ($_SESSION['old_username'] ?? '');
$csrf = csrf_token();
?>
<!doctype html>
<html lang="id">

<head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <title>Login - Automatic Tanahara Biomat</title>
    <meta
        name="description"
        content="Login ke sistem monitoring IoT Automatic Tanahara Biomat" />
    <link
        href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css"
        rel="stylesheet" />
    <link
        href="https://fonts.googleapis.com/css2?family=Space+Grotesk:wght@300;400;500;600;700&family=DM+Mono:wght@400;500&display=swap"
        rel="stylesheet" />
    <link href="assets/css/login.css" rel="stylesheet" />
</head>

<body>
    <div class="bg-layer">
        <div class="bg-gradient"></div>
        <div class="grid-overlay"></div>
        <div id="particles"></div>
    </div>

    <div class="login-container">
        <div class="login-brand">
            <div class="login-logo">🌱</div>
            <div class="login-brand-name">Automatic Tanahara Biomat</div>
            <div class="login-brand-sub">IoT Monitoring System · ESP-32</div>
        </div>

        <div class="login-card">
            <div class="login-title">Selamat Datang</div>
            <div class="login-subtitle">
                Masuk untuk mengakses dashboard monitoring sensor dan pertumbuhan
                tanaman.
            </div>

            <div class="error-msg<?php echo $error ? ' show' : ''; ?>" id="error-msg">
                <span>⚠️</span>
                <span id="error-text"><?php echo h($error ?? 'Username atau password salah!'); ?></span>
            </div>

            <form id="login-form" action="auth/login_process.php" method="post" novalidate>
                <input type="hidden" name="csrf_token" value="<?php echo h($csrf); ?>" />

                <div class="form-group">
                    <label for="username">Username</label>
                    <div class="input-wrap">
                        <span class="input-icon">👤</span>
                        <input
                            type="text"
                            id="username"
                            name="username"
                            class="form-input"
                            placeholder="Masukkan username"
                            autocomplete="username"
                            maxlength="50"
                            value="<?php echo h($oldUsername); ?>"
                            required />
                    </div>
                </div>

                <div class="form-group">
                    <label for="password">Password</label>
                    <div class="input-wrap">
                        <span class="input-icon">🔒</span>
                        <input
                            type="password"
                            id="password"
                            name="password"
                            class="form-input"
                            placeholder="Masukkan password"
                            autocomplete="current-password"
                            maxlength="255"
                            required />
                        <button
                            type="button"
                            class="pw-toggle"
                            onclick="togglePassword()"
                            id="pw-toggle-btn">
                            👁️
                        </button>
                    </div>
                </div>

                <div class="form-options">
                    <label class="remember-check" for="remember" style="display:flex;align-items:center;gap:6px;font-size:12px;color:var(--text-muted)">
                        <input type="checkbox" id="remember" name="remember" value="1" />
                        <span>Ingat saya (7 hari)</span>
                    </label>
                    <a
                        href="#"
                        class="forgot-link"
                        onclick="alert('Hubungi administrator sistem.'); return false;">Lupa password?</a>
                </div>

                <button type="submit" class="btn-login" id="btn-login">
                    <span class="btn-text">Masuk ke Dashboard</span>
                    <div class="spinner">
                        <div class="spinner-dot"></div>
                        <div class="spinner-dot"></div>
                        <div class="spinner-dot"></div>
                    </div>
                </button>
            </form>
        </div>
    </div>

    <script src="assets/js/login.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
</body>

</html>