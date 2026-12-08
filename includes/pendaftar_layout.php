<?php

declare(strict_types=1);

require_once __DIR__ . '/rbac.php';
require_once __DIR__ . '/csrf.php';

function pendaftar_layout_start(string $title, array $profile, string $activePage): void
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
<body class="admin-dashboard registrant-dashboard">
    <aside class="admin-sidebar">
        <a class="admin-brand" href="<?= e($baseUrl . '/pendaftar/dashboard.php') ?>">
            <span class="admin-brand-mark" aria-hidden="true"><span></span></span>
            <span>SIPENSI</span>
        </a>

        <div class="admin-profile">
            <span class="admin-avatar" aria-hidden="true"><?= e(strtoupper(substr($profile['nama_lengkap'], 0, 1))) ?></span>
            <span class="admin-profile-copy">
                <strong><?= e($profile['nama_lengkap']) ?></strong>
                <span>Orang tua/wali</span>
            </span>
        </div>

        <nav class="admin-navigation" aria-label="Navigasi pendaftar">
            <p class="admin-nav-heading">MENU UTAMA</p>
            <a class="admin-nav-item<?= $activePage === 'dashboard' ? ' is-current' : '' ?>"
               href="<?= e($baseUrl . '/pendaftar/dashboard.php') ?>"
               <?= $activePage === 'dashboard' ? 'aria-current="page"' : '' ?>>
                <span class="admin-nav-symbol" aria-hidden="true">⌂</span>
                <span>Dashboard</span>
            </a>

            <p class="admin-nav-heading admin-nav-heading-spaced">AKUN PENDAFTARAN</p>
            <a class="admin-nav-item<?= $activePage === 'children' ? ' is-current' : '' ?>"
               href="<?= e($baseUrl . '/pendaftar/anak/index.php') ?>"
               <?= $activePage === 'children' ? 'aria-current="page"' : '' ?>>
                <span class="admin-nav-symbol" aria-hidden="true">◎</span>
                <span>Biodata Anak</span>
            </a>
            <a class="admin-nav-item<?= $activePage === 'registrations' ? ' is-current' : '' ?>"
               href="<?= e($baseUrl . '/pendaftar/pendaftaran/index.php') ?>"
               <?= $activePage === 'registrations' ? 'aria-current="page"' : '' ?>>
                <span class="admin-nav-symbol" aria-hidden="true">▦</span>
                <span>Pendaftaran</span>
            </a>
            <a class="admin-nav-item<?= $activePage === 'documents' ? ' is-current' : '' ?>"
               href="<?= e($baseUrl . '/pendaftar/dokumen/index.php') ?>"
               <?= $activePage === 'documents' ? 'aria-current="page"' : '' ?>>
                <span class="admin-nav-symbol" aria-hidden="true">▤</span>
                <span>Dokumen Persyaratan</span>
            </a>
            <a class="admin-nav-item<?= $activePage === 'status' ? ' is-current' : '' ?>"
               href="<?= e($baseUrl . '/pendaftar/status.php') ?>"
               <?= $activePage === 'status' ? 'aria-current="page"' : '' ?>>
                <span class="admin-nav-symbol" aria-hidden="true">◷</span>
                <span>Status Pendaftaran</span>
            </a>
            <a class="admin-nav-item<?= $activePage === 'profile' ? ' is-current' : '' ?>"
               href="<?= e($baseUrl . '/pendaftar/profil.php') ?>"
               <?= $activePage === 'profile' ? 'aria-current="page"' : '' ?>>
                <span class="admin-nav-symbol" aria-hidden="true">◉</span>
                <span>Profil Saya</span>
            </a>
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
                <p class="admin-kicker">AREA PENDAFTAR</p>
                <h1><?= e($title) ?></h1>
            </div>
            <div class="admin-topbar-account">
                <span class="admin-status-dot" aria-hidden="true"></span>
                <span><?= e($profile['nama_lengkap']) ?></span>
            </div>
        </header>
<?php
}

function pendaftar_layout_end(): void
{
    ?>
        <footer class="admin-footer">
            <span>© <?= e((string) date('Y')) ?> SIPENSI</span>
            <span>Portal Pendaftar</span>
        </footer>
    </main>
</body>
</html>
<?php
}
