<?php

declare(strict_types=1);

require_once __DIR__ . '/_bootstrap.php';
require_once __DIR__ . '/_layout.php';

if (!in_array($_SERVER['REQUEST_METHOD'] ?? 'GET', ['GET', 'HEAD', 'POST'], true)) {
    http_response_code(405);
    header('Allow: GET, HEAD, POST');
    exit('Metode permintaan tidak diizinkan.');
}

if (is_post()) {
    require_valid_csrf();
}

$idValue = is_post() ? ($_POST['id'] ?? null) : get_string('id');
$id = is_string($idValue) ? filter_var($idValue, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) : false;
if (!is_int($id)) {
    set_flash('error', 'ID tahun ajaran tidak valid.');
    redirect('admin/tahun_ajaran/index.php');
}

$statement = $mysqli->prepare(
    'SELECT id, nama, tanggal_mulai, tanggal_selesai, is_active
     FROM tahun_ajaran
     WHERE id = ?
     LIMIT 1'
);
$statement->bind_param('i', $id);
$statement->execute();
$year = $statement->get_result()->fetch_assoc();
$statement->close();

if ($year === null) {
    set_flash('error', 'Tahun ajaran tidak ditemukan.');
    redirect('admin/tahun_ajaran/index.php');
}

$nama = $year['nama'];
$tanggalMulai = $year['tanggal_mulai'];
$tanggalSelesai = $year['tanggal_selesai'];
$isActive = (int) $year['is_active'] === 1;
$errorMessage = null;

if (is_post()) {
    $nama = post_string('nama');
    $tanggalMulai = post_string('tanggal_mulai');
    $tanggalSelesai = post_string('tanggal_selesai');
    $activeValue = $_POST['is_active'] ?? null;
    $isActive = $activeValue === '1';

    if (
        (isset($_POST['is_active']) && (!is_string($activeValue) || $activeValue !== '1'))
        || !post_value_is_string('nama')
        || !post_value_is_string('tanggal_mulai')
        || !post_value_is_string('tanggal_selesai')
    ) {
        $errorMessage = 'Data tahun ajaran tidak valid.';
    } else {
        $errorMessage = tahun_ajaran_validate($nama, $tanggalMulai, $tanggalSelesai);
    }

    if ($errorMessage === null) {
        $duplicate = $mysqli->prepare('SELECT id FROM tahun_ajaran WHERE nama = ? AND id <> ? LIMIT 1');
        $duplicate->bind_param('si', $nama, $id);
        $duplicate->execute();
        $duplicate->store_result();
        $alreadyExists = $duplicate->num_rows > 0;
        $duplicate->close();

        if ($alreadyExists) {
            $errorMessage = 'Tahun ajaran tersebut sudah terdaftar.';
        } else {
            try {
                $update = $mysqli->prepare(
                    'UPDATE tahun_ajaran
                     SET nama = ?, tanggal_mulai = ?, tanggal_selesai = ?, is_active = ?
                     WHERE id = ?'
                );
                $activeFlag = $isActive ? 1 : 0;
                $update->bind_param('sssii', $nama, $tanggalMulai, $tanggalSelesai, $activeFlag, $id);
                $update->execute();
                $update->close();

                set_flash('success', 'Tahun ajaran berhasil diperbarui.');
                redirect('admin/tahun_ajaran/index.php');
            } catch (mysqli_sql_exception $exception) {
                if ($exception->getCode() !== 1062) {
                    throw $exception;
                }

                $errorMessage = 'Tahun ajaran tersebut sudah terdaftar.';
            }
        }
    }
}

tahun_ajaran_layout_start('Edit Tahun Ajaran', $admin);
?>
        <section class="admin-section">
            <div class="academic-panel">
                <div class="academic-panel-heading">
                    <p class="admin-kicker">DATA PERIODE AKADEMIK</p>
                    <h2>Edit tahun ajaran</h2>
                    <p>Perbarui nama periode, rentang tanggal, atau status aktif.</p>
                </div>

                <?php if ($errorMessage !== null): ?>
                    <div class="academic-alert is-error" role="alert"><?= e($errorMessage) ?></div>
                <?php endif; ?>

                <form class="academic-form" method="post" action="<?= e(rtrim(BASE_URL, '/') . '/admin/tahun_ajaran/edit.php') ?>">
                    <?= csrf_field() ?>
                    <input type="hidden" name="id" value="<?= e((string) $id) ?>">
                    <div class="form-field">
                        <label for="nama">Tahun ajaran</label>
                        <input id="nama" name="nama" type="text" maxlength="20" required
                               placeholder="2026/2027" pattern="[0-9]{4}/[0-9]{4}"
                               value="<?= e($nama) ?>">
                        <span class="academic-help">Gunakan format YYYY/YYYY dengan tahun berurutan.</span>
                    </div>
                    <div class="academic-form-grid">
                        <div class="form-field">
                            <label for="tanggal_mulai">Tanggal mulai</label>
                            <input id="tanggal_mulai" name="tanggal_mulai" type="date" required
                                   value="<?= e($tanggalMulai) ?>">
                        </div>
                        <div class="form-field">
                            <label for="tanggal_selesai">Tanggal selesai</label>
                            <input id="tanggal_selesai" name="tanggal_selesai" type="date" required
                                   value="<?= e($tanggalSelesai) ?>">
                        </div>
                    </div>
                    <label class="academic-checkbox">
                        <input type="checkbox" name="is_active" value="1" <?= $isActive ? 'checked' : '' ?>>
                        <span>Tandai sebagai tahun ajaran aktif</span>
                    </label>
                    <div class="academic-form-actions">
                        <button class="academic-button" type="submit">Simpan Perubahan</button>
                        <a class="academic-button is-secondary" href="<?= e(rtrim(BASE_URL, '/') . '/admin/tahun_ajaran/index.php') ?>">Batal</a>
                    </div>
                </form>
            </div>
        </section>
<?php
tahun_ajaran_layout_end();
