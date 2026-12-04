<?php

declare(strict_types=1);

require_once __DIR__ . '/../config/app.php';

function csrf_token(): string
{
    $token = $_SESSION['csrf_token'] ?? null;

    if (!is_string($token) || preg_match('/\A[a-f0-9]{64}\z/', $token) !== 1) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }

    return $_SESSION['csrf_token'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="csrf_token" value="' .
        htmlspecialchars(csrf_token(), ENT_QUOTES, 'UTF-8') .
        '">';
}

function csrf_validate(mixed $token): bool
{
    $sessionToken = $_SESSION['csrf_token'] ?? null;

    if (
        !is_string($token)
        || $token === ''
        || !is_string($sessionToken)
        || preg_match('/\A[a-f0-9]{64}\z/', $sessionToken) !== 1
    ) {
        return false;
    }

    return hash_equals($sessionToken, $token);
}

function require_valid_csrf(): void
{
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
        http_response_code(405);
        exit('Method tidak diizinkan.');
    }

    $token = $_POST['csrf_token'] ?? null;
    if (is_string($token) && csrf_validate($token)) {
        return;
    }

    http_response_code(403);
    exit('Permintaan ditolak: token CSRF tidak valid.');
}