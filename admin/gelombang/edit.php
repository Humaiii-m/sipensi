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
    set_flash('error', 'ID gelombang tidak valid.');
    redirect('admin/gelombang/index.php');
}

$waveStatement = $mysqli->prepare(
    'SELECT id, tahun_ajaran_id, nama, tanggal_buka, tanggal_tutup, is_active
     FROM gelombang
     WHERE id = ?
     LIMIT 1'
);
$waveStatement->bind_param('i', $id);
$waveStatement->execute();
$wave = $waveStatement->get_result()->fetch_assoc();
$waveStatement->close();

if ($wave === null) {
    set_flash('error', 'Gelombang tidak ditemukan.');
    redirect('admin/gelombang/index.php');
}

$yearStatement = $mysqli->prepare(
    'SELECT id, nama
     FROM tahun_ajaran
     ORDER BY tanggal_mulai DESC, id DESC'
);
$yearStatement->execute();
$yearResult = $yearStatement->get_result();
$academicYears = $yearResult->fetch_all(MYSQLI_ASSOC);
$yearResult->free();
$yearStatement->close();

$nama = $wave['nama'];
$tanggalBuka = $wave['tanggal_buka'];
$tanggalTutup = $wave['tanggal_tutup'];
$tahunAjaranId = (int) $wave['tahun_ajaran_id'];
$isActive = (int) $wave['is_active'] === 1;
$errorMessage = null;

if (is_post()) {
    $nama = post_string('nama');
    $tanggalBuka = post_string('tanggal_buka');
    $tanggalTutup = post_string('tanggal_tutup');
    $yearValue = $_POST['tahun_ajaran_id'] ?? null;
    $yearId = is_string($yearValue)
        ? filter_var($yearValue, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]])
        : false;
    $tahunAjaranId = is_int($yearId) ? $yearId : null;
    $activeValue = $_POST['is_active'] ?? null;
    $isActive = $activeValue === '1';

    if (
        !post_value_is_string('nama')
        || !post_value_is_string('tanggal_buka')
        || !post_value_is_string('tanggal_tutup')
        || !is_int($yearId)
        || (isset($_POST['is_active']) && (!is_string($activeValue) || $activeValue !== '1'))
    ) {
        $errorMessage = 'Data gelombang tidak valid. Periksa kembali semua isian.';
    } else {
        $errorMessage = gelombang_validate($nama, $tanggalBuka, $tanggalTutup);
    }

    if ($errorMessage === null && !gelombang_tahun_ajaran_exists($yearId)) {
        $errorMessage = 'Tahun ajaran yang dipilih tidak ditemukan.';
    }

    if ($errorMessage === null) {
        $duplicate = $mysqli->prepare(
            'SELECT id
             FROM gelombang
             WHERE tahun_ajaran_id = ? AND nama = ? AND id <> ?
             LIMIT 1'
        );
        $duplicate->bind_param('isi', $yearId, $nama, $id);
        $duplicate->execute();
        $duplicate->store_result();
        $alreadyExists = $duplicate->num_rows > 0;
        $duplicate->close();

        if ($alreadyExists) {
            $errorMessage = 'Nama gelombang tersebut sudah digunakan pada tahun ajaran yang dipilih.';
        } else {
            try {
                $update = $mysqli->prepare(
                    'UPDATE gelombang
                     SET tahun_ajaran_id = ?, nama = ?, tanggal_buka = ?, tanggal_tutup = ?, is_active = ?
                     WHERE id = ?'
                );
                $activeFlag = $isActive ? 1 : 0;
                $update->bind_param('isssii', $yearId, $nama, $tanggalBuka, $tanggalTutup, $activeFlag, $id);
                $update->execute();
                $update->close();

                set_flash('success', 'Gelombang berhasil diperbarui.');
                redirect('admin/gelombang/index.php');
            } catch (mysqli_sql_exception $exception) {
                if ($exception->getCode() === 1062) {
                    $errorMessage = 'Nama gelombang tersebut sudah digunakan pada tahun ajaran yang dipilih.';
                } elseif ($exception->getCode() === 1452) {
                    $errorMessage = 'Tahun ajaran yang dipilih tidak lagi tersedia.';
                } else {
                    throw $exception;
                }
            }
        }
    }
}

gelombang_layout_start('Edit Gelombang', $admin);
?>
        <section class="admin-section">
            <div class="academic-panel">
                <div class="academic-panel-heading">
                    <p class="admin-kicker">DATA PENERIMAAN</p>
                    <h2>Edit gelombang PPDB</h2>
                    <p>Perbarui tahun ajaran, rentang pendaftaran, atau status gelombang.</p>
                </div>

                <?php if ($errorMessage !== null): ?>
                    <div class="academic-alert is-error" role="alert"><?= e($errorMessage) ?></div>
                <?php endif; ?>

                <form class="academic-form" method="post" action="<?= e(rtrim(BASE_URL, '/') . '/admin/gelombang/edit.php') ?>">
                    <?= csrf_field() ?>
                    <input type="hidden" name="id" value="<?= e((string) $id) ?>">
                    <div class="form-field">
                        <label for="nama">Nama gelombang</label>
                        <input id="nama" name="nama" type="text" maxlength="80" required
                               value="<?= e($nama) ?>" placeholder="Gelombang 1">
                    </div>
                    <div class="form-field">
                        <label for="tahun_ajaran_id">Tahun ajaran</label>
                        <select class="academic-select" id="tahun_ajaran_id" name="tahun_ajaran_id" required>
                            <option value="">Pilih tahun ajaran</option>
                            <?php foreach ($academicYears as $academicYear): ?>
                                <option value="<?= e((string) $academicYear['id']) ?>"
                                    <?= $tahunAjaranId === (int) $academicYear['id'] ? 'selected' : '' ?>>
                                    <?= e($academicYear['nama']) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="academic-form-grid">
                        <div class="form-field">
                            <label for="tanggal_buka">Tanggal mulai</label>
                            <input id="tanggal_buka" name="tanggal_buka" type="date" required
                                   value="<?= e($tanggalBuka) ?>">
                        </div>
                        <div class="form-field">
                            <label for="tanggal_tutup">Tanggal selesai</label>
                            <input id="tanggal_tutup" name="tanggal_tutup" type="date" required
                                   value="<?= e($tanggalTutup) ?>">
                        </div>
                    </div>
                    <label class="academic-checkbox">
                        <input type="checkbox" name="is_active" value="1" <?= $isActive ? 'checked' : '' ?>>
                        <span>Aktifkan gelombang ini</span>
                    </label>
                    <div class="academic-form-actions">
                        <button class="academic-button" type="submit">Simpan Perubahan</button>
                        <a class="academic-button is-secondary" href="<?= e(rtrim(BASE_URL, '/') . '/admin/gelombang/index.php') ?>">Batal</a>
                    </div>
                </form>
            </div>
        </section>
<?php
gelombang_layout_end();
