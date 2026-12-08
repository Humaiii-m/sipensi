<?php

declare(strict_types=1);

require_once __DIR__ . '/_bootstrap.php';
require_once __DIR__ . '/_layout.php';

$roles = admin_users_role_map();
$search = get_string('q');
$roleFilter = get_string('role');
if (!array_key_exists($roleFilter, $roles)) {
    $roleFilter = '';
}

$searchPattern = '%' . $search . '%';
$searchFilter = $search === '' ? null : $search;
$searchPatternFilter = $search === '' ? null : $searchPattern;
$roleFilterValue = $roleFilter === '' ? null : $roleFilter;
$statement = $mysqli->prepare(
    'SELECT u.id, u.name, u.email, u.is_active, r.name AS role_name, p.no_hp
     FROM users u
     INNER JOIN roles r ON r.id = u.role_id
     LEFT JOIN pendaftar p ON p.id = u.pendaftar_id
     WHERE (? IS NULL OR u.name LIKE ? OR u.email LIKE ? OR p.no_hp LIKE ?)
       AND (? IS NULL OR r.name = ?)
     ORDER BY u.name ASC, u.id ASC'
);
$statement->bind_param(
    'ssssss',
    $searchFilter,
    $searchPatternFilter,
    $searchPatternFilter,
    $searchPatternFilter,
    $roleFilterValue,
    $roleFilterValue
);
$statement->execute();
$result = $statement->get_result();
$users = $result->fetch_all(MYSQLI_ASSOC);
$result->free();
$statement->close();

$successMessage = get_flash('success');
$errorMessage = get_flash('error');
$currentUserId = (int) $admin['id'];
$baseUrl = rtrim(BASE_URL, '/');

admin_users_layout_start('Manajemen Pengguna', $admin);
?>
        <section class="admin-section" aria-labelledby="users-title">
            <div class="admin-section-heading academic-section-heading">
                <div>
                    <p class="admin-kicker">MANAJEMEN AKUN</p>
                    <h2 id="users-title">Daftar pengguna</h2>
                </div>
                <a class="academic-button" href="<?= e($baseUrl . '/admin/users/create.php') ?>">Tambah Pengguna</a>
            </div>

            <?php if ($successMessage !== null): ?>
                <div class="academic-alert is-success" role="status"><?= e($successMessage) ?></div>
            <?php endif; ?>
            <?php if ($errorMessage !== null): ?>
                <div class="academic-alert is-error" role="alert"><?= e($errorMessage) ?></div>
            <?php endif; ?>

            <form class="academic-form academic-user-filter" method="get" action="<?= e($baseUrl . '/admin/users/index.php') ?>">
                <div class="academic-form-grid">
                    <div class="form-field">
                        <label for="q">Cari pengguna</label>
                        <input id="q" name="q" type="search" value="<?= e($search) ?>" placeholder="Nama, email, atau telepon">
                    </div>
                    <div class="form-field">
                        <label for="role">Filter role</label>
                        <select class="academic-select" id="role" name="role">
                            <option value="">Semua role</option>
                            <?php foreach ($roles as $roleName => $roleId): ?>
                                <option value="<?= e($roleName) ?>" <?= $roleFilter === $roleName ? 'selected' : '' ?>>
                                    <?= e(admin_users_role_label($roleName)) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>
                <div class="academic-form-actions">
                    <button class="academic-button" type="submit">Terapkan Filter</button>
                    <a class="academic-button is-secondary" href="<?= e($baseUrl . '/admin/users/index.php') ?>">Reset</a>
                </div>
            </form>

            <div class="committee-table-wrap">
                <table class="committee-table academic-table admin-users-table">
                    <thead>
                        <tr>
                            <th scope="col">Nama</th>
                            <th scope="col">Email</th>
                            <th scope="col">Nomor Telepon</th>
                            <th scope="col">Role</th>
                            <th scope="col">Status</th>
                            <th scope="col">Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if ($users === []): ?>
                            <tr>
                                <td colspan="6" class="academic-empty">Tidak ada pengguna yang cocok dengan filter.</td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($users as $user): ?>
                                <tr>
                                    <td class="academic-year-name"><?= e($user['name']) ?></td>
                                    <td><?= e($user['email']) ?></td>
                                    <td><?= is_string($user['no_hp']) && $user['no_hp'] !== '' ? e($user['no_hp']) : '—' ?></td>
                                    <td><?= e(admin_users_role_label($user['role_name'])) ?></td>
                                    <td>
                                        <?php if ((int) $user['is_active'] === 1): ?>
                                            <span class="academic-status is-active">Aktif</span>
                                        <?php else: ?>
                                            <span class="academic-status">Nonaktif</span>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <div class="academic-actions">
                                            <a class="academic-button is-secondary"
                                               href="<?= e($baseUrl . '/admin/users/edit.php?id=' . (int) $user['id']) ?>">Edit</a>
                                            <?php if ((int) $user['id'] === $currentUserId): ?>
                                                <span class="academic-status">Akun Anda</span>
                                            <?php else: ?>
                                                <form method="post" action="<?= e($baseUrl . '/admin/users/delete.php') ?>"
                                                      onsubmit="return confirm('Hapus pengguna ini secara permanen? Tindakan ini tidak dapat dibatalkan.');">
                                                    <?= csrf_field() ?>
                                                    <input type="hidden" name="id" value="<?= e((string) $user['id']) ?>">
                                                    <input type="hidden" name="action" value="delete">
                                                    <button class="academic-button is-danger" type="submit">Hapus Pengguna</button>
                                                </form>
                                                <?php if ((int) $user['is_active'] === 1): ?>
                                                    <form method="post" action="<?= e($baseUrl . '/admin/users/delete.php') ?>"
                                                          onsubmit="return confirm('Nonaktifkan akun pengguna ini? Data dan riwayat tetap dipertahankan.');">
                                                        <?= csrf_field() ?>
                                                        <input type="hidden" name="id" value="<?= e((string) $user['id']) ?>">
                                                        <input type="hidden" name="action" value="deactivate">
                                                        <button class="academic-button is-secondary" type="submit">Nonaktifkan</button>
                                                    </form>
                                                <?php else: ?>
                                                    <span class="academic-status">Sudah nonaktif</span>
                                                <?php endif; ?>
                                            <?php endif; ?>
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
admin_users_layout_end();
