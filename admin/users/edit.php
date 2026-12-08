<?php

declare(strict_types=1);

require_once __DIR__ . '/_bootstrap.php';
require_once __DIR__ . '/_layout.php';

if (!in_array($_SERVER['REQUEST_METHOD'] ?? 'GET', ['GET', 'HEAD', 'POST'], true)) {
    http_response_code(405);
    header('Allow: GET, HEAD, POST');
    exit('Metode permintaan tidak diizinkan.');
}

if (is_post()) {
    require_valid_csrf();
}

$idValue = is_post() ? ($_POST['id'] ?? null) : get_string('id');
$id = is_string($idValue)
    ? filter_var($idValue, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]])
    : false;
if (!is_int($id)) {
    set_flash('error', 'ID pengguna tidak valid.');
    redirect('admin/users/index.php');
}

$statement = $mysqli->prepare(
    'SELECT u.id, u.pendaftar_id, u.name, u.email, u.is_active, r.name AS role_name
     FROM users u
     INNER JOIN roles r ON r.id = u.role_id
     WHERE u.id = ?
     LIMIT 1'
);
$statement->bind_param('i', $id);
$statement->execute();
$user = $statement->get_result()->fetch_assoc();
$statement->close();

if ($user === null) {
    set_flash('error', 'Pengguna tidak ditemukan.');
    redirect('admin/users/index.php');
}

$roles = admin_users_role_map();
$guardians = admin_users_available_guardians($id);
$roleLabels = [
    'admin' => 'Admin',
    'panitia' => 'Panitia',
    'pendaftar' => 'Pendaftar',
];
$currentUserId = (int) $admin['id'];
$isSelf = (int) $user['id'] === $currentUserId;
$linkedPendaftarId = $user['pendaftar_id'] !== null ? (int) $user['pendaftar_id'] : null;

$name = $user['name'];
$email = $user['email'];
$roleName = $user['role_name'];
$guardianId = $linkedPendaftarId;
$isActive = (int) $user['is_active'] === 1;
$errorMessage = null;

if (is_post()) {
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
    $resetPassword = $password !== '' || $passwordConfirmation !== '';

    if (
        !post_value_is_string('name')
        || !post_value_is_string('email')
        || !post_value_is_string('role')
        || !post_value_is_string('pendaftar_id')
        || !is_string($passwordValue)
        || !is_string($confirmationValue)
        || (!$isSelf && isset($_POST['is_active']) && (!is_string($activeValue) || $activeValue !== '1'))
    ) {
        $errorMessage = 'Data pengguna tidak valid. Periksa kembali isian.';
    } elseif (!array_key_exists($roleName, $roles)) {
        $errorMessage = 'Role yang dipilih tidak tersedia.';
    } elseif ($isSelf && ($roleName !== 'admin' || $activeValue !== '1')) {
        $errorMessage = 'Akun yang sedang digunakan harus tetap ber-role Admin dan aktif.';
    } elseif ($name === '' || admin_users_character_length($name) > 120) {
        $errorMessage = 'Nama wajib diisi dan maksimal 120 karakter.';
    } elseif (validate_email($email) !== null || admin_users_character_length($email) > 150) {
        $errorMessage = 'Email wajib diisi, harus valid, dan maksimal 150 karakter.';
    } elseif (
        $resetPassword
        && (
            preg_match('//u', $password) !== 1
            || admin_users_character_length($password) < 8
            || strlen($password) > 4096
        )
    ) {
        $errorMessage = 'Password baru minimal 8 karakter dan maksimal 4096 byte.';
    } elseif ($resetPassword && $password !== $passwordConfirmation) {
        $errorMessage = 'Password baru dan konfirmasi password tidak sama.';
    }

    $pendaftarId = null;
    if ($errorMessage === null && $roleName === 'pendaftar') {
        if ($linkedPendaftarId !== null) {
            if ($guardianId !== $linkedPendaftarId) {
                $errorMessage = 'Profil wali akun ini tidak dapat diganti.';
            } elseif (admin_users_find_guardian($linkedPendaftarId, $id) === null) {
                $errorMessage = 'Profil wali yang terhubung tidak lagi valid.';
            } else {
                $pendaftarId = $linkedPendaftarId;
            }
        } elseif ($guardianId === null) {
            $errorMessage = 'Pilih profil wali yang valid untuk role Pendaftar.';
        } elseif (admin_users_find_guardian($guardianId, $id) === null) {
            $errorMessage = 'Profil wali tidak ditemukan, tidak valid, atau sudah terhubung ke akun lain.';
        } else {
            $pendaftarId = $guardianId;
        }
    }

    if ($errorMessage === null) {
        $duplicate = $mysqli->prepare('SELECT id FROM users WHERE email = ? AND id <> ? LIMIT 1');
        $duplicate->bind_param('si', $email, $id);
        $duplicate->execute();
        $duplicate->store_result();
        $emailExists = $duplicate->num_rows > 0;
        $duplicate->close();

        if ($emailExists) {
            $errorMessage = 'Email tersebut sudah digunakan oleh pengguna lain.';
        } else {
            $passwordHash = null;
            if ($resetPassword) {
                $passwordHash = password_hash($password, PASSWORD_DEFAULT);
                if ($passwordHash === false) {
                    throw new RuntimeException('Password tidak dapat diproses.');
                }
            }

            try {
                $update = $mysqli->prepare(
                    'UPDATE users
                     SET name = ?, email = ?, role_id = ?, pendaftar_id = ?, is_active = ?,
                         password = COALESCE(?, password)
                     WHERE id = ?'
                );
                $roleId = $roles[$roleName];
                $activeFlag = $isSelf || $isActive ? 1 : 0;
                $update->bind_param(
                    'ssiiisi',
                    $name,
                    $email,
                    $roleId,
                    $pendaftarId,
                    $activeFlag,
                    $passwordHash,
                    $id
                );
                $update->execute();
                $update->close();

                set_flash('success', 'Data pengguna berhasil diperbarui.');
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

$linkedGuardian = $linkedPendaftarId !== null
    ? admin_users_find_guardian($linkedPendaftarId, $id)
    : null;

admin_users_layout_start('Edit Pengguna', $admin);
?>
        <section class="admin-section">
            <div class="academic-panel">
                <div class="academic-panel-heading">
                    <p class="admin-kicker">AKUN SIPENSI</p>
                    <h2>Edit pengguna</h2>
                    <p>Password lama tidak ditampilkan. Isi password baru hanya jika ingin meresetnya.</p>
                </div>

                <?php if ($errorMessage !== null): ?>
                    <div class="academic-alert is-error" role="alert"><?= e($errorMessage) ?></div>
                <?php endif; ?>

                <form class="academic-form" method="post" action="<?= e(rtrim(BASE_URL, '/') . '/admin/users/edit.php') ?>">
                    <?= csrf_field() ?>
                    <input type="hidden" name="id" value="<?= e((string) $id) ?>">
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
                            <?php foreach ($roles as $availableRole => $roleId): ?>
                                <?php if (!$isSelf || $availableRole === 'admin'): ?>
                                    <option value="<?= e($availableRole) ?>" <?= $roleName === $availableRole ? 'selected' : '' ?>>
                                        <?= e($roleLabels[$availableRole] ?? $availableRole) ?>
                                    </option>
                                <?php endif; ?>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="form-field">
                        <label for="pendaftar_id">Profil wali (khusus role Pendaftar)</label>
                        <?php if ($linkedPendaftarId !== null): ?>
                            <input type="hidden" name="pendaftar_id" value="<?= e((string) $linkedPendaftarId) ?>">
                            <p class="admin-user-linked-profile">
                                <?php if ($linkedGuardian !== null): ?>
                                    <?= e($linkedGuardian['nama_lengkap']) ?> — <?= e($linkedGuardian['no_hp']) ?>
                                <?php else: ?>
                                    Profil wali tidak lagi valid.
                                <?php endif; ?>
                            </p>
                            <span class="academic-help">Profil yang sudah terhubung tidak dapat diganti dari halaman ini.</span>
                        <?php else: ?>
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
                                <span class="academic-help">Belum ada profil wali valid yang belum terhubung ke akun.</span>
                            <?php endif; ?>
                        <?php endif; ?>
                    </div>
                    <div class="academic-form-grid">
                        <div class="form-field">
                            <label for="password">Password baru (opsional)</label>
                            <input id="password" name="password" type="password" minlength="8" maxlength="4096"
                                   autocomplete="new-password">
                        </div>
                        <div class="form-field">
                            <label for="password_confirmation">Konfirmasi password baru</label>
                            <input id="password_confirmation" name="password_confirmation" type="password"
                                   minlength="8" maxlength="4096" autocomplete="new-password">
                        </div>
                    </div>
                    <?php if ($isSelf): ?>
                        <input type="hidden" name="is_active" value="1">
                        <label class="academic-checkbox">
                            <input type="checkbox" checked disabled>
                            <span>Akun Anda harus tetap aktif</span>
                        </label>
                    <?php else: ?>
                        <label class="academic-checkbox">
                            <input type="checkbox" name="is_active" value="1" <?= $isActive ? 'checked' : '' ?>>
                            <span>Aktifkan akun pengguna</span>
                        </label>
                    <?php endif; ?>
                    <div class="academic-form-actions">
                        <button class="academic-button" type="submit">Simpan Perubahan</button>
                        <a class="academic-button is-secondary" href="<?= e(rtrim(BASE_URL, '/') . '/admin/users/index.php') ?>">Batal</a>
                    </div>
                </form>
            </div>
        </section>
<?php
admin_users_layout_end();
