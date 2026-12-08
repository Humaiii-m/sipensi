<?php

declare(strict_types=1);

require_once __DIR__ . '/rbac.php';
require_once __DIR__ . '/csrf.php';

function panitia_layout_nav_item(
    string $activePage,
    string $page,
    string $href,
    string $symbol,
    string $label,
    string $permission
): void {
    if (!can($permission)) {
        ?>
            <span class="admin-nav-item is-unavailable" aria-disabled="true">
                <span class="admin-nav-symbol" aria-hidden="true"><?= e($symbol) ?></span>
                <span><?= e($label) ?></span>
                <span class="admin-nav-status">Tidak ada akses</span>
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

function panitia_layout_start(string $title, array $panitia, string $activePage): void
{
    $baseUrl = rtrim(BASE_URL, '/');
    $roleLabel = ($panitia['role'] ?? null) === 'admin' ? 'Administrator' : 'Panitia PPDB';
    $areaLabel = ($panitia['role'] ?? null) === 'admin' ? 'AREA ADMINISTRATOR' : 'AREA PANITIA';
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
<body class="admin-dashboard committee-dashboard">
    <aside class="admin-sidebar">
        <a class="admin-brand" href="<?= e($baseUrl . '/panitia/dashboard.php') ?>">
            <span class="admin-brand-mark" aria-hidden="true"><span></span></span>
            <span>SIPENSI</span>
        </a>

        <div class="admin-profile">
            <span class="admin-avatar" aria-hidden="true"><?= e(strtoupper(substr((string) $panitia['name'], 0, 1))) ?></span>
            <span class="admin-profile-copy">
                <strong><?= e($panitia['name']) ?></strong>
                <span><?= e($roleLabel) ?></span>
            </span>
        </div>

        <nav class="admin-navigation" aria-label="Navigasi panitia">
            <p class="admin-nav-heading">MENU UTAMA</p>
            <?php panitia_layout_nav_item(
                $activePage,
                'dashboard',
                $baseUrl . '/panitia/dashboard.php',
                '⌂',
                'Dashboard',
                'dashboard.view'
            ); ?>

            <p class="admin-nav-heading admin-nav-heading-spaced">OPERASIONAL</p>
            <?php panitia_layout_nav_item(
                $activePage,
                'pendaftar',
                $baseUrl . '/panitia/pendaftar/index.php',
                '◎',
                'Data Pendaftar',
                'pendaftaran.all.view'
            ); ?>
            <?php panitia_layout_nav_item(
                $activePage,
                'verifikasi',
                $baseUrl . '/panitia/verifikasi/index.php',
                '▤',
                'Verifikasi Pendaftaran',
                'pendaftaran.review'
            ); ?>
            <?php panitia_layout_nav_item(
                $activePage,
                'laporan',
                $baseUrl . '/panitia/laporan/index.php',
                '▥',
                'Laporan Pendaftaran',
                'report.view'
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

    <main class="admin-main<?= $activePage === 'verifikasi' ? ' panitia-verification-main' : '' ?>">
        <header class="admin-topbar">
            <div>
                <p class="admin-kicker"><?= e($areaLabel) ?></p>
                <h1><?= e($title) ?></h1>
            </div>
            <div class="admin-topbar-account">
                <span class="admin-status-dot" aria-hidden="true"></span>
                <span><?= e($panitia['name']) ?></span>
            </div>
        </header>
<?php
}

function panitia_layout_end(): void
{
    ?>
        <footer class="admin-footer">
            <span>© <?= e((string) date('Y')) ?> SIPENSI</span>
            <span>Panel Panitia PPDB</span>
        </footer>
    </main>
</body>
</html>
<?php
}
