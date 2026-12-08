<?php

declare(strict_types=1);

require_once __DIR__ . '/../includes/rbac.php';
require_once __DIR__ . '/../includes/csrf.php';

require_role('pendaftar');

$account = current_user();
if ($account === null) {
    redirect('login.php');
}

$pendaftarId = $account['pendaftar_id'] ?? null;
$userId = $account['id'] ?? null;
if (!is_int($pendaftarId) || $pendaftarId < 1 || !is_int($userId) || $userId < 1) {
    http_response_code(403);
    require __DIR__ . '/../403.php';
    exit;
}

$errors = [];
$successMessage = get_flash('success');
$profileInput = [
    'nama_lengkap' => '',
    'no_hp' => '',
    'email' => '',
];

if (is_post()) {
    require_valid_csrf();

    $action = post_string('action');
    if ($action === 'update_profile') {
        $fieldsAreStrings = post_value_is_string('nama_lengkap')
            && post_value_is_string('no_hp')
            && post_value_is_string('email');
        $profileInput['nama_lengkap'] = post_string('nama_lengkap');
        $profileInput['no_hp'] = post_string('no_hp');
        $profileInput['email'] = post_string('email');

        if (!$fieldsAreStrings) {
            $errors[] = 'Data profil tidak valid.';
        } else {
            $nameLength = preg_match_all('/./us', $profileInput['nama_lengkap']);
            $phoneLength = preg_match_all('/./us', $profileInput['no_hp']);
            $emailLength = preg_match_all('/./us', $profileInput['email']);

            if ($profileInput['nama_lengkap'] === '') {
                $errors[] = 'Nama lengkap wajib diisi.';
            } elseif ($nameLength === false || $nameLength > 120) {
                $errors[] = 'Nama lengkap maksimal 120 karakter.';
            }

            if ($profileInput['no_hp'] === '') {
                $errors[] = 'Nomor telepon wajib diisi.';
            } elseif ($phoneLength === false || $phoneLength > 25) {
                $errors[] = 'Nomor telepon maksimal 25 karakter.';
            }

            if ($profileInput['email'] === '') {
                $errors[] = 'Email wajib diisi.';
            } elseif (validate_email($profileInput['email']) !== null) {
                $errors[] = 'Format email tidak valid.';
            } elseif ($emailLength === false || $emailLength > 150) {
                $errors[] = 'Email maksimal 150 karakter.';
            }
        }

        if ($errors === []) {
            try {
                $mysqli->begin_transaction();

                $lockStatement = $mysqli->prepare(
                    'SELECT p.id
                     FROM pendaftar p
                     INNER JOIN users u ON u.pendaftar_id = p.id
                     WHERE p.id = ? AND u.id = ?
                     FOR UPDATE'
                );
                $lockStatement->bind_param('ii', $pendaftarId, $userId);
                $lockStatement->execute();
                $ownedProfile = $lockStatement->get_result()->fetch_assoc();
                $lockStatement->close();

                if ($ownedProfile === null) {
                    $mysqli->rollback();
                    http_response_code(403);
                    require __DIR__ . '/../403.php';
                    exit;
                }

                $duplicateStatement = $mysqli->prepare(
                    'SELECT id FROM users WHERE email = ? AND id <> ? LIMIT 1'
                );
                $duplicateStatement->bind_param('si', $profileInput['email'], $userId);
                $duplicateStatement->execute();
                $emailExists = $duplicateStatement->get_result()->num_rows > 0;
                $duplicateStatement->close();

                if ($emailExists) {
                    $mysqli->rollback();
                    $errors[] = 'Email sudah digunakan akun lain.';
                } else {
                    $profileStatement = $mysqli->prepare(
                        'UPDATE pendaftar
                         SET nama_lengkap = ?, no_hp = ?
                         WHERE id = ?'
                    );
                    $profileStatement->bind_param(
                        'ssi',
                        $profileInput['nama_lengkap'],
                        $profileInput['no_hp'],
                        $pendaftarId
                    );
                    $profileStatement->execute();
                    $profileStatement->close();

                    $accountStatement = $mysqli->prepare(
                        'UPDATE users
                         SET name = ?, email = ?
                         WHERE id = ? AND pendaftar_id = ?'
                    );
                    $accountStatement->bind_param(
                        'ssii',
                        $profileInput['nama_lengkap'],
                        $profileInput['email'],
                        $userId,
                        $pendaftarId
                    );
                    $accountStatement->execute();
                    $accountStatement->close();
                    $mysqli->commit();

                    $_SESSION['user']['name'] = $profileInput['nama_lengkap'];
                    $_SESSION['user']['email'] = $profileInput['email'];
                    set_flash('success', 'Profil berhasil diperbarui.');
                    redirect('pendaftar/profil.php');
                }
            } catch (mysqli_sql_exception $exception) {
                $mysqli->rollback();
                if ($exception->getCode() === 1062) {
                    $errors[] = 'Email sudah digunakan akun lain.';
                } else {
                    error_log('Registrant profile update failed: ' . $exception->getMessage());
                    $errors[] = 'Profil gagal diperbarui. Silakan coba kembali.';
                }
            }
        }
    } elseif ($action === 'change_password') {
        $fieldsAreStrings = post_value_is_string('password_lama')
            && post_value_is_string('password_baru')
            && post_value_is_string('konfirmasi_password');
        $oldPassword = $fieldsAreStrings ? $_POST['password_lama'] : '';
        $newPassword = $fieldsAreStrings ? $_POST['password_baru'] : '';
        $passwordConfirmation = $fieldsAreStrings ? $_POST['konfirmasi_password'] : '';

        if (!$fieldsAreStrings) {
            $errors[] = 'Data password tidak valid.';
        } else {
            $newPasswordLength = preg_match_all('/./us', $newPassword);
            if ($oldPassword === '') {
                $errors[] = 'Password lama wajib diisi.';
            }
            if ($newPassword === '') {
                $errors[] = 'Password baru wajib diisi.';
            } elseif ($newPasswordLength === false || $newPasswordLength < 8) {
                $errors[] = 'Password baru minimal 8 karakter.';
            } elseif (strlen($newPassword) > 72) {
                $errors[] = 'Password baru maksimal 72 byte.';
            }
            if ($passwordConfirmation === '') {
                $errors[] = 'Konfirmasi password wajib diisi.';
            } elseif ($newPassword !== $passwordConfirmation) {
                $errors[] = 'Password baru dan konfirmasi tidak sama.';
            }
        }

        if ($errors === []) {
            try {
                $mysqli->begin_transaction();

                $accountLock = $mysqli->prepare(
                    'SELECT password
                     FROM users
                     WHERE id = ? AND pendaftar_id = ?
                     FOR UPDATE'
                );
                $accountLock->bind_param('ii', $userId, $pendaftarId);
                $accountLock->execute();
                $ownedAccount = $accountLock->get_result()->fetch_assoc();
                $accountLock->close();

                if ($ownedAccount === null) {
                    $mysqli->rollback();
                    http_response_code(403);
                    require __DIR__ . '/../403.php';
                    exit;
                }

                if (!password_verify($oldPassword, $ownedAccount['password'])) {
                    $mysqli->rollback();
                    $errors[] = 'Password lama tidak sesuai.';
                } else {
                    $passwordHash = password_hash($newPassword, PASSWORD_DEFAULT);
                    if ($passwordHash === false) {
                        $mysqli->rollback();
                        $errors[] = 'Password baru tidak dapat diproses saat ini.';
                    } else {
                        $passwordStatement = $mysqli->prepare(
                            'UPDATE users
                             SET password = ?
                             WHERE id = ? AND pendaftar_id = ?'
                        );
                        $passwordStatement->bind_param('sii', $passwordHash, $userId, $pendaftarId);
                        $passwordStatement->execute();
                        $passwordStatement->close();
                        $mysqli->commit();

                        set_flash('success', 'Password berhasil diganti.');
                        redirect('pendaftar/profil.php');
                    }
                }
            } catch (mysqli_sql_exception $exception) {
                $mysqli->rollback();
                error_log('Registrant password update failed: ' . $exception->getMessage());
                $errors[] = 'Password gagal diperbarui. Silakan coba kembali.';
            }
        }
    } else {
        http_response_code(400);
        exit('Jenis perubahan profil tidak valid.');
    }
}

$profileStatement = $mysqli->prepare(
    'SELECT p.nama_lengkap, p.no_hp, u.email
     FROM pendaftar p
     INNER JOIN users u ON u.pendaftar_id = p.id
     WHERE p.id = ? AND u.id = ?
     LIMIT 1'
);
$profileStatement->bind_param('ii', $pendaftarId, $userId);
$profileStatement->execute();
$profile = $profileStatement->get_result()->fetch_assoc();
$profileStatement->close();

if ($profile === null) {
    http_response_code(403);
    require __DIR__ . '/../403.php';
    exit;
}

if (!is_post() || post_string('action') !== 'update_profile') {
    $profileInput = [
        'nama_lengkap' => (string) $profile['nama_lengkap'],
        'no_hp' => (string) $profile['no_hp'],
        'email' => (string) $profile['email'],
    ];
}

$successMessage = get_flash('success') ?? $successMessage;
$baseUrl = rtrim(BASE_URL, '/');
require_once __DIR__ . '/../includes/pendaftar_layout.php';
pendaftar_layout_start('Profil Saya', $profile, 'profile');
?>
        <section class="admin-section registrant-profile-page" aria-labelledby="profile-title">
            <div class="admin-section-heading academic-section-heading">
                <div>
                    <p class="admin-kicker">PENGATURAN AKUN</p>
                    <h2 id="profile-title">Profil Saya</h2>
                </div>
                <a class="academic-button is-secondary" href="<?= e($baseUrl . '/pendaftar/dashboard.php') ?>">
                    Kembali ke Dashboard
                </a>
            </div>

            <?php if ($successMessage !== null): ?>
                <div class="academic-alert is-success" role="status"><?= e($successMessage) ?></div>
            <?php endif; ?>
            <?php if ($errors !== []): ?>
                <div class="academic-alert is-error" role="alert">
                    <?php foreach ($errors as $error): ?>
                        <div><?= e($error) ?></div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>

            <div class="registrant-profile-grid">
                <article class="academic-panel registrant-profile-panel">
                    <div class="academic-panel-heading">
                        <p class="admin-kicker">INFORMASI KONTAK</p>
                        <h3>Data orang tua/wali</h3>
                        <p>Nama dan nomor telepon disimpan pada profil Pendaftar. Email digunakan untuk login.</p>
                    </div>
                    <form class="academic-form" method="post" action="<?= e($baseUrl . '/pendaftar/profil.php') ?>">
                        <?= csrf_field() ?>
                        <input type="hidden" name="action" value="update_profile">
                        <div class="form-field">
                            <label for="nama_lengkap">Nama lengkap wali</label>
                            <input class="registrant-profile-input" id="nama_lengkap" name="nama_lengkap"
                                   type="text" maxlength="120" autocomplete="name" required
                                   value="<?= e($profileInput['nama_lengkap']) ?>">
                        </div>
                        <div class="form-field">
                            <label for="no_hp">Nomor telepon</label>
                            <input class="registrant-profile-input" id="no_hp" name="no_hp"
                                   type="tel" maxlength="25" autocomplete="tel" required
                                   value="<?= e($profileInput['no_hp']) ?>">
                        </div>
                        <div class="form-field">
                            <label for="email">Email akun login</label>
                            <input class="registrant-profile-input" id="email" name="email"
                                   type="email" maxlength="150" autocomplete="email" required
                                   value="<?= e($profileInput['email']) ?>">
                        </div>
                        <div class="academic-form-actions">
                            <button class="academic-button" type="submit">Simpan Profil</button>
                        </div>
                    </form>
                </article>

                <article class="academic-panel registrant-profile-panel">
                    <div class="academic-panel-heading">
                        <p class="admin-kicker">KEAMANAN AKUN</p>
                        <h3>Ganti password</h3>
                        <p>Masukkan password lama untuk mengonfirmasi perubahan. Password tidak ditampilkan.</p>
                    </div>
                    <form class="academic-form" method="post" action="<?= e($baseUrl . '/pendaftar/profil.php') ?>">
                        <?= csrf_field() ?>
                        <input type="hidden" name="action" value="change_password">
                        <div class="form-field">
                            <label for="password_lama">Password lama</label>
                            <input class="registrant-profile-input" id="password_lama" name="password_lama"
                                   type="password" autocomplete="current-password" required>
                        </div>
                        <div class="form-field">
                            <label for="password_baru">Password baru</label>
                            <input class="registrant-profile-input" id="password_baru" name="password_baru"
                                   type="password" autocomplete="new-password" minlength="8" maxlength="72" required>
                            <span class="academic-help">Minimal 8 karakter.</span>
                        </div>
                        <div class="form-field">
                            <label for="konfirmasi_password">Konfirmasi password baru</label>
                            <input class="registrant-profile-input" id="konfirmasi_password" name="konfirmasi_password"
                                   type="password" autocomplete="new-password" minlength="8" maxlength="72" required>
                        </div>
                        <div class="academic-form-actions">
                            <button class="academic-button" type="submit">Ganti Password</button>
                        </div>
                    </form>
                </article>
            </div>
        </section>
<?php
pendaftar_layout_end();
