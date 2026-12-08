<?php

declare(strict_types=1);

require_once __DIR__ . '/_bootstrap.php';

require_valid_csrf();

$idValue = $_POST['id'] ?? null;
$id = is_string($idValue)
    ? filter_var($idValue, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]])
    : false;

if (!is_int($id)) {
    set_flash('error', 'ID gelombang tidak valid.');
    redirect('admin/gelombang/index.php');
}

$mysqli->begin_transaction();

try {
    $waveStatement = $mysqli->prepare('SELECT id FROM gelombang WHERE id = ? FOR UPDATE');
    $waveStatement->bind_param('i', $id);
    $waveStatement->execute();
    $wave = $waveStatement->get_result()->fetch_assoc();
    $waveStatement->close();

    if ($wave === null) {
        $mysqli->rollback();
        set_flash('error', 'Gelombang tidak ditemukan.');
        redirect('admin/gelombang/index.php');
    }

    $registrationStatement = $mysqli->prepare(
        'SELECT EXISTS(
            SELECT 1
            FROM pendaftaran
            WHERE gelombang_id = ?
        ) AS has_registrations'
    );
    $registrationStatement->bind_param('i', $id);
    $registrationStatement->execute();
    $registration = $registrationStatement->get_result()->fetch_assoc();
    $registrationStatement->close();

    if ((int) $registration['has_registrations'] === 1) {
        $mysqli->rollback();
        set_flash('error', 'Gelombang tidak dapat dihapus karena masih memiliki pendaftaran terkait.');
        redirect('admin/gelombang/index.php');
    }

    $deleteStatement = $mysqli->prepare('DELETE FROM gelombang WHERE id = ?');
    $deleteStatement->bind_param('i', $id);
    $deleteStatement->execute();
    $deleteStatement->close();
    $mysqli->commit();

    set_flash('success', 'Gelombang berhasil dihapus.');
} catch (mysqli_sql_exception $exception) {
    $mysqli->rollback();

    if ($exception->getCode() !== 1451) {
        throw $exception;
    }

    set_flash('error', 'Gelombang tidak dapat dihapus karena masih memiliki pendaftaran terkait.');
}

redirect('admin/gelombang/index.php');
