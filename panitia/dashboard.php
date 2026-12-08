<?php

declare(strict_types=1);

require_once __DIR__ . '/_bootstrap.php';
require_once __DIR__ . '/../includes/panitia_layout.php';

require_permission('dashboard.view');

$statisticsStatement = $mysqli->prepare(
    "SELECT COUNT(*) AS total,
            COUNT(CASE WHEN status = 'draft' THEN 1 END) AS draft,
            COUNT(CASE WHEN status = 'submitted' THEN 1 END) AS submitted,
            COUNT(CASE WHEN status = 'revision' THEN 1 END) AS revision,
            COUNT(CASE WHEN status = 'verified' THEN 1 END) AS verified,
            COUNT(CASE WHEN status = 'accepted' THEN 1 END) AS accepted,
            COUNT(CASE WHEN status = 'rejected' THEN 1 END) AS rejected
     FROM pendaftaran"
);
$statisticsStatement->execute();
$statistics = $statisticsStatement->get_result()->fetch_assoc();
$statisticsStatement->close();

if ($statistics === null) {
    throw new RuntimeException('Dashboard Panitia tidak dapat memuat ringkasan pendaftaran.');
}

$latestStatement = $mysqli->prepare(
    'SELECT p.id, p.nomor_pendaftaran, p.status, p.created_at,
            cs.nama_lengkap AS calon_siswa, jp.nama AS jalur
     FROM pendaftaran p
     INNER JOIN calon_siswa cs ON cs.id = p.calon_siswa_id
     INNER JOIN jalur_pendaftaran jp ON jp.id = p.jalur_id
     ORDER BY p.created_at DESC, p.id DESC
     LIMIT 8'
);
$latestStatement->execute();
$latest = $latestStatement->get_result()->fetch_all(MYSQLI_ASSOC);
$latestStatement->close();

$statusCards = [
    'draft' => ['Draft', ''],
    'submitted' => ['Menunggu verifikasi', 'is-amber'],
    'revision' => ['Perlu revisi', 'is-purple'],
    'verified' => ['Terverifikasi', 'is-blue'],
    'accepted' => ['Diterima', 'is-green'],
    'rejected' => ['Ditolak', 'is-red'],
];
$formatNumber = static fn (int $number): string => number_format($number, 0, ',', '.');
$baseUrl = rtrim(BASE_URL, '/');

panitia_layout_start('Dashboard', $panitia, 'dashboard');
?>
        <section class="admin-welcome" aria-labelledby="welcome-title">
            <div>
                <p class="admin-welcome-label">Panel Operasional</p>
                <h2 id="welcome-title">Selamat datang, <?= e($panitia['name']) ?></h2>
                <p>Pantau pendaftaran, tinjau dokumen, dan tindak lanjuti proses seleksi.</p>
            </div>
            <span class="admin-welcome-mark" aria-hidden="true">P</span>
        </section>

        <section class="admin-section" aria-labelledby="statistics-title">
            <div class="admin-section-heading">
                <div>
                    <p class="admin-kicker">DATA TERKINI</p>
                    <h2 id="statistics-title">Ringkasan pendaftaran</h2>
                </div>
                <span class="admin-section-note">Bersumber langsung dari database</span>
            </div>

            <div class="admin-stat-grid committee-stat-grid">
                <article class="admin-stat-card">
                    <span class="admin-stat-icon" aria-hidden="true">PD</span>
                    <p>Total pendaftaran</p>
                    <strong><?= e($formatNumber((int) $statistics['total'])) ?></strong>
                    <span class="admin-stat-caption">Semua status</span>
                </article>
                <?php foreach ($statusCards as $status => [$label, $iconClass]): ?>
                    <article class="admin-stat-card">
                        <span class="admin-stat-icon<?= $iconClass !== '' ? ' ' . e($iconClass) : '' ?>" aria-hidden="true">
                            <?= e(strtoupper(substr($status, 0, 2))) ?>
                        </span>
                        <p><?= e($label) ?></p>
                        <strong><?= e($formatNumber((int) $statistics[$status])) ?></strong>
                        <span class="admin-stat-caption">Status <?= e($status) ?></span>
                    </article>
                <?php endforeach; ?>
            </div>
        </section>

        <section class="admin-section committee-latest-section" aria-labelledby="latest-title">
            <div class="admin-section-heading">
                <div>
                    <p class="admin-kicker">AKTIVITAS TERBARU</p>
                    <h2 id="latest-title">Pendaftaran terbaru</h2>
                </div>
                <?php if (can('pendaftaran.all.view')): ?>
                    <a class="academic-button is-secondary" href="<?= e($baseUrl . '/panitia/pendaftar/index.php') ?>">
                        Lihat Semua
                    </a>
                <?php endif; ?>
            </div>

            <?php if ($latest === []): ?>
                <div class="committee-empty-state" role="status">
                    <span class="committee-empty-icon" aria-hidden="true">▤</span>
                    <h3>Belum ada pendaftaran</h3>
                    <p>Data akan muncul setelah pendaftar membuat pendaftaran.</p>
                </div>
            <?php else: ?>
                <div class="committee-table-wrap">
                    <table class="committee-table">
                        <thead>
                            <tr>
                                <th scope="col">Nomor</th>
                                <th scope="col">Calon siswa</th>
                                <th scope="col">Jalur</th>
                                <th scope="col">Tanggal daftar</th>
                                <th scope="col">Status</th>
                                <th scope="col">Detail</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($latest as $registration): ?>
                                <?php $status = (string) $registration['status']; ?>
                                <tr>
                                    <td class="committee-registration-number"><?= e($registration['nomor_pendaftaran']) ?></td>
                                    <td><?= e($registration['calon_siswa']) ?></td>
                                    <td><?= e($registration['jalur']) ?></td>
                                    <td><?= e(date('d/m/Y H:i', strtotime($registration['created_at']))) ?></td>
                                    <td>
                                        <span class="committee-status-pill <?= e(panitia_status_class($status)) ?>">
                                            <?= e(panitia_status_label($status)) ?>
                                        </span>
                                    </td>
                                    <td>
                                        <?php if (can('pendaftaran.review') || can('pendaftaran.all.view')): ?>
                                            <a class="academic-button is-secondary"
                                               href="<?= e($baseUrl . '/panitia/verifikasi/detail.php?id=' . (int) $registration['id']) ?>">
                                                Buka
                                            </a>
                                        <?php else: ?>
                                            <span class="admin-section-note">Tidak ada akses</span>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </section>
<?php
panitia_layout_end();
