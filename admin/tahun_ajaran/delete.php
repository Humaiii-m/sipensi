<?php

declare(strict_types=1);

require_once __DIR__ . '/_bootstrap.php';

require_valid_csrf();

$idValue = $_POST['id'] ?? null;
$id = is_string($idValue)
    ? filter_var($idValue, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]])
    : false;

if (!is_int($id)) {
    set_flash('error', 'ID tahun ajaran tidak valid.');
    redirect('admin/tahun_ajaran/index.php');
}

$mysqli->begin_transaction();

try {
    $yearStatement = $mysqli->prepare('SELECT id FROM tahun_ajaran WHERE id = ? FOR UPDATE');
    $yearStatement->bind_param('i', $id);
    $yearStatement->execute();
    $year = $yearStatement->get_result()->fetch_assoc();
    $yearStatement->close();

    if ($year === null) {
        $mysqli->rollback();
        set_flash('error', 'Tahun ajaran tidak ditemukan.');
        redirect('admin/tahun_ajaran/index.php');
    }

    $relationStatement = $mysqli->prepare(
        'SELECT
            EXISTS(SELECT 1 FROM gelombang WHERE tahun_ajaran_id = ?) AS has_waves,
            EXISTS(
                SELECT 1
                FROM pendaftaran p
                INNER JOIN gelombang g ON g.id = p.gelombang_id
                WHERE g.tahun_ajaran_id = ?
            ) AS has_registrations'
    );
    $relationStatement->bind_param('ii', $id, $id);
    $relationStatement->execute();
    $relations = $relationStatement->get_result()->fetch_assoc();
    $relationStatement->close();

    if ((int) $relations['has_waves'] === 1 || (int) $relations['has_registrations'] === 1) {
        $mysqli->rollback();
        set_flash('error', 'Tahun ajaran tidak dapat dihapus karena masih memiliki gelombang atau pendaftaran terkait.');
        redirect('admin/tahun_ajaran/index.php');
    }

    $deleteStatement = $mysqli->prepare('DELETE FROM tahun_ajaran WHERE id = ?');
    $deleteStatement->bind_param('i', $id);
    $deleteStatement->execute();
    $deleteStatement->close();
    $mysqli->commit();

    set_flash('success', 'Tahun ajaran berhasil dihapus.');
} catch (mysqli_sql_exception $exception) {
    $mysqli->rollback();

    if ($exception->getCode() !== 1451) {
        throw $exception;
    }

    set_flash('error', 'Tahun ajaran tidak dapat dihapus karena masih memiliki data terkait.');
}

redirect('admin/tahun_ajaran/index.php');
