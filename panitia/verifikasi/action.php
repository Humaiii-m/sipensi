<?php

declare(strict_types=1);

require_once __DIR__ . '/../_bootstrap.php';

require_valid_csrf();

$postString = static function (string $key): ?string {
    $value = $_POST[$key] ?? null;

    return is_string($value) ? trim($value) : null;
};

$registrationId = panitia_validate_id($postString('id'));
$action = $postString('action');
$note = $postString('catatan');
$note = $note ?? '';
$permissions = [
    'revision' => 'pendaftaran.revision',
    'verify' => 'pendaftaran.verify',
    'accept' => 'pendaftaran.decide',
    'reject' => 'pendaftaran.decide',
];

if ($registrationId === null || $action === null || !isset($permissions[$action])) {
    http_response_code(400);
    exit('Data tindakan tidak valid.');
}
require_permission($permissions[$action]);

if (strlen($note) > 5000) {
    set_flash('error', 'Catatan maksimal 5.000 karakter.');
    redirect('panitia/verifikasi/detail.php?id=' . $registrationId);
}
if (in_array($action, ['revision', 'reject'], true) && $note === '') {
    set_flash('error', 'Catatan revisi atau alasan penolakan wajib diisi.');
    redirect('panitia/verifikasi/detail.php?id=' . $registrationId);
}

$actorUserId = (int) $panitia['id'];
$targetStatus = [
    'revision' => 'revision',
    'verify' => 'verified',
    'accept' => 'accepted',
    'reject' => 'rejected',
][$action];
$defaultNotes = [
    'verify' => 'Pendaftaran telah diverifikasi panitia.',
    'accept' => 'Pendaftaran diterima.',
];
$historyNote = $note !== '' ? $note : ($defaultNotes[$action] ?? null);

$mysqli->begin_transaction();
try {
    $lockStatement = $mysqli->prepare('SELECT status FROM pendaftaran WHERE id = ? FOR UPDATE');
    $lockStatement->bind_param('i', $registrationId);
    $lockStatement->execute();
    $lockedRegistration = $lockStatement->get_result()->fetch_assoc();
    $lockStatement->close();

    if ($lockedRegistration === null) {
        $mysqli->rollback();
        set_flash('error', 'Pendaftaran tidak ditemukan.');
        redirect('panitia/verifikasi/index.php');
    }

    $currentStatus = (string) $lockedRegistration['status'];
    $allowedTransitions = [
        'revision' => ['submitted'],
        'verify' => ['submitted'],
        'accept' => ['verified'],
        'reject' => ['verified'],
    ];
    if (!in_array($currentStatus, $allowedTransitions[$action], true)) {
        $mysqli->rollback();
        set_flash('error', 'Status pendaftaran sudah berubah atau tindakan ini tidak sesuai alur.');
        redirect('panitia/verifikasi/detail.php?id=' . $registrationId);
    }

    if ($action === 'verify') {
        $missingDocuments = panitia_required_documents_missing($registrationId);
        if ($missingDocuments !== []) {
            $mysqli->rollback();
            set_flash(
                'error',
                'Belum dapat memverifikasi. Dokumen wajib belum lengkap atau valid: ' .
                implode(', ', array_column($missingDocuments, 'nama'))
            );
            redirect('panitia/verifikasi/detail.php?id=' . $registrationId);
        }

        $updateStatement = $mysqli->prepare(
            'UPDATE pendaftaran
             SET status = ?, verified_at = NOW(), catatan_panitia = NULL
             WHERE id = ? AND status = ?'
        );
    } elseif ($action === 'revision') {
        $updateStatement = $mysqli->prepare(
            'UPDATE pendaftaran
             SET status = ?, catatan_panitia = ?
             WHERE id = ? AND status = ?'
        );
    } else {
        $updateStatement = $mysqli->prepare(
            'UPDATE pendaftaran
             SET status = ?, decided_at = NOW(), catatan_panitia = ?
             WHERE id = ? AND status = ?'
        );
    }

    if ($action === 'verify') {
        $updateStatement->bind_param('sis', $targetStatus, $registrationId, $currentStatus);
    } else {
        $updateNote = $note === '' ? null : $note;
        $updateStatement->bind_param('ssis', $targetStatus, $updateNote, $registrationId, $currentStatus);
    }
    $updateStatement->execute();
    $updatedRows = $updateStatement->affected_rows;
    $updateStatement->close();

    if ($updatedRows !== 1) {
        $mysqli->rollback();
        set_flash('error', 'Pendaftaran tidak berhasil diperbarui. Muat ulang halaman dan coba kembali.');
        redirect('panitia/verifikasi/detail.php?id=' . $registrationId);
    }

    $historyStatement = $mysqli->prepare(
        'INSERT INTO riwayat_status
            (pendaftaran_id, actor_user_id, status_sebelumnya, status_baru, catatan)
         VALUES (?, ?, ?, ?, ?)'
    );
    $historyStatement->bind_param(
        'iisss',
        $registrationId,
        $actorUserId,
        $currentStatus,
        $targetStatus,
        $historyNote
    );
    $historyStatement->execute();
    $historyStatement->close();
    $mysqli->commit();
} catch (mysqli_sql_exception $exception) {
    $mysqli->rollback();
    error_log('Panitia status transition failed: ' . $exception->getMessage());
    set_flash('error', 'Perubahan status gagal disimpan. Silakan coba kembali.');
    redirect('panitia/verifikasi/detail.php?id=' . $registrationId);
}

set_flash('success', 'Status pendaftaran berhasil diubah menjadi ' . panitia_status_label($targetStatus) . '.');
redirect('panitia/verifikasi/detail.php?id=' . $registrationId);
