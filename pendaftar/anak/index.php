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
    'SELECT cs.id, cs.nisn, cs.nik, cs.nama_lengkap, cs.jenis_kelamin, cs.asal_sekolah,
            COUNT(p.id) AS registration_count
     FROM calon_siswa cs
     LEFT JOIN pendaftaran p ON p.calon_siswa_id = cs.id
     WHERE cs.pendaftar_id = ?
     GROUP BY cs.id, cs.nisn, cs.nik, cs.nama_lengkap, cs.jenis_kelamin, cs.asal_sekolah
     ORDER BY cs.nama_lengkap ASC, cs.id ASC'
);
$statement->bind_param('i', $pendaftarId);
$statement->execute();
$children = $statement->get_result()->fetch_all(MYSQLI_ASSOC);
$statement->close();

$successMessage = get_flash('success');
$errorMessage = get_flash('error');
$baseUrl = rtrim(BASE_URL, '/');

anak_layout_start('Biodata Anak', $registrantProfile);
?>
        <section class="admin-section" aria-labelledby="children-title">
            <div class="admin-section-heading academic-section-heading">
                <div>
                    <p class="admin-kicker">DATA CALON SISWA</p>
                    <h2 id="children-title">Biodata anak</h2>
                </div>
                <a class="academic-button" href="<?= e($baseUrl . '/pendaftar/anak/create.php') ?>">Tambah Biodata Anak</a>
            </div>

            <?php if ($successMessage !== null): ?>
                <div class="academic-alert is-success" role="status"><?= e($successMessage) ?></div>
            <?php endif; ?>
            <?php if ($errorMessage !== null): ?>
                <div class="academic-alert is-error" role="alert"><?= e($errorMessage) ?></div>
            <?php endif; ?>

            <?php if ($children === []): ?>
                <div class="committee-empty-state registrant-empty-state" role="status">
                    <span class="committee-empty-icon" aria-hidden="true">◎</span>
                    <h3>Belum ada biodata anak</h3>
                    <p>Tambahkan biodata calon siswa untuk melanjutkan proses pendaftaran.</p>
                    <a class="academic-button" href="<?= e($baseUrl . '/pendaftar/anak/create.php') ?>">Tambah Biodata Anak</a>
                </div>
            <?php else: ?>
                <div class="registrant-children-list">
                    <?php foreach ($children as $child): ?>
                        <?php $registrationCount = (int) $child['registration_count']; ?>
                        <article class="registrant-child-card">
                            <div class="registrant-child-heading">
                                <div>
                                    <p class="admin-kicker">CALON SISWA</p>
                                    <h3><?= e($child['nama_lengkap']) ?></h3>
                                </div>
                                <span class="academic-status<?= $registrationCount > 0 ? ' is-active' : '' ?>">
                                    <?= e((string) $registrationCount) ?> pendaftaran
                                </span>
                            </div>
                            <dl class="registrant-child-details">
                                <div>
                                    <dt>NISN</dt>
                                    <dd><?= $child['nisn'] !== null ? e($child['nisn']) : 'Belum diisi' ?></dd>
                                </div>
                                <div>
                                    <dt>NIK</dt>
                                    <dd><?= $child['nik'] !== null ? e($child['nik']) : 'Belum diisi' ?></dd>
                                </div>
                                <div>
                                    <dt>Jenis kelamin</dt>
                                    <dd>
                                        <?= $child['jenis_kelamin'] === 'L'
                                            ? 'Laki-laki'
                                            : ($child['jenis_kelamin'] === 'P' ? 'Perempuan' : 'Belum diisi') ?>
                                    </dd>
                                </div>
                                <div>
                                    <dt>Asal sekolah</dt>
                                    <dd><?= $child['asal_sekolah'] !== null ? e($child['asal_sekolah']) : 'Belum diisi' ?></dd>
                                </div>
                            </dl>
                            <div class="academic-actions">
                                <a class="academic-button is-secondary"
                                   href="<?= e($baseUrl . '/pendaftar/anak/detail.php?id=' . (int) $child['id']) ?>">Detail</a>
                                <a class="academic-button is-secondary"
                                   href="<?= e($baseUrl . '/pendaftar/anak/edit.php?id=' . (int) $child['id']) ?>">Edit</a>
                                <?php if ($registrationCount === 0): ?>
                                    <form method="post" action="<?= e($baseUrl . '/pendaftar/anak/delete.php') ?>"
                                          onsubmit="return confirm('Hapus biodata anak ini?');">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="id" value="<?= e((string) $child['id']) ?>">
                                        <button class="academic-button is-danger" type="submit">Hapus</button>
                                    </form>
                                <?php else: ?>
                                    <span class="academic-status">Tidak dapat dihapus</span>
                                <?php endif; ?>
                            </div>
                        </article>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </section>
<?php
anak_layout_end();
