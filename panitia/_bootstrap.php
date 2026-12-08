<?php

declare(strict_types=1);

require_once __DIR__ . '/../includes/rbac.php';
require_once __DIR__ . '/../includes/csrf.php';

require_role(['panitia', 'admin']);

$panitia = current_user();
if ($panitia === null) {
    redirect('login.php');
}

function panitia_validate_id(mixed $value): ?int
{
    if (!is_string($value)) {
        return null;
    }

    $id = filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);

    return is_int($id) ? $id : null;
}

function panitia_status_label(string $status): string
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

function panitia_status_class(string $status): string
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

function panitia_required_documents_missing(int $registrationId): array
{
    global $mysqli;

    $statement = $mysqli->prepare(
        'SELECT jd.nama, d.id AS dokumen_id, d.status_verifikasi
         FROM jenis_dokumen jd
         LEFT JOIN dokumen_pendaftaran d
           ON d.jenis_dokumen_id = jd.id
          AND d.pendaftaran_id = ?
         WHERE jd.is_active = 1
           AND jd.wajib = 1
         ORDER BY jd.nama ASC, jd.id ASC'
    );
    $statement->bind_param('i', $registrationId);
    $statement->execute();
    $documents = $statement->get_result()->fetch_all(MYSQLI_ASSOC);
    $statement->close();

    return array_values(array_filter(
        $documents,
        static fn (array $document): bool =>
            $document['dokumen_id'] === null || $document['status_verifikasi'] !== 'valid'
    ));
}
