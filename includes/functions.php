<?php

declare(strict_types=1);

require_once __DIR__ . '/../config/app.php';
require_once __DIR__ . '/../config/database.php';

function e(?string $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

function clean_input(mixed $value): mixed
{
    if (is_string($value)) {
        return trim($value);
    }

    return $value;
}

function post_string(string $key, string $default = ''): string
{
    $value = $_POST[$key] ?? null;

    return is_string($value) ? trim($value) : $default;
}

function get_string(string $key, string $default = ''): string
{
    $value = $_GET[$key] ?? null;

    return is_string($value) ? trim($value) : $default;
}

function post_value_is_string(string $key): bool
{
    return isset($_POST[$key]) && is_string($_POST[$key]);
}

function redirect(string $path): never
{
    header('Location: ' . BASE_URL . '/' . ltrim($path, '/'));
    exit;
}

function is_post(): bool
{
    return ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST';
}

function get_flash(string $key): ?string
{
    if (!isset($_SESSION['flash'][$key])) {
        return null;
    }

    $message = $_SESSION['flash'][$key];
    unset($_SESSION['flash'][$key]);

    return is_string($message) ? $message : null;
}

function set_flash(string $key, string $message): void
{
    $_SESSION['flash'][$key] = $message;
}

function old(string $key, string $default = ''): string
{
    return isset($_SESSION['old'][$key]) ? (string) $_SESSION['old'][$key] : $default;
}

function set_old(array $values): void
{
    $_SESSION['old'] = $values;
}

function clear_old(): void
{
    unset($_SESSION['old']);
}

function validate_required(string $value, string $fieldName): ?string
{
    return $value === '' ? $fieldName . ' wajib diisi.' : null;
}

function validate_email(string $email): ?string
{
    if ($email === '') {
        return 'Email wajib diisi.';
    }

    return filter_var($email, FILTER_VALIDATE_EMAIL) === false
        ? 'Format email tidak valid.'
        : null;
}