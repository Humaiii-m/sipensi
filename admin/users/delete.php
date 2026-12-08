<?php

declare(strict_types=1);

require_once __DIR__ . '/_bootstrap.php';

require_valid_csrf();

$idValue = $_POST['id'] ?? null;
$id = is_string($idValue)
    ? filter_var($idValue, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]])
    : false;
$action = post_string('action');

if (!is_int($id) || !in_array($action, ['delete', 'deactivate'], true)) {
    set_flash('error', 'Tindakan atau ID pengguna tidak valid.');
    redirect('admin/users/index.php');
}

if ($id === (int) $admin['id']) {
    set_flash('error', 'Akun yang sedang digunakan tidak dapat dihapus atau dinonaktifkan.');
    redirect('admin/users/index.php');
}

$mysqli->begin_transaction();

try {
    $adminRoleName = 'admin';
    $adminRoleStatement = $mysqli->prepare(
        'SELECT id FROM roles WHERE name = ? FOR UPDATE'
    );
    $adminRoleStatement->bind_param('s', $adminRoleName);
    $adminRoleStatement->execute();
    $adminRole = $adminRoleStatement->get_result()->fetch_assoc();
    $adminRoleStatement->close();

    if ($adminRole === null) {
        $mysqli->rollback();
        set_flash('error', 'Role Admin tidak ditemukan. Pengguna tidak diubah.');
        redirect('admin/users/index.php');
    }

    $adminRoleId = (int) $adminRole['id'];
    $activeAdminStatement = $mysqli->prepare(
        'SELECT id
         FROM users
         WHERE role_id = ? AND is_active = 1
         ORDER BY id ASC
         FOR UPDATE'
    );
    $activeAdminStatement->bind_param('i', $adminRoleId);
    $activeAdminStatement->execute();
    $activeAdmins = $activeAdminStatement->get_result()->fetch_all(MYSQLI_ASSOC);
    $activeAdminStatement->close();

    $userStatement = $mysqli->prepare(
        'SELECT id, role_id, pendaftar_id, is_active
         FROM users
         WHERE id = ?
         FOR UPDATE'
    );
    $userStatement->bind_param('i', $id);
    $userStatement->execute();
    $user = $userStatement->get_result()->fetch_assoc();
    $userStatement->close();

    if ($user === null) {
        $mysqli->rollback();
        set_flash('error', 'Pengguna tidak ditemukan.');
        redirect('admin/users/index.php');
    }

    $isActiveAdmin = (int) $user['role_id'] === $adminRoleId
        && (int) $user['is_active'] === 1;
    if ($isActiveAdmin && count($activeAdmins) <= 1) {
        $mysqli->rollback();
        set_flash('error', 'Admin terakhir yang aktif tidak dapat dihapus atau dinonaktifkan.');
        redirect('admin/users/index.php');
    }

    if ($action === 'deactivate') {
        if ((int) $user['is_active'] === 1) {
            $deactivate = $mysqli->prepare(
                'UPDATE users
                 SET is_active = 0
                 WHERE id = ? AND is_active = 1'
            );
            $deactivate->bind_param('i', $id);
            $deactivate->execute();
            $deactivated = $deactivate->affected_rows === 1;
            $deactivate->close();

            if (!$deactivated) {
                $mysqli->rollback();
                set_flash('error', 'Status pengguna berubah. Muat ulang halaman dan coba kembali.');
                redirect('admin/users/index.php');
            }
        }

        $mysqli->commit();
        set_flash(
            'success',
            (int) $user['is_active'] === 1
                ? 'Akun pengguna berhasil dinonaktifkan. Data terkait tetap dipertahankan.'
                : 'Akun pengguna sudah nonaktif.'
        );
        redirect('admin/users/index.php');
    }

    $blockers = [];

    $documentHistoryStatement = $mysqli->prepare(
        'SELECT id
         FROM dokumen_pendaftaran
         WHERE verified_by = ?
         FOR UPDATE'
    );
    $documentHistoryStatement->bind_param('i', $id);
    $documentHistoryStatement->execute();
    $verifiedDocumentCount = $documentHistoryStatement->get_result()->num_rows;
    $documentHistoryStatement->close();
    if ($verifiedDocumentCount > 0) {
        $blockers[] = 'riwayat pemeriksaan ' . $verifiedDocumentCount . ' dokumen';
    }

    $statusHistoryStatement = $mysqli->prepare(
        'SELECT id
         FROM riwayat_status
         WHERE actor_user_id = ?
         FOR UPDATE'
    );
    $statusHistoryStatement->bind_param('i', $id);
    $statusHistoryStatement->execute();
    $statusHistoryCount = $statusHistoryStatement->get_result()->num_rows;
    $statusHistoryStatement->close();
    if ($statusHistoryCount > 0) {
        $blockers[] = 'riwayat perubahan status ' . $statusHistoryCount . ' pendaftaran';
    }

    $pendaftarId = $user['pendaftar_id'] !== null ? (int) $user['pendaftar_id'] : null;
    if ($pendaftarId !== null) {
        $profileLock = $mysqli->prepare(
            'SELECT id FROM pendaftar WHERE id = ? FOR UPDATE'
        );
        $profileLock->bind_param('i', $pendaftarId);
        $profileLock->execute();
        $profileExists = $profileLock->get_result()->num_rows === 1;
        $profileLock->close();

        if ($profileExists) {
            $childrenStatement = $mysqli->prepare(
                'SELECT id
                 FROM calon_siswa
                 WHERE pendaftar_id = ?
                 FOR UPDATE'
            );
            $childrenStatement->bind_param('i', $pendaftarId);
            $childrenStatement->execute();
            $childCount = $childrenStatement->get_result()->num_rows;
            $childrenStatement->close();
            if ($childCount > 0) {
                $blockers[] = 'biodata ' . $childCount . ' calon siswa';
            }

            $registrationsStatement = $mysqli->prepare(
                'SELECT id
                 FROM pendaftaran
                 WHERE pendaftar_id = ?
                 FOR UPDATE'
            );
            $registrationsStatement->bind_param('i', $pendaftarId);
            $registrationsStatement->execute();
            $registrationCount = $registrationsStatement->get_result()->num_rows;
            $registrationsStatement->close();
            if ($registrationCount > 0) {
                $blockers[] = 'data ' . $registrationCount . ' pendaftaran';
            }
        }
    }

    if ($blockers !== []) {
        $mysqli->rollback();
        $reason = 'Pengguna tidak dapat dihapus permanen karena masih terkait dengan ' .
            implode(', ', $blockers) . '.';
        if ((int) $user['is_active'] === 1) {
            $reason .= ' Gunakan opsi Nonaktifkan untuk mempertahankan seluruh riwayat.';
        } else {
            $reason .= ' Akun sudah nonaktif dan seluruh riwayat tetap dipertahankan.';
        }
        set_flash('error', $reason);
        redirect('admin/users/index.php');
    }

    $deleteUser = $mysqli->prepare('DELETE FROM users WHERE id = ?');
    $deleteUser->bind_param('i', $id);
    $deleteUser->execute();
    $deleted = $deleteUser->affected_rows === 1;
    $deleteUser->close();

    if (!$deleted) {
        $mysqli->rollback();
        set_flash('error', 'Pengguna tidak berhasil dihapus. Muat ulang halaman dan coba kembali.');
        redirect('admin/users/index.php');
    }

    if ($pendaftarId !== null) {
        $deleteProfile = $mysqli->prepare('DELETE FROM pendaftar WHERE id = ?');
        $deleteProfile->bind_param('i', $pendaftarId);
        $deleteProfile->execute();
        $profileDeleted = $deleteProfile->affected_rows === 1;
        $deleteProfile->close();

        if (!$profileDeleted) {
            $mysqli->rollback();
            set_flash('error', 'Profil Pendaftar berubah saat proses berjalan. Penghapusan dibatalkan.');
            redirect('admin/users/index.php');
        }
    }

    $mysqli->commit();
    set_flash('success', 'Pengguna berhasil dihapus permanen.');
} catch (mysqli_sql_exception $exception) {
    $mysqli->rollback();
    error_log('Admin user deletion failed: ' . $exception->getMessage());

    if ($exception->getCode() === 1451) {
        set_flash(
            'error',
            'Pengguna masih direferensikan oleh data lain dan tidak dapat dihapus permanen. ' .
            'Gunakan opsi Nonaktifkan agar riwayat tetap terjaga.'
        );
        redirect('admin/users/index.php');
    }

    throw $exception;
}

redirect('admin/users/index.php');
