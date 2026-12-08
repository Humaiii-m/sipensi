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
$id = is_string($idValue)
    ? filter_var($idValue, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]])
    : false;
if (!is_int($id)) {
    set_flash('error', 'ID jalur tidak valid.');
    redirect('admin/jalur/index.php');
}

$statement = $mysqli->prepare(
    'SELECT id, nama, deskripsi, is_active
     FROM jalur_pendaftaran
     WHERE id = ?
     LIMIT 1'
);
$statement->bind_param('i', $id);
$statement->execute();
$path = $statement->get_result()->fetch_assoc();
$statement->close();

if ($path === null) {
    set_flash('error', 'Jalur pendaftaran tidak ditemukan.');
    redirect('admin/jalur/index.php');
}

$nama = $path['nama'];
$deskripsi = $path['deskripsi'] ?? '';
$isActive = (int) $path['is_active'] === 1;
$errorMessage = null;

if (is_post()) {
    $nama = post_string('nama');
    $deskripsi = post_string('deskripsi');
    $activeValue = $_POST['is_active'] ?? null;
    $isActive = $activeValue === '1';

    if (
        !post_value_is_string('nama')
        || !post_value_is_string('deskripsi')
        || (isset($_POST['is_active']) && (!is_string($activeValue) || $activeValue !== '1'))
    ) {
        $errorMessage = 'Data jalur tidak valid. Periksa kembali isian.';
    } else {
        $errorMessage = jalur_validate($nama, $deskripsi);
    }

    if ($errorMessage === null) {
        $duplicate = $mysqli->prepare(
            'SELECT id
             FROM jalur_pendaftaran
             WHERE nama = ? AND id <> ?
             LIMIT 1'
        );
        $duplicate->bind_param('si', $nama, $id);
        $duplicate->execute();
        $duplicate->store_result();
        $alreadyExists = $duplicate->num_rows > 0;
        $duplicate->close();

        if ($alreadyExists) {
            $errorMessage = 'Nama jalur tersebut sudah terdaftar.';
        } else {
            try {
                $update = $mysqli->prepare(
                    'UPDATE jalur_pendaftaran
                     SET nama = ?, deskripsi = ?, is_active = ?
                     WHERE id = ?'
                );
                $descriptionValue = $deskripsi === '' ? null : $deskripsi;
                $activeFlag = $isActive ? 1 : 0;
                $update->bind_param('ssii', $nama, $descriptionValue, $activeFlag, $id);
                $update->execute();
                $update->close();

                set_flash('success', 'Jalur pendaftaran berhasil diperbarui.');
                redirect('admin/jalur/index.php');
            } catch (mysqli_sql_exception $exception) {
                if ($exception->getCode() !== 1062) {
                    throw $exception;
                }

                $errorMessage = 'Nama jalur tersebut sudah terdaftar.';
            }
        }
    }
}

jalur_layout_start('Edit Jalur', $admin);
?>
        <section class="admin-section">
            <div class="academic-panel">
                <div class="academic-panel-heading">
                    <p class="admin-kicker">DATA PENERIMAAN</p>
                    <h2>Edit jalur pendaftaran</h2>
                    <p>Perbarui nama, deskripsi, atau status jalur.</p>
                </div>

                <?php if ($errorMessage !== null): ?>
                    <div class="academic-alert is-error" role="alert"><?= e($errorMessage) ?></div>
                <?php endif; ?>

                <form class="academic-form" method="post" action="<?= e(rtrim(BASE_URL, '/') . '/admin/jalur/edit.php') ?>">
                    <?= csrf_field() ?>
                    <input type="hidden" name="id" value="<?= e((string) $id) ?>">
                    <div class="form-field">
                        <label for="nama">Nama jalur</label>
                        <input id="nama" name="nama" type="text" maxlength="80" required
                               value="<?= e($nama) ?>" placeholder="Reguler">
                    </div>
                    <div class="form-field">
                        <label for="deskripsi">Deskripsi (opsional)</label>
                        <textarea class="jalur-description" id="deskripsi" name="deskripsi"
                                  rows="5"><?= e($deskripsi) ?></textarea>
                    </div>
                    <label class="academic-checkbox">
                        <input type="checkbox" name="is_active" value="1" <?= $isActive ? 'checked' : '' ?>>
                        <span>Aktifkan jalur ini</span>
                    </label>
                    <div class="academic-form-actions">
                        <button class="academic-button" type="submit">Simpan Perubahan</button>
                        <a class="academic-button is-secondary" href="<?= e(rtrim(BASE_URL, '/') . '/admin/jalur/index.php') ?>">Batal</a>
                    </div>
                </form>
            </div>
        </section>
<?php
jalur_layout_end();
