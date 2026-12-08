<?php

declare(strict_types=1);

require_once __DIR__ . '/../_bootstrap.php';
require_once __DIR__ . '/../../includes/panitia_layout.php';

require_permission('report.view');

if (!in_array($_SERVER['REQUEST_METHOD'] ?? 'GET', ['GET', 'HEAD'], true)) {
    http_response_code(405);
    header('Allow: GET, HEAD');
    exit('Metode permintaan tidak diizinkan.');
}

$yearFilter = panitia_validate_id(get_string('tahun_ajaran_id'));
$waveFilter = panitia_validate_id(get_string('gelombang_id'));
$printMode = get_string('print') === '1';
$yearFilterValue = $yearFilter;
$waveFilterValue = $waveFilter;
$pageValue = filter_var(get_string('page', '1'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
$page = is_int($pageValue) ? $pageValue : 1;
$whereSql = ' WHERE (? IS NULL OR g.tahun_ajaran_id = ?)
                AND (? IS NULL OR p.gelombang_id = ?)';

$yearsStatement = $mysqli->prepare(
    'SELECT id, nama FROM tahun_ajaran ORDER BY tanggal_mulai DESC, id DESC'
);
$yearsStatement->execute();
$years = $yearsStatement->get_result()->fetch_all(MYSQLI_ASSOC);
$yearsStatement->close();

$wavesStatement = $mysqli->prepare(
    'SELECT g.id, g.nama, ta.nama AS tahun_ajaran, g.tahun_ajaran_id
     FROM gelombang g
     INNER JOIN tahun_ajaran ta ON ta.id = g.tahun_ajaran_id
     ORDER BY ta.tanggal_mulai DESC, g.tanggal_buka DESC, g.id DESC'
);
$wavesStatement->execute();
$waves = $wavesStatement->get_result()->fetch_all(MYSQLI_ASSOC);
$wavesStatement->close();

$countStatement = $mysqli->prepare(
    'SELECT COUNT(*) AS total
     FROM pendaftaran p
     INNER JOIN gelombang g ON g.id = p.gelombang_id' . $whereSql
);
$countStatement->bind_param(
    'iiii',
    $yearFilterValue,
    $yearFilterValue,
    $waveFilterValue,
    $waveFilterValue
);
$countStatement->execute();
$totalRows = (int) $countStatement->get_result()->fetch_assoc()['total'];
$countStatement->close();
$pageSize = $printMode ? max(1, $totalRows) : 50;
if ($printMode) {
    $page = 1;
}

$statusStatement = $mysqli->prepare(
    'SELECT p.status, COUNT(*) AS total
     FROM pendaftaran p
     INNER JOIN gelombang g ON g.id = p.gelombang_id' . $whereSql . '
     GROUP BY p.status'
);
$statusStatement->bind_param(
    'iiii',
    $yearFilterValue,
    $yearFilterValue,
    $waveFilterValue,
    $waveFilterValue
);
$statusStatement->execute();
$statusRows = $statusStatement->get_result()->fetch_all(MYSQLI_ASSOC);
$statusStatement->close();
$statusCounts = array_fill_keys(['draft', 'submitted', 'revision', 'verified', 'accepted', 'rejected'], 0);
foreach ($statusRows as $statusRow) {
    if (array_key_exists($statusRow['status'], $statusCounts)) {
        $statusCounts[$statusRow['status']] = (int) $statusRow['total'];
    }
}

$waveSummaryStatement = $mysqli->prepare(
    'SELECT g.id, g.nama AS gelombang, ta.nama AS tahun_ajaran, COUNT(p.id) AS total
     FROM pendaftaran p
     INNER JOIN gelombang g ON g.id = p.gelombang_id
     INNER JOIN tahun_ajaran ta ON ta.id = g.tahun_ajaran_id' . $whereSql . '
     GROUP BY g.id, g.nama, ta.nama
     ORDER BY ta.nama DESC, g.nama ASC'
);
$waveSummaryStatement->bind_param(
    'iiii',
    $yearFilterValue,
    $yearFilterValue,
    $waveFilterValue,
    $waveFilterValue
);
$waveSummaryStatement->execute();
$waveSummary = $waveSummaryStatement->get_result()->fetch_all(MYSQLI_ASSOC);
$waveSummaryStatement->close();

$pathSummaryStatement = $mysqli->prepare(
    'SELECT jp.id, jp.nama AS jalur, COUNT(p.id) AS total
     FROM pendaftaran p
     INNER JOIN gelombang g ON g.id = p.gelombang_id
     INNER JOIN jalur_pendaftaran jp ON jp.id = p.jalur_id' . $whereSql . '
     GROUP BY jp.id, jp.nama
     ORDER BY jp.nama ASC'
);
$pathSummaryStatement->bind_param(
    'iiii',
    $yearFilterValue,
    $yearFilterValue,
    $waveFilterValue,
    $waveFilterValue
);
$pathSummaryStatement->execute();
$pathSummary = $pathSummaryStatement->get_result()->fetch_all(MYSQLI_ASSOC);
$pathSummaryStatement->close();

$totalPages = max(1, (int) ceil($totalRows / $pageSize));
$page = min($page, $totalPages);
$offset = ($page - 1) * $pageSize;
$registrationsStatement = $mysqli->prepare(
    'SELECT p.id, p.nomor_pendaftaran, p.created_at, p.status,
            cs.nama_lengkap AS calon_siswa, cs.nisn,
            pa.nama_lengkap AS nama_pendaftar,
            ta.nama AS tahun_ajaran, g.nama AS gelombang, jp.nama AS jalur
     FROM pendaftaran p
     INNER JOIN calon_siswa cs ON cs.id = p.calon_siswa_id
     INNER JOIN pendaftar pa ON pa.id = p.pendaftar_id
     INNER JOIN gelombang g ON g.id = p.gelombang_id
     INNER JOIN tahun_ajaran ta ON ta.id = g.tahun_ajaran_id
     INNER JOIN jalur_pendaftaran jp ON jp.id = p.jalur_id' .
    $whereSql .
    ' ORDER BY p.created_at DESC, p.id DESC
      LIMIT ? OFFSET ?'
);
$registrationsStatement->bind_param(
    'iiiiii',
    $yearFilterValue,
    $yearFilterValue,
    $waveFilterValue,
    $waveFilterValue,
    $pageSize,
    $offset
);
$registrationsStatement->execute();
$registrations = $registrationsStatement->get_result()->fetch_all(MYSQLI_ASSOC);
$registrationsStatement->close();

$statusLabels = [
    'draft' => 'Draft',
    'submitted' => 'Menunggu verifikasi',
    'revision' => 'Perlu revisi',
    'verified' => 'Terverifikasi',
    'accepted' => 'Diterima',
    'rejected' => 'Ditolak',
];
$baseUrl = rtrim(BASE_URL, '/');
$reportUrl = $baseUrl . '/panitia/laporan/index.php';

panitia_layout_start('Laporan Pendaftaran', $panitia, 'laporan');
?>
        <section class="admin-section panitia-report" aria-labelledby="report-title">
            <div class="admin-section-heading academic-section-heading panitia-report-heading">
                <div>
                    <p class="admin-kicker">REKAPITULASI PPDB</p>
                    <h2 id="report-title">Laporan pendaftaran</h2>
                </div>
                <form method="get" action="<?= e($reportUrl) ?>" target="_blank" class="panitia-no-print">
                    <input type="hidden" name="tahun_ajaran_id" value="<?= e((string) ($yearFilter ?? '')) ?>">
                    <input type="hidden" name="gelombang_id" value="<?= e((string) ($waveFilter ?? '')) ?>">
                    <input type="hidden" name="print" value="1">
                    <button class="academic-button is-secondary" type="submit">Cetak Laporan</button>
                </form>
            </div>

            <form class="academic-form panitia-filter-form panitia-no-print" method="get" action="<?= e($reportUrl) ?>">
                <div class="academic-form-grid panitia-report-filters">
                    <div class="form-field">
                        <label for="tahun_ajaran_id">Tahun ajaran</label>
                        <select class="academic-select" id="tahun_ajaran_id" name="tahun_ajaran_id">
                            <option value="">Semua tahun ajaran</option>
                            <?php foreach ($years as $year): ?>
                                <option value="<?= e((string) $year['id']) ?>"
                                    <?= $yearFilter === (int) $year['id'] ? 'selected' : '' ?>>
                                    <?= e($year['nama']) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="form-field">
                        <label for="gelombang_id">Gelombang</label>
                        <select class="academic-select" id="gelombang_id" name="gelombang_id">
                            <option value="">Semua gelombang</option>
                            <?php foreach ($waves as $wave): ?>
                                <option value="<?= e((string) $wave['id']) ?>"
                                    <?= $waveFilter === (int) $wave['id'] ? 'selected' : '' ?>>
                                    <?= e($wave['nama']) ?> — <?= e($wave['tahun_ajaran']) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>
                <div class="academic-form-actions">
                    <button class="academic-button" type="submit">Terapkan Filter</button>
                    <a class="academic-button is-secondary" href="<?= e($reportUrl) ?>">Reset</a>
                </div>
            </form>

            <p class="panitia-report-caption">
                <?= $yearFilter !== null
                    ? 'Tahun ajaran: ' . e((string) (array_values(array_filter(
                        $years,
                        static fn (array $year): bool => (int) $year['id'] === $yearFilter
                    ))[0]['nama'] ?? 'ID ' . $yearFilter))
                    : 'Semua tahun ajaran' ?>
                ·
                <?= $waveFilter !== null
                    ? 'Gelombang: ' . e((string) (array_values(array_filter(
                        $waves,
                        static fn (array $wave): bool => (int) $wave['id'] === $waveFilter
                    ))[0]['nama'] ?? 'ID ' . $waveFilter))
                    : 'Semua gelombang' ?>
                · Dicetak <?= e(date('d/m/Y H:i')) ?>
            </p>

            <div class="committee-stat-grid panitia-report-stat-grid">
                <article class="admin-stat-card">
                    <div class="admin-stat-copy">
                        <span>Total pendaftaran</span>
                        <strong><?= e(number_format($totalRows, 0, ',', '.')) ?></strong>
                    </div>
                    <span class="admin-stat-icon is-blue" aria-hidden="true">▤</span>
                </article>
                <?php foreach ($statusLabels as $status => $label): ?>
                    <article class="admin-stat-card">
                        <div class="admin-stat-copy">
                            <span><?= e($label) ?></span>
                            <strong><?= e(number_format($statusCounts[$status], 0, ',', '.')) ?></strong>
                        </div>
                        <span class="committee-status-pill <?= e(panitia_status_class($status)) ?>">
                            <?= e($statusLabels[$status]) ?>
                        </span>
                    </article>
                <?php endforeach; ?>
            </div>

            <div class="panitia-report-summary-grid">
                <article class="academic-panel panitia-summary-panel">
                    <h3 class="panitia-detail-heading">Rekap berdasarkan gelombang</h3>
                    <div class="committee-table-wrap">
                        <table class="committee-table panitia-summary-table">
                            <thead><tr><th scope="col">Tahun ajaran</th><th scope="col">Gelombang</th><th scope="col">Jumlah</th></tr></thead>
                            <tbody>
                                <?php if ($waveSummary === []): ?>
                                    <tr><td class="academic-empty" colspan="3">Belum ada data pendaftaran.</td></tr>
                                <?php else: ?>
                                    <?php foreach ($waveSummary as $row): ?>
                                        <tr>
                                            <td><?= e($row['tahun_ajaran']) ?></td>
                                            <td><?= e($row['gelombang']) ?></td>
                                            <td><?= e(number_format((int) $row['total'], 0, ',', '.')) ?></td>
                                        </tr>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </article>

                <article class="academic-panel panitia-summary-panel">
                    <h3 class="panitia-detail-heading">Rekap berdasarkan jalur</h3>
                    <div class="committee-table-wrap">
                        <table class="committee-table panitia-summary-table">
                            <thead><tr><th scope="col">Jalur</th><th scope="col">Jumlah</th></tr></thead>
                            <tbody>
                                <?php if ($pathSummary === []): ?>
                                    <tr><td class="academic-empty" colspan="2">Belum ada data pendaftaran.</td></tr>
                                <?php else: ?>
                                    <?php foreach ($pathSummary as $row): ?>
                                        <tr>
                                            <td><?= e($row['jalur']) ?></td>
                                            <td><?= e(number_format((int) $row['total'], 0, ',', '.')) ?></td>
                                        </tr>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </article>
            </div>

            <article class="panitia-report-data">
                <div class="admin-section-heading academic-section-heading">
                    <div>
                        <h3>Data pendaftaran</h3>
                        <p class="admin-section-note">
                            <?= e(number_format($totalRows, 0, ',', '.')) ?> data sesuai filter
                        </p>
                    </div>
                </div>
                <div class="committee-table-wrap">
                    <table class="committee-table panitia-registration-table">
                        <thead>
                            <tr>
                                <th scope="col">Nomor pendaftaran</th>
                                <th scope="col">Calon siswa / NISN</th>
                                <th scope="col">Orang tua/wali</th>
                                <th scope="col">Tahun ajaran</th>
                                <th scope="col">Gelombang</th>
                                <th scope="col">Jalur</th>
                                <th scope="col">Tanggal daftar</th>
                                <th scope="col">Status</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if ($registrations === []): ?>
                                <tr><td colspan="8" class="academic-empty">Tidak ada data untuk filter ini.</td></tr>
                            <?php else: ?>
                                <?php foreach ($registrations as $registration): ?>
                                    <tr>
                                        <td><?= e($registration['nomor_pendaftaran']) ?></td>
                                        <td>
                                            <?= e($registration['calon_siswa']) ?>
                                            <span class="panitia-secondary-cell">
                                                <?= $registration['nisn'] !== null && $registration['nisn'] !== ''
                                                    ? 'NISN: ' . e($registration['nisn'])
                                                    : 'NISN belum diisi' ?>
                                            </span>
                                        </td>
                                        <td><?= e($registration['nama_pendaftar']) ?></td>
                                        <td><?= e($registration['tahun_ajaran']) ?></td>
                                        <td><?= e($registration['gelombang']) ?></td>
                                        <td><?= e($registration['jalur']) ?></td>
                                        <td><?= e(date('d/m/Y H:i', strtotime($registration['created_at']))) ?></td>
                                        <td>
                                            <span class="committee-status-pill <?= e(panitia_status_class($registration['status'])) ?>">
                                                <?= e(panitia_status_label($registration['status'])) ?>
                                            </span>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
                <?php if (!$printMode && $totalPages > 1): ?>
                    <nav class="panitia-pagination panitia-no-print" aria-label="Halaman data laporan">
                        <span>Halaman <?= e((string) $page) ?> dari <?= e((string) $totalPages) ?> (50 data per halaman)</span>
                        <div class="academic-actions">
                            <?php if ($page > 1): ?>
                                <a class="academic-button is-secondary"
                                   href="<?= e($reportUrl . '?' . http_build_query([
                                       'tahun_ajaran_id' => $yearFilter ?? '',
                                       'gelombang_id' => $waveFilter ?? '',
                                       'page' => $page - 1,
                                   ])) ?>">Sebelumnya</a>
                            <?php endif; ?>
                            <?php if ($page < $totalPages): ?>
                                <a class="academic-button is-secondary"
                                   href="<?= e($reportUrl . '?' . http_build_query([
                                       'tahun_ajaran_id' => $yearFilter ?? '',
                                       'gelombang_id' => $waveFilter ?? '',
                                       'page' => $page + 1,
                                   ])) ?>">Berikutnya</a>
                            <?php endif; ?>
                        </div>
                    </nav>
                <?php endif; ?>
            </article>
        </section>
<?php
if ($printMode): ?>
<script>
    window.addEventListener('load', function () {
        window.print();
    });
</script>
<?php
endif;
panitia_layout_end();
