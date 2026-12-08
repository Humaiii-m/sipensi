<?php

declare(strict_types=1);

require_once __DIR__ . '/../../includes/rbac.php';
require_once __DIR__ . '/../../includes/csrf.php';

require_role('admin');
require_permission('jalur.manage');

$admin = current_user();
if ($admin === null) {
    redirect('login.php');
}

function jalur_validate(string $nama, string $deskripsi): ?string
{
    if ($nama === '') {
        return 'Nama jalur wajib diisi.';
    }

    $nameLength = preg_match_all('/./us', $nama, $unused);
    if ($nameLength === false || $nameLength > 80 || preg_match('/[\x00-\x1F\x7F]/', $nama) === 1) {
        return 'Nama jalur maksimal 80 karakter dan tidak boleh berisi karakter kontrol.';
    }

    if (
        preg_match('//u', $deskripsi) !== 1
        || preg_match('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', $deskripsi) === 1
        || strlen($deskripsi) > 65535
    ) {
        return 'Deskripsi tidak valid atau melebihi kapasitas kolom database.';
    }

    return null;
}
