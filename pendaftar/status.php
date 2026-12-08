<?php

declare(strict_types=1);

require_once __DIR__ . '/pendaftaran/_bootstrap.php';
require_once __DIR__ . '/../includes/pendaftar_layout.php';

if (!in_array($_SERVER['REQUEST_METHOD'] ?? 'GET', ['GET', 'HEAD'], true)) {
    http_response_code(405);
    header('Allow: GET, HEAD');
    exit('Metode permintaan tidak diizinkan.');
}

$registrationsStatement = $mysqli->prepare(
    'SELECT p.id, p.nomor_pendaftaran, p.status, p.catatan_panitia,
            p.submitted_at, p.verified_at, p.decided_at, p.created_at,
            cs.nama_lengkap AS calon_siswa,
            ta.nama AS tahun_ajaran, g.nama AS gelombang, jp.nama AS jalur
     FROM pendaftaran p
     INNER JOIN calon_siswa cs ON cs.id = p.calon_siswa_id
     INNER JOIN gelombang g ON g.id = p.gelombang_id
     INNER JOIN tahun_ajaran ta ON ta.id = g.tahun_ajaran_id
     INNER JOIN jalur_pendaftaran jp ON jp.id = p.jalur_id
     WHERE p.pendaftar_id = ?
       AND cs.pendaftar_id = ?
     ORDER BY p.created_at DESC, p.id DESC'
);
$registrationsStatement->bind_param('ii', $pendaftarId, $pendaftarId);
$registrationsStatement->execute();
$registrations = $registrationsStatement->get_result()->fetch_all(MYSQLI_ASSOC);
$registrationsStatement->close();

$historyStatement = $mysqli->prepare(
    'SELECT rs.pendaftaran_id, rs.status_sebelumnya, rs.status_baru,
            rs.catatan, rs.created_at, u.name AS actor_name
     FROM riwayat_status rs
     INNER JOIN pendaftaran p ON p.id = rs.pendaftaran_id
     INNER JOIN calon_siswa cs ON cs.id = p.calon_siswa_id
     LEFT JOIN users u ON u.id = rs.actor_user_id
     WHERE p.pendaftar_id = ?
       AND cs.pendaftar_id = ?
     ORDER BY rs.created_at ASC, rs.id ASC'
);
$historyStatement->bind_param('ii', $pendaftarId, $pendaftarId);
$historyStatement->execute();
$historyRows = $historyStatement->get_result()->fetch_all(MYSQLI_ASSOC);
$historyStatement->close();

$historyByRegistration = [];
foreach ($historyRows as $historyRow) {
    $historyByRegistration[(int) $historyRow['pendaftaran_id']][] = $historyRow;
}

$documentsStatement = $mysqli->prepare(
    'SELECT d.pendaftaran_id, d.status_verifikasi, d.catatan_verifikasi,
            d.uploaded_at, jd.nama AS jenis_dokumen
     FROM dokumen_pendaftaran d
     INNER JOIN pendaftaran p ON p.id = d.pendaftaran_id
     INNER JOIN calon_siswa cs ON cs.id = p.calon_siswa_id
     INNER JOIN jenis_dokumen jd ON jd.id = d.jenis_dokumen_id
     WHERE p.pendaftar_id = ?
       AND cs.pendaftar_id = ?
     ORDER BY d.uploaded_at DESC, jd.nama ASC'
);
$documentsStatement->bind_param('ii', $pendaftarId, $pendaftarId);
$documentsStatement->execute();
$documentRows = $documentsStatement->get_result()->fetch_all(MYSQLI_ASSOC);
$documentsStatement->close();
$documentsByRegistration = [];
foreach ($documentRows as $documentRow) {
    $documentsByRegistration[(int) $documentRow['pendaftaran_id']][] = $documentRow;
}

$statusLabels = [
    'draft' => 'Belum dikirim',
    'submitted' => 'Menunggu verifikasi',
    'revision' => 'Perlu perbaikan',
    'verified' => 'Berkas terverifikasi',
    'accepted' => 'Diterima',
    'rejected' => 'Tidak diterima',
];
$statusClasses = [
    'draft' => 'is-draft',
    'submitted' => 'is-pending',
    'revision' => 'is-revision',
    'verified' => 'is-verified',
    'accepted' => 'is-accepted',
    'rejected' => 'is-rejected',
];
$documentStatusLabels = [
    'pending' => 'Menunggu verifikasi',
    'valid' => 'Valid',
    'invalid' => 'Perlu perbaikan',
];
$successMessage = get_flash('success');
$errorMessage = get_flash('error');
$baseUrl = rtrim(BASE_URL, '/');

pendaftar_layout_start('Status Pendaftaran', $registrantProfile, 'status');
?>
        <section class="admin-section" aria-labelledby="registration-status-title">
            <div class="admin-section-heading academic-section-heading">
                <div>
                    <p class="admin-kicker">PROSES SELEKSI</p>
                    <h2 id="registration-status-title">Status pendaftaran</h2>
                </div>
                <a class="academic-button is-secondary"
                   href="<?= e($baseUrl . '/pendaftar/pendaftaran/index.php') ?>">
                    Daftar Pendaftaran
                </a>
            </div>

            <?php if ($successMessage !== null): ?>
                <div class="academic-alert is-success" role="status"><?= e($successMessage) ?></div>
            <?php endif; ?>
            <?php if ($errorMessage !== null): ?>
                <div class="academic-alert is-error" role="alert"><?= e($errorMessage) ?></div>
            <?php endif; ?>

            <?php if ($registrations === []): ?>
                <div class="committee-empty-state registrant-empty-state" role="status">
                    <span class="committee-empty-icon" aria-hidden="true">◷</span>
                    <h3>Belum ada status pendaftaran</h3>
                    <p>Status dan riwayat akan tampil setelah Anda membuat pendaftaran.</p>
                    <a class="academic-button" href="<?= e($baseUrl . '/pendaftar/pendaftaran/create.php') ?>">
                        Buat Pendaftaran
                    </a>
                </div>
            <?php else: ?>
                <div class="registrant-status-list">
                    <?php foreach ($registrations as $registration): ?>
                        <?php
                        $registrationId = (int) $registration['id'];
                        $status = (string) $registration['status'];
                        $registrationHistory = $historyByRegistration[$registrationId] ?? [];
                        $registrationDocuments = $documentsByRegistration[$registrationId] ?? [];
                        ?>
                        <article class="registrant-status-card">
                            <div class="registrant-child-heading">
                                <div>
                                    <p class="admin-kicker"><?= e($registration['nomor_pendaftaran']) ?></p>
                                    <h3><?= e($registration['calon_siswa']) ?></h3>
                                </div>
                                <span class="committee-status-pill <?= e($statusClasses[$status] ?? 'is-neutral') ?>">
                                    <?= e($statusLabels[$status] ?? 'Status tidak diketahui') ?>
                                </span>
                            </div>

                            <dl class="registrant-biodata-details registrant-status-details">
                                <div><dt>Tahun ajaran</dt><dd><?= e($registration['tahun_ajaran']) ?></dd></div>
                                <div><dt>Gelombang</dt><dd><?= e($registration['gelombang']) ?></dd></div>
                                <div><dt>Jalur</dt><dd><?= e($registration['jalur']) ?></dd></div>
                                <div><dt>Status terkini</dt><dd><?= e($statusLabels[$status] ?? 'Status tidak diketahui') ?></dd></div>
                                <div>
                                    <dt>Tanggal pengiriman</dt>
                                    <dd><?= $registration['submitted_at'] !== null
                                        ? e(date('d/m/Y H:i', strtotime($registration['submitted_at'])))
                                        : 'Belum dikirim' ?></dd>
                                </div>
                                <?php if ($registration['verified_at'] !== null): ?>
                                    <div>
                                        <dt>Tanggal verifikasi</dt>
                                        <dd><?= e(date('d/m/Y H:i', strtotime($registration['verified_at']))) ?></dd>
                                    </div>
                                <?php endif; ?>
                                <?php if ($registration['decided_at'] !== null): ?>
                                    <div>
                                        <dt>Tanggal keputusan</dt>
                                        <dd><?= e(date('d/m/Y H:i', strtotime($registration['decided_at']))) ?></dd>
                                    </div>
                                <?php endif; ?>
                            </dl>

                            <?php if ($registration['catatan_panitia'] !== null && $registration['catatan_panitia'] !== ''): ?>
                                <div class="academic-alert registrant-status-note" role="status">
                                    <strong>Catatan panitia:</strong><br>
                                    <?= e($registration['catatan_panitia']) ?>
                                </div>
                            <?php endif; ?>

                            <?php if ($registrationDocuments !== []): ?>
                                <h4 class="registrant-detail-heading">Status dokumen dan catatan panitia</h4>
                                <ul class="registrant-status-documents">
                                    <?php foreach ($registrationDocuments as $document): ?>
                                        <li>
                                            <div>
                                                <strong><?= e($document['jenis_dokumen']) ?></strong>
                                                <span>
                                                    <?= e($documentStatusLabels[$document['status_verifikasi']] ?? 'Status tidak diketahui') ?>
                                                    · Diunggah <?= e(date('d/m/Y H:i', strtotime($document['uploaded_at']))) ?>
                                                </span>
                                            </div>
                                            <?php if ($document['catatan_verifikasi'] !== null && $document['catatan_verifikasi'] !== ''): ?>
                                                <p><?= e($document['catatan_verifikasi']) ?></p>
                                            <?php endif; ?>
                                        </li>
                                    <?php endforeach; ?>
                                </ul>
                            <?php endif; ?>

                            <h4 class="registrant-detail-heading">Riwayat perubahan status</h4>
                            <?php if ($registrationHistory === []): ?>
                                <p class="registrant-history-empty">Belum ada riwayat status.</p>
                            <?php else: ?>
                                <ol class="registrant-status-history">
                                    <?php foreach ($registrationHistory as $history): ?>
                                        <?php
                                        $newStatus = (string) $history['status_baru'];
                                        $previousStatus = $history['status_sebelumnya'];
                                        ?>
                                        <li>
                                            <div>
                                                <strong>
                                                    <?= $previousStatus !== null
                                                        ? e($statusLabels[$previousStatus] ?? 'Status tidak diketahui') . ' → '
                                                        : '' ?>
                                                    <?= e($statusLabels[$newStatus] ?? 'Status tidak diketahui') ?>
                                                </strong>
                                                <span>
                                                    <?= e(date('d/m/Y H:i', strtotime($history['created_at']))) ?>
                                                    · <?= e($history['actor_name'] ?? 'Aktor tidak tersedia') ?>
                                                </span>
                                            </div>
                                            <?php if ($history['catatan'] !== null && $history['catatan'] !== ''): ?>
                                                <p><?= e($history['catatan']) ?></p>
                                            <?php endif; ?>
                                        </li>
                                    <?php endforeach; ?>
                                </ol>
                            <?php endif; ?>

                            <div class="academic-form-actions">
                                <a class="academic-button is-secondary"
                                   href="<?= e($baseUrl . '/pendaftar/pendaftaran/detail.php?id=' . $registrationId) ?>">
                                    Detail Pendaftaran
                                </a>
                                <a class="academic-button"
                                   href="<?= e($baseUrl . '/pendaftar/dokumen/index.php?pendaftaran_id=' . $registrationId) ?>">
                                    Dokumen Persyaratan
                                </a>
                            </div>
                        </article>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </section>
<?php
pendaftar_layout_end();