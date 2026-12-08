<?php

declare(strict_types=1);

require_once __DIR__ . '/_bootstrap.php';

require_valid_csrf();

$idValue = $_POST['id'] ?? null;
$id = is_string($idValue)
    ? filter_var($idValue, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]])
    : false;

if (!is_int($id)) {
    set_flash('error', 'ID jenis dokumen tidak valid.');
    redirect('admin/jenis_dokumen/index.php');
}

$mysqli->begin_transaction();

try {
    $documentTypeStatement = $mysqli->prepare(
        'SELECT id FROM jenis_dokumen WHERE id = ? FOR UPDATE'
    );
    $documentTypeStatement->bind_param('i', $id);
    $documentTypeStatement->execute();
    $documentType = $documentTypeStatement->get_result()->fetch_assoc();
    $documentTypeStatement->close();

    if ($documentType === null) {
        $mysqli->rollback();
        set_flash('error', 'Jenis dokumen tidak ditemukan.');
        redirect('admin/jenis_dokumen/index.php');
    }

    $usageStatement = $mysqli->prepare(
        'SELECT EXISTS(
            SELECT 1
            FROM dokumen_pendaftaran
            WHERE jenis_dokumen_id = ?
        ) AS is_used'
    );
    $usageStatement->bind_param('i', $id);
    $usageStatement->execute();
    $usage = $usageStatement->get_result()->fetch_assoc();
    $usageStatement->close();

    if ((int) $usage['is_used'] === 1) {
        $mysqli->rollback();
        set_flash('error', 'Jenis dokumen tidak dapat dihapus karena sudah digunakan pada dokumen pendaftaran.');
        redirect('admin/jenis_dokumen/index.php');
    }

    $deleteStatement = $mysqli->prepare('DELETE FROM jenis_dokumen WHERE id = ?');
    $deleteStatement->bind_param('i', $id);
    $deleteStatement->execute();
    $deleteStatement->close();
    $mysqli->commit();

    set_flash('success', 'Jenis dokumen berhasil dihapus.');
} catch (mysqli_sql_exception $exception) {
    $mysqli->rollback();

    if ($exception->getCode() !== 1451) {
        throw $exception;
    }

    set_flash('error', 'Jenis dokumen tidak dapat dihapus karena sudah digunakan pada dokumen pendaftaran.');
}

redirect('admin/jenis_dokumen/index.php');
