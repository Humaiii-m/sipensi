<?php

declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/csrf.php';

$dashboardByRole = [
    'admin' => 'admin/dashboard.php',
    'panitia' => 'panitia/dashboard.php',
    'pendaftar' => 'pendaftar/dashboard.php',
];

if (is_logged_in()) {
    revalidate_session_user();
    $user = current_user();

    if ($user !== null && isset($dashboardByRole[$user['role']])) {
        redirect($dashboardByRole[$user['role']]);
    }

    if ($user !== null) {
        http_response_code(403);
        require __DIR__ . '/403.php';
        exit;
    }
}

$emailValue = '';
$errorMessage = get_flash('error');
$successMessage = get_flash('success');

if (is_post()) {
    require_valid_csrf();

    $emailIsString = post_value_is_string('email');
    $passwordIsString = post_value_is_string('password');
    $emailValue = $emailIsString ? post_string('email') : '';
    $password = $passwordIsString ? $_POST['password'] : null;

    if (!$emailIsString || !$passwordIsString) {
        $errorMessage = 'Email atau password tidak valid.';
    } elseif (validate_email($emailValue) !== null || $password === '') {
        $errorMessage = 'Masukkan email dan password dengan format yang benar.';
    } else {
        $loginResult = login_user($emailValue, $password);

        if ($loginResult['success'] === true) {
            $role = $loginResult['role'] ?? '';

            if (is_string($role) && isset($dashboardByRole[$role])) {
                redirect($dashboardByRole[$role]);
            }

            logout_user();
            http_response_code(403);
            require __DIR__ . '/403.php';
            exit;
        }

        $errorMessage = 'Email atau password salah atau akun tidak aktif.';
    }
}

$styleUrl = htmlspecialchars(rtrim(BASE_URL, '/') . '/assets/css/style.css', ENT_QUOTES, 'UTF-8');
$scriptUrl = htmlspecialchars(rtrim(BASE_URL, '/') . '/assets/js/script.js', ENT_QUOTES, 'UTF-8');
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#102a43">
    <title>Masuk | <?= e(APP_NAME) ?></title>
    <link rel="stylesheet" href="<?= $styleUrl ?>">
</head>
<body class="login-page">
    <main class="login-layout">
        <section class="login-intro" aria-labelledby="brand-title">
            <a class="brand" href="<?= e(rtrim(BASE_URL, '/') . '/') ?>" aria-label="SIPENSI, halaman utama">
                <span class="brand-mark" aria-hidden="true"><span></span></span>
                <span class="brand-name">SIPENSI</span>
            </a>

            <div class="intro-copy">
                <p class="eyebrow">PENERIMAAN PESERTA DIDIK BARU</p>
                <h1 id="brand-title">Langkah awal menuju masa depan pendidikan.</h1>
                <p class="intro-description">
                    Kelola proses pendaftaran peserta didik dengan mudah melalui satu portal informasi.
                </p>
            </div>

            <div class="intro-bottom">
                <span class="intro-line" aria-hidden="true"></span>
                <p>Sistem Informasi Penerimaan Peserta Didik Baru</p>
            </div>
        </section>

        <section class="login-panel" aria-labelledby="login-title">
            <div class="login-card">
                <div class="mobile-brand" aria-hidden="true">
                    <span class="brand-mark"><span></span></span>
                    <span class="brand-name">SIPENSI</span>
                </div>

                <p class="eyebrow login-eyebrow">PORTAL AKUN</p>
                <h2 id="login-title">Masuk ke akun</h2>
                <p class="form-intro">Gunakan email dan password yang terdaftar untuk melanjutkan.</p>

                <?php if ($successMessage !== null): ?>
                    <div class="form-alert form-alert-success" role="status">
                        <span class="alert-icon" aria-hidden="true">✓</span>
                        <span><?= e($successMessage) ?></span>
                    </div>
                <?php endif; ?>

                <?php if ($errorMessage !== null): ?>
                    <div class="form-alert" role="alert">
                        <span class="alert-icon" aria-hidden="true">!</span>
                        <span><?= e($errorMessage) ?></span>
                    </div>
                <?php endif; ?>

                <form method="post" action="<?= e(rtrim(BASE_URL, '/') . '/login.php') ?>" class="login-form">
                    <?= csrf_field() ?>

                    <div class="form-field">
                        <label for="email">Email</label>
                        <input
                            id="email"
                            name="email"
                            type="email"
                            value="<?= e($emailValue) ?>"
                            autocomplete="email"
                            inputmode="email"
                            maxlength="150"
                            placeholder="nama@email.com"
                            required
                        >
                    </div>

                    <div class="form-field">
                        <label for="password">Password</label>
                        <div class="password-control">
                            <input
                                id="password"
                                name="password"
                                type="password"
                                autocomplete="current-password"
                                placeholder="Masukkan password"
                                required
                            >
                            <button
                                class="password-toggle"
                                type="button"
                                data-password-toggle="password"
                                aria-label="Tampilkan password"
                                aria-pressed="false"
                            >Tampilkan</button>
                        </div>
                    </div>

                    <button class="submit-button" type="submit">
                        <span>Masuk</span>
                        <span class="button-arrow" aria-hidden="true">→</span>
                    </button>
                </form>

                <p class="login-note">Pastikan email dan password Anda benar sebelum masuk.</p>
                <p class="login-note account-prompt">
                    Belum memiliki akun?
                    <a href="<?= e(rtrim(BASE_URL, '/') . '/register.php') ?>">Daftar sebagai Pendaftar</a>
                </p>
            </div>
            <p class="panel-footer">© <?= date('Y') ?> SIPENSI</p>
        </section>
    </main>
    <script src="<?= $scriptUrl ?>" defer></script>
</body>
</html>