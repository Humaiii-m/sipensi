<?php

declare(strict_types=1);

require_once __DIR__ . '/../../includes/rbac.php';
require_once __DIR__ . '/../../includes/csrf.php';

require_role('admin');
require_permission('gelombang.manage');

$admin = current_user();
if ($admin === null) {
    redirect('login.php');
}

function gelombang_validate(string $nama, string $tanggalBuka, string $tanggalTutup): ?string
{
    if ($nama === '') {
        return 'Nama gelombang wajib diisi.';
    }

    $nameLength = preg_match_all('/./us', $nama, $unused);
    if ($nameLength === false || $nameLength > 80 || preg_match('/[\x00-\x1F\x7F]/', $nama) === 1) {
        return 'Nama gelombang maksimal 80 karakter dan tidak boleh berisi karakter kontrol.';
    }

    if (!gelombang_valid_date($tanggalBuka) || !gelombang_valid_date($tanggalTutup)) {
        return 'Tanggal mulai dan tanggal selesai harus valid.';
    }

    if ($tanggalBuka > $tanggalTutup) {
        return 'Tanggal mulai tidak boleh melebihi tanggal selesai.';
    }

    return null;
}

function gelombang_valid_date(string $date): bool
{
    $parsed = DateTimeImmutable::createFromFormat('!Y-m-d', $date);

    return $parsed !== false && $parsed->format('Y-m-d') === $date;
}

function gelombang_tahun_ajaran_exists(int $tahunAjaranId): bool
{
    global $mysqli;

    $statement = $mysqli->prepare('SELECT id FROM tahun_ajaran WHERE id = ? LIMIT 1');
    $statement->bind_param('i', $tahunAjaranId);
    $statement->execute();
    $statement->store_result();
    $exists = $statement->num_rows === 1;
    $statement->close();

    return $exists;
}
