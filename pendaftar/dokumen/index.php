<?php

declare(strict_types=1);

require_once __DIR__ . '/_bootstrap.php';
require_once __DIR__ . '/../../includes/pendaftar_layout.php';

if (!in_array($_SERVER['REQUEST_METHOD'] ?? 'GET', ['GET', 'HEAD'], true)) {
    http_response_code(405);
    header('Allow: GET, HEAD');
    exit('Metode permintaan tidak diizinkan.');
}

$registrationFilterValue = get_string('pendaftaran_id');
$registrationFilter = $registrationFilterValue === ''
    ? null
    : pendaftaran_validate_id($registrationFilterValue);
if ($registrationFilterValue !== '' && $registrationFilter === null) {
    set_flash('error', 'ID pendaftaran tidak valid.');
    redirect('pendaftar/dokumen/index.php');
}

$registrationStatement = $mysqli->prepare(
    'SELECT p.id, p.nomor_pendaftaran, p.status, p.submitted_at,
            cs.nama_lengkap AS calon_siswa,
            ta.nama AS tahun_ajaran, g.nama AS gelombang, jp.nama AS jalur
     FROM pendaftaran p
     INNER JOIN calon_siswa cs ON cs.id = p.calon_siswa_id
     INNER JOIN gelombang g ON g.id = p.gelombang_id
     INNER JOIN tahun_ajaran ta ON ta.id = g.tahun_ajaran_id
     INNER JOIN jalur_pendaftaran jp ON jp.id = p.jalur_id
     WHERE p.pendaftar_id = ?
       AND cs.pendaftar_id = ?
       AND (? IS NULL OR p.id = ?)
     ORDER BY p.created_at DESC, p.id DESC'
);
$registrationStatement->bind_param(
    'iiii',
    $pendaftarId,
    $pendaftarId,
    $registrationFilter,
    $registrationFilter
);
$registrationStatement->execute();
$registrations = $registrationStatement->get_result()->fetch_all(MYSQLI_ASSOC);
$registrationStatement->close();

$typesStatement = $mysqli->prepare(
    'SELECT id, nama, deskripsi, wajib, format_diizinkan, ukuran_maks_mb, is_active
     FROM jenis_dokumen
     ORDER BY wajib DESC, nama ASC, id ASC'
);
$typesStatement->execute();
$documentTypes = $typesStatement->get_result()->fetch_all(MYSQLI_ASSOC);
$typesStatement->close();

$documentsStatement = $mysqli->prepare(
    'SELECT d.id, d.pendaftaran_id, d.jenis_dokumen_id, d.file_path,
            d.nama_file_asli, d.mime_type, d.ukuran_file, d.status_verifikasi,
            d.catatan_verifikasi, d.uploaded_at, jd.nama AS jenis_dokumen
     FROM dokumen_pendaftaran d
     INNER JOIN pendaftaran p ON p.id = d.pendaftaran_id
     INNER JOIN calon_siswa cs ON cs.id = p.calon_siswa_id
     INNER JOIN jenis_dokumen jd ON jd.id = d.jenis_dokumen_id
     WHERE p.pendaftar_id = ?
       AND cs.pendaftar_id = ?
       AND (? IS NULL OR p.id = ?)
     ORDER BY d.uploaded_at DESC, d.id DESC'
);
$documentsStatement->bind_param(
    'iiii',
    $pendaftarId,
    $pendaftarId,
    $registrationFilter,
    $registrationFilter
);
$documentsStatement->execute();
$documents = $documentsStatement->get_result()->fetch_all(MYSQLI_ASSOC);
$documentsStatement->close();

$documentsByRegistration = [];
foreach ($documents as $document) {
    $registrationId = (int) $document['pendaftaran_id'];
    $typeId = (int) $document['jenis_dokumen_id'];
    $documentsByRegistration[$registrationId][$typeId] = $document;
}

$successMessage = get_flash('success');
$errorMessage = get_flash('error');
$baseUrl = rtrim(BASE_URL, '/');

pendaftar_layout_start('Dokumen Persyaratan', $registrantProfile, 'documents');
?>
        <section class="admin-section" aria-labelledby="documents-title">
            <div class="admin-section-heading academic-section-heading">
                <div>
                    <p class="admin-kicker">BERKAS PENDAFTARAN</p>
                    <h2 id="documents-title">Dokumen persyaratan</h2>
                </div>
                <a class="academic-button" href="<?= e($baseUrl . '/pendaftar/dokumen/create.php') ?>">
                    Unggah Dokumen
                </a>
            </div>

            <?php if ($successMessage !== null): ?>
                <div class="academic-alert is-success" role="status"><?= e($successMessage) ?></div>
            <?php endif; ?>
            <?php if ($errorMessage !== null): ?>
                <div class="academic-alert is-error" role="alert"><?= e($errorMessage) ?></div>
            <?php endif; ?>

            <?php if ($registrations === [] && $registrationFilter !== null): ?>
                <div class="committee-empty-state registrant-empty-state" role="status">
                    <span class="committee-empty-icon" aria-hidden="true">▤</span>
                    <h3>Pendaftaran tidak ditemukan</h3>
                    <p>Pendaftaran tersebut tidak tersedia pada akun Anda.</p>
                    <a class="academic-button is-secondary" href="<?= e($baseUrl . '/pendaftar/dokumen/index.php') ?>">
                        Tampilkan Semua Pendaftaran
                    </a>
                </div>
            <?php elseif ($registrations === []): ?>
                <div class="committee-empty-state registrant-empty-state" role="status">
                    <span class="committee-empty-icon" aria-hidden="true">▤</span>
                    <h3>Belum ada pendaftaran</h3>
                    <p>Buat pendaftaran terlebih dahulu sebelum mengunggah dokumen persyaratan.</p>
                    <a class="academic-button" href="<?= e($baseUrl . '/pendaftar/pendaftaran/create.php') ?>">
                        Buat Pendaftaran
                    </a>
                </div>
            <?php else: ?>
                <div class="registrant-children-list registrant-document-registration-list">
                    <?php foreach ($registrations as $registration): ?>
                        <?php
                        $registrationId = (int) $registration['id'];
                        $registrationStatus = (string) $registration['status'];
                        $registrationDocuments = $documentsByRegistration[$registrationId] ?? [];
                        ?>
                        <article class="registrant-child-card registrant-document-card">
                            <div class="registrant-child-heading">
                                <div>
                                    <p class="admin-kicker"><?= e($registration['nomor_pendaftaran']) ?></p>
                                    <h3><?= e($registration['calon_siswa']) ?></h3>
                                </div>
                                <span class="committee-status-pill <?= e(pendaftaran_status_class($registrationStatus)) ?>">
                                    <?= e(pendaftaran_status_label($registrationStatus)) ?>
                                </span>
                            </div>
                            <dl class="registrant-child-details registrant-document-registration-details">
                                <div><dt>Tahun ajaran</dt><dd><?= e($registration['tahun_ajaran']) ?></dd></div>
                                <div><dt>Gelombang</dt><dd><?= e($registration['gelombang']) ?></dd></div>
                                <div><dt>Jalur</dt><dd><?= e($registration['jalur']) ?></dd></div>
                                <div>
                                    <dt>Tanggal pengiriman</dt>
                                    <dd><?= $registration['submitted_at'] !== null
                                        ? e(date('d/m/Y H:i', strtotime($registration['submitted_at'])))
                                        : 'Belum dikirim' ?></dd>
                                </div>
                            </dl>

                            <?php if ($documentTypes === []): ?>
                                <div class="committee-empty-state registrant-empty-state" role="status">
                                    <h3>Belum ada jenis dokumen aktif</h3>
                                    <p>Silakan hubungi panitia untuk informasi persyaratan.</p>
                                </div>
                            <?php else: ?>
                                <div class="committee-table-wrap registrant-document-table-wrap">
                                    <table class="committee-table registrant-document-table">
                                        <thead>
                                            <tr>
                                                <th scope="col">Jenis dokumen</th>
                                                <th scope="col">Berkas</th>
                                                <th scope="col">Status</th>
                                                <th scope="col">Catatan panitia</th>
                                                <th scope="col">Tindakan</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            <?php
                                            $visibleTypeCount = 0;
                                            foreach ($documentTypes as $type):
                                                $typeId = (int) $type['id'];
                                                $document = $registrationDocuments[$typeId] ?? null;
                                                $isActiveType = (int) $type['is_active'] === 1;
                                                if (!$isActiveType && $document === null) {
                                                    continue;
                                                }
                                                $visibleTypeCount++;
                                                $documentStatus = $document === null
                                                    ? null
                                                    : (string) $document['status_verifikasi'];
                                                $canUploadInitial = $isActiveType
                                                    && in_array($registrationStatus, ['draft', 'revision'], true)
                                                    && $document === null;
                                                $canReupload = $isActiveType
                                                    && in_array($registrationStatus, ['draft', 'revision', 'submitted'], true)
                                                    && $documentStatus === 'invalid';
                                                $uploadUrl = $baseUrl . '/pendaftar/dokumen/create.php?' . http_build_query([
                                                    'pendaftaran_id' => $registrationId,
                                                    'jenis_dokumen_id' => $typeId,
                                                ]);
                                            ?>
                                                <tr>
                                                    <td>
                                                        <strong class="registrant-document-name"><?= e($type['nama']) ?></strong>
                                                        <span class="panitia-secondary-cell">
                                                            <?= (int) $type['wajib'] === 1 ? 'Wajib' : 'Opsional' ?>
                                                            <?= !$isActiveType ? ' · Tidak aktif' : '' ?>
                                                        </span>
                                                        <span class="panitia-secondary-cell">
                                                            <?= e(strtoupper(str_replace(',', ', ', (string) $type['format_diizinkan']))) ?>,
                                                            maksimal <?= e((string) $type['ukuran_maks_mb']) ?> MB
                                                        </span>
                                                    </td>
                                                    <td>
                                                        <?php if ($document !== null): ?>
                                                            <a class="registrant-document-file"
                                                               href="<?= e($baseUrl . '/pendaftar/dokumen/view.php?id=' . (int) $document['id']) ?>"
                                                               target="_blank" rel="noopener">
                                                                <?= e($document['nama_file_asli']) ?>
                                                            </a>
                                                            <span class="panitia-secondary-cell">
                                                                Diunggah <?= e(date('d/m/Y H:i', strtotime($document['uploaded_at']))) ?>
                                                            </span>
                                                        <?php else: ?>
                                                            <span class="panitia-secondary-cell">Belum diunggah</span>
                                                        <?php endif; ?>
                                                    </td>
                                                    <td>
                                                        <?php if ($document === null): ?>
                                                            <span class="academic-status">Belum diunggah</span>
                                                        <?php else: ?>
                                                            <span class="academic-status <?= e(dokumen_status_class($documentStatus)) ?>">
                                                                <?= e(dokumen_status_label($documentStatus)) ?>
                                                            </span>
                                                        <?php endif; ?>
                                                    </td>
                                                    <td>
                                                        <?= $document !== null
                                                            && $document['catatan_verifikasi'] !== null
                                                            && $document['catatan_verifikasi'] !== ''
                                                            ? e($document['catatan_verifikasi'])
                                                            : '—' ?>
                                                    </td>
                                                    <td>
                                                        <?php if ($canUploadInitial || $canReupload): ?>
                                                            <a class="academic-button is-secondary"
                                                               href="<?= e($uploadUrl) ?>">
                                                                <?= $canReupload ? 'Unggah Ulang' : 'Unggah' ?>
                                                            </a>
                                                        <?php elseif ($documentStatus === 'valid'): ?>
                                                            <span class="panitia-secondary-cell">Berkas valid tidak dapat ditimpa</span>
                                                        <?php elseif ($documentStatus === 'pending'): ?>
                                                            <span class="panitia-secondary-cell">Menunggu pemeriksaan panitia</span>
                                                        <?php elseif (!$isActiveType): ?>
                                                            <span class="panitia-secondary-cell">Jenis dokumen tidak aktif</span>
                                                        <?php else: ?>
                                                            <span class="panitia-secondary-cell">Unggah hanya tersedia untuk draft/revisi</span>
                                                        <?php endif; ?>
                                                    </td>
                                                </tr>
                                            <?php endforeach; ?>
                                            <?php if ($visibleTypeCount === 0): ?>
                                                <tr><td class="academic-empty" colspan="5">Tidak ada persyaratan untuk pendaftaran ini.</td></tr>
                                            <?php endif; ?>
                                        </tbody>
                                    </table>
                                </div>
                            <?php endif; ?>

                            <div class="academic-form-actions registrant-document-card-actions">
                                <a class="academic-button is-secondary"
                                   href="<?= e($baseUrl . '/pendaftar/pendaftaran/detail.php?id=' . $registrationId) ?>">
                                    Detail Pendaftaran
                                </a>
                                <a class="academic-button is-secondary"
                                   href="<?= e($baseUrl . '/pendaftar/status.php') ?>">
                                    Lihat Status
                                </a>
                            </div>
                        </article>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </section>
<?php
pendaftar_layout_end();
