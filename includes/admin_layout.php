<?php

declare(strict_types=1);

require_once __DIR__ . '/rbac.php';
require_once __DIR__ . '/csrf.php';

function admin_layout_nav_item(
    string $activePage,
    string $page,
    string $href,
    string $symbol,
    string $label,
    bool $implemented = true,
    bool $hasPermission = true
): void {
    if (!$implemented || !$hasPermission) {
        $status = $implemented ? 'Tidak ada akses' : 'Belum tersedia';
        ?>
            <span class="admin-nav-item is-unavailable" aria-disabled="true">
                <span class="admin-nav-symbol" aria-hidden="true"><?= e($symbol) ?></span>
                <span><?= e($label) ?></span>
                <span class="admin-nav-status"><?= e($status) ?></span>
            </span>
        <?php
        return;
    }

    $isActive = $activePage === $page;
    ?>
            <a class="admin-nav-item<?= $isActive ? ' is-current' : '' ?>"
               href="<?= e($href) ?>"
               <?= $isActive ? 'aria-current="page"' : '' ?>>
                <span class="admin-nav-symbol" aria-hidden="true"><?= e($symbol) ?></span>
                <span><?= e($label) ?></span>
            </a>
    <?php
}

function admin_layout_start(string $title, array $admin, string $activePage): void
{
    $baseUrl = rtrim(BASE_URL, '/');
    ?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#102a43">
    <title><?= e($title) ?> | <?= e(APP_NAME) ?></title>
    <link rel="stylesheet" href="<?= e($baseUrl . '/assets/css/style.css') ?>">
</head>
<body class="admin-dashboard">
    <aside class="admin-sidebar">
        <a class="admin-brand" href="<?= e($baseUrl . '/admin/dashboard.php') ?>">
            <span class="admin-brand-mark" aria-hidden="true"><span></span></span>
            <span>SIPENSI</span>
        </a>

        <div class="admin-profile">
            <span class="admin-avatar" aria-hidden="true"><?= e(strtoupper(substr((string) $admin['name'], 0, 1))) ?></span>
            <span class="admin-profile-copy">
                <strong><?= e($admin['name']) ?></strong>
                <span>Administrator</span>
            </span>
        </div>

        <nav class="admin-navigation" aria-label="Navigasi admin">
            <p class="admin-nav-heading">MENU UTAMA</p>
            <?php admin_layout_nav_item($activePage, 'dashboard', $baseUrl . '/admin/dashboard.php', '⌂', 'Dashboard'); ?>

            <p class="admin-nav-heading admin-nav-heading-spaced">MANAJEMEN</p>
            <?php admin_layout_nav_item(
                $activePage,
                'users',
                $baseUrl . '/admin/users/index.php',
                '◎',
                'Manajemen Pengguna',
                true,
                can('users.manage')
            ); ?>
            <?php admin_layout_nav_item(
                $activePage,
                'tahun_ajaran',
                $baseUrl . '/admin/tahun_ajaran/index.php',
                '▦',
                'Tahun Ajaran',
                true,
                can('tahun_ajaran.manage')
            ); ?>
            <?php admin_layout_nav_item(
                $activePage,
                'gelombang',
                $baseUrl . '/admin/gelombang/index.php',
                '◷',
                'Gelombang Pendaftaran',
                true,
                can('gelombang.manage')
            ); ?>
            <?php admin_layout_nav_item(
                $activePage,
                'jalur',
                $baseUrl . '/admin/jalur/index.php',
                '⇢',
                'Jalur Pendaftaran',
                true,
                can('jalur.manage')
            ); ?>
            <?php admin_layout_nav_item(
                $activePage,
                'jenis_dokumen',
                $baseUrl . '/admin/jenis_dokumen/index.php',
                '▤',
                'Jenis Dokumen',
                true,
                can('jenis_dokumen.manage')
            ); ?>
        </nav>

        <form class="admin-logout-form" method="post" action="<?= e($baseUrl . '/logout.php') ?>">
            <?= csrf_field() ?>
            <button class="admin-logout-button" type="submit">
                <span aria-hidden="true">↪</span>
                <span>Keluar</span>
            </button>
        </form>
    </aside>

    <main class="admin-main">
        <header class="admin-topbar">
            <div>
                <p class="admin-kicker">AREA ADMINISTRATOR</p>
                <h1><?= e($title) ?></h1>
            </div>
            <div class="admin-topbar-account">
                <span class="admin-status-dot" aria-hidden="true"></span>
                <span><?= e($admin['name']) ?></span>
            </div>
        </header>
<?php
}

function admin_layout_end(): void
{
    ?>
        <footer class="admin-footer">
            <span>© <?= e((string) date('Y')) ?> SIPENSI</span>
            <span>Panel Administrator</span>
        </footer>
    </main>
</body>
</html>
<?php
}
