<?php

declare(strict_types=1);

require_once __DIR__ . '/_bootstrap.php';
require_once __DIR__ . '/_layout.php';

if (!in_array($_SERVER['REQUEST_METHOD'] ?? 'GET', ['GET', 'HEAD'], true)) {
    http_response_code(405);
    header('Allow: GET, HEAD');
    exit('Metode permintaan tidak diizinkan.');
}

$statement = $mysqli->prepare(
    'SELECT p.id, p.nomor_pendaftaran, p.status, p.created_at,
            cs.nama_lengkap AS calon_siswa,
            ta.nama AS tahun_ajaran,
            g.nama AS gelombang,
            jp.nama AS jalur
     FROM pendaftaran p
     INNER JOIN calon_siswa cs ON cs.id = p.calon_siswa_id
     INNER JOIN gelombang g ON g.id = p.gelombang_id
     INNER JOIN tahun_ajaran ta ON ta.id = g.tahun_ajaran_id
     INNER JOIN jalur_pendaftaran jp ON jp.id = p.jalur_id
     WHERE p.pendaftar_id = ?
       AND cs.pendaftar_id = ?
     ORDER BY p.created_at DESC, p.id DESC'
);
$statement->bind_param('ii', $pendaftarId, $pendaftarId);
$statement->execute();
$registrations = $statement->get_result()->fetch_all(MYSQLI_ASSOC);
$statement->close();

$successMessage = get_flash('success');
$errorMessage = get_flash('error');
$baseUrl = rtrim(BASE_URL, '/');

pendaftaran_layout_start('Pendaftaran', $registrantProfile);
?>
        <section class="admin-section" aria-labelledby="registration-title">
            <div class="admin-section-heading academic-section-heading">
                <div>
                    <p class="admin-kicker">PENERIMAAN PESERTA DIDIK</p>
                    <h2 id="registration-title">Pendaftaran anak</h2>
                </div>
                <a class="academic-button" href="<?= e($baseUrl . '/pendaftar/pendaftaran/create.php') ?>">Buat Pendaftaran</a>
            </div>

            <?php if ($successMessage !== null): ?>
                <div class="academic-alert is-success" role="status"><?= e($successMessage) ?></div>
            <?php endif; ?>
            <?php if ($errorMessage !== null): ?>
                <div class="academic-alert is-error" role="alert"><?= e($errorMessage) ?></div>
            <?php endif; ?>

            <?php if ($registrations === []): ?>
                <div class="committee-empty-state registrant-empty-state" role="status">
                    <span class="committee-empty-icon" aria-hidden="true">▦</span>
                    <h3>Belum ada pendaftaran</h3>
                    <p>Pilih biodata anak dan gelombang aktif untuk membuat pendaftaran.</p>
                    <a class="academic-button" href="<?= e($baseUrl . '/pendaftar/pendaftaran/create.php') ?>">Buat Pendaftaran</a>
                </div>
            <?php else: ?>
                <div class="registrant-children-list">
                    <?php foreach ($registrations as $registration): ?>
                        <?php $status = (string) $registration['status']; ?>
                        <article class="registrant-child-card">
                            <div class="registrant-child-heading">
                                <div>
                                    <p class="admin-kicker"><?= e($registration['nomor_pendaftaran']) ?></p>
                                    <h3><?= e($registration['calon_siswa']) ?></h3>
                                </div>
                                <span class="committee-status-pill <?= e(pendaftaran_status_class($status)) ?>">
                                    <?= e(pendaftaran_status_label($status)) ?>
                                </span>
                            </div>
                            <dl class="registrant-child-details pendaftaran-summary-details">
                                <div>
                                    <dt>Tahun ajaran</dt>
                                    <dd><?= e($registration['tahun_ajaran']) ?></dd>
                                </div>
                                <div>
                                    <dt>Gelombang</dt>
                                    <dd><?= e($registration['gelombang']) ?></dd>
                                </div>
                                <div>
                                    <dt>Jalur</dt>
                                    <dd><?= e($registration['jalur']) ?></dd>
                                </div>
                                <div>
                                    <dt>Tanggal daftar</dt>
                                    <dd><?= e(date('d/m/Y H:i', strtotime($registration['created_at']))) ?></dd>
                                </div>
                            </dl>
                            <div class="academic-actions">
                                <a class="academic-button is-secondary"
                                   href="<?= e($baseUrl . '/pendaftar/pendaftaran/detail.php?id=' . (int) $registration['id']) ?>">
                                    Lihat Detail
                                </a>
                            </div>
                        </article>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </section>
<?php
pendaftaran_layout_end();
