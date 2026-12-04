<?php

declare(strict_types=1);

require_once __DIR__ . '/../includes/rbac.php';
require_once __DIR__ . '/../includes/csrf.php';

require_role('pendaftar');

$account = current_user();
if ($account === null) {
    redirect('login.php');
}

$pendaftarId = $account['pendaftar_id'] ?? null;
$userId = $account['id'] ?? null;
if (!is_int($pendaftarId) || $pendaftarId < 1 || !is_int($userId) || $userId < 1) {
    http_response_code(403);
    require __DIR__ . '/../403.php';
    exit;
}

$profileStatement = $mysqli->prepare(
    'SELECT p.nama_lengkap, p.no_hp, u.email
     FROM pendaftar p
     INNER JOIN users u ON u.pendaftar_id = p.id
     WHERE p.id = ? AND u.id = ?
     LIMIT 1'
);
$profileStatement->bind_param('ii', $pendaftarId, $userId);
$profileStatement->execute();
$profile = $profileStatement->get_result()->fetch_assoc();
$profileStatement->close();

if ($profile === null) {
    http_response_code(403);
    require __DIR__ . '/../403.php';
    exit;
}

$statisticsStatement = $mysqli->prepare(
    "SELECT
        COUNT(DISTINCT calon_siswa_id) AS total_children,
        COUNT(*) AS total_registrations,
        COUNT(CASE WHEN status = 'draft' THEN 1 END) AS draft,
        COUNT(CASE WHEN status = 'submitted' THEN 1 END) AS waiting_verification,
        COUNT(CASE WHEN status = 'revision' THEN 1 END) AS needs_revision,
        COUNT(CASE WHEN status = 'accepted' THEN 1 END) AS accepted
     FROM pendaftaran
     WHERE pendaftar_id = ?"
);
$statisticsStatement->bind_param('i', $pendaftarId);
$statisticsStatement->execute();
$statistics = $statisticsStatement->get_result()->fetch_assoc();
$statisticsStatement->close();

if ($statistics === null) {
    throw new RuntimeException('Registrant dashboard statistics query returned no result.');
}

$childrenStatement = $mysqli->prepare(
    'SELECT cs.nama_lengkap, p.nomor_pendaftaran, ta.nama AS tahun_ajaran,
            g.nama AS gelombang, jp.nama AS jalur_pendaftaran, p.status,
            p.created_at AS tanggal_pendaftaran
     FROM pendaftaran p
     INNER JOIN calon_siswa cs ON cs.id = p.calon_siswa_id
     INNER JOIN gelombang g ON g.id = p.gelombang_id
     INNER JOIN tahun_ajaran ta ON ta.id = g.tahun_ajaran_id
     INNER JOIN jalur_pendaftaran jp ON jp.id = p.jalur_id
     WHERE p.pendaftar_id = ?
       AND NOT EXISTS (
           SELECT 1
           FROM pendaftaran newer
           WHERE newer.pendaftar_id = p.pendaftar_id
             AND newer.calon_siswa_id = p.calon_siswa_id
             AND (
                 newer.created_at > p.created_at
                 OR (newer.created_at = p.created_at AND newer.id > p.id)
             )
       )
     ORDER BY p.created_at DESC, p.id DESC'
);
$childrenStatement->bind_param('i', $pendaftarId);
$childrenStatement->execute();
$children = $childrenStatement->get_result()->fetch_all(MYSQLI_ASSOC);
$childrenStatement->close();

$yearResult = $mysqli->query(
    'SELECT nama
     FROM tahun_ajaran
     WHERE is_active = 1
     ORDER BY tanggal_mulai DESC, id DESC
     LIMIT 1'
);
$activeYear = $yearResult->fetch_assoc();
$yearResult->free();

$today = date('Y-m-d');
$waveStatement = $mysqli->prepare(
    'SELECT g.nama, g.tanggal_buka, g.tanggal_tutup, ta.nama AS tahun_ajaran
     FROM gelombang g
     INNER JOIN tahun_ajaran ta ON ta.id = g.tahun_ajaran_id
     WHERE g.is_active = 1
       AND ta.is_active = 1
       AND g.tanggal_buka <= ?
       AND g.tanggal_tutup >= ?
     ORDER BY g.tanggal_buka ASC, g.id ASC
     LIMIT 1'
);
$waveStatement->bind_param('ss', $today, $today);
$waveStatement->execute();
$activeWave = $waveStatement->get_result()->fetch_assoc();
$waveStatement->close();

$statusLabels = [
    'draft' => 'Draft',
    'submitted' => 'Menunggu verifikasi',
    'revision' => 'Perlu revisi',
    'verified' => 'Terverifikasi',
    'accepted' => 'Diterima',
    'rejected' => 'Ditolak',
];
$statusStyles = [
    'draft' => 'is-draft',
    'submitted' => 'is-pending',
    'revision' => 'is-revision',
    'verified' => 'is-verified',
    'accepted' => 'is-accepted',
    'rejected' => 'is-rejected',
];
$statisticLabels = [
    'total_children' => 'Total anak',
    'total_registrations' => 'Total pendaftaran',
    'draft' => 'Masih draft',
    'waiting_verification' => 'Menunggu verifikasi',
    'needs_revision' => 'Perlu revisi',
    'accepted' => 'Diterima',
];
$formatNumber = static fn (int $number): string => number_format($number, 0, ',', '.');
$formatDate = static fn (string $date): string => date('d/m/Y', strtotime($date));
$baseUrl = rtrim(BASE_URL, '/');
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#102a43">
    <title>Dashboard Pendaftar | <?= e(APP_NAME) ?></title>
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
            <a class="admin-nav-item is-current" href="<?= e($baseUrl . '/pendaftar/dashboard.php') ?>" aria-current="page">
                <span class="admin-nav-symbol" aria-hidden="true">⌂</span>
                <span>Dashboard</span>
            </a>

            <p class="admin-nav-heading admin-nav-heading-spaced">AKUN PENDAFTARAN</p>
            <span class="admin-nav-item is-unavailable" aria-disabled="true">
                <span class="admin-nav-symbol" aria-hidden="true">◎</span>
                <span>Biodata Anak</span>
                <span class="admin-nav-status">Belum tersedia</span>
            </span>
            <span class="admin-nav-item is-unavailable" aria-disabled="true">
                <span class="admin-nav-symbol" aria-hidden="true">▦</span>
                <span>Pendaftaran</span>
                <span class="admin-nav-status">Belum tersedia</span>
            </span>
            <span class="admin-nav-item is-unavailable" aria-disabled="true">
                <span class="admin-nav-symbol" aria-hidden="true">▤</span>
                <span>Dokumen Persyaratan</span>
                <span class="admin-nav-status">Belum tersedia</span>
            </span>
            <span class="admin-nav-item is-unavailable" aria-disabled="true">
                <span class="admin-nav-symbol" aria-hidden="true">◷</span>
                <span>Status Pendaftaran</span>
                <span class="admin-nav-status">Belum tersedia</span>
            </span>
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
                <h1>Dashboard</h1>
            </div>
            <div class="admin-topbar-account">
                <span class="admin-status-dot" aria-hidden="true"></span>
                <span><?= e($profile['nama_lengkap']) ?></span>
            </div>
        </header>

        <section class="admin-welcome" aria-labelledby="welcome-title">
            <div>
                <p class="admin-welcome-label">Portal Orang Tua/Wali</p>
                <h2 id="welcome-title">Selamat datang, <?= e($profile['nama_lengkap']) ?></h2>
                <p>Pantau informasi akun dan status pendaftaran anak Anda.</p>
            </div>
            <span class="admin-welcome-mark" aria-hidden="true">P</span>
        </section>

        <section class="registrant-account-card" aria-labelledby="account-title">
            <div class="registrant-section-heading">
                <div>
                    <p class="admin-kicker">INFORMASI AKUN</p>
                    <h2 id="account-title">Data orang tua/wali</h2>
                </div>
            </div>
            <div class="registrant-account-grid">
                <div>
                    <span>Nama lengkap</span>
                    <strong><?= e($profile['nama_lengkap']) ?></strong>
                </div>
                <div>
                    <span>Email akun</span>
                    <strong><?= e($profile['email']) ?></strong>
                </div>
                <div>
                    <span>Nomor telepon</span>
                    <strong><?= $profile['no_hp'] !== null && $profile['no_hp'] !== '' ? e($profile['no_hp']) : 'Belum tersedia' ?></strong>
                </div>
            </div>
        </section>

        <section class="admin-section" aria-labelledby="statistics-title">
            <div class="admin-section-heading">
                <div>
                    <p class="admin-kicker">RINGKASAN ANDA</p>
                    <h2 id="statistics-title">Status anak dan pendaftaran</h2>
                </div>
                <span class="admin-section-note">Data akun Anda saja</span>
            </div>

            <div class="admin-stat-grid registrant-stat-grid">
                <?php foreach ($statisticLabels as $key => $label): ?>
                    <article class="admin-stat-card">
                        <span class="admin-stat-icon" aria-hidden="true"><?= e(strtoupper(substr($key, 0, 2))) ?></span>
                        <p><?= e($label) ?></p>
                        <strong><?= e($formatNumber((int) $statistics[$key])) ?></strong>
                    </article>
                <?php endforeach; ?>
            </div>
        </section>

        <section class="admin-info-grid registrant-ppdb-grid" aria-label="Informasi PPDB">
            <article class="admin-info-card">
                <div class="admin-info-heading">
                    <span class="admin-info-icon" aria-hidden="true">▣</span>
                    <div>
                        <p class="admin-kicker">PERIODE AKADEMIK</p>
                        <h2>Tahun ajaran aktif</h2>
                    </div>
                </div>
                <?php if ($activeYear !== null): ?>
                    <p class="admin-info-value"><?= e($activeYear['nama']) ?></p>
                <?php else: ?>
                    <p class="admin-info-value is-muted">Belum tersedia</p>
                    <p class="admin-info-description">Informasi tahun ajaran aktif belum tersedia.</p>
                <?php endif; ?>
            </article>

            <article class="admin-info-card">
                <div class="admin-info-heading">
                    <span class="admin-info-icon is-blue" aria-hidden="true">◷</span>
                    <div>
                        <p class="admin-kicker">INFORMASI PPDB</p>
                        <h2>Gelombang berlangsung</h2>
                    </div>
                </div>
                <?php if ($activeWave !== null): ?>
                    <p class="admin-info-value"><?= e($activeWave['nama']) ?></p>
                    <p class="admin-info-description">
                        <?= e($activeWave['tahun_ajaran']) ?> ·
                        <?= e($formatDate($activeWave['tanggal_buka'])) ?>–<?= e($formatDate($activeWave['tanggal_tutup'])) ?>
                    </p>
                <?php else: ?>
                    <p class="admin-info-value is-muted">Belum dibuka</p>
                    <p class="admin-info-description">Tidak ada gelombang aktif pada tanggal hari ini.</p>
                <?php endif; ?>
            </article>
        </section>

        <section class="admin-section registrant-children-section" aria-labelledby="children-title">
            <div class="admin-section-heading">
                <div>
                    <p class="admin-kicker">DATA TERKAIT AKUN ANDA</p>
                    <h2 id="children-title">Anak dan status pendaftaran</h2>
                </div>
            </div>

            <?php if ($children === []): ?>
                <div class="committee-empty-state registrant-empty-state" role="status">
                    <span class="committee-empty-icon" aria-hidden="true">◎</span>
                    <h3>Belum ada anak atau pendaftaran</h3>
                    <p>Data anak akan tampil di sini setelah pendaftaran dibuat.</p>
                    <button class="registrant-start-button" type="button" disabled aria-disabled="true">
                        Pendaftaran belum tersedia
                    </button>
                </div>
            <?php else: ?>
                <div class="registrant-children-list">
                    <?php foreach ($children as $child): ?>
                        <?php
                        $status = $child['status'];
                        $statusLabel = $statusLabels[$status] ?? 'Status tidak diketahui';
                        $statusStyle = $statusStyles[$status] ?? 'is-neutral';
                        ?>
                        <article class="registrant-child-card">
                            <div class="registrant-child-heading">
                                <div>
                                    <p class="admin-kicker">CALON SISWA</p>
                                    <h3><?= e($child['nama_lengkap']) ?></h3>
                                </div>
                                <span class="committee-status-pill <?= e($statusStyle) ?>"><?= e($statusLabel) ?></span>
                            </div>
                            <dl class="registrant-child-details">
                                <div>
                                    <dt>Nomor pendaftaran</dt>
                                    <dd><?= e($child['nomor_pendaftaran']) ?></dd>
                                </div>
                                <div>
                                    <dt>Tahun ajaran</dt>
                                    <dd><?= e($child['tahun_ajaran']) ?></dd>
                                </div>
                                <div>
                                    <dt>Gelombang</dt>
                                    <dd><?= e($child['gelombang']) ?></dd>
                                </div>
                                <div>
                                    <dt>Jalur pendaftaran</dt>
                                    <dd><?= e($child['jalur_pendaftaran']) ?></dd>
                                </div>
                                <div>
                                    <dt>Tanggal pendaftaran</dt>
                                    <dd><?= e($formatDate($child['tanggal_pendaftaran'])) ?></dd>
                                </div>
                            </dl>
                        </article>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </section>

        <footer class="admin-footer">
            <span>© <?= date('Y') ?> SIPENSI</span>
            <span>Portal Pendaftar</span>
        </footer>
    </main>
</body>
</html>