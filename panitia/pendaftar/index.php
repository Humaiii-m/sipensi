<?php

declare(strict_types=1);

require_once __DIR__ . '/../_bootstrap.php';
require_once __DIR__ . '/../../includes/panitia_layout.php';

require_permission('pendaftaran.all.view');

if (!in_array($_SERVER['REQUEST_METHOD'] ?? 'GET', ['GET', 'HEAD'], true)) {
    http_response_code(405);
    header('Allow: GET, HEAD');
    exit('Metode permintaan tidak diizinkan.');
}

$statuses = ['draft', 'submitted', 'revision', 'verified', 'accepted', 'rejected'];
$search = get_string('q');
$statusFilter = get_string('status');
if (!in_array($statusFilter, $statuses, true)) {
    $statusFilter = '';
}

$waveFilter = panitia_validate_id(get_string('gelombang_id'));
$waveFilterValue = $waveFilter;
$statusFilterValue = $statusFilter === '' ? null : $statusFilter;
$searchValue = $search === '' ? null : $search;
$searchPattern = $search === '' ? null : '%' . $search . '%';
$pageValue = filter_var(get_string('page', '1'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
$page = is_int($pageValue) ? $pageValue : 1;
$pageSize = 20;

$wavesStatement = $mysqli->prepare(
    'SELECT g.id, g.nama, ta.nama AS tahun_ajaran
     FROM gelombang g
     INNER JOIN tahun_ajaran ta ON ta.id = g.tahun_ajaran_id
     ORDER BY ta.tanggal_mulai DESC, g.tanggal_buka DESC, g.id DESC'
);
$wavesStatement->execute();
$waves = $wavesStatement->get_result()->fetch_all(MYSQLI_ASSOC);
$wavesStatement->close();

$filterSql =
    ' WHERE (? IS NULL OR cs.nama_lengkap LIKE ? OR COALESCE(cs.nisn, \'\') LIKE ?)
        AND (? IS NULL OR p.status = ?)
        AND (? IS NULL OR p.gelombang_id = ?)';
$countStatement = $mysqli->prepare(
    'SELECT COUNT(*) AS total
     FROM pendaftaran p
     INNER JOIN calon_siswa cs ON cs.id = p.calon_siswa_id' . $filterSql
);
$countStatement->bind_param(
    'sssssii',
    $searchValue,
    $searchPattern,
    $searchPattern,
    $statusFilterValue,
    $statusFilterValue,
    $waveFilterValue,
    $waveFilterValue
);
$countStatement->execute();
$totalRows = (int) $countStatement->get_result()->fetch_assoc()['total'];
$countStatement->close();

$totalPages = max(1, (int) ceil($totalRows / $pageSize));
$page = min($page, $totalPages);
$offset = ($page - 1) * $pageSize;
$statement = $mysqli->prepare(
    'SELECT p.id, p.nomor_pendaftaran, p.created_at, p.status,
            cs.nama_lengkap AS calon_siswa, cs.nisn,
            pa.nama_lengkap AS nama_pendaftar, pa.no_hp AS telepon_pendaftar,
            ta.nama AS tahun_ajaran, g.nama AS gelombang, jp.nama AS jalur
     FROM pendaftaran p
     INNER JOIN calon_siswa cs ON cs.id = p.calon_siswa_id
     INNER JOIN pendaftar pa ON pa.id = p.pendaftar_id
     INNER JOIN gelombang g ON g.id = p.gelombang_id
     INNER JOIN tahun_ajaran ta ON ta.id = g.tahun_ajaran_id
     INNER JOIN jalur_pendaftaran jp ON jp.id = p.jalur_id' .
    $filterSql .
    ' ORDER BY p.created_at DESC, p.id DESC
      LIMIT ? OFFSET ?'
);
$statement->bind_param(
    'sssssiiii',
    $searchValue,
    $searchPattern,
    $searchPattern,
    $statusFilterValue,
    $statusFilterValue,
    $waveFilterValue,
    $waveFilterValue,
    $pageSize,
    $offset
);
$statement->execute();
$registrations = $statement->get_result()->fetch_all(MYSQLI_ASSOC);
$statement->close();

$statusLabels = [
    'draft' => 'Draft',
    'submitted' => 'Menunggu verifikasi',
    'revision' => 'Perlu revisi',
    'verified' => 'Terverifikasi',
    'accepted' => 'Diterima',
    'rejected' => 'Ditolak',
];
$baseUrl = rtrim(BASE_URL, '/');

panitia_layout_start('Data Pendaftar', $panitia, 'pendaftar');
?>
        <section class="admin-section" aria-labelledby="registrants-title">
            <div class="admin-section-heading academic-section-heading">
                <div>
                    <p class="admin-kicker">DATA PENDAFTARAN</p>
                    <h2 id="registrants-title">Daftar pendaftar</h2>
                </div>
                <span class="admin-section-note">
                    <?= e(number_format($totalRows, 0, ',', '.')) ?> data
                </span>
            </div>

            <form class="academic-form panitia-filter-form" method="get" action="<?= e($baseUrl . '/panitia/pendaftar/index.php') ?>">
                <div class="academic-form-grid panitia-list-filters">
                    <div class="form-field">
                        <label for="q">Cari nama calon siswa atau NISN</label>
                        <input id="q" name="q" type="search" value="<?= e($search) ?>"
                               placeholder="Masukkan nama atau NISN">
                    </div>
                    <div class="form-field">
                        <label for="status">Status</label>
                        <select class="academic-select" id="status" name="status">
                            <option value="">Semua status</option>
                            <?php foreach ($statuses as $status): ?>
                                <option value="<?= e($status) ?>" <?= $statusFilter === $status ? 'selected' : '' ?>>
                                    <?= e($statusLabels[$status]) ?>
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
                    <a class="academic-button is-secondary" href="<?= e($baseUrl . '/panitia/pendaftar/index.php') ?>">Reset</a>
                </div>
            </form>

            <div class="committee-table-wrap">
                <table class="committee-table panitia-registration-table">
                    <thead>
                        <tr>
                            <th scope="col">Calon siswa / NISN</th>
                            <th scope="col">Orang tua/wali</th>
                            <th scope="col">Tahun ajaran</th>
                            <th scope="col">Gelombang</th>
                            <th scope="col">Jalur</th>
                            <th scope="col">Tanggal daftar</th>
                            <th scope="col">Status</th>
                            <th scope="col">Detail</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if ($registrations === []): ?>
                            <tr><td colspan="8" class="academic-empty">Tidak ada pendaftaran yang cocok dengan filter.</td></tr>
                        <?php else: ?>
                            <?php foreach ($registrations as $registration): ?>
                                <?php $status = (string) $registration['status']; ?>
                                <tr>
                                    <td>
                                        <strong class="panitia-primary-cell"><?= e($registration['calon_siswa']) ?></strong>
                                        <span class="panitia-secondary-cell">
                                            NISN: <?= $registration['nisn'] !== null && $registration['nisn'] !== ''
                                                ? e($registration['nisn'])
                                                : 'Belum diisi' ?>
                                        </span>
                                        <span class="panitia-secondary-cell"><?= e($registration['nomor_pendaftaran']) ?></span>
                                    </td>
                                    <td>
                                        <?= e($registration['nama_pendaftar']) ?>
                                        <span class="panitia-secondary-cell"><?= e($registration['telepon_pendaftar']) ?></span>
                                    </td>
                                    <td><?= e($registration['tahun_ajaran']) ?></td>
                                    <td><?= e($registration['gelombang']) ?></td>
                                    <td><?= e($registration['jalur']) ?></td>
                                    <td><?= e(date('d/m/Y H:i', strtotime($registration['created_at']))) ?></td>
                                    <td>
                                        <span class="committee-status-pill <?= e(panitia_status_class($status)) ?>">
                                            <?= e(panitia_status_label($status)) ?>
                                        </span>
                                    </td>
                                    <td>
                                        <a class="academic-button is-secondary"
                                           href="<?= e($baseUrl . '/panitia/verifikasi/detail.php?id=' . (int) $registration['id']) ?>">
                                            Detail
                                        </a>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>

            <?php if ($totalPages > 1): ?>
                <nav class="panitia-pagination" aria-label="Halaman daftar pendaftar">
                    <span>Halaman <?= e((string) $page) ?> dari <?= e((string) $totalPages) ?></span>
                    <div class="academic-actions">
                        <?php if ($page > 1): ?>
                            <a class="academic-button is-secondary"
                               href="<?= e($baseUrl . '/panitia/pendaftar/index.php?' . http_build_query([
                                   'q' => $search,
                                   'status' => $statusFilter,
                                   'gelombang_id' => $waveFilter ?? '',
                                   'page' => $page - 1,
                               ])) ?>">Sebelumnya</a>
                        <?php endif; ?>
                        <?php if ($page < $totalPages): ?>
                            <a class="academic-button is-secondary"
                               href="<?= e($baseUrl . '/panitia/pendaftar/index.php?' . http_build_query([
                                   'q' => $search,
                                   'status' => $statusFilter,
                                   'gelombang_id' => $waveFilter ?? '',
                                   'page' => $page + 1,
                               ])) ?>">Berikutnya</a>
                        <?php endif; ?>
                    </div>
                </nav>
            <?php endif; ?>
        </section>
<?php
panitia_layout_end();
