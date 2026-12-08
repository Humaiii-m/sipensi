<?php

declare(strict_types=1);

require_once __DIR__ . '/_bootstrap.php';
require_once __DIR__ . '/_layout.php';

if (!in_array($_SERVER['REQUEST_METHOD'] ?? 'GET', ['GET', 'HEAD', 'POST'], true)) {
    http_response_code(405);
    header('Allow: GET, HEAD, POST');
    exit('Metode permintaan tidak diizinkan.');
}

$roles = admin_users_role_map();
$guardians = admin_users_available_guardians();
$roleLabels = [
    'admin' => 'Admin',
    'panitia' => 'Panitia',
    'pendaftar' => 'Pendaftar',
];

$name = '';
$email = '';
$roleName = isset($roles['panitia']) ? 'panitia' : '';
$guardianId = null;
$isActive = true;
$errorMessage = null;

if (is_post()) {
    require_valid_csrf();

    $name = post_string('name');
    $email = post_string('email');
    $roleName = post_string('role');
    $guardianValue = post_string('pendaftar_id');
    $guardianIdValue = $guardianValue === ''
        ? false
        : filter_var($guardianValue, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    $guardianId = is_int($guardianIdValue) ? $guardianIdValue : null;
    $activeValue = $_POST['is_active'] ?? null;
    $isActive = $activeValue === '1';

    $passwordValue = $_POST['password'] ?? null;
    $confirmationValue = $_POST['password_confirmation'] ?? null;
    $password = is_string($passwordValue) ? $passwordValue : '';
    $passwordConfirmation = is_string($confirmationValue) ? $confirmationValue : '';

    if (
        !post_value_is_string('name')
        || !post_value_is_string('email')
        || !post_value_is_string('role')
        || !post_value_is_string('pendaftar_id')
        || !is_string($passwordValue)
        || !is_string($confirmationValue)
        || (isset($_POST['is_active']) && (!is_string($activeValue) || $activeValue !== '1'))
    ) {
        $errorMessage = 'Data akun tidak valid. Periksa kembali isian.';
    } elseif (!array_key_exists($roleName, $roles)) {
        $errorMessage = 'Role yang dipilih tidak tersedia.';
    } elseif ($name === '' || admin_users_character_length($name) > 120) {
        $errorMessage = 'Nama wajib diisi dan maksimal 120 karakter.';
    } elseif (validate_email($email) !== null || admin_users_character_length($email) > 150) {
        $errorMessage = 'Email wajib diisi, harus valid, dan maksimal 150 karakter.';
    } elseif (
        preg_match('//u', $password) !== 1
        || admin_users_character_length($password) < 8
        || strlen($password) > 4096
    ) {
        $errorMessage = 'Password wajib diisi, minimal 8 karakter, dan maksimal 4096 byte.';
    } elseif ($password !== $passwordConfirmation) {
        $errorMessage = 'Password dan konfirmasi password tidak sama.';
    }

    $pendaftarId = null;
    if ($errorMessage === null && $roleName === 'pendaftar') {
        if ($guardianId === null) {
            $errorMessage = 'Pilih profil wali yang valid untuk akun Pendaftar.';
        } elseif (admin_users_find_guardian($guardianId) === null) {
            $errorMessage = 'Profil wali tidak ditemukan, tidak valid, atau sudah terhubung ke akun lain.';
        } else {
            $pendaftarId = $guardianId;
        }
    }

    if ($errorMessage === null) {
        $duplicate = $mysqli->prepare('SELECT id FROM users WHERE email = ? LIMIT 1');
        $duplicate->bind_param('s', $email);
        $duplicate->execute();
        $duplicate->store_result();
        $emailExists = $duplicate->num_rows > 0;
        $duplicate->close();

        if ($emailExists) {
            $errorMessage = 'Email tersebut sudah digunakan.';
        } else {
            $passwordHash = password_hash($password, PASSWORD_DEFAULT);
            if ($passwordHash === false) {
                throw new RuntimeException('Password tidak dapat diproses.');
            }

            try {
                $insert = $mysqli->prepare(
                    'INSERT INTO users (role_id, pendaftar_id, name, email, password, is_active)
                     VALUES (?, ?, ?, ?, ?, ?)'
                );
                $roleId = $roles[$roleName];
                $activeFlag = $isActive ? 1 : 0;
                $insert->bind_param('iisssi', $roleId, $pendaftarId, $name, $email, $passwordHash, $activeFlag);
                $insert->execute();
                $insert->close();

                set_flash('success', 'Akun pengguna berhasil ditambahkan.');
                redirect('admin/users/index.php');
            } catch (mysqli_sql_exception $exception) {
                if ($exception->getCode() === 1062) {
                    $errorMessage = 'Email tersebut sudah digunakan atau profil Pendaftar sudah terhubung ke akun lain.';
                } elseif ($exception->getCode() === 1452) {
                    $errorMessage = 'Role atau profil Pendaftar yang dipilih tidak lagi tersedia.';
                } else {
                    throw $exception;
                }
            }
        }
    }
}

admin_users_layout_start('Tambah Pengguna', $admin);
?>
        <section class="admin-section">
            <div class="academic-panel">
                <div class="academic-panel-heading">
                    <p class="admin-kicker">AKUN SIPENSI</p>
                    <h2>Tambah pengguna</h2>
                    <p>Akun Pendaftar harus ditautkan ke profil wali yang sudah tersedia.</p>
                </div>

                <?php if ($errorMessage !== null): ?>
                    <div class="academic-alert is-error" role="alert"><?= e($errorMessage) ?></div>
                <?php endif; ?>

                <form class="academic-form" method="post" action="<?= e(rtrim(BASE_URL, '/') . '/admin/users/create.php') ?>">
                    <?= csrf_field() ?>
                    <div class="form-field">
                        <label for="name">Nama</label>
                        <input id="name" name="name" type="text" maxlength="120" required
                               value="<?= e($name) ?>" autocomplete="name">
                    </div>
                    <div class="form-field">
                        <label for="email">Email</label>
                        <input id="email" name="email" type="email" maxlength="150" required
                               value="<?= e($email) ?>" autocomplete="email">
                    </div>
                    <div class="form-field">
                        <label for="role">Role</label>
                        <select class="academic-select" id="role" name="role" required>
                            <option value="">Pilih role</option>
                            <?php foreach ($roles as $availableRole => $roleId): ?>
                                <option value="<?= e($availableRole) ?>" <?= $roleName === $availableRole ? 'selected' : '' ?>>
                                    <?= e($roleLabels[$availableRole] ?? $availableRole) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="form-field">
                        <label for="pendaftar_id">Profil wali (khusus role Pendaftar)</label>
                        <select class="academic-select" id="pendaftar_id" name="pendaftar_id">
                            <option value="">Pilih profil wali</option>
                            <?php foreach ($guardians as $guardian): ?>
                                <option value="<?= e((string) $guardian['id']) ?>"
                                    <?= $guardianId === (int) $guardian['id'] ? 'selected' : '' ?>>
                                    <?= e($guardian['nama_lengkap']) ?> — <?= e($guardian['no_hp']) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                        <?php if ($guardians === []): ?>
                            <span class="academic-help">Belum ada profil wali yang valid dan belum terhubung ke akun.</span>
                        <?php endif; ?>
                    </div>
                    <div class="academic-form-grid">
                        <div class="form-field">
                            <label for="password">Password awal</label>
                            <input id="password" name="password" type="password" minlength="8" maxlength="4096"
                                   required autocomplete="new-password">
                        </div>
                        <div class="form-field">
                            <label for="password_confirmation">Konfirmasi password</label>
                            <input id="password_confirmation" name="password_confirmation" type="password"
                                   minlength="8" maxlength="4096" required autocomplete="new-password">
                        </div>
                    </div>
                    <label class="academic-checkbox">
                        <input type="checkbox" name="is_active" value="1" <?= $isActive ? 'checked' : '' ?>>
                        <span>Aktifkan akun pengguna</span>
                    </label>
                    <div class="academic-form-actions">
                        <button class="academic-button" type="submit">Simpan Pengguna</button>
                        <a class="academic-button is-secondary" href="<?= e(rtrim(BASE_URL, '/') . '/admin/users/index.php') ?>">Batal</a>
                    </div>
                </form>
            </div>
        </section>
<?php
admin_users_layout_end();
