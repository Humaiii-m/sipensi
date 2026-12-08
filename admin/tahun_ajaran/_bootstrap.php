<?php

declare(strict_types=1);

require_once __DIR__ . '/../../includes/rbac.php';
require_once __DIR__ . '/../../includes/csrf.php';

require_role('admin');
require_permission('tahun_ajaran.manage');

$admin = current_user();
if ($admin === null) {
    redirect('login.php');
}

function tahun_ajaran_validate(string $nama, string $tanggalMulai, string $tanggalSelesai): ?string
{
    if (preg_match('/\A(\d{4})\/(\d{4})\z/', $nama, $matches) !== 1) {
        return 'Format tahun ajaran harus YYYY/YYYY, misalnya 2026/2027.';
    }

    if ((int) $matches[2] !== (int) $matches[1] + 1) {
        return 'Tahun ajaran harus terdiri dari dua tahun berurutan.';
    }

    if (!tahun_ajaran_valid_date($tanggalMulai) || !tahun_ajaran_valid_date($tanggalSelesai)) {
        return 'Tanggal mulai dan tanggal selesai harus valid.';
    }

    if ($tanggalSelesai < $tanggalMulai) {
        return 'Tanggal selesai tidak boleh lebih awal dari tanggal mulai.';
    }

    return null;
}

function tahun_ajaran_valid_date(string $date): bool
{
    $parsed = DateTimeImmutable::createFromFormat('!Y-m-d', $date);

    return $parsed !== false && $parsed->format('Y-m-d') === $date;
}
