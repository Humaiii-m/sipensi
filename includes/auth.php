<?php

declare(strict_types=1);

require_once __DIR__ . '/../config/app.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/functions.php';

function login_user(mixed $email, mixed $password): array
{
    global $mysqli;

    if (!is_string($email) || !is_string($password)) {
        return ['success' => false, 'message' => 'Data login tidak valid.'];
    }

    $email = trim($email);
    if ($email === '' || $password === '') {
        return ['success' => false, 'message' => 'Email dan password wajib diisi.'];
    }

    $stmt = $mysqli->prepare(
        'SELECT u.id, u.role_id, u.pendaftar_id, u.name, u.email, u.password,
                u.is_active, r.name AS role_name
         FROM users u
         INNER JOIN roles r ON r.id = u.role_id
         WHERE u.email = ?
         LIMIT 1'
    );
    $stmt->bind_param('s', $email);
    $stmt->execute();
    $result = $stmt->get_result();
    $user = $result->fetch_assoc();
    $stmt->close();

    if (!$user || !password_verify($password, $user['password'])) {
        return ['success' => false, 'message' => 'Email atau password salah.'];
    }

    if ((int) $user['is_active'] !== 1) {
        return ['success' => false, 'message' => 'Akun tidak aktif.'];
    }

    session_regenerate_id(true);
    unset($_SESSION['csrf_token']);
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    $_SESSION['user'] = [
        'id' => (int) $user['id'],
        'role_id' => (int) $user['role_id'],
        'role' => $user['role_name'],
        'pendaftar_id' => $user['pendaftar_id'] !== null ? (int) $user['pendaftar_id'] : null,
        'name' => $user['name'],
        'email' => $user['email'],
    ];
    $_SESSION['last_activity'] = time();

    $userId = (int) $user['id'];
    $update = $mysqli->prepare('UPDATE users SET last_login_at = NOW() WHERE id = ?');
    $update->bind_param('i', $userId);
    $update->execute();
    $update->close();

    clear_old();

    return ['success' => true, 'message' => 'Login berhasil.', 'role' => $user['role_name']];
}

function register_pendaftar(
    mixed $name,
    mixed $email,
    mixed $phone,
    mixed $password,
    mixed $relationship = 'Wali'
): array {
    global $mysqli;

    if (
        !is_string($name)
        || !is_string($email)
        || !is_string($phone)
        || !is_string($password)
        || !is_string($relationship)
    ) {
        return ['success' => false, 'message' => 'Data pendaftaran tidak valid.'];
    }

    $name = trim($name);
    $email = trim($email);
    $phone = trim($phone);
    $relationship = trim($relationship);

    if ($name === '' || $phone === '' || $password === '') {
        return ['success' => false, 'message' => 'Nama, nomor HP, dan password wajib diisi.'];
    }

    $emailError = validate_email($email);
    if ($emailError !== null) {
        return ['success' => false, 'message' => $emailError];
    }

    if (!in_array($relationship, ['Ayah', 'Ibu', 'Wali'], true)) {
        return ['success' => false, 'message' => 'Hubungan dengan siswa tidak valid.'];
    }

    $passwordHash = password_hash($password, PASSWORD_DEFAULT);
    if ($passwordHash === false) {
        throw new RuntimeException('Password tidak dapat diproses.');
    }

    $mysqli->begin_transaction();

    try {
        $roleStmt = $mysqli->prepare('SELECT id FROM roles WHERE name = ? LIMIT 1');
        $roleName = 'pendaftar';
        $roleStmt->bind_param('s', $roleName);
        $roleStmt->execute();
        $role = $roleStmt->get_result()->fetch_assoc();
        $roleStmt->close();

        if (!$role) {
            throw new RuntimeException('Role Pendaftar belum tersedia.');
        }

        $pendaftarStmt = $mysqli->prepare(
            'INSERT INTO pendaftar (nama_lengkap, hubungan_dengan_siswa, no_hp, email)
             VALUES (?, ?, ?, ?)'
        );
        $pendaftarStmt->bind_param('ssss', $name, $relationship, $phone, $email);
        $pendaftarStmt->execute();
        $pendaftarId = (int) $mysqli->insert_id;
        $pendaftarStmt->close();

        $roleId = (int) $role['id'];
        $userStmt = $mysqli->prepare(
            'INSERT INTO users (role_id, pendaftar_id, name, email, password)
             VALUES (?, ?, ?, ?, ?)'
        );
        $userStmt->bind_param('iisss', $roleId, $pendaftarId, $name, $email, $passwordHash);
        $userStmt->execute();
        $userStmt->close();

        $mysqli->commit();
    } catch (mysqli_sql_exception $exception) {
        $mysqli->rollback();

        if ($exception->getCode() === 1062) {
            return ['success' => false, 'message' => 'Email sudah terdaftar.'];
        }

        throw $exception;
    } catch (Throwable $exception) {
        $mysqli->rollback();
        throw $exception;
    }

    return ['success' => true, 'message' => 'Pendaftaran akun berhasil.'];
}

function logout_user(): void
{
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
}

function is_logged_in(): bool
{
    return isset($_SESSION['user']['id']) && is_int($_SESSION['user']['id']);
}

function current_user(): ?array
{
    return is_logged_in() ? $_SESSION['user'] : null;
}

function require_login(): void
{
    revalidate_session_user();

    if (!is_logged_in()) {
        set_flash('error', 'Silakan login terlebih dahulu.');
        redirect('login.php');
    }
}

function revalidate_session_user(): bool
{
    static $checked = false;

    if ($checked) {
        return is_logged_in();
    }

    $checked = true;

    if (!is_logged_in()) {
        return false;
    }

    global $mysqli;

    $userId = $_SESSION['user']['id'];
    $stmt = $mysqli->prepare(
        'SELECT u.id, u.role_id, u.pendaftar_id, u.name, u.email, u.is_active,
                r.name AS role_name
         FROM users u
         INNER JOIN roles r ON r.id = u.role_id
         WHERE u.id = ?
         LIMIT 1'
    );
    $stmt->bind_param('i', $userId);
    $stmt->execute();
    $result = $stmt->get_result();
    $user = $result->fetch_assoc();
    $stmt->close();

    if (!$user || (int) $user['is_active'] !== 1) {
        logout_user();
        session_start();
        return false;
    }

    $_SESSION['user'] = [
        'id' => (int) $user['id'],
        'role_id' => (int) $user['role_id'],
        'role' => $user['role_name'],
        'pendaftar_id' => $user['pendaftar_id'] !== null ? (int) $user['pendaftar_id'] : null,
        'name' => $user['name'],
        'email' => $user['email'],
    ];
    $_SESSION['last_activity'] = time();

    return true;
}