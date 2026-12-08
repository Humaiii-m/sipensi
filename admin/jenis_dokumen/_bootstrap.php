<?php

declare(strict_types=1);

require_once __DIR__ . '/../../includes/rbac.php';
require_once __DIR__ . '/../../includes/csrf.php';

require_role('admin');
require_permission('jenis_dokumen.manage');

$admin = current_user();
if ($admin === null) {
    redirect('login.php');
}

function jenis_dokumen_validate(string $nama, string $deskripsi): ?string
{
    if ($nama === '') {
        return 'Nama jenis dokumen wajib diisi.';
    }

    $nameLength = preg_match_all('/./us', $nama, $unused);
    if ($nameLength === false || $nameLength > 100 || preg_match('/[\x00-\x1F\x7F]/', $nama) === 1) {
        return 'Nama jenis dokumen maksimal 100 karakter dan tidak boleh berisi karakter kontrol.';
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

function jenis_dokumen_normalize_formats(string $formats): ?string
{
    $formats = trim($formats);
    if ($formats === '') {
        return null;
    }

    $normalized = [];
    foreach (explode(',', $formats) as $format) {
        $format = strtolower(trim($format));
        if (preg_match('/\A[a-z0-9]{1,10}\z/', $format) !== 1 || in_array($format, $normalized, true)) {
            return null;
        }

        $normalized[] = $format;
    }

    $result = implode(',', $normalized);

    return strlen($result) <= 100 ? $result : null;
}
