<?php

declare(strict_types=1);

require_once __DIR__ . '/_bootstrap.php';

require_valid_csrf();

$childId = anak_validate_id($_POST['id'] ?? null);
if ($childId === null) {
    set_flash('error', 'ID biodata anak tidak valid.');
    redirect('pendaftar/anak/index.php');
}

$mysqli->begin_transaction();

try {
    $childStatement = $mysqli->prepare(
        'SELECT id FROM calon_siswa WHERE id = ? AND pendaftar_id = ? FOR UPDATE'
    );
    $childStatement->bind_param('ii', $childId, $pendaftarId);
    $childStatement->execute();
    $child = $childStatement->get_result()->fetch_assoc();
    $childStatement->close();

    if ($child === null) {
        $mysqli->rollback();
        set_flash('error', 'Biodata anak tidak ditemukan.');
        redirect('pendaftar/anak/index.php');
    }

    $registrationStatement = $mysqli->prepare(
        'SELECT p.id
         FROM pendaftaran p
         INNER JOIN calon_siswa cs ON cs.id = p.calon_siswa_id
         WHERE p.calon_siswa_id = ? AND cs.pendaftar_id = ?
         LIMIT 1
         FOR UPDATE'
    );
    $registrationStatement->bind_param('ii', $childId, $pendaftarId);
    $registrationStatement->execute();
    $registration = $registrationStatement->get_result()->fetch_assoc();
    $registrationStatement->close();

    if ($registration !== null) {
        $mysqli->rollback();
        set_flash('error', 'Biodata tidak dapat dihapus karena sudah memiliki pendaftaran terkait.');
        redirect('pendaftar/anak/index.php');
    }

    $delete = $mysqli->prepare('DELETE FROM calon_siswa WHERE id = ? AND pendaftar_id = ?');
    $delete->bind_param('ii', $childId, $pendaftarId);
    $delete->execute();
    $deleted = $delete->affected_rows === 1;
    $delete->close();

    if (!$deleted) {
        $mysqli->rollback();
        set_flash('error', 'Biodata anak tidak ditemukan.');
        redirect('pendaftar/anak/index.php');
    }

    $mysqli->commit();
    set_flash('success', 'Biodata calon siswa berhasil dihapus.');
} catch (mysqli_sql_exception $exception) {
    $mysqli->rollback();
    if ($exception->getCode() !== 1451) {
        throw $exception;
    }

    set_flash('error', 'Biodata tidak dapat dihapus karena masih memiliki data terkait.');
}

redirect('pendaftar/anak/index.php');
