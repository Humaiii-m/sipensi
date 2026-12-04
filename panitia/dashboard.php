<?php

declare(strict_types=1);

require_once __DIR__ . '/../includes/rbac.php';
require_once __DIR__ . '/../includes/csrf.php';

require_role('panitia');

$panitia = current_user();
if ($panitia === null) {
    redirect('login.php');
}

$statisticsResult = $mysqli->query(
    "SELECT
        COUNT(*) AS total_registrations,
        COUNT(CASE WHEN status = 'draft' THEN 1 END) AS draft,
        COUNT(CASE WHEN status = 'submitted' THEN 1 END) AS waiting_verification,
        COUNT(CASE WHEN status = 'revision' THEN 1 END) AS in_revision,
        COUNT(CASE WHEN status = 'verified' THEN 1 END) AS verified,
        COUNT(CASE WHEN status = 'accepted' THEN 1 END) AS accepted,
        COUNT(CASE WHEN status = 'rejected' THEN 1 END) AS rejected
     FROM pendaftaran"
);
$statistics = $statisticsResult->fetch_assoc();
$statisticsResult->free();

if ($statistics === null) {
    throw new RuntimeException('Committee dashboard statistics query returned no result.');
}

$latestStatement = $mysqli->prepare(
    'SELECT p.nomor_pendaftaran, cs.nama_lengkap, p.created_at AS tanggal_pendaftaran,
            jp.nama AS jalur_pendaftaran, p.status
     FROM pendaftaran p
     INNER JOIN calon_siswa cs ON cs.id = p.calon_siswa_id
     INNER JOIN jalur_pendaftaran jp ON jp.id = p.jalur_id
     ORDER BY p.created_at DESC, p.id DESC
     LIMIT 5'
);
$latestStatement->execute();
$latestResult = $latestStatement->get_result();
$latestRegistrations = $latestResult->fetch_all(MYSQLI_ASSOC);
$latestStatement->close();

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
    'revision' => 'Dalam revisi',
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
$statusStatisticKeys = [
    'draft' => 'draft',
    'submitted' => 'waiting_verification',
    'revision' => 'in_revision',
    'verified' => 'verified',
    'accepted' => 'accepted',
    'rejected' => 'rejected',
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
    <title>Dashboard Panitia | <?= e(APP_NAME) ?></title>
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
                <span>Panitia PPDB</span>
            </span>
        </div>

        <nav class="admin-navigation" aria-label="Navigasi panitia">
            <p class="admin-nav-heading">MENU UTAMA</p>
            <a class="admin-nav-item is-current" href="<?= e($baseUrl . '/panitia/dashboard.php') ?>" aria-current="page">
                <span class="admin-nav-symbol" aria-hidden="true">⌂</span>
                <span>Dashboard</span>
            </a>

            <p class="admin-nav-heading admin-nav-heading-spaced">OPERASIONAL</p>
            <span class="admin-nav-item is-unavailable" aria-disabled="true">
                <span class="admin-nav-symbol" aria-hidden="true">◎</span>
                <span>Data Pendaftar</span>
                <span class="admin-nav-status">Belum tersedia</span>
            </span>
            <span class="admin-nav-item is-unavailable" aria-disabled="true">
                <span class="admin-nav-symbol" aria-hidden="true">▤</span>
                <span>Verifikasi Dokumen</span>
                <span class="admin-nav-status">Belum tersedia</span>
            </span>
            <span class="admin-nav-item is-unavailable" aria-disabled="true">
                <span class="admin-nav-symbol" aria-hidden="true">▥</span>
                <span>Laporan Pendaftaran</span>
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
                <p class="admin-kicker">AREA PANITIA</p>
                <h1>Dashboard</h1>
            </div>
            <div class="admin-topbar-account">
                <span class="admin-status-dot" aria-hidden="true"></span>
                <span><?= e($panitia['name']) ?></span>
            </div>
        </header>

        <section class="admin-welcome" aria-labelledby="welcome-title">
            <div>
                <p class="admin-welcome-label">Panel Operasional</p>
                <h2 id="welcome-title">Selamat datang, <?= e($panitia['name']) ?></h2>
                <p>Pantau status pendaftaran dan informasi penerimaan peserta didik.</p>
            </div>
            <span class="admin-welcome-mark" aria-hidden="true">P</span>
        </section>

        <section class="admin-section" aria-labelledby="statistics-title">
            <div class="admin-section-heading">
                <div>
                    <p class="admin-kicker">DATA TERKINI</p>
                    <h2 id="statistics-title">Status pendaftaran</h2>
                </div>
                <span class="admin-section-note">Diperbarui langsung dari database</span>
            </div>

            <div class="admin-stat-grid committee-stat-grid">
                <article class="admin-stat-card">
                    <span class="admin-stat-icon" aria-hidden="true">PD</span>
                    <p>Total pendaftaran</p>
                    <strong><?= e($formatNumber((int) $statistics['total_registrations'])) ?></strong>
                    <span class="admin-stat-caption">Semua status</span>
                </article>
                <article class="admin-stat-card">
                    <span class="admin-stat-icon is-amber" aria-hidden="true">!</span>
                    <p>Menunggu verifikasi</p>
                    <strong><?= e($formatNumber((int) $statistics['waiting_verification'])) ?></strong>
                    <span class="admin-stat-caption">Status submitted</span>
                </article>
                <article class="admin-stat-card">
                    <span class="admin-stat-icon is-purple" aria-hidden="true">↺</span>
                    <p>Dalam revisi</p>
                    <strong><?= e($formatNumber((int) $statistics['in_revision'])) ?></strong>
                    <span class="admin-stat-caption">Status revision</span>
                </article>
                <article class="admin-stat-card">
                    <span class="admin-stat-icon is-blue" aria-hidden="true">✓</span>
                    <p>Terverifikasi</p>
                    <strong><?= e($formatNumber((int) $statistics['verified'])) ?></strong>
                    <span class="admin-stat-caption">Status verified</span>
                </article>
                <article class="admin-stat-card">
                    <span class="admin-stat-icon is-green" aria-hidden="true">+</span>
                    <p>Diterima</p>
                    <strong><?= e($formatNumber((int) $statistics['accepted'])) ?></strong>
                    <span class="admin-stat-caption">Status accepted</span>
                </article>
                <article class="admin-stat-card">
                    <span class="admin-stat-icon is-red" aria-hidden="true">×</span>
                    <p>Ditolak</p>
                    <strong><?= e($formatNumber((int) $statistics['rejected'])) ?></strong>
                    <span class="admin-stat-caption">Status rejected</span>
                </article>
            </div>
        </section>

        <section class="admin-info-grid" aria-label="Informasi operasional">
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
                    <p class="admin-info-description">Tahun ajaran yang ditandai aktif di database.</p>
                <?php else: ?>
                    <p class="admin-info-value is-muted">Belum tersedia</p>
                    <p class="admin-info-description">Belum ada tahun ajaran aktif.</p>
                <?php endif; ?>
            </article>

            <article class="admin-info-card">
                <div class="admin-info-heading">
                    <span class="admin-info-icon is-blue" aria-hidden="true">◷</span>
                    <div>
                        <p class="admin-kicker">PENERIMAAN</p>
                        <h2>Gelombang aktif</h2>
                    </div>
                </div>
                <?php if ($activeWave !== null): ?>
                    <p class="admin-info-value"><?= e($activeWave['nama']) ?></p>
                    <p class="admin-info-description">
                        <?= e($activeWave['tahun_ajaran']) ?> ·
                        <?= e($formatDate($activeWave['tanggal_buka'])) ?>–<?= e($formatDate($activeWave['tanggal_tutup'])) ?>
                    </p>
                <?php else: ?>
                    <p class="admin-info-value is-muted">Belum tersedia</p>
                    <p class="admin-info-description">Tidak ada gelombang aktif pada tanggal hari ini.</p>
                <?php endif; ?>
            </article>
        </section>

        <section class="admin-section committee-status-summary" aria-labelledby="status-summary-title">
            <div class="admin-section-heading">
                <div>
                    <p class="admin-kicker">RINGKASAN OPERASIONAL</p>
                    <h2 id="status-summary-title">Jumlah per status</h2>
                </div>
            </div>
            <div class="admin-status-grid">
                <?php foreach ($statusLabels as $status => $label): ?>
                    <div class="admin-status-card">
                        <span class="admin-status-label"><?= e($label) ?></span>
                        <strong><?= e($formatNumber((int) $statistics[$statusStatisticKeys[$status]])) ?></strong>
                    </div>
                <?php endforeach; ?>
            </div>
        </section>

        <section class="admin-section committee-latest-section" aria-labelledby="latest-title">
            <div class="admin-section-heading">
                <div>
                    <p class="admin-kicker">AKTIVITAS TERBARU</p>
                    <h2 id="latest-title">Pendaftaran terbaru</h2>
                </div>
                <span class="admin-section-note">Maksimal 5 data</span>
            </div>

            <?php if ($latestRegistrations === []): ?>
                <div class="committee-empty-state" role="status">
                    <span class="committee-empty-icon" aria-hidden="true">▤</span>
                    <h3>Belum ada pendaftaran</h3>
                    <p>Data pendaftaran terbaru akan tampil di sini setelah tersedia.</p>
                </div>
            <?php else: ?>
                <div class="committee-table-wrap">
                    <table class="committee-table">
                        <thead>
                            <tr>
                                <th scope="col">Nomor pendaftaran</th>
                                <th scope="col">Nama calon siswa</th>
                                <th scope="col">Tanggal pendaftaran</th>
                                <th scope="col">Jalur</th>
                                <th scope="col">Status</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($latestRegistrations as $registration): ?>
                                <?php
                                $status = $registration['status'];
                                $statusLabel = $statusLabels[$status] ?? 'Status tidak diketahui';
                                $statusStyle = $statusStyles[$status] ?? 'is-neutral';
                                ?>
                                <tr>
                                    <td class="committee-registration-number"><?= e($registration['nomor_pendaftaran']) ?></td>
                                    <td><?= e($registration['nama_lengkap']) ?></td>
                                    <td><?= e($formatDate($registration['tanggal_pendaftaran'])) ?></td>
                                    <td><?= e($registration['jalur_pendaftaran']) ?></td>
                                    <td><span class="committee-status-pill <?= e($statusStyle) ?>"><?= e($statusLabel) ?></span></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </section>

        <footer class="admin-footer">
            <span>© <?= date('Y') ?> SIPENSI</span>
            <span>Panel Panitia PPDB</span>
        </footer>
    </main>
</body>
</html>