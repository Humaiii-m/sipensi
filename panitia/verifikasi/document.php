<?php

declare(strict_types=1);

require_once __DIR__ . '/../_bootstrap.php';

require_permission('dokumen.verify');
require_valid_csrf();

$postString = static function (string $key): ?string {
    $value = $_POST[$key] ?? null;

    return is_string($value) ? trim($value) : null;
};

$registrationId = panitia_validate_id($postString('registration_id'));
$documentId = panitia_validate_id($postString('document_id'));
$documentStatus = $postString('status_verifikasi');
$note = $postString('catatan_verifikasi') ?? '';

if (
    $registrationId === null
    || $documentId === null
    || !in_array($documentStatus, ['pending', 'valid', 'invalid'], true)
) {
    http_response_code(400);
    exit('Data verifikasi dokumen tidak valid.');
}
if (strlen($note) > 1000 || ($documentStatus === 'invalid' && $note === '')) {
    set_flash('error', 'Catatan wajib diisi (maksimal 1.000 karakter) saat meminta perbaikan dokumen.');
    redirect('panitia/verifikasi/detail.php?id=' . $registrationId);
}

$actorUserId = (int) $panitia['id'];
$mysqli->begin_transaction();
try {
    $registrationStatement = $mysqli->prepare(
        'SELECT id, status
         FROM pendaftaran
         WHERE id = ? AND status IN (\'submitted\', \'revision\')
         FOR UPDATE'
    );
    $registrationStatement->bind_param('i', $registrationId);
    $registrationStatement->execute();
    $registration = $registrationStatement->get_result()->fetch_assoc();
    $registrationStatement->close();

    if ($registration === null) {
        $mysqli->rollback();
        set_flash('error', 'Dokumen hanya dapat diperiksa saat pendaftaran berstatus menunggu verifikasi atau perlu revisi.');
        redirect('panitia/verifikasi/detail.php?id=' . $registrationId);
    }
    $previousRegistrationStatus = (string) $registration['status'];

    $documentStatement = $mysqli->prepare(
        'SELECT id, status_verifikasi
         FROM dokumen_pendaftaran
         WHERE id = ? AND pendaftaran_id = ?
         FOR UPDATE'
    );
    $documentStatement->bind_param('ii', $documentId, $registrationId);
    $documentStatement->execute();
    $document = $documentStatement->get_result()->fetch_assoc();
    $documentStatement->close();

    if ($document === null) {
        $mysqli->rollback();
        set_flash('error', 'Dokumen tidak ditemukan untuk pendaftaran ini.');
        redirect('panitia/verifikasi/detail.php?id=' . $registrationId);
    }
    if (!in_array($document['status_verifikasi'], ['pending', 'valid', 'invalid'], true)) {
        $mysqli->rollback();
        set_flash('error', 'Status dokumen dalam database tidak dikenali.');
        redirect('panitia/verifikasi/detail.php?id=' . $registrationId);
    }

    $noteValue = $note === '' ? null : $note;
    $updateStatement = $mysqli->prepare(
        'UPDATE dokumen_pendaftaran
         SET status_verifikasi = ?, catatan_verifikasi = ?, verified_by = ?, verified_at = NOW()
         WHERE id = ? AND pendaftaran_id = ?'
    );
    $updateStatement->bind_param(
        'ssiii',
        $documentStatus,
        $noteValue,
        $actorUserId,
        $documentId,
        $registrationId
    );
    $updateStatement->execute();
    $updateStatement->close();

    $missingRequiredDocuments = panitia_required_documents_missing($registrationId);
    $registrationSubmitted = false;
    if ($previousRegistrationStatus === 'revision' && $missingRequiredDocuments === []) {
        $newRegistrationStatus = 'submitted';
        $statusUpdateStatement = $mysqli->prepare(
            'UPDATE pendaftaran
             SET status = ?, submitted_at = NOW()
             WHERE id = ? AND status = ?'
        );
        $statusUpdateStatement->bind_param(
            'sis',
            $newRegistrationStatus,
            $registrationId,
            $previousRegistrationStatus
        );
        $statusUpdateStatement->execute();
        $statusUpdated = $statusUpdateStatement->affected_rows === 1;
        $statusUpdateStatement->close();

        if (!$statusUpdated) {
            $mysqli->rollback();
            set_flash('error', 'Status pendaftaran berubah sebelum proses selesai. Perubahan dokumen dibatalkan.');
            redirect('panitia/verifikasi/detail.php?id=' . $registrationId);
        }

        $historyNote = 'Status otomatis dikembalikan ke menunggu verifikasi setelah seluruh dokumen wajib valid.';
        $historyStatement = $mysqli->prepare(
            'INSERT INTO riwayat_status
                (pendaftaran_id, actor_user_id, status_sebelumnya, status_baru, catatan)
             VALUES (?, ?, ?, ?, ?)'
        );
        $historyStatement->bind_param(
            'iisss',
            $registrationId,
            $actorUserId,
            $previousRegistrationStatus,
            $newRegistrationStatus,
            $historyNote
        );
        $historyStatement->execute();
        $historyStatement->close();
        $registrationSubmitted = true;
    }

    $mysqli->commit();
} catch (mysqli_sql_exception $exception) {
    $mysqli->rollback();
    error_log('Panitia document review failed: ' . $exception->getMessage());
    set_flash('error', 'Status dokumen gagal disimpan. Silakan coba kembali.');
    redirect('panitia/verifikasi/detail.php?id=' . $registrationId);
}

$successMessage = match ($documentStatus) {
   'valid' => 'Status dokumen diperbarui menjadi Valid.',
   'invalid' => 'Dokumen ditandai Revisi.',
   default => 'Status dokumen dikembalikan menjadi Pending.',
};
if ($registrationSubmitted) {
   $successMessage .= ' Semua dokumen wajib valid; pendaftaran kembali ke Menunggu verifikasi.';
} elseif ($previousRegistrationStatus === 'revision') {
   $successMessage .= ' Pendaftaran tetap Perlu revisi karena masih ada dokumen wajib yang belum valid.';
}
set_flash('success', $successMessage);
redirect('panitia/verifikasi/detail.php?id=' . $registrationId);
