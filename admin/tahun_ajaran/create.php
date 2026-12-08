<?php

declare(strict_types=1);

require_once __DIR__ . '/_bootstrap.php';
require_once __DIR__ . '/_layout.php';

$nama = '';
$tanggalMulai = '';
$tanggalSelesai = '';
$isActive = false;
$errorMessage = null;

if (is_post()) {
    require_valid_csrf();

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
        $duplicate = $mysqli->prepare('SELECT id FROM tahun_ajaran WHERE nama = ? LIMIT 1');
        $duplicate->bind_param('s', $nama);
        $duplicate->execute();
        $duplicate->store_result();
        $alreadyExists = $duplicate->num_rows > 0;
        $duplicate->close();

        if ($alreadyExists) {
            $errorMessage = 'Tahun ajaran tersebut sudah terdaftar.';
        } else {
            try {
                $insert = $mysqli->prepare(
                    'INSERT INTO tahun_ajaran (nama, tanggal_mulai, tanggal_selesai, is_active)
                     VALUES (?, ?, ?, ?)'
                );
                $activeFlag = $isActive ? 1 : 0;
                $insert->bind_param('sssi', $nama, $tanggalMulai, $tanggalSelesai, $activeFlag);
                $insert->execute();
                $insert->close();

                set_flash('success', 'Tahun ajaran berhasil ditambahkan.');
                redirect('admin/tahun_ajaran/index.php');
            } catch (mysqli_sql_exception $exception) {
                if ($exception->getCode() !== 1062) {
                    throw $exception;
                }

                $errorMessage = 'Tahun ajaran tersebut sudah terdaftar.';
            }
        }
    }
} elseif (!in_array($_SERVER['REQUEST_METHOD'] ?? 'GET', ['GET', 'HEAD'], true)) {
    http_response_code(405);
    header('Allow: GET, HEAD, POST');
    exit('Metode permintaan tidak diizinkan.');
}

tahun_ajaran_layout_start('Tambah Tahun Ajaran', $admin);
?>
        <section class="admin-section">
            <div class="academic-panel">
                <div class="academic-panel-heading">
                    <p class="admin-kicker">DATA PERIODE AKADEMIK</p>
                    <h2>Tambah tahun ajaran</h2>
                    <p>Lengkapi nama periode dan rentang tanggalnya.</p>
                </div>

                <?php if ($errorMessage !== null): ?>
                    <div class="academic-alert is-error" role="alert"><?= e($errorMessage) ?></div>
                <?php endif; ?>

                <form class="academic-form" method="post" action="<?= e(rtrim(BASE_URL, '/') . '/admin/tahun_ajaran/create.php') ?>">
                    <?= csrf_field() ?>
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
                        <button class="academic-button" type="submit">Simpan Tahun Ajaran</button>
                        <a class="academic-button is-secondary" href="<?= e(rtrim(BASE_URL, '/') . '/admin/tahun_ajaran/index.php') ?>">Batal</a>
                    </div>
                </form>
            </div>
        </section>
<?php
tahun_ajaran_layout_end();
