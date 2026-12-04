<?php

declare(strict_types=1);

date_default_timezone_set('Asia/Jakarta');

define('APP_NAME', 'SIPENSI');
define('APP_ROOT', dirname(__DIR__));
define('SESSION_IDLE_TIMEOUT', 1800);

$projectFolder = basename(APP_ROOT);
define('BASE_URL', $projectFolder === 'htdocs' ? '/' : '/' . $projectFolder);

if (session_status() !== PHP_SESSION_ACTIVE) {
    ini_set('session.use_strict_mode', '1');

    $secureCookie = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off');
    session_set_cookie_params([
        'lifetime' => 0,
        'path' => '/',
        'domain' => '',
        'secure' => $secureCookie,
        'httponly' => true,
        'samesite' => 'Lax',
    ]);

    session_start();
}

if (is_logged_in_in_session() && isset($_SESSION['last_activity'])) {
    if (time() - (int) $_SESSION['last_activity'] > SESSION_IDLE_TIMEOUT) {
        $_SESSION = [];

        if (ini_get('session.use_cookies')) {
            $params = session_get_cookie_params();
            setcookie(
                session_name(),
                '',
                [
                    'expires' => time() - 42000,
                    'path' => $params['path'],
                    'domain' => $params['domain'],
                    'secure' => $params['secure'],
                    'httponly' => $params['httponly'],
                    'samesite' => $params['samesite'] ?? 'Lax',
                ]
            );
        }

        session_destroy();
        session_start();
    }
}

if (isset($_SESSION['user']['id'])) {
    $_SESSION['last_activity'] = time();
}

function is_logged_in_in_session(): bool
{
    return isset($_SESSION['user']['id'])
        && is_int($_SESSION['user']['id']);
}