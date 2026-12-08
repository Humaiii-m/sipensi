<?php

declare(strict_types=1);

require_once __DIR__ . '/_bootstrap.php';
require_once __DIR__ . '/_layout.php';

$statement = $mysqli->prepare(
    'SELECT id, nama, deskripsi, is_active
     FROM jalur_pendaftaran
     ORDER BY nama ASC, id ASC'
);
$statement->execute();
$result = $statement->get_result();
$paths = $result->fetch_all(MYSQLI_ASSOC);
$result->free();
$statement->close();

$successMessage = get_flash('success');
$errorMessage = get_flash('error');
$baseUrl = rtrim(BASE_URL, '/');

jalur_layout_start('Jalur Pendaftaran', $admin);
?>
        <section class="admin-section" aria-labelledby="paths-title">
            <div class="admin-section-heading academic-section-heading">
                <div>
                    <p class="admin-kicker">MANAJEMEN PENERIMAAN</p>
                    <h2 id="paths-title">Daftar jalur pendaftaran</h2>
                </div>
                <div class="academic-actions">
                    <a class="academic-button is-secondary" href="<?= e($baseUrl . '/admin/dashboard.php') ?>">
                        Kembali ke Dashboard Admin
                    </a>
                    <a class="academic-button" href="<?= e($baseUrl . '/admin/jalur/create.php') ?>">Tambah Jalur</a>
                </div>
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
                            <th scope="col">Nama Jalur</th>
                            <th scope="col">Deskripsi</th>
                            <th scope="col">Status</th>
                            <th scope="col">Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if ($paths === []): ?>
                            <tr>
                                <td colspan="4" class="academic-empty">Belum ada data jalur pendaftaran.</td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($paths as $path): ?>
                                <tr>
                                    <td class="academic-year-name"><?= e($path['nama']) ?></td>
                                    <td class="jalur-description-cell">
                                        <?= $path['deskripsi'] !== null && $path['deskripsi'] !== ''
                                            ? e($path['deskripsi'])
                                            : '—' ?>
                                    </td>
                                    <td>
                                        <?php if ((int) $path['is_active'] === 1): ?>
                                            <span class="academic-status is-active">Aktif</span>
                                        <?php else: ?>
                                            <span class="academic-status">Tidak aktif</span>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <div class="academic-actions">
                                            <a class="academic-button is-secondary"
                                               href="<?= e($baseUrl . '/admin/jalur/edit.php?id=' . (int) $path['id']) ?>">Edit</a>
                                            <form method="post" action="<?= e($baseUrl . '/admin/jalur/delete.php') ?>"
                                                  onsubmit="return confirm('Yakin ingin menghapus jalur ini?');">
                                                <?= csrf_field() ?>
                                                <input type="hidden" name="id" value="<?= e((string) $path['id']) ?>">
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
jalur_layout_end();
