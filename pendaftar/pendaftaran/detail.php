<?php

declare(strict_types=1);

require_once __DIR__ . '/_bootstrap.php';
require_once __DIR__ . '/_layout.php';

if (!in_array($_SERVER['REQUEST_METHOD'] ?? 'GET', ['GET', 'HEAD'], true)) {
    http_response_code(405);
    header('Allow: GET, HEAD');
    exit('Metode permintaan tidak diizinkan.');
}

$registrationId = pendaftaran_validate_id(get_string('id'));
if ($registrationId === null) {
    set_flash('error', 'ID pendaftaran tidak valid.');
    redirect('pendaftar/pendaftaran/index.php');
}

$registrationStatement = $mysqli->prepare(
    'SELECT p.id, p.nomor_pendaftaran, p.status, p.catatan_panitia, p.submitted_at,
            p.verified_at, p.decided_at, p.created_at, p.updated_at,
            cs.id AS calon_siswa_id, cs.nisn, cs.nik, cs.nama_lengkap, cs.jenis_kelamin,
            cs.tempat_lahir, cs.tanggal_lahir, cs.alamat, cs.asal_sekolah, cs.no_hp,
            cs.nama_ayah, cs.nama_ibu, cs.no_hp_orang_tua,
            ta.nama AS tahun_ajaran, g.nama AS gelombang, g.tanggal_buka, g.tanggal_tutup,
            jp.nama AS jalur
     FROM pendaftaran p
     INNER JOIN calon_siswa cs ON cs.id = p.calon_siswa_id
     INNER JOIN gelombang g ON g.id = p.gelombang_id
     INNER JOIN tahun_ajaran ta ON ta.id = g.tahun_ajaran_id
     INNER JOIN jalur_pendaftaran jp ON jp.id = p.jalur_id
     WHERE p.id = ?
       AND p.pendaftar_id = ?
       AND cs.pendaftar_id = ?
     LIMIT 1'
);
$registrationStatement->bind_param('iii', $registrationId, $pendaftarId, $pendaftarId);
$registrationStatement->execute();
$registration = $registrationStatement->get_result()->fetch_assoc();
$registrationStatement->close();

if ($registration === null) {
    set_flash('error', 'Pendaftaran tidak ditemukan.');
    redirect('pendaftar/pendaftaran/index.php');
}

$historyStatement = $mysqli->prepare(
    'SELECT rs.status_sebelumnya, rs.status_baru, rs.catatan, rs.created_at,
            u.name AS actor_name
     FROM riwayat_status rs
     INNER JOIN pendaftaran p ON p.id = rs.pendaftaran_id
     INNER JOIN calon_siswa cs ON cs.id = p.calon_siswa_id
     LEFT JOIN users u ON u.id = rs.actor_user_id
     WHERE p.id = ?
       AND p.pendaftar_id = ?
       AND cs.pendaftar_id = ?
     ORDER BY rs.created_at ASC, rs.id ASC'
);
$historyStatement->bind_param('iii', $registrationId, $pendaftarId, $pendaftarId);
$historyStatement->execute();
$history = $historyStatement->get_result()->fetch_all(MYSQLI_ASSOC);
$historyStatement->close();

$successMessage = get_flash('success');
$errorMessage = get_flash('error');
$baseUrl = rtrim(BASE_URL, '/');
$status = (string) $registration['status'];
$genderLabel = $registration['jenis_kelamin'] === 'L'
    ? 'Laki-laki'
    : ($registration['jenis_kelamin'] === 'P' ? 'Perempuan' : null);
$childFields = [
    'Nama lengkap' => $registration['nama_lengkap'],
    'NISN' => $registration['nisn'],
    'NIK' => $registration['nik'],
    'Jenis kelamin' => $genderLabel,
    'Tempat lahir' => $registration['tempat_lahir'],
    'Tanggal lahir' => $registration['tanggal_lahir'] !== null
        ? date('d/m/Y', strtotime($registration['tanggal_lahir']))
        : null,
    'Alamat' => $registration['alamat'],
    'Asal sekolah' => $registration['asal_sekolah'],
    'Nomor HP calon siswa' => $registration['no_hp'],
    'Nama ayah' => $registration['nama_ayah'],
    'Nama ibu' => $registration['nama_ibu'],
    'Nomor HP orang tua' => $registration['no_hp_orang_tua'],
];

pendaftaran_layout_start('Detail Pendaftaran', $registrantProfile);
?>
        <section class="admin-section">
            <?php if ($successMessage !== null): ?>
                <div class="academic-alert is-success" role="status"><?= e($successMessage) ?></div>
            <?php endif; ?>
            <?php if ($errorMessage !== null): ?>
                <div class="academic-alert is-error" role="alert"><?= e($errorMessage) ?></div>
            <?php endif; ?>

            <div class="academic-panel pendaftaran-detail-panel">
                <div class="academic-panel-heading">
                    <p class="admin-kicker"><?= e($registration['nomor_pendaftaran']) ?></p>
                    <h2><?= e($registration['nama_lengkap']) ?></h2>
                    <p>
                        Status:
                        <span class="committee-status-pill <?= e(pendaftaran_status_class($status)) ?>">
                            <?= e(pendaftaran_status_label($status)) ?>
                        </span>
                    </p>
                </div>

                <h3 class="registrant-detail-heading">Informasi pendaftaran</h3>
                <dl class="registrant-biodata-details">
                    <div><dt>Nomor pendaftaran</dt><dd><?= e($registration['nomor_pendaftaran']) ?></dd></div>
                    <div><dt>Tahun ajaran</dt><dd><?= e($registration['tahun_ajaran']) ?></dd></div>
                    <div><dt>Gelombang</dt><dd><?= e($registration['gelombang']) ?></dd></div>
                    <div>
                        <dt>Periode gelombang</dt>
                        <dd><?= e(date('d/m/Y', strtotime($registration['tanggal_buka']))) ?>–<?= e(date('d/m/Y', strtotime($registration['tanggal_tutup']))) ?></dd>
                    </div>
                    <div><dt>Jalur</dt><dd><?= e($registration['jalur']) ?></dd></div>
                    <div><dt>Tanggal daftar</dt><dd><?= e(date('d/m/Y H:i', strtotime($registration['created_at']))) ?></dd></div>
                    <div>
                        <dt>Tanggal dikirim</dt>
                        <dd><?= $registration['submitted_at'] !== null ? e(date('d/m/Y H:i', strtotime($registration['submitted_at']))) : 'Belum dikirim' ?></dd>
                    </div>
                    <?php if ($registration['verified_at'] !== null): ?>
                        <div>
                            <dt>Tanggal verifikasi</dt>
                            <dd><?= e(date('d/m/Y H:i', strtotime($registration['verified_at']))) ?></dd>
                        </div>
                    <?php endif; ?>
                    <?php if ($registration['decided_at'] !== null): ?>
                        <div>
                            <dt>Tanggal keputusan</dt>
                            <dd><?= e(date('d/m/Y H:i', strtotime($registration['decided_at']))) ?></dd>
                        </div>
                    <?php endif; ?>
                    <?php if ($registration['catatan_panitia'] !== null && $registration['catatan_panitia'] !== ''): ?>
                        <div class="registrant-detail-wide">
                            <dt>Catatan panitia</dt>
                            <dd><?= e($registration['catatan_panitia']) ?></dd>
                        </div>
                    <?php endif; ?>
                </dl>

                <h3 class="registrant-detail-heading">Biodata calon siswa</h3>
                <dl class="registrant-biodata-details">
                    <?php foreach ($childFields as $label => $value): ?>
                        <div class="<?= $label === 'Alamat' ? 'registrant-detail-wide' : '' ?>">
                            <dt><?= e($label) ?></dt>
                            <dd><?= $value !== null && $value !== '' ? e($value) : 'Belum diisi' ?></dd>
                        </div>
                    <?php endforeach; ?>
                </dl>

                <h3 class="registrant-detail-heading">Riwayat status</h3>
                <?php if ($history === []): ?>
                    <p class="registrant-history-empty">Belum ada riwayat status.</p>
                <?php else: ?>
                    <ol class="registrant-status-history">
                        <?php foreach ($history as $item): ?>
                            <li>
                                <div>
                                    <strong>
                                        <?= $item['status_sebelumnya'] !== null
                                            ? e(pendaftaran_status_label($item['status_sebelumnya'])) . ' → '
                                            : '' ?>
                                        <?= e(pendaftaran_status_label($item['status_baru'])) ?>
                                    </strong>
                                    <span>
                                        <?= e(date('d/m/Y H:i', strtotime($item['created_at']))) ?>
                                        · <?= e($item['actor_name'] ?? 'Aktor tidak tersedia') ?>
                                    </span>
                                </div>
                                <?php if ($item['catatan'] !== null && $item['catatan'] !== ''): ?>
                                    <p><?= e($item['catatan']) ?></p>
                                <?php endif; ?>
                            </li>
                        <?php endforeach; ?>
                    </ol>
                <?php endif; ?>

                <div class="academic-form-actions">
                    <a class="academic-button is-secondary" href="<?= e($baseUrl . '/pendaftar/pendaftaran/index.php') ?>">Kembali ke Daftar</a>
                    <?php if (in_array($status, ['draft', 'revision'], true)): ?>
                        <form method="post" action="<?= e($baseUrl . '/pendaftar/pendaftaran/submit.php') ?>"
                              onsubmit="return confirm('Kirim pendaftaran ini? Perubahan status akan dicatat.');">
                            <?= csrf_field() ?>
                            <input type="hidden" name="id" value="<?= e((string) $registration['id']) ?>">
                            <button class="academic-button" type="submit">
                                <?= $status === 'revision' ? 'Kirim Ulang Pendaftaran' : 'Kirim Pendaftaran' ?>
                            </button>
                        </form>
                    <?php endif; ?>
                </div>
            </div>
        </section>
<?php
pendaftaran_layout_end();
