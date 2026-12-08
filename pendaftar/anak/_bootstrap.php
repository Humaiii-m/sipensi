<?php

declare(strict_types=1);

require_once __DIR__ . '/../../includes/rbac.php';
require_once __DIR__ . '/../../includes/csrf.php';

require_role('pendaftar');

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

function anak_empty_values(): array
{
    return [
        'nisn' => '',
        'nik' => '',
        'nama_lengkap' => '',
        'jenis_kelamin' => '',
        'tempat_lahir' => '',
        'tanggal_lahir' => '',
        'alamat' => '',
        'asal_sekolah' => '',
        'no_hp' => '',
        'nama_ayah' => '',
        'nama_ibu' => '',
        'no_hp_orang_tua' => '',
    ];
}

function anak_collect_post_values(): ?array
{
    $values = anak_empty_values();

    foreach (array_keys($values) as $field) {
        if (!post_value_is_string($field)) {
            return null;
        }

        $values[$field] = post_string($field);
    }

    return $values;
}

function anak_character_length(string $value): int
{
    $length = preg_match_all('/./us', $value);

    return $length === false ? PHP_INT_MAX : $length;
}

function anak_validate_values(array $values): ?string
{
    $lengthLimits = [
        'nisn' => 20,
        'nik' => 20,
        'nama_lengkap' => 120,
        'jenis_kelamin' => 1,
        'tempat_lahir' => 80,
        'tanggal_lahir' => 10,
        'asal_sekolah' => 150,
        'no_hp' => 25,
        'nama_ayah' => 120,
        'nama_ibu' => 120,
        'no_hp_orang_tua' => 25,
    ];

    foreach ($values as $field => $value) {
        if (preg_match('//u', $value) !== 1) {
            return 'Input biodata mengandung karakter yang tidak valid.';
        }

        if (isset($lengthLimits[$field]) && anak_character_length($value) > $lengthLimits[$field]) {
            return 'Panjang salah satu isian melebihi batas kolom database.';
        }
    }

    if ($values['nama_lengkap'] === '') {
        return 'Nama lengkap calon siswa wajib diisi.';
    }

    foreach (['nisn' => 'NISN', 'nik' => 'NIK'] as $field => $label) {
        if ($values[$field] !== '' && preg_match('/\A[0-9]+\z/', $values[$field]) !== 1) {
            return $label . ' hanya boleh berisi angka.';
        }
    }

    if ($values['jenis_kelamin'] !== '' && !in_array($values['jenis_kelamin'], ['L', 'P'], true)) {
        return 'Jenis kelamin tidak valid.';
    }

    if ($values['tanggal_lahir'] !== '') {
        $date = DateTimeImmutable::createFromFormat('!Y-m-d', $values['tanggal_lahir']);
        $dateErrors = DateTimeImmutable::getLastErrors();
        if (
            $date === false
            || $date->format('Y-m-d') !== $values['tanggal_lahir']
            || ($dateErrors !== false && ($dateErrors['warning_count'] > 0 || $dateErrors['error_count'] > 0))
        ) {
            return 'Tanggal lahir tidak valid.';
        }
    }

    if (strlen($values['alamat']) > 65535) {
        return 'Alamat melebihi kapasitas kolom database.';
    }

    return null;
}

function anak_unique_identifier_error(array $values, ?int $excludeId = null): ?string
{
    global $mysqli;

    foreach (['nisn' => 'NISN', 'nik' => 'NIK'] as $field => $label) {
        if ($values[$field] === '') {
            continue;
        }

        if ($excludeId === null) {
            $statement = $mysqli->prepare('SELECT id FROM calon_siswa WHERE ' . $field . ' = ? LIMIT 1');
            $statement->bind_param('s', $values[$field]);
        } else {
            $statement = $mysqli->prepare(
                'SELECT id FROM calon_siswa WHERE ' . $field . ' = ? AND id <> ? LIMIT 1'
            );
            $statement->bind_param('si', $values[$field], $excludeId);
        }

        $statement->execute();
        $statement->store_result();
        $duplicate = $statement->num_rows > 0;
        $statement->close();

        if ($duplicate) {
            return $label . ' tersebut sudah digunakan.';
        }
    }

    return null;
}

function anak_nullable_values(array $values): array
{
    foreach ($values as $field => $value) {
        if ($field !== 'nama_lengkap' && $value === '') {
            $values[$field] = null;
        }
    }

    return $values;
}

function anak_validate_id(mixed $value): ?int
{
    if (!is_string($value)) {
        return null;
    }

    $id = filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);

    return is_int($id) ? $id : null;
}

function anak_find_owned_child(int $id): ?array
{
    global $mysqli, $pendaftarId;

    $statement = $mysqli->prepare(
        'SELECT id, nisn, nik, nama_lengkap, jenis_kelamin, tempat_lahir, tanggal_lahir,
                alamat, asal_sekolah, no_hp, nama_ayah, nama_ibu, no_hp_orang_tua
         FROM calon_siswa
         WHERE id = ? AND pendaftar_id = ?
         LIMIT 1'
    );
    $statement->bind_param('ii', $id, $pendaftarId);
    $statement->execute();
    $child = $statement->get_result()->fetch_assoc();
    $statement->close();

    return $child ?: null;
}
