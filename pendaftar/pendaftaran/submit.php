<?php

declare(strict_types=1);

require_once __DIR__ . '/_bootstrap.php';

require_permission('pendaftaran.submit');
require_valid_csrf();

$registrationId = pendaftaran_validate_id($_POST['id'] ?? null);
if ($registrationId === null) {
    set_flash('error', 'ID pendaftaran tidak valid.');
    redirect('pendaftar/pendaftaran/index.php');
}

$mysqli->begin_transaction();

try {
    $registrationStatement = $mysqli->prepare(
        'SELECT p.status
         FROM pendaftaran p
         INNER JOIN calon_siswa cs ON cs.id = p.calon_siswa_id
         WHERE p.id = ?
           AND p.pendaftar_id = ?
           AND cs.pendaftar_id = ?
         LIMIT 1
         FOR UPDATE'
    );
    $registrationStatement->bind_param('iii', $registrationId, $pendaftarId, $pendaftarId);
    $registrationStatement->execute();
    $registration = $registrationStatement->get_result()->fetch_assoc();
    $registrationStatement->close();

    if ($registration === null) {
        $mysqli->rollback();
        set_flash('error', 'Pendaftaran tidak ditemukan.');
        redirect('pendaftar/pendaftaran/index.php');
    }

    $previousStatus = (string) $registration['status'];
    if (!in_array($previousStatus, ['draft', 'revision'], true)) {
        $mysqli->rollback();
        set_flash('error', 'Pendaftaran hanya dapat dikirim saat berstatus draft atau perlu revisi.');
        redirect('pendaftar/pendaftaran/detail.php?id=' . $registrationId);
    }

    $newStatus = 'submitted';
    $update = $mysqli->prepare(
        'UPDATE pendaftaran
         SET status = ?, submitted_at = NOW()
         WHERE id = ?
           AND pendaftar_id = ?
           AND status IN (?, ?)'
    );
    $draftStatus = 'draft';
    $revisionStatus = 'revision';
    $update->bind_param(
        'siiss',
        $newStatus,
        $registrationId,
        $pendaftarId,
        $draftStatus,
        $revisionStatus
    );
    $update->execute();
    $updated = $update->affected_rows === 1;
    $update->close();

    if (!$updated) {
        $mysqli->rollback();
        set_flash('error', 'Status pendaftaran berubah. Muat ulang halaman dan coba kembali.');
        redirect('pendaftar/pendaftaran/detail.php?id=' . $registrationId);
    }

    $note = $previousStatus === 'revision'
        ? 'Pendaftaran dikirim ulang setelah revisi.'
        : 'Pendaftaran dikirim oleh pendaftar.';
    $historyStatement = $mysqli->prepare(
        'INSERT INTO riwayat_status
            (pendaftaran_id, actor_user_id, status_sebelumnya, status_baru, catatan)
         VALUES (?, ?, ?, ?, ?)'
    );
    $historyStatement->bind_param(
        'iisss',
        $registrationId,
        $userId,
        $previousStatus,
        $newStatus,
        $note
    );
    $historyStatement->execute();
    $historyStatement->close();
    $mysqli->commit();

    set_flash('success', 'Pendaftaran berhasil dikirim.');
} catch (mysqli_sql_exception $exception) {
    $mysqli->rollback();
    throw $exception;
} catch (Throwable $exception) {
    $mysqli->rollback();
    throw $exception;
}

redirect('pendaftar/pendaftaran/detail.php?id=' . $registrationId);
