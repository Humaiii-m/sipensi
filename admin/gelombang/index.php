<?php

declare(strict_types=1);

require_once __DIR__ . '/_bootstrap.php';
require_once __DIR__ . '/_layout.php';

$statement = $mysqli->prepare(
    'SELECT g.id, g.nama, g.tanggal_buka, g.tanggal_tutup, g.is_active,
            ta.nama AS tahun_ajaran
     FROM gelombang g
     INNER JOIN tahun_ajaran ta ON ta.id = g.tahun_ajaran_id
     ORDER BY ta.tanggal_mulai DESC, g.tanggal_buka ASC, g.id DESC'
);
$statement->execute();
$result = $statement->get_result();
$waves = $result->fetch_all(MYSQLI_ASSOC);
$result->free();
$statement->close();

$successMessage = get_flash('success');
$errorMessage = get_flash('error');
$baseUrl = rtrim(BASE_URL, '/');

gelombang_layout_start('Gelombang Pendaftaran', $admin);
?>
        <section class="admin-section" aria-labelledby="waves-title">
            <div class="admin-section-heading academic-section-heading">
                <div>
                    <p class="admin-kicker">MANAJEMEN PENERIMAAN</p>
                    <h2 id="waves-title">Daftar gelombang PPDB</h2>
                </div>
                <a class="academic-button" href="<?= e($baseUrl . '/admin/gelombang/create.php') ?>">Tambah Gelombang</a>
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
                            <th scope="col">Nama Gelombang</th>
                            <th scope="col">Tahun Ajaran</th>
                            <th scope="col">Tanggal Mulai</th>
                            <th scope="col">Tanggal Selesai</th>
                            <th scope="col">Status</th>
                            <th scope="col">Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if ($waves === []): ?>
                            <tr>
                                <td colspan="6" class="academic-empty">Belum ada data gelombang.</td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($waves as $wave): ?>
                                <tr>
                                    <td class="academic-year-name"><?= e($wave['nama']) ?></td>
                                    <td><?= e($wave['tahun_ajaran']) ?></td>
                                    <td><?= e(date('d/m/Y', strtotime($wave['tanggal_buka']))) ?></td>
                                    <td><?= e(date('d/m/Y', strtotime($wave['tanggal_tutup']))) ?></td>
                                    <td>
                                        <?php if ((int) $wave['is_active'] === 1): ?>
                                            <span class="academic-status is-active">Aktif</span>
                                        <?php else: ?>
                                            <span class="academic-status">Tidak aktif</span>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <div class="academic-actions">
                                            <a class="academic-button is-secondary"
                                               href="<?= e($baseUrl . '/admin/gelombang/edit.php?id=' . (int) $wave['id']) ?>">Edit</a>
                                            <form method="post" action="<?= e($baseUrl . '/admin/gelombang/delete.php') ?>"
                                                  onsubmit="return confirm('Yakin ingin menghapus gelombang ini?');">
                                                <?= csrf_field() ?>
                                                <input type="hidden" name="id" value="<?= e((string) $wave['id']) ?>">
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
gelombang_layout_end();
