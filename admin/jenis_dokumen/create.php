<?php

declare(strict_types=1);

require_once __DIR__ . '/_bootstrap.php';
require_once __DIR__ . '/_layout.php';

if (!in_array($_SERVER['REQUEST_METHOD'] ?? 'GET', ['GET', 'HEAD', 'POST'], true)) {
    http_response_code(405);
    header('Allow: GET, HEAD, POST');
    exit('Metode permintaan tidak diizinkan.');
}

$nama = '';
$deskripsi = '';
$wajib = true;
$formatDiizinkan = 'pdf,jpg,jpeg,png';
$ukuranMaksMb = 2;
$isActive = true;
$errorMessage = null;

if (is_post()) {
    require_valid_csrf();

    $nama = post_string('nama');
    $deskripsi = post_string('deskripsi');
    $formatInput = post_string('format_diizinkan');
    $normalizedFormats = jenis_dokumen_normalize_formats($formatInput);
    if ($normalizedFormats !== null) {
        $formatDiizinkan = $normalizedFormats;
    } else {
        $formatDiizinkan = $formatInput;
    }

    $sizeValue = $_POST['ukuran_maks_mb'] ?? null;
    $size = is_string($sizeValue)
        ? filter_var($sizeValue, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 255]])
        : false;
    if (is_int($size)) {
        $ukuranMaksMb = $size;
    }

    $requiredValue = $_POST['wajib'] ?? null;
    $wajib = $requiredValue === '1';
    $activeValue = $_POST['is_active'] ?? null;
    $isActive = $activeValue === '1';

    if (
        !post_value_is_string('nama')
        || !post_value_is_string('deskripsi')
        || !post_value_is_string('format_diizinkan')
        || !is_int($size)
        || (isset($_POST['wajib']) && (!is_string($requiredValue) || $requiredValue !== '1'))
        || (isset($_POST['is_active']) && (!is_string($activeValue) || $activeValue !== '1'))
    ) {
        $errorMessage = 'Data jenis dokumen tidak valid. Periksa kembali semua isian.';
    } else {
        $errorMessage = jenis_dokumen_validate($nama, $deskripsi);
        if ($errorMessage === null && $normalizedFormats === null) {
            $errorMessage = 'Format harus berupa ekstensi file yang dipisahkan koma, maksimal 100 karakter.';
        }
    }

    if ($errorMessage === null) {
        $duplicate = $mysqli->prepare('SELECT id FROM jenis_dokumen WHERE nama = ? LIMIT 1');
        $duplicate->bind_param('s', $nama);
        $duplicate->execute();
        $duplicate->store_result();
        $alreadyExists = $duplicate->num_rows > 0;
        $duplicate->close();

        if ($alreadyExists) {
            $errorMessage = 'Nama jenis dokumen tersebut sudah terdaftar.';
        } else {
            try {
                $insert = $mysqli->prepare(
                    'INSERT INTO jenis_dokumen
                        (nama, deskripsi, wajib, format_diizinkan, ukuran_maks_mb, is_active)
                     VALUES (?, ?, ?, ?, ?, ?)'
                );
                $descriptionValue = $deskripsi === '' ? null : $deskripsi;
                $requiredFlag = $wajib ? 1 : 0;
                $activeFlag = $isActive ? 1 : 0;
                $insert->bind_param(
                    'ssisii',
                    $nama,
                    $descriptionValue,
                    $requiredFlag,
                    $formatDiizinkan,
                    $ukuranMaksMb,
                    $activeFlag
                );
                $insert->execute();
                $insert->close();

                set_flash('success', 'Jenis dokumen berhasil ditambahkan.');
                redirect('admin/jenis_dokumen/index.php');
            } catch (mysqli_sql_exception $exception) {
                if ($exception->getCode() !== 1062) {
                    throw $exception;
                }

                $errorMessage = 'Nama jenis dokumen tersebut sudah terdaftar.';
            }
        }
    }
}

jenis_dokumen_layout_start('Tambah Jenis Dokumen', $admin);
?>
        <section class="admin-section">
            <div class="academic-panel">
                <div class="academic-panel-heading">
                    <p class="admin-kicker">PERSYARATAN PENDAFTARAN</p>
                    <h2>Tambah jenis dokumen</h2>
                    <p>Atur nama, kewajiban, format file, dan batas ukuran dokumen.</p>
                </div>

                <?php if ($errorMessage !== null): ?>
                    <div class="academic-alert is-error" role="alert"><?= e($errorMessage) ?></div>
                <?php endif; ?>

                <form class="academic-form" method="post" action="<?= e(rtrim(BASE_URL, '/') . '/admin/jenis_dokumen/create.php') ?>">
                    <?= csrf_field() ?>
                    <div class="form-field">
                        <label for="nama">Nama jenis dokumen</label>
                        <input id="nama" name="nama" type="text" maxlength="100" required
                               value="<?= e($nama) ?>" placeholder="Kartu Keluarga">
                    </div>
                    <div class="form-field">
                        <label for="deskripsi">Deskripsi (opsional)</label>
                        <textarea class="jenis-dokumen-description-input" id="deskripsi" name="deskripsi"
                                  rows="5"><?= e($deskripsi) ?></textarea>
                    </div>
                    <div class="academic-form-grid">
                        <div class="form-field">
                            <label for="format_diizinkan">Format file yang diizinkan</label>
                            <input id="format_diizinkan" name="format_diizinkan" type="text" maxlength="100" required
                                   value="<?= e($formatDiizinkan) ?>" placeholder="pdf,jpg,png">
                            <span class="academic-help">Masukkan ekstensi dipisahkan koma, tanpa titik.</span>
                        </div>
                        <div class="form-field">
                            <label for="ukuran_maks_mb">Ukuran maksimal (MB)</label>
                            <input id="ukuran_maks_mb" name="ukuran_maks_mb" type="number" min="1" max="255" step="1" required
                                   value="<?= e((string) $ukuranMaksMb) ?>">
                        </div>
                    </div>
                    <div class="academic-form-grid">
                        <label class="academic-checkbox">
                            <input type="checkbox" name="wajib" value="1" <?= $wajib ? 'checked' : '' ?>>
                            <span>Dokumen wajib</span>
                        </label>
                        <label class="academic-checkbox">
                            <input type="checkbox" name="is_active" value="1" <?= $isActive ? 'checked' : '' ?>>
                            <span>Aktifkan jenis dokumen</span>
                        </label>
                    </div>
                    <div class="academic-form-actions">
                        <button class="academic-button" type="submit">Simpan Jenis Dokumen</button>
                        <a class="academic-button is-secondary" href="<?= e(rtrim(BASE_URL, '/') . '/admin/jenis_dokumen/index.php') ?>">Batal</a>
                    </div>
                </form>
            </div>
        </section>
<?php
jenis_dokumen_layout_end();
