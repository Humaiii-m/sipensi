<?php

declare(strict_types=1);

require_once __DIR__ . '/_bootstrap.php';
require_once __DIR__ . '/_layout.php';

$statement = $mysqli->prepare(
    'SELECT id, nama, deskripsi, wajib, format_diizinkan, ukuran_maks_mb, is_active
     FROM jenis_dokumen
     ORDER BY nama ASC, id ASC'
);
$statement->execute();
$result = $statement->get_result();
$documentTypes = $result->fetch_all(MYSQLI_ASSOC);
$result->free();
$statement->close();

$successMessage = get_flash('success');
$errorMessage = get_flash('error');
$baseUrl = rtrim(BASE_URL, '/');

jenis_dokumen_layout_start('Jenis Dokumen', $admin);
?>
        <section class="admin-section" aria-labelledby="document-types-title">
            <div class="admin-section-heading academic-section-heading">
                <div>
                    <p class="admin-kicker">MANAJEMEN PERSYARATAN</p>
                    <h2 id="document-types-title">Daftar jenis dokumen</h2>
                </div>
                <div class="academic-actions">
                    <a class="academic-button is-secondary" href="<?= e($baseUrl . '/admin/dashboard.php') ?>">
                        Kembali ke Dashboard Admin
                    </a>
                    <a class="academic-button" href="<?= e($baseUrl . '/admin/jenis_dokumen/create.php') ?>">Tambah Jenis Dokumen</a>
                </div>
            </div>

            <?php if ($successMessage !== null): ?>
                <div class="academic-alert is-success" role="status"><?= e($successMessage) ?></div>
            <?php endif; ?>
            <?php if ($errorMessage !== null): ?>
                <div class="academic-alert is-error" role="alert"><?= e($errorMessage) ?></div>
            <?php endif; ?>

            <div class="committee-table-wrap">
                <table class="committee-table academic-table jenis-dokumen-table">
                    <thead>
                        <tr>
                            <th scope="col">Nama Jenis Dokumen</th>
                            <th scope="col">Deskripsi</th>
                            <th scope="col">Kewajiban</th>
                            <th scope="col">Format Diizinkan</th>
                            <th scope="col">Ukuran Maksimal</th>
                            <th scope="col">Status</th>
                            <th scope="col">Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if ($documentTypes === []): ?>
                            <tr>
                                <td colspan="7" class="academic-empty">Belum ada data jenis dokumen.</td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($documentTypes as $documentType): ?>
                                <tr>
                                    <td class="academic-year-name"><?= e($documentType['nama']) ?></td>
                                    <td class="jenis-dokumen-description">
                                        <?= $documentType['deskripsi'] !== null && $documentType['deskripsi'] !== ''
                                            ? e($documentType['deskripsi'])
                                            : '—' ?>
                                    </td>
                                    <td><?= (int) $documentType['wajib'] === 1 ? 'Wajib' : 'Opsional' ?></td>
                                    <td><?= e(str_replace(',', ', ', $documentType['format_diizinkan'])) ?></td>
                                    <td><?= e((string) $documentType['ukuran_maks_mb']) ?> MB</td>
                                    <td>
                                        <?php if ((int) $documentType['is_active'] === 1): ?>
                                            <span class="academic-status is-active">Aktif</span>
                                        <?php else: ?>
                                            <span class="academic-status">Tidak aktif</span>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <div class="academic-actions">
                                            <a class="academic-button is-secondary"
                                               href="<?= e($baseUrl . '/admin/jenis_dokumen/edit.php?id=' . (int) $documentType['id']) ?>">Edit</a>
                                            <form method="post" action="<?= e($baseUrl . '/admin/jenis_dokumen/delete.php') ?>"
                                                  onsubmit="return confirm('Yakin ingin menghapus jenis dokumen ini?');">
                                                <?= csrf_field() ?>
                                                <input type="hidden" name="id" value="<?= e((string) $documentType['id']) ?>">
                                                <button class="academic-button is-danger" type="submit">Hapus</button>
                                            </form>
                                        </div>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </section>
<?php
jenis_dokumen_layout_end();
