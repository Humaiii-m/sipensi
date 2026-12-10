<?php

declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';

$dashboardByRole = [
    'admin' => 'admin/dashboard.php',
    'panitia' => 'panitia/dashboard.php',
    'pendaftar' => 'pendaftar/dashboard.php',
];

if (is_logged_in()) {
    revalidate_session_user();
    $user = current_user();

    if ($user !== null && isset($dashboardByRole[$user['role']])) {
        redirect($dashboardByRole[$user['role']]);
    }

    if ($user !== null) {
        http_response_code(403);
        require __DIR__ . '/403.php';
        exit;
    }
}

redirect('login.php');