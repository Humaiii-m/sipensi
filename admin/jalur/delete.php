<?php

declare(strict_types=1);

require_once __DIR__ . '/_bootstrap.php';

require_valid_csrf();

$idValue = $_POST['id'] ?? null;
$id = is_string($idValue)
    ? filter_var($idValue, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]])
    : false;

if (!is_int($id)) {
    set_flash('error', 'ID jalur tidak valid.');
    redirect('admin/jalur/index.php');
}

$mysqli->begin_transaction();

try {
    $pathStatement = $mysqli->prepare('SELECT id FROM jalur_pendaftaran WHERE id = ? FOR UPDATE');
    $pathStatement->bind_param('i', $id);
    $pathStatement->execute();
    $path = $pathStatement->get_result()->fetch_assoc();
    $pathStatement->close();

    if ($path === null) {
        $mysqli->rollback();
        set_flash('error', 'Jalur pendaftaran tidak ditemukan.');
        redirect('admin/jalur/index.php');
    }

    $registrationStatement = $mysqli->prepare(
        'SELECT EXISTS(
            SELECT 1
            FROM pendaftaran
            WHERE jalur_id = ?
        ) AS has_registrations'
    );
    $registrationStatement->bind_param('i', $id);
    $registrationStatement->execute();
    $registration = $registrationStatement->get_result()->fetch_assoc();
    $registrationStatement->close();

    if ((int) $registration['has_registrations'] === 1) {
        $mysqli->rollback();
        set_flash('error', 'Jalur tidak dapat dihapus karena masih digunakan oleh pendaftaran.');
        redirect('admin/jalur/index.php');
    }

    $deleteStatement = $mysqli->prepare('DELETE FROM jalur_pendaftaran WHERE id = ?');
    $deleteStatement->bind_param('i', $id);
    $deleteStatement->execute();
    $deleteStatement->close();
    $mysqli->commit();

    set_flash('success', 'Jalur pendaftaran berhasil dihapus.');
} catch (mysqli_sql_exception $exception) {
    $mysqli->rollback();

    if ($exception->getCode() !== 1451) {
        throw $exception;
    }

    set_flash('error', 'Jalur tidak dapat dihapus karena masih digunakan oleh pendaftaran.');
}

redirect('admin/jalur/index.php');
