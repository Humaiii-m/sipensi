<?php

declare(strict_types=1);

require_once __DIR__ . '/../includes/rbac.php';
require_once __DIR__ . '/../includes/admin_layout.php';

require_role('admin');

$admin = current_user();
if ($admin === null) {
    redirect('login.php');
}

$summaryResult = $mysqli->query(
    "SELECT
        (SELECT COUNT(*) FROM users) AS total_users,
        (SELECT COUNT(*) FROM calon_siswa) AS total_students,
        (SELECT COUNT(*) FROM pendaftaran) AS total_registrations,
        (SELECT COUNT(*) FROM pendaftaran WHERE status = 'submitted') AS waiting_verification"
);
$summary = $summaryResult->fetch_assoc();
$summaryResult->free();

if ($summary === null) {
    throw new RuntimeException('Dashboard summary query returned no result.');
}

$statusLabels = [
    'draft' => 'Draft',
    'submitted' => 'Menunggu verifikasi',
    'revision' => 'Perlu revisi',
    'verified' => 'Terverifikasi',
    'accepted' => 'Diterima',
    'rejected' => 'Ditolak',
];
$statusCounts = array_fill_keys(array_keys($statusLabels), 0);
$statusResult = $mysqli->query(
    'SELECT status, COUNT(*) AS total
     FROM pendaftaran
     GROUP BY status'
);

while ($row = $statusResult->fetch_assoc()) {
    if (isset($statusCounts[$row['status']])) {
        $statusCounts[$row['status']] = (int) $row['total'];
    }
}
$statusResult->free();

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

$formatNumber = static fn (int $number): string => number_format($number, 0, ',', '.');
$formatDate = static fn (string $date): string => date('d/m/Y', strtotime($date));
admin_layout_start('Dashboard', $admin, 'dashboard');
?>

        <section class="admin-welcome" aria-labelledby="welcome-title">
            <div>
                <p class="admin-welcome-label">Ringkasan SIPENSI</p>
                <h2 id="welcome-title">Selamat datang, <?= e($admin['name']) ?></h2>
                <p>Pantau akun dan proses penerimaan peserta didik dari satu tempat.</p>
            </div>
            <span class="admin-welcome-mark" aria-hidden="true">S</span>
        </section>

        <section class="admin-section" aria-labelledby="statistics-title">
            <div class="admin-section-heading">
                <div>
                    <p class="admin-kicker">DATA TERKINI</p>
                    <h2 id="statistics-title">Ringkasan statistik</h2>
                </div>
                <span class="admin-section-note">Diperbarui langsung dari database</span>
            </div>

            <div class="admin-stat-grid">
                <article class="admin-stat-card">
                    <span class="admin-stat-icon" aria-hidden="true">US</span>
                    <p>Total akun pengguna</p>
                    <strong><?= e($formatNumber((int) $summary['total_users'])) ?></strong>
                    <span class="admin-stat-caption">Seluruh role</span>
                </article>
                <article class="admin-stat-card">
                    <span class="admin-stat-icon is-blue" aria-hidden="true">CS</span>
                    <p>Total calon siswa</p>
                    <strong><?= e($formatNumber((int) $summary['total_students'])) ?></strong>
                    <span class="admin-stat-caption">Data calon siswa</span>
                </article>
                <article class="admin-stat-card">
                    <span class="admin-stat-icon is-purple" aria-hidden="true">PD</span>
                    <p>Total pendaftaran</p>
                    <strong><?= e($formatNumber((int) $summary['total_registrations'])) ?></strong>
                    <span class="admin-stat-caption">Semua status</span>
                </article>
                <article class="admin-stat-card">
                    <span class="admin-stat-icon is-amber" aria-hidden="true">!</span>
                    <p>Menunggu verifikasi</p>
                    <strong><?= e($formatNumber((int) $summary['waiting_verification'])) ?></strong>
                    <span class="admin-stat-caption">Status submitted</span>
                </article>
            </div>
        </section>

        <section class="admin-info-grid" aria-label="Informasi periode pendaftaran">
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
                    <p class="admin-info-value is-muted">Belum tersedia</p>
                    <p class="admin-info-description">Tidak ada gelombang aktif pada tanggal hari ini.</p>
                <?php endif; ?>
            </article>
        </section>

        <section class="admin-section admin-status-section" aria-labelledby="status-title">
            <div class="admin-section-heading">
                <div>
                    <p class="admin-kicker">PROSES PENDAFTARAN</p>
                    <h2 id="status-title">Ringkasan status</h2>
                </div>
            </div>

            <div class="admin-status-grid">
                <?php foreach ($statusLabels as $status => $label): ?>
                    <div class="admin-status-card">
                        <span class="admin-status-label"><?= e($label) ?></span>
                        <strong><?= e($formatNumber($statusCounts[$status])) ?></strong>
                    </div>
                <?php endforeach; ?>
            </div>
        </section>

<?php admin_layout_end(); ?>