<?php

declare(strict_types=1);

require_once __DIR__ . '/_bootstrap.php';

require_valid_csrf();

$idValue = $_POST['id'] ?? null;
$id = is_string($idValue)
    ? filter_var($idValue, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]])
    : false;

if (!is_int($id)) {
    set_flash('error', 'ID pengguna tidak valid.');
    redirect('admin/users/index.php');
}

if ($id === (int) $admin['id']) {
    set_flash('error', 'Akun yang sedang digunakan tidak dapat dinonaktifkan.');
    redirect('admin/users/index.php');
}

$mysqli->begin_transaction();

try {
    $userStatement = $mysqli->prepare('SELECT id, is_active FROM users WHERE id = ? FOR UPDATE');
    $userStatement->bind_param('i', $id);
    $userStatement->execute();
    $user = $userStatement->get_result()->fetch_assoc();
    $userStatement->close();

    if ($user === null) {
        $mysqli->rollback();
        set_flash('error', 'Pengguna tidak ditemukan.');
        redirect('admin/users/index.php');
    }

    if ((int) $user['is_active'] === 1) {
        $deactivate = $mysqli->prepare('UPDATE users SET is_active = 0 WHERE id = ?');
        $deactivate->bind_param('i', $id);
        $deactivate->execute();
        $deactivate->close();
    }

    $mysqli->commit();
    set_flash('success', (int) $user['is_active'] === 1
        ? 'Akun pengguna berhasil dinonaktifkan.'
        : 'Akun pengguna sudah nonaktif.');
} catch (mysqli_sql_exception $exception) {
    $mysqli->rollback();
    throw $exception;
}

redirect('admin/users/index.php');
