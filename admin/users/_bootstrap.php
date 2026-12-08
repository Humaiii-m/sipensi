<?php

declare(strict_types=1);

require_once __DIR__ . '/../../includes/rbac.php';
require_once __DIR__ . '/../../includes/csrf.php';

require_role('admin');
require_permission('users.manage');

$admin = current_user();
if ($admin === null) {
    redirect('login.php');
}

function admin_users_role_map(): array
{
    global $mysqli;

    $adminRole = 'admin';
    $committeeRole = 'panitia';
    $registrantRole = 'pendaftar';
    $statement = $mysqli->prepare(
        'SELECT id, name
         FROM roles
         WHERE name IN (?, ?, ?)
         ORDER BY id ASC'
    );
    $statement->bind_param('sss', $adminRole, $committeeRole, $registrantRole);
    $statement->execute();
    $result = $statement->get_result();

    $roles = [];
    while ($row = $result->fetch_assoc()) {
        $roles[$row['name']] = (int) $row['id'];
    }

    $result->free();
    $statement->close();

    return $roles;
}

function admin_users_role_label(string $roleName): string
{
    $labels = [
        'admin' => 'Admin',
        'panitia' => 'Panitia',
        'pendaftar' => 'Pendaftar',
    ];

    return $labels[$roleName] ?? $roleName;
}

function admin_users_character_length(string $value): int
{
    $length = preg_match_all('/./us', $value);

    return $length === false ? PHP_INT_MAX : $length;
}

function admin_users_available_guardians(int $currentUserId = 0): array
{
    global $mysqli;

    $statement = $mysqli->prepare(
        'SELECT p.id, p.nama_lengkap, p.hubungan_dengan_siswa, p.no_hp, p.email
         FROM pendaftar p
         WHERE TRIM(p.nama_lengkap) <> \'\'
           AND TRIM(p.no_hp) <> \'\'
           AND p.hubungan_dengan_siswa IN (\'Ayah\', \'Ibu\', \'Wali\')
           AND NOT EXISTS (
               SELECT 1
               FROM users u
               WHERE u.pendaftar_id = p.id
                 AND u.id <> ?
           )
         ORDER BY p.nama_lengkap ASC, p.id ASC'
    );
    $statement->bind_param('i', $currentUserId);
    $statement->execute();
    $result = $statement->get_result();
    $guardians = $result->fetch_all(MYSQLI_ASSOC);
    $result->free();
    $statement->close();

    return $guardians;
}

function admin_users_find_guardian(int $profileId, int $currentUserId = 0): ?array
{
    global $mysqli;

    $statement = $mysqli->prepare(
        'SELECT p.id, p.nama_lengkap, p.hubungan_dengan_siswa, p.no_hp, p.email
         FROM pendaftar p
         WHERE p.id = ?
           AND TRIM(p.nama_lengkap) <> \'\'
           AND TRIM(p.no_hp) <> \'\'
           AND p.hubungan_dengan_siswa IN (\'Ayah\', \'Ibu\', \'Wali\')
           AND NOT EXISTS (
               SELECT 1
               FROM users u
               WHERE u.pendaftar_id = p.id
                 AND u.id <> ?
           )
         LIMIT 1'
    );
    $statement->bind_param('ii', $profileId, $currentUserId);
    $statement->execute();
    $guardian = $statement->get_result()->fetch_assoc();
    $statement->close();

    return $guardian ?: null;
}
