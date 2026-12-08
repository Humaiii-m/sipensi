<?php

declare(strict_types=1);

require_once __DIR__ . '/../pendaftaran/_bootstrap.php';

require_permission('dokumen.upload');

function dokumen_find_owned_registration(int $registrationId): ?array
{
    global $mysqli, $pendaftarId;

    $statement = $mysqli->prepare(
        'SELECT p.id, p.nomor_pendaftaran, p.status, p.submitted_at,
                cs.nama_lengkap AS calon_siswa,
                ta.nama AS tahun_ajaran, g.nama AS gelombang, jp.nama AS jalur
         FROM pendaftaran p
         INNER JOIN calon_siswa cs ON cs.id = p.calon_siswa_id
         INNER JOIN gelombang g ON g.id = p.gelombang_id
         INNER JOIN tahun_ajaran ta ON ta.id = g.tahun_ajaran_id
         INNER JOIN jalur_pendaftaran jp ON jp.id = p.jalur_id
         WHERE p.id = ?
           AND p.pendaftar_id = ?
           AND cs.pendaftar_id = ?
         LIMIT 1'
    );
    $statement->bind_param('iii', $registrationId, $pendaftarId, $pendaftarId);
    $statement->execute();
    $registration = $statement->get_result()->fetch_assoc();
    $statement->close();

    return $registration ?: null;
}

function dokumen_allowed_extensions(string $configuration): array
{
    $extensions = array_map(
        static fn (string $extension): string => strtolower(trim($extension)),
        explode(',', $configuration)
    );

    return array_values(array_unique(array_filter(
        $extensions,
        static fn (string $extension): bool => preg_match('/\A[a-z0-9]{1,10}\z/', $extension) === 1
    )));
}

function dokumen_supported_mime_types(): array
{
    return [
        'pdf' => ['application/pdf'],
        'jpg' => ['image/jpeg'],
        'jpeg' => ['image/jpeg'],
        'png' => ['image/png'],
    ];
}

function dokumen_find_managed_file(string $filePath): ?string
{
    if (preg_match('/\Adokumen\/([a-f0-9]{48})\.(pdf|jpg|jpeg|png)\z/', $filePath) !== 1) {
        return null;
    }

    $uploadDirectory = realpath(
        APP_ROOT . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR . 'dokumen'
    );
    if ($uploadDirectory === false) {
        return null;
    }

    $filename = substr($filePath, strlen('dokumen/'));
    $resolvedPath = realpath($uploadDirectory . DIRECTORY_SEPARATOR . $filename);
    if (
        $resolvedPath === false
        || !is_file($resolvedPath)
        || !is_readable($resolvedPath)
        || !str_starts_with(
            strtolower($resolvedPath),
            strtolower($uploadDirectory . DIRECTORY_SEPARATOR)
        )
    ) {
        return null;
    }

    return $resolvedPath;
}

function dokumen_status_label(string $status): string
{
    $labels = [
        'pending' => 'Menunggu verifikasi',
        'valid' => 'Valid',
        'invalid' => 'Perlu revisi',
    ];

    return $labels[$status] ?? 'Status tidak diketahui';
}

function dokumen_status_class(string $status): string
{
    $classes = [
        'pending' => '',
        'valid' => 'is-active',
        'invalid' => 'is-invalid',
    ];

    return $classes[$status] ?? '';
}
