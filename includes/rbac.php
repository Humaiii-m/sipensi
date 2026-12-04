<?php

declare(strict_types=1);

require_once __DIR__ . '/../config/app.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/auth.php';

function has_role(mixed $roles): bool
{
    revalidate_session_user();
    $user = current_user();
    if ($user === null) {
        return false;
    }

    if (!is_string($roles) && !is_array($roles)) {
        return false;
    }

    $allowed = is_array($roles) ? $roles : [$roles];
    $allowed = array_values(array_filter($allowed, 'is_string'));

    return in_array((string) $user['role'], $allowed, true);
}

function can(mixed $permissionCode): bool
{
    if (!is_string($permissionCode) || $permissionCode === '') {
        return false;
    }

    revalidate_session_user();
    $user = current_user();
    if ($user === null) {
        return false;
    }

    global $mysqli;

    $roleId = (int) $user['role_id'];
    $stmt = $mysqli->prepare(
        'SELECT 1
         FROM role_permissions rp
         INNER JOIN permissions p ON p.id = rp.permission_id
         WHERE rp.role_id = ? AND p.code = ?
         LIMIT 1'
    );
    $stmt->bind_param('is', $roleId, $permissionCode);
    $stmt->execute();
    $stmt->store_result();
    $allowed = $stmt->num_rows === 1;
    $stmt->close();

    return $allowed;
}

function require_role(mixed $roles): void
{
    require_login();

    if (!has_role($roles)) {
        http_response_code(403);
        require_once __DIR__ . '/../403.php';
        exit;
    }
}

function require_permission(mixed $permissionCode): void
{
    require_login();

    if (!can($permissionCode)) {
        http_response_code(403);
        require_once __DIR__ . '/../403.php';
        exit;
    }
}