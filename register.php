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

$name = '';
$email = '';
$phone = '';
$errors = [];

if (is_post()) {
    require_valid_csrf();

    $nameIsString = post_value_is_string('name');
    $emailIsString = post_value_is_string('email');
    $phoneIsString = post_value_is_string('phone');
    $passwordIsString = post_value_is_string('password');
    $confirmationIsString = post_value_is_string('password_confirmation');

    $name = post_string('name');
    $email = post_string('email');
    $phone = post_string('phone');
    $password = post_string('password');
    $passwordConfirmation = post_string('password_confirmation');

    if (!$nameIsString || !$emailIsString || !$phoneIsString || !$passwordIsString || !$confirmationIsString) {
        $errors[] = 'Data formulir tidak valid.';
    } else {
        $characterLength = static function (string $value): int {
            $length = preg_match_all('/./us', $value);

            return $length === false ? PHP_INT_MAX : $length;
        };

        if ($name === '') {
            $errors[] = 'Nama lengkap wajib diisi.';
        } elseif ($characterLength($name) > 120) {
            $errors[] = 'Nama lengkap maksimal 120 karakter.';
        }

        if ($email === '') {
            $errors[] = 'Email wajib diisi.';
        } elseif (validate_email($email) !== null) {
            $errors[] = 'Format email tidak valid.';
        } elseif ($characterLength($email) > 150) {
            $errors[] = 'Email maksimal 150 karakter.';
        }

        if ($phone === '') {
            $errors[] = 'Nomor telepon wajib diisi.';
        } elseif ($characterLength($phone) > 25) {
            $errors[] = 'Nomor telepon maksimal 25 karakter.';
        }

        if ($password === '') {
            $errors[] = 'Password wajib diisi.';
        } elseif ($characterLength($password) < 8) {
            $errors[] = 'Password minimal 8 karakter.';
        }

        if ($passwordConfirmation === '') {
            $errors[] = 'Konfirmasi password wajib diisi.';
        } elseif ($password !== $passwordConfirmation) {
            $errors[] = 'Password dan konfirmasi password tidak sama.';
        }
    }

    if ($errors === []) {
        try {
            $emailCheck = $mysqli->prepare('SELECT id FROM users WHERE email = ? LIMIT 1');
            $emailCheck->bind_param('s', $email);
            $emailCheck->execute();
            $emailExists = $emailCheck->get_result()->num_rows > 0;
            $emailCheck->close();
        } catch (mysqli_sql_exception $exception) {
            error_log('SIPENSI registration email check failed: ' . $exception->getMessage());
            http_response_code(500);
            $errors[] = 'Pendaftaran belum dapat diproses. Silakan coba kembali.';
            $emailExists = false;
        }

        if ($emailExists) {
            $errors[] = 'Email sudah digunakan. Gunakan email lain.';
        } elseif ($errors === []) {
            try {
                $registration = register_pendaftar($name, $email, $phone, $password);
            } catch (mysqli_sql_exception $exception) {
                error_log('SIPENSI registration failed: ' . $exception->getMessage());
                http_response_code(500);
                $errors[] = 'Pendaftaran belum dapat diproses. Silakan coba kembali.';
                $registration = ['success' => false];
            } catch (RuntimeException $exception) {
                error_log('SIPENSI registration could not be completed: ' . $exception->getMessage());
                http_response_code(500);
                $errors[] = 'Pendaftaran belum dapat diproses. Silakan coba kembali.';
                $registration = ['success' => false];
            }

            if (($registration['success'] ?? false) === true) {
                set_flash('success', 'Akun Pendaftar berhasil dibuat. Silakan masuk menggunakan email dan password Anda.');
                redirect('login.php');
            }

            if ($errors === []) {
                $errors[] = is_string($registration['message'] ?? null)
                    ? $registration['message']
                    : 'Pendaftaran belum dapat diproses. Silakan periksa kembali data Anda.';
            }
        }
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
    <title>Daftar Pendaftar | <?= e(APP_NAME) ?></title>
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
                <h1 id="brand-title">Mulai perjalanan pendaftaran di SIPENSI.</h1>
                <p class="intro-description">
                    Buat akun orang tua atau wali untuk mengakses portal penerimaan peserta didik.
                </p>
            </div>

            <div class="intro-bottom">
                <span class="intro-line" aria-hidden="true"></span>
                <p>Sistem Informasi Penerimaan Peserta Didik Baru</p>
            </div>
        </section>

        <section class="login-panel" aria-labelledby="register-title">
            <div class="login-card">
                <div class="mobile-brand" aria-hidden="true">
                    <span class="brand-mark"><span></span></span>
                    <span class="brand-name">SIPENSI</span>
                </div>

                <p class="eyebrow login-eyebrow">PORTAL AKUN</p>
                <h2 id="register-title">Buat akun Pendaftar</h2>
                <p class="form-intro">Isi data orang tua atau wali untuk membuat akun baru.</p>

                <?php if ($errors !== []): ?>
                    <div class="form-alert" role="alert">
                        <span class="alert-icon" aria-hidden="true">!</span>
                        <span>
                            <?php foreach ($errors as $error): ?>
                                <?= e($error) ?><br>
                            <?php endforeach; ?>
                        </span>
                    </div>
                <?php endif; ?>

                <form method="post" action="<?= e(rtrim(BASE_URL, '/') . '/register.php') ?>" class="login-form">
                    <?= csrf_field() ?>

                    <div class="form-field">
                        <label for="name">Nama lengkap orang tua/wali</label>
                        <input
                            id="name"
                            name="name"
                            type="text"
                            value="<?= e($name) ?>"
                            autocomplete="name"
                            maxlength="120"
                            placeholder="Nama lengkap"
                            required
                        >
                    </div>

                    <div class="form-field">
                        <label for="email">Email</label>
                        <input
                            id="email"
                            name="email"
                            type="email"
                            value="<?= e($email) ?>"
                            autocomplete="email"
                            inputmode="email"
                            maxlength="150"
                            placeholder="nama@email.com"
                            required
                        >
                    </div>

                    <div class="form-field">
                        <label for="phone">Nomor telepon</label>
                        <input
                            id="phone"
                            name="phone"
                            type="tel"
                            value="<?= e($phone) ?>"
                            autocomplete="tel"
                            maxlength="25"
                            placeholder="Nomor telepon aktif"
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
                                autocomplete="new-password"
                                minlength="8"
                                placeholder="Minimal 8 karakter"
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

                    <div class="form-field">
                        <label for="password_confirmation">Konfirmasi password</label>
                        <div class="password-control">
                            <input
                                id="password_confirmation"
                                name="password_confirmation"
                                type="password"
                                autocomplete="new-password"
                                minlength="8"
                                placeholder="Ulangi password"
                                required
                            >
                            <button
                                class="password-toggle"
                                type="button"
                                data-password-toggle="password_confirmation"
                                aria-label="Tampilkan konfirmasi password"
                                aria-pressed="false"
                            >Tampilkan</button>
                        </div>
                    </div>

                    <button class="submit-button" type="submit">
                        <span>Daftar</span>
                        <span class="button-arrow" aria-hidden="true">→</span>
                    </button>
                </form>

                <p class="login-note account-prompt">
                    Sudah memiliki akun?
                    <a href="<?= e(rtrim(BASE_URL, '/') . '/login.php') ?>">Kembali ke halaman login</a>
                </p>
            </div>
            <p class="panel-footer">© <?= date('Y') ?> SIPENSI</p>
        </section>
    </main>
    <script src="<?= $scriptUrl ?>" defer></script>
</body>
</html>