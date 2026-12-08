<?php

declare(strict_types=1);

require_once __DIR__ . '/_bootstrap.php';
require_once __DIR__ . '/_layout.php';

if (!in_array($_SERVER['REQUEST_METHOD'] ?? 'GET', ['GET', 'HEAD'], true)) {
    http_response_code(405);
    header('Allow: GET, HEAD');
    exit('Metode permintaan tidak diizinkan.');
}

$childId = anak_validate_id(get_string('id'));
if ($childId === null) {
    set_flash('error', 'ID biodata anak tidak valid.');
    redirect('pendaftar/anak/index.php');
}

$child = anak_find_owned_child($childId);
if ($child === null) {
    set_flash('error', 'Biodata anak tidak ditemukan.');
    redirect('pendaftar/anak/index.php');
}

$countStatement = $mysqli->prepare(
    'SELECT COUNT(*) AS total
     FROM pendaftaran p
     INNER JOIN calon_siswa cs ON cs.id = p.calon_siswa_id
     WHERE p.calon_siswa_id = ? AND cs.pendaftar_id = ?'
);
$countStatement->bind_param('ii', $childId, $pendaftarId);
$countStatement->execute();
$registrationCount = (int) $countStatement->get_result()->fetch_assoc()['total'];
$countStatement->close();

$successMessage = get_flash('success');
$errorMessage = get_flash('error');
$baseUrl = rtrim(BASE_URL, '/');
$genderLabel = $child['jenis_kelamin'] === 'L'
    ? 'Laki-laki'
    : ($child['jenis_kelamin'] === 'P' ? 'Perempuan' : 'Belum diisi');

$detailFields = [
    'Nama lengkap' => $child['nama_lengkap'],
    'NISN' => $child['nisn'],
    'NIK' => $child['nik'],
    'Jenis kelamin' => $genderLabel,
    'Tempat lahir' => $child['tempat_lahir'],
    'Tanggal lahir' => $child['tanggal_lahir'] !== null
        ? date('d/m/Y', strtotime($child['tanggal_lahir']))
        : null,
    'Alamat' => $child['alamat'],
    'Asal sekolah' => $child['asal_sekolah'],
    'Nomor HP calon siswa' => $child['no_hp'],
    'Nama ayah' => $child['nama_ayah'],
    'Nama ibu' => $child['nama_ibu'],
    'Nomor HP orang tua' => $child['no_hp_orang_tua'],
];

anak_layout_start('Detail Biodata Anak', $registrantProfile);
?>
        <section class="admin-section">
            <?php if ($successMessage !== null): ?>
                <div class="academic-alert is-success" role="status"><?= e($successMessage) ?></div>
            <?php endif; ?>
            <?php if ($errorMessage !== null): ?>
                <div class="academic-alert is-error" role="alert"><?= e($errorMessage) ?></div>
            <?php endif; ?>

            <div class="academic-panel">
                <div class="academic-panel-heading">
                    <p class="admin-kicker">DATA CALON SISWA</p>
                    <h2><?= e($child['nama_lengkap']) ?></h2>
                    <p><?= e((string) $registrationCount) ?> pendaftaran terkait</p>
                </div>

                <dl class="registrant-biodata-details">
                    <?php foreach ($detailFields as $label => $value): ?>
                        <div>
                            <dt><?= e($label) ?></dt>
                            <dd><?= $value !== null && $value !== '' ? e($value) : 'Belum diisi' ?></dd>
                        </div>
                    <?php endforeach; ?>
                </dl>

                <?php if ($registrationCount > 0): ?>
                    <div class="academic-alert is-error" role="status">
                        Biodata tidak dapat dihapus karena sudah digunakan oleh pendaftaran.
                    </div>
                <?php endif; ?>

                <div class="academic-form-actions">
                    <a class="academic-button" href="<?= e($baseUrl . '/pendaftar/anak/edit.php?id=' . $childId) ?>">Edit Biodata</a>
                    <a class="academic-button is-secondary" href="<?= e($baseUrl . '/pendaftar/anak/index.php') ?>">Kembali ke Daftar</a>
                    <?php if ($registrationCount === 0): ?>
                        <form method="post" action="<?= e($baseUrl . '/pendaftar/anak/delete.php') ?>"
                              onsubmit="return confirm('Hapus biodata anak ini?');">
                            <?= csrf_field() ?>
                            <input type="hidden" name="id" value="<?= e((string) $childId) ?>">
                            <button class="academic-button is-danger" type="submit">Hapus Biodata</button>
                        </form>
                    <?php endif; ?>
                </div>
            </div>
        </section>
<?php
anak_layout_end();
