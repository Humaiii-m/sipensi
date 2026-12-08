<?php

declare(strict_types=1);

require_once __DIR__ . '/_bootstrap.php';
require_once __DIR__ . '/_layout.php';

$statement = $mysqli->prepare(
    'SELECT id, nama, tanggal_mulai, tanggal_selesai, is_active
     FROM tahun_ajaran
     ORDER BY tanggal_mulai DESC, id DESC'
);
$statement->execute();
$result = $statement->get_result();
$years = $result->fetch_all(MYSQLI_ASSOC);
$result->free();
$statement->close();

$successMessage = get_flash('success');
$errorMessage = get_flash('error');
$baseUrl = rtrim(BASE_URL, '/');

tahun_ajaran_layout_start('Tahun Ajaran', $admin);
?>
        <section class="admin-section" aria-labelledby="years-title">
            <div class="admin-section-heading academic-section-heading">
                <div>
                    <p class="admin-kicker">MANAJEMEN PERIODE AKADEMIK</p>
                    <h2 id="years-title">Daftar tahun ajaran</h2>
                </div>
                <a class="academic-button" href="<?= e($baseUrl . '/admin/tahun_ajaran/create.php') ?>">Tambah Tahun Ajaran</a>
            </div>

            <?php if ($successMessage !== null): ?>
                <div class="academic-alert is-success" role="status"><?= e($successMessage) ?></div>
            <?php endif; ?>
            <?php if ($errorMessage !== null): ?>
                <div class="academic-alert is-error" role="alert"><?= e($errorMessage) ?></div>
            <?php endif; ?>

            <div class="committee-table-wrap">
                <table class="committee-table academic-table">
                    <thead>
                        <tr>
                            <th scope="col">Tahun Ajaran</th>
                            <th scope="col">Tanggal Mulai</th>
                            <th scope="col">Tanggal Selesai</th>
                            <th scope="col">Status</th>
                            <th scope="col">Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if ($years === []): ?>
                            <tr>
                                <td colspan="5" class="academic-empty">Belum ada data tahun ajaran.</td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($years as $year): ?>
                                <tr>
                                    <td class="academic-year-name"><?= e($year['nama']) ?></td>
                                    <td><?= e(date('d/m/Y', strtotime($year['tanggal_mulai']))) ?></td>
                                    <td><?= e(date('d/m/Y', strtotime($year['tanggal_selesai']))) ?></td>
                                    <td>
                                        <?php if ((int) $year['is_active'] === 1): ?>
                                            <span class="academic-status is-active">Aktif</span>
                                        <?php else: ?>
                                            <span class="academic-status">Tidak aktif</span>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <div class="academic-actions">
                                            <a class="academic-button is-secondary"
                                               href="<?= e($baseUrl . '/admin/tahun_ajaran/edit.php?id=' . (int) $year['id']) ?>">Edit</a>
                                            <form method="post" action="<?= e($baseUrl . '/admin/tahun_ajaran/delete.php') ?>"
                                                  onsubmit="return confirm('Yakin ingin menghapus tahun ajaran ini?');">
                                                <?= csrf_field() ?>
                                                <input type="hidden" name="id" value="<?= e((string) $year['id']) ?>">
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
tahun_ajaran_layout_end();
