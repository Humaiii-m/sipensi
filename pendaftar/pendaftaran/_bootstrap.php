<?php

declare(strict_types=1);

require_once __DIR__ . '/../../includes/rbac.php';
require_once __DIR__ . '/../../includes/csrf.php';

require_role('pendaftar');
require_permission('pendaftaran.own.view');

$account = current_user();
$pendaftarId = $account['pendaftar_id'] ?? null;
$userId = $account['id'] ?? null;
if (!is_int($pendaftarId) || $pendaftarId < 1 || !is_int($userId) || $userId < 1) {
    http_response_code(403);
    require __DIR__ . '/../../403.php';
    exit;
}

$profileStatement = $mysqli->prepare(
    'SELECT p.nama_lengkap, p.no_hp, u.email
     FROM pendaftar p
     INNER JOIN users u ON u.pendaftar_id = p.id
     WHERE p.id = ? AND u.id = ?
     LIMIT 1'
);
$profileStatement->bind_param('ii', $pendaftarId, $userId);
$profileStatement->execute();
$registrantProfile = $profileStatement->get_result()->fetch_assoc();
$profileStatement->close();

if ($registrantProfile === null) {
    http_response_code(403);
    require __DIR__ . '/../../403.php';
    exit;
}

function pendaftaran_validate_id(mixed $value): ?int
{
    if (!is_string($value)) {
        return null;
    }

    $id = filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);

    return is_int($id) ? $id : null;
}

function pendaftaran_status_label(string $status): string
{
    $labels = [
        'draft' => 'Draft',
        'submitted' => 'Menunggu verifikasi',
        'revision' => 'Perlu revisi',
        'verified' => 'Terverifikasi',
        'accepted' => 'Diterima',
        'rejected' => 'Ditolak',
    ];

    return $labels[$status] ?? 'Status tidak diketahui';
}

function pendaftaran_status_class(string $status): string
{
    $classes = [
        'draft' => 'is-draft',
        'submitted' => 'is-pending',
        'revision' => 'is-revision',
        'verified' => 'is-verified',
        'accepted' => 'is-accepted',
        'rejected' => 'is-rejected',
    ];

    return $classes[$status] ?? 'is-neutral';
}
