<?php

declare(strict_types=1);

require_once __DIR__ . '/../_bootstrap.php';
require_once __DIR__ . '/../../includes/panitia_layout.php';

require_permission('pendaftaran.review');

if (!in_array($_SERVER['REQUEST_METHOD'] ?? 'GET', ['GET', 'HEAD'], true)) {
    http_response_code(405);
    header('Allow: GET, HEAD');
    exit('Metode permintaan tidak diizinkan.');
}

$validStatuses = ['all', 'draft', 'submitted', 'revision', 'verified', 'accepted', 'rejected'];
$statusFilter = get_string('status', 'submitted');
if (!in_array($statusFilter, $validStatuses, true)) {
    $statusFilter = 'submitted';
}
$statusFilterValue = $statusFilter === 'all' ? null : $statusFilter;
$pageValue = filter_var(get_string('page', '1'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
$page = is_int($pageValue) ? $pageValue : 1;
$pageSize = 20;

$countStatement = $mysqli->prepare(
    'SELECT COUNT(*) AS total
     FROM pendaftaran
     WHERE (? IS NULL OR status = ?)'
);
$countStatement->bind_param('ss', $statusFilterValue, $statusFilterValue);
$countStatement->execute();
$totalRows = (int) $countStatement->get_result()->fetch_assoc()['total'];
$countStatement->close();
$totalPages = max(1, (int) ceil($totalRows / $pageSize));
$page = min($page, $totalPages);
$offset = ($page - 1) * $pageSize;

$statement = $mysqli->prepare(
    'SELECT p.id, p.nomor_pendaftaran, p.status, p.created_at, p.submitted_at,
            cs.nama_lengkap AS calon_siswa, cs.nisn,
            pa.nama_lengkap AS nama_pendaftar,
            g.nama AS gelombang, ta.nama AS tahun_ajaran, jp.nama AS jalur,
            (SELECT COUNT(*) FROM dokumen_pendaftaran d WHERE d.pendaftaran_id = p.id) AS jumlah_dokumen
     FROM pendaftaran p
     INNER JOIN calon_siswa cs ON cs.id = p.calon_siswa_id
     INNER JOIN pendaftar pa ON pa.id = p.pendaftar_id
     INNER JOIN gelombang g ON g.id = p.gelombang_id
     INNER JOIN tahun_ajaran ta ON ta.id = g.tahun_ajaran_id
     INNER JOIN jalur_pendaftaran jp ON jp.id = p.jalur_id
     WHERE (? IS NULL OR p.status = ?)
     ORDER BY CASE p.status
                  WHEN \'submitted\' THEN 1
                  WHEN \'revision\' THEN 2
                  WHEN \'verified\' THEN 3
                  WHEN \'draft\' THEN 4
                  ELSE 5
              END,
              COALESCE(p.submitted_at, p.created_at) ASC, p.id ASC
     LIMIT ? OFFSET ?'
);
$statement->bind_param(
    'ssii',
    $statusFilterValue,
    $statusFilterValue,
    $pageSize,
    $offset
);
$statement->execute();
$registrations = $statement->get_result()->fetch_all(MYSQLI_ASSOC);
$statement->close();

$statusLabels = [
    'all' => 'Semua status',
    'draft' => 'Draft',
    'submitted' => 'Menunggu verifikasi',
    'revision' => 'Perlu revisi',
    'verified' => 'Terverifikasi',
    'accepted' => 'Diterima',
    'rejected' => 'Ditolak',
];
$successMessage = get_flash('success');
$errorMessage = get_flash('error');
$baseUrl = rtrim(BASE_URL, '/');

panitia_layout_start('Verifikasi Pendaftaran', $panitia, 'verifikasi');
?>
        <section class="admin-section" aria-labelledby="verification-title">
            <div class="panitia-verification-content">
            <div class="admin-section-heading academic-section-heading">
                <div>
                    <p class="admin-kicker">TINJAUAN DAN KEPUTUSAN</p>
                    <h2 id="verification-title">Antrian verifikasi</h2>
                </div>
                <span class="admin-section-note"><?= e(number_format($totalRows, 0, ',', '.')) ?> pendaftaran</span>
            </div>

            <?php if ($successMessage !== null): ?>
                <div class="academic-alert is-success" role="status"><?= e($successMessage) ?></div>
            <?php endif; ?>
            <?php if ($errorMessage !== null): ?>
                <div class="academic-alert is-error" role="alert"><?= e($errorMessage) ?></div>
            <?php endif; ?>

            <form class="academic-form panitia-filter-form" method="get" action="<?= e($baseUrl . '/panitia/verifikasi/index.php') ?>">
                <div class="form-field">
                    <label for="status">Filter status</label>
                    <select class="academic-select" id="status" name="status">
                        <?php foreach ($validStatuses as $status): ?>
                            <option value="<?= e($status) ?>" <?= $statusFilter === $status ? 'selected' : '' ?>>
                                <?= e($statusLabels[$status]) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="academic-form-actions">
                    <button class="academic-button" type="submit">Tampilkan</button>
                </div>
            </form>

            <?php if ($registrations === []): ?>
                <div class="committee-empty-state" role="status">
                    <span class="committee-empty-icon" aria-hidden="true">▤</span>
                    <h3>Tidak ada pendaftaran pada status ini</h3>
                    <p>Pilih status lain atau periksa kembali setelah ada pendaftaran baru.</p>
                </div>
            <?php else: ?>
                <div class="committee-table-wrap">
                    <table class="committee-table panitia-registration-table">
                        <thead>
                            <tr>
                                <th scope="col">Nomor / tanggal</th>
                                <th scope="col">Calon siswa</th>
                                <th scope="col">Pendaftar</th>
                                <th scope="col">Tahun ajaran / gelombang</th>
                                <th scope="col">Jalur</th>
                                <th scope="col">Dokumen</th>
                                <th scope="col">Status</th>
                                <th scope="col">Aksi</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($registrations as $registration): ?>
                                <?php $status = (string) $registration['status']; ?>
                                <tr>
                                    <td>
                                        <strong class="panitia-primary-cell"><?= e($registration['nomor_pendaftaran']) ?></strong>
                                        <span class="panitia-secondary-cell"><?= e(date('d/m/Y H:i', strtotime($registration['created_at']))) ?></span>
                                    </td>
                                    <td>
                                        <strong class="panitia-primary-cell"><?= e($registration['calon_siswa']) ?></strong>
                                        <span class="panitia-secondary-cell">
                                            NISN: <?= $registration['nisn'] !== null && $registration['nisn'] !== ''
                                                ? e($registration['nisn'])
                                                : 'Belum diisi' ?>
                                        </span>
                                    </td>
                                    <td><?= e($registration['nama_pendaftar']) ?></td>
                                    <td>
                                        <?= e($registration['tahun_ajaran']) ?>
                                        <span class="panitia-secondary-cell"><?= e($registration['gelombang']) ?></span>
                                    </td>
                                    <td><?= e($registration['jalur']) ?></td>
                                    <td><?= e((string) $registration['jumlah_dokumen']) ?> file</td>
                                    <td>
                                        <span class="committee-status-pill <?= e(panitia_status_class($status)) ?>">
                                            <?= e(panitia_status_label($status)) ?>
                                        </span>
                                    </td>
                                    <td>
                                        <a class="academic-button is-secondary"
                                           href="<?= e($baseUrl . '/panitia/verifikasi/detail.php?id=' . (int) $registration['id']) ?>">
                                            Periksa
                                        </a>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>

            <?php if ($totalPages > 1): ?>
                <nav class="panitia-pagination" aria-label="Halaman antrian verifikasi">
                    <span>Halaman <?= e((string) $page) ?> dari <?= e((string) $totalPages) ?></span>
                    <div class="academic-actions">
                        <?php if ($page > 1): ?>
                            <a class="academic-button is-secondary"
                               href="<?= e($baseUrl . '/panitia/verifikasi/index.php?' . http_build_query([
                                   'status' => $statusFilter,
                                   'page' => $page - 1,
                               ])) ?>">Sebelumnya</a>
                        <?php endif; ?>
                        <?php if ($page < $totalPages): ?>
                            <a class="academic-button is-secondary"
                               href="<?= e($baseUrl . '/panitia/verifikasi/index.php?' . http_build_query([
                                   'status' => $statusFilter,
                                   'page' => $page + 1,
                               ])) ?>">Berikutnya</a>
                        <?php endif; ?>
                    </div>
                </nav>
            <?php endif; ?>
            </div>
        </section>
<?php
panitia_layout_end();
