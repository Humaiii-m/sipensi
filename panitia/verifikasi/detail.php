<?php

declare(strict_types=1);

require_once __DIR__ . '/../_bootstrap.php';
require_once __DIR__ . '/../../includes/panitia_layout.php';

if (!can('pendaftaran.review') && !can('pendaftaran.all.view')) {
    require_permission('pendaftaran.review');
}

if (!in_array($_SERVER['REQUEST_METHOD'] ?? 'GET', ['GET', 'HEAD'], true)) {
    http_response_code(405);
    header('Allow: GET, HEAD');
    exit('Metode permintaan tidak diizinkan.');
}

$registrationId = panitia_validate_id(get_string('id'));
if ($registrationId === null) {
    set_flash('error', 'ID pendaftaran tidak valid.');
    redirect('panitia/verifikasi/index.php');
}

$registrationStatement = $mysqli->prepare(
    'SELECT p.id, p.nomor_pendaftaran, p.status, p.catatan_panitia,
            p.submitted_at, p.verified_at, p.decided_at, p.created_at,
            cs.nisn, cs.nik, cs.nama_lengkap, cs.jenis_kelamin, cs.tempat_lahir,
            cs.tanggal_lahir, cs.alamat AS alamat_siswa, cs.asal_sekolah,
            cs.no_hp AS no_hp_siswa, cs.nama_ayah, cs.nama_ibu, cs.no_hp_orang_tua,
            pa.nama_lengkap AS nama_pendaftar, pa.hubungan_dengan_siswa,
            pa.no_hp AS no_hp_pendaftar, pa.email AS email_pendaftar, pa.alamat AS alamat_pendaftar,
            ta.nama AS tahun_ajaran, g.nama AS gelombang, g.tanggal_buka, g.tanggal_tutup,
            jp.nama AS jalur
     FROM pendaftaran p
     INNER JOIN calon_siswa cs ON cs.id = p.calon_siswa_id
     INNER JOIN pendaftar pa ON pa.id = p.pendaftar_id
     INNER JOIN gelombang g ON g.id = p.gelombang_id
     INNER JOIN tahun_ajaran ta ON ta.id = g.tahun_ajaran_id
     INNER JOIN jalur_pendaftaran jp ON jp.id = p.jalur_id
     WHERE p.id = ?
     LIMIT 1'
);
$registrationStatement->bind_param('i', $registrationId);
$registrationStatement->execute();
$registration = $registrationStatement->get_result()->fetch_assoc();
$registrationStatement->close();

if ($registration === null) {
    set_flash('error', 'Pendaftaran tidak ditemukan.');
    redirect('panitia/verifikasi/index.php');
}

$documentsStatement = $mysqli->prepare(
    'SELECT d.id, d.file_path, d.nama_file_asli, d.mime_type, d.ukuran_file,
            d.status_verifikasi, d.catatan_verifikasi, d.uploaded_at, d.verified_at,
            d.verified_by, verifier.name AS verifier_name,
            jd.nama AS jenis_dokumen, jd.wajib, jd.format_diizinkan, jd.ukuran_maks_mb
     FROM dokumen_pendaftaran d
     INNER JOIN jenis_dokumen jd ON jd.id = d.jenis_dokumen_id
     LEFT JOIN users verifier ON verifier.id = d.verified_by
     WHERE d.pendaftaran_id = ?
     ORDER BY jd.wajib DESC, jd.nama ASC, d.id ASC'
);
$documentsStatement->bind_param('i', $registrationId);
$documentsStatement->execute();
$documents = $documentsStatement->get_result()->fetch_all(MYSQLI_ASSOC);
$documentsStatement->close();

$missingRequiredDocuments = panitia_required_documents_missing($registrationId);
$historyStatement = $mysqli->prepare(
    'SELECT rs.status_sebelumnya, rs.status_baru, rs.catatan, rs.created_at,
            actor.name AS actor_name
     FROM riwayat_status rs
     LEFT JOIN users actor ON actor.id = rs.actor_user_id
     WHERE rs.pendaftaran_id = ?
     ORDER BY rs.created_at ASC, rs.id ASC'
);
$historyStatement->bind_param('i', $registrationId);
$historyStatement->execute();
$history = $historyStatement->get_result()->fetch_all(MYSQLI_ASSOC);
$historyStatement->close();

$successMessage = get_flash('success');
$errorMessage = get_flash('error');
$baseUrl = rtrim(BASE_URL, '/');
$status = (string) $registration['status'];
$canVerifyDocuments = can('dokumen.verify');
$canReviewDocumentsNow = $canVerifyDocuments && in_array($status, ['submitted', 'revision'], true);
$documentStatusLabels = [
    'pending' => 'Pending',
    'valid' => 'Valid',
    'invalid' => 'Revisi',
];
$documentStatusClasses = [
    'pending' => 'is-pending',
    'valid' => 'is-verified',
    'invalid' => 'is-revision',
];
$genderLabel = $registration['jenis_kelamin'] === 'L'
    ? 'Laki-laki'
    : ($registration['jenis_kelamin'] === 'P' ? 'Perempuan' : null);
$studentFields = [
    'Nama lengkap' => $registration['nama_lengkap'],
    'NISN' => $registration['nisn'],
    'NIK' => $registration['nik'],
    'Jenis kelamin' => $genderLabel,
    'Tempat lahir' => $registration['tempat_lahir'],
    'Tanggal lahir' => $registration['tanggal_lahir'] !== null
        ? date('d/m/Y', strtotime($registration['tanggal_lahir']))
        : null,
    'Alamat' => $registration['alamat_siswa'],
    'Asal sekolah' => $registration['asal_sekolah'],
    'Nomor HP calon siswa' => $registration['no_hp_siswa'],
    'Nama ayah' => $registration['nama_ayah'],
    'Nama ibu' => $registration['nama_ibu'],
    'Nomor HP orang tua' => $registration['no_hp_orang_tua'],
];
$parentFields = [
    'Nama orang tua/wali' => $registration['nama_pendaftar'],
    'Hubungan' => $registration['hubungan_dengan_siswa'],
    'Nomor telepon' => $registration['no_hp_pendaftar'],
    'Email' => $registration['email_pendaftar'],
    'Alamat' => $registration['alamat_pendaftar'],
];

panitia_layout_start('Detail dan Verifikasi', $panitia, 'verifikasi');
?>
        <section class="admin-section">
            <div class="panitia-verification-content">
            <?php if ($successMessage !== null): ?>
                <div class="academic-alert is-success" role="status"><?= e($successMessage) ?></div>
            <?php endif; ?>
            <?php if ($errorMessage !== null): ?>
                <div class="academic-alert is-error" role="alert"><?= e($errorMessage) ?></div>
            <?php endif; ?>

            <div class="admin-section-heading academic-section-heading">
                <div>
                    <p class="admin-kicker"><?= e($registration['nomor_pendaftaran']) ?></p>
                    <h2><?= e($registration['nama_lengkap']) ?></h2>
                </div>
                <span class="committee-status-pill <?= e(panitia_status_class($status)) ?>">
                    <?= e(panitia_status_label($status)) ?>
                </span>
            </div>

            <article class="academic-panel panitia-detail-panel">
                <h3 class="panitia-detail-heading">Informasi pendaftaran</h3>
                <dl class="registrant-biodata-details">
                    <div><dt>Nomor pendaftaran</dt><dd><?= e($registration['nomor_pendaftaran']) ?></dd></div>
                    <div><dt>Tahun ajaran</dt><dd><?= e($registration['tahun_ajaran']) ?></dd></div>
                    <div><dt>Gelombang</dt><dd><?= e($registration['gelombang']) ?></dd></div>
                    <div>
                        <dt>Periode gelombang</dt>
                        <dd><?= e(date('d/m/Y', strtotime($registration['tanggal_buka']))) ?>–<?= e(date('d/m/Y', strtotime($registration['tanggal_tutup']))) ?></dd>
                    </div>
                    <div><dt>Jalur</dt><dd><?= e($registration['jalur']) ?></dd></div>
                    <div><dt>Tanggal daftar</dt><dd><?= e(date('d/m/Y H:i', strtotime($registration['created_at']))) ?></dd></div>
                    <div>
                        <dt>Tanggal dikirim</dt>
                        <dd><?= $registration['submitted_at'] !== null
                            ? e(date('d/m/Y H:i', strtotime($registration['submitted_at'])))
                            : 'Belum dikirim' ?></dd>
                    </div>
                </dl>

                <h3 class="panitia-detail-heading">Data orang tua/wali</h3>
                <dl class="registrant-biodata-details">
                    <?php foreach ($parentFields as $label => $value): ?>
                        <div class="<?= $label === 'Alamat' ? 'registrant-detail-wide' : '' ?>">
                            <dt><?= e($label) ?></dt>
                            <dd><?= $value !== null && $value !== '' ? e($value) : 'Belum diisi' ?></dd>
                        </div>
                    <?php endforeach; ?>
                </dl>

                <h3 class="panitia-detail-heading">Biodata calon siswa</h3>
                <dl class="registrant-biodata-details">
                    <?php foreach ($studentFields as $label => $value): ?>
                        <div class="<?= $label === 'Alamat' ? 'registrant-detail-wide' : '' ?>">
                            <dt><?= e($label) ?></dt>
                            <dd><?= $value !== null && $value !== '' ? e($value) : 'Belum diisi' ?></dd>
                        </div>
                    <?php endforeach; ?>
                </dl>
            </article>

            <article class="academic-panel panitia-detail-panel panitia-document-panel">
                <h3 class="panitia-detail-heading">Dokumen persyaratan</h3>
                <p class="panitia-document-hint">
                    Persyaratan wajib aktif harus tersedia dan berstatus valid sebelum pendaftaran dapat diverifikasi.
                </p>
                <?php if ($canVerifyDocuments && !$canReviewDocumentsNow): ?>
                    <div class="academic-alert is-error panitia-requirements-alert" role="status">
                        Pemeriksaan dokumen tidak tersedia pada status <?= e(panitia_status_label($status)) ?>.
                        Pemeriksaan dapat dilakukan saat Menunggu verifikasi atau Perlu revisi.
                    </div>
                <?php elseif (!$canVerifyDocuments): ?>
                    <div class="academic-alert is-error panitia-requirements-alert" role="status">
                        Akun Anda tidak memiliki permission untuk memeriksa dokumen.
                    </div>
                <?php endif; ?>
                <?php if ($documents === []): ?>
                    <div class="committee-empty-state" role="status">
                        <h3>Belum ada dokumen diunggah</h3>
                        <p>Dokumen yang diunggah pendaftar akan tampil di bagian ini.</p>
                    </div>
                <?php else: ?>
                    <div class="committee-table-wrap">
                        <table class="committee-table panitia-document-table">
                            <colgroup>
                                <col class="panitia-document-type-column">
                                <col class="panitia-document-file-column">
                                <col class="panitia-document-upload-column">
                                <col class="panitia-document-status-column">
                                <col class="panitia-document-note-column">
                                <col class="panitia-document-review-column">
                            </colgroup>
                            <thead>
                                <tr>
                                    <th scope="col">Jenis</th>
                                    <th scope="col">Nama file</th>
                                    <th scope="col">Diunggah</th>
                                    <th scope="col">Status</th>
                                    <th scope="col">Catatan</th>
                                    <th scope="col">Pemeriksaan</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($documents as $document): ?>
                                    <tr>
                                        <td>
                                            <?= e($document['jenis_dokumen']) ?>
                                            <?php if ((int) $document['wajib'] === 1): ?>
                                                <span class="panitia-secondary-cell">Wajib</span>
                                            <?php endif; ?>
                                        </td>
                                        <td>
                                            <?php if ($canVerifyDocuments): ?>
                                                <a href="<?= e($baseUrl . '/panitia/verifikasi/download.php?id=' . (int) $document['id']) ?>"
                                                   target="_blank" rel="noopener"
                                                   aria-label="Lihat atau unduh dokumen: <?= e($document['nama_file_asli']) ?>">
                                                    <?= e($document['nama_file_asli']) ?>
                                                </a>
                                            <?php else: ?>
                                                <?= e($document['nama_file_asli']) ?>
                                            <?php endif; ?>
                                            <span class="panitia-secondary-cell">
                                                <?= $document['ukuran_file'] !== null
                                                    ? e(number_format((float) $document['ukuran_file'] / 1048576, 2, ',', '.') . ' MB')
                                                    : 'Ukuran tidak tercatat' ?>
                                            </span>
                                        </td>
                                        <td><?= e(date('d/m/Y H:i', strtotime($document['uploaded_at']))) ?></td>
                                        <td>
                                            <span class="committee-status-pill <?= e($documentStatusClasses[$document['status_verifikasi']] ?? 'is-neutral') ?>">
                                                <?= e($documentStatusLabels[$document['status_verifikasi']] ?? 'Tidak diketahui') ?>
                                            </span>
                                        </td>
                                        <td>
                                            <?= $document['catatan_verifikasi'] !== null && $document['catatan_verifikasi'] !== ''
                                                ? e($document['catatan_verifikasi'])
                                                : '—' ?>
                                            <?php if ($document['verifier_name'] !== null): ?>
                                                <span class="panitia-secondary-cell">
                                                    Diperiksa <?= e($document['verifier_name']) ?>
                                                </span>
                                            <?php endif; ?>
                                        </td>
                                        <td>
                                            <?php if ($canVerifyDocuments): ?>
                                                <form class="panitia-document-review-form" method="post"
                                                      action="<?= e($baseUrl . '/panitia/verifikasi/document.php') ?>">
                                                    <?= csrf_field() ?>
                                                    <input type="hidden" name="registration_id" value="<?= e((string) $registrationId) ?>">
                                                    <input type="hidden" name="document_id" value="<?= e((string) $document['id']) ?>">
                                                    <label class="panitia-document-control-label" for="document-status-<?= e((string) $document['id']) ?>">
                                                        Status pemeriksaan
                                                    </label>
                                                    <select class="academic-select" id="document-status-<?= e((string) $document['id']) ?>"
                                                            name="status_verifikasi" required <?= $canReviewDocumentsNow ? '' : 'disabled' ?>>
                                                        <option value="pending" <?= $document['status_verifikasi'] === 'pending' ? 'selected' : '' ?>>Pending</option>
                                                        <option value="valid" <?= $document['status_verifikasi'] === 'valid' ? 'selected' : '' ?>>Valid</option>
                                                        <option value="invalid" <?= $document['status_verifikasi'] === 'invalid' ? 'selected' : '' ?>>Revisi</option>
                                                    </select>
                                                    <label class="panitia-document-control-label" for="document-note-<?= e((string) $document['id']) ?>">
                                                        Catatan pemeriksaan (wajib untuk Revisi)
                                                    </label>
                                                    <textarea class="panitia-document-note" id="document-note-<?= e((string) $document['id']) ?>"
                                                              name="catatan_verifikasi" rows="2" maxlength="1000"
                                                              placeholder="Wajib diisi untuk status Revisi"
                                                              <?= $canReviewDocumentsNow ? '' : 'disabled' ?>><?= $document['catatan_verifikasi'] !== null ? e($document['catatan_verifikasi']) : '' ?></textarea>
                                                    <button class="academic-button is-secondary" type="submit"
                                                            <?= $canReviewDocumentsNow ? '' : 'disabled' ?>>Simpan Pemeriksaan</button>
                                                </form>
                                            <?php else: ?>
                                                <?php if ($document['verified_at'] !== null): ?>
                                                    <?= e(date('d/m/Y H:i', strtotime($document['verified_at']))) ?>
                                                <?php else: ?>
                                                    <span class="panitia-secondary-cell">Belum diperiksa</span>
                                                <?php endif; ?>
                                            <?php endif; ?>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>

                <?php if ($missingRequiredDocuments !== []): ?>
                    <div class="academic-alert is-error panitia-requirements-alert" role="status">
                        <strong>Persyaratan wajib belum lengkap/valid:</strong>
                        <?= e(implode(', ', array_column($missingRequiredDocuments, 'nama'))) ?>
                    </div>
                <?php else: ?>
                    <div class="academic-alert is-success panitia-requirements-alert" role="status">
                        Semua jenis dokumen wajib yang aktif sudah valid.
                    </div>
                <?php endif; ?>
            </article>

            <?php if ($registration['catatan_panitia'] !== null && $registration['catatan_panitia'] !== ''): ?>
                <article class="academic-panel panitia-detail-panel panitia-note-panel">
                    <h3 class="panitia-detail-heading">Catatan panitia saat ini</h3>
                    <p class="panitia-current-note"><?= e($registration['catatan_panitia']) ?></p>
                </article>
            <?php endif; ?>

            <?php if (
                ($status === 'submitted' && (can('pendaftaran.revision') || can('pendaftaran.verify')))
                || ($status === 'verified' && can('pendaftaran.decide'))
            ): ?>
                <article class="academic-panel panitia-detail-panel">
                    <h3 class="panitia-detail-heading">Tindakan status</h3>
                    <?php if ($status === 'submitted'): ?>
                        <?php if (can('pendaftaran.revision')): ?>
                            <form class="academic-form panitia-status-action-form" method="post"
                                  action="<?= e($baseUrl . '/panitia/verifikasi/action.php') ?>">
                                <?= csrf_field() ?>
                                <input type="hidden" name="id" value="<?= e((string) $registrationId) ?>">
                                <input type="hidden" name="action" value="revision">
                                <div class="form-field">
                                    <label for="revision_note">Catatan permintaan revisi (wajib)</label>
                                    <textarea class="registrant-biodata-textarea" id="revision_note" name="catatan"
                                              maxlength="5000" required></textarea>
                                </div>
                                <button class="academic-button is-danger" type="submit">Minta Revisi</button>
                            </form>
                        <?php endif; ?>
                        <?php if (can('pendaftaran.verify')): ?>
                            <form class="panitia-status-action-form" method="post"
                                  action="<?= e($baseUrl . '/panitia/verifikasi/action.php') ?>"
                                  onsubmit="return confirm('Verifikasi pendaftaran ini?');">
                                <?= csrf_field() ?>
                                <input type="hidden" name="id" value="<?= e((string) $registrationId) ?>">
                                <input type="hidden" name="action" value="verify">
                                <?php if ($missingRequiredDocuments === []): ?>
                                    <button class="academic-button" type="submit">Verifikasi Pendaftaran</button>
                                <?php else: ?>
                                    <button class="academic-button" type="button" disabled
                                            title="Lengkapi dan validasi semua dokumen wajib terlebih dahulu">
                                        Verifikasi Belum Dapat Dilakukan
                                    </button>
                                <?php endif; ?>
                            </form>
                        <?php endif; ?>
                    <?php elseif ($status === 'verified' && can('pendaftaran.decide')): ?>
                        <form class="academic-form panitia-status-action-form" method="post"
                              action="<?= e($baseUrl . '/panitia/verifikasi/action.php') ?>">
                            <?= csrf_field() ?>
                            <input type="hidden" name="id" value="<?= e((string) $registrationId) ?>">
                            <input type="hidden" name="action" value="accept">
                            <div class="form-field">
                                <label for="accept_note">Catatan keputusan (opsional)</label>
                                <textarea class="registrant-biodata-textarea" id="accept_note" name="catatan"
                                          maxlength="5000"></textarea>
                            </div>
                            <button class="academic-button" type="submit">Terima Calon Siswa</button>
                        </form>
                        <form class="academic-form panitia-status-action-form" method="post"
                              action="<?= e($baseUrl . '/panitia/verifikasi/action.php') ?>">
                            <?= csrf_field() ?>
                            <input type="hidden" name="id" value="<?= e((string) $registrationId) ?>">
                            <input type="hidden" name="action" value="reject">
                            <div class="form-field">
                                <label for="reject_note">Alasan penolakan (wajib)</label>
                                <textarea class="registrant-biodata-textarea" id="reject_note" name="catatan"
                                          maxlength="5000" required></textarea>
                            </div>
                            <button class="academic-button is-danger" type="submit">Tolak Pendaftaran</button>
                        </form>
                    <?php endif; ?>
                </article>
            <?php endif; ?>

            <article class="academic-panel panitia-detail-panel">
                <h3 class="panitia-detail-heading">Riwayat status</h3>
                <?php if ($history === []): ?>
                    <p class="registrant-history-empty">Belum ada riwayat status.</p>
                <?php else: ?>
                    <ol class="registrant-status-history">
                        <?php foreach ($history as $item): ?>
                            <li>
                                <div>
                                    <strong>
                                        <?= $item['status_sebelumnya'] !== null
                                            ? e(panitia_status_label($item['status_sebelumnya'])) . ' → '
                                            : '' ?>
                                        <?= e(panitia_status_label($item['status_baru'])) ?>
                                    </strong>
                                    <span>
                                        <?= e(date('d/m/Y H:i', strtotime($item['created_at']))) ?>
                                        · <?= e($item['actor_name'] ?? 'Aktor tidak tersedia') ?>
                                    </span>
                                </div>
                                <?php if ($item['catatan'] !== null && $item['catatan'] !== ''): ?>
                                    <p><?= e($item['catatan']) ?></p>
                                <?php endif; ?>
                            </li>
                        <?php endforeach; ?>
                    </ol>
                <?php endif; ?>
                <a class="academic-button is-secondary" href="<?= e($baseUrl . '/panitia/verifikasi/index.php') ?>">
                    Kembali ke Antrian
                </a>
            </article>
            </div>
        </section>
<?php
panitia_layout_end();
