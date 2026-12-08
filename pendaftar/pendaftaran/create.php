<?php

declare(strict_types=1);

require_once __DIR__ . '/_bootstrap.php';
require_once __DIR__ . '/_layout.php';

require_permission('pendaftaran.create');

if (!in_array($_SERVER['REQUEST_METHOD'] ?? 'GET', ['GET', 'HEAD', 'POST'], true)) {
    http_response_code(405);
    header('Allow: GET, HEAD, POST');
    exit('Metode permintaan tidak diizinkan.');
}

$childrenStatement = $mysqli->prepare(
    'SELECT id, nama_lengkap
     FROM calon_siswa
     WHERE pendaftar_id = ?
     ORDER BY nama_lengkap ASC, id ASC'
);
$childrenStatement->bind_param('i', $pendaftarId);
$childrenStatement->execute();
$children = $childrenStatement->get_result()->fetch_all(MYSQLI_ASSOC);
$childrenStatement->close();

$today = date('Y-m-d');
$wavesStatement = $mysqli->prepare(
    'SELECT g.id, g.nama, g.tanggal_buka, g.tanggal_tutup, ta.nama AS tahun_ajaran
     FROM gelombang g
     INNER JOIN tahun_ajaran ta ON ta.id = g.tahun_ajaran_id
     WHERE g.is_active = 1
       AND g.tanggal_buka <= ?
       AND g.tanggal_tutup >= ?
     ORDER BY g.tanggal_buka ASC, g.id ASC'
);
$wavesStatement->bind_param('ss', $today, $today);
$wavesStatement->execute();
$waves = $wavesStatement->get_result()->fetch_all(MYSQLI_ASSOC);
$wavesStatement->close();

$pathsStatement = $mysqli->prepare(
    'SELECT id, nama
     FROM jalur_pendaftaran
     WHERE is_active = 1
     ORDER BY nama ASC, id ASC'
);
$pathsStatement->execute();
$paths = $pathsStatement->get_result()->fetch_all(MYSQLI_ASSOC);
$pathsStatement->close();

$selectedChildId = null;
$selectedWaveId = null;
$selectedPathId = null;
$errorMessage = null;

if (is_post()) {
    require_valid_csrf();

    $childIdValue = $_POST['calon_siswa_id'] ?? null;
    $waveIdValue = $_POST['gelombang_id'] ?? null;
    $pathIdValue = $_POST['jalur_id'] ?? null;
    $selectedChildId = pendaftaran_validate_id($childIdValue);
    $selectedWaveId = pendaftaran_validate_id($waveIdValue);
    $selectedPathId = pendaftaran_validate_id($pathIdValue);

    if (
        !is_string($childIdValue)
        || !is_string($waveIdValue)
        || !is_string($pathIdValue)
        || $selectedChildId === null
        || $selectedWaveId === null
        || $selectedPathId === null
    ) {
        $errorMessage = 'Pilih biodata anak, gelombang, dan jalur pendaftaran yang valid.';
    } else {
        $mysqli->begin_transaction();

        try {
            $childLock = $mysqli->prepare(
                'SELECT id
                 FROM calon_siswa
                 WHERE id = ? AND pendaftar_id = ?
                 FOR UPDATE'
            );
            $childLock->bind_param('ii', $selectedChildId, $pendaftarId);
            $childLock->execute();
            $ownedChild = $childLock->get_result()->fetch_assoc();
            $childLock->close();

            if ($ownedChild === null) {
                $mysqli->rollback();
                $errorMessage = 'Biodata anak tidak ditemukan pada akun Anda.';
            } else {
                $waveLock = $mysqli->prepare(
                    'SELECT g.id
                     FROM gelombang g
                     WHERE g.id = ?
                       AND g.is_active = 1
                       AND g.tanggal_buka <= ?
                       AND g.tanggal_tutup >= ?
                     FOR UPDATE'
                );
                $waveLock->bind_param('iss', $selectedWaveId, $today, $today);
                $waveLock->execute();
                $activeWave = $waveLock->get_result()->fetch_assoc();
                $waveLock->close();

                if ($activeWave === null) {
                    $mysqli->rollback();
                    $errorMessage = 'Gelombang tidak aktif atau periode pendaftarannya sudah berakhir.';
                } else {
                    $pathLock = $mysqli->prepare(
                        'SELECT id FROM jalur_pendaftaran WHERE id = ? AND is_active = 1 FOR UPDATE'
                    );
                    $pathLock->bind_param('i', $selectedPathId);
                    $pathLock->execute();
                    $activePath = $pathLock->get_result()->fetch_assoc();
                    $pathLock->close();

                    if ($activePath === null) {
                        $mysqli->rollback();
                        $errorMessage = 'Jalur pendaftaran tidak aktif atau tidak tersedia.';
                    } else {
                        $duplicate = $mysqli->prepare(
                            'SELECT id
                             FROM pendaftaran
                             WHERE calon_siswa_id = ? AND gelombang_id = ?
                             LIMIT 1
                             FOR UPDATE'
                        );
                        $duplicate->bind_param('ii', $selectedChildId, $selectedWaveId);
                        $duplicate->execute();
                        $existingRegistration = $duplicate->get_result()->fetch_assoc();
                        $duplicate->close();

                        if ($existingRegistration !== null) {
                            $mysqli->rollback();
                            $errorMessage = 'Anak tersebut sudah memiliki pendaftaran pada gelombang ini.';
                        } else {
                            $number = 'PPDB-' . date('Ymd') . '-' . strtoupper(bin2hex(random_bytes(8)));
                            $status = 'draft';
                            $insert = $mysqli->prepare(
                                'INSERT INTO pendaftaran
                                    (nomor_pendaftaran, pendaftar_id, calon_siswa_id, gelombang_id, jalur_id, status)
                                 VALUES (?, ?, ?, ?, ?, ?)'
                            );
                            $insert->bind_param(
                                'siiiis',
                                $number,
                                $pendaftarId,
                                $selectedChildId,
                                $selectedWaveId,
                                $selectedPathId,
                                $status
                            );
                            $insert->execute();
                            $registrationId = (int) $mysqli->insert_id;
                            $insert->close();

                            $initialStatus = 'draft';
                            $initialHistory = $mysqli->prepare(
                                'INSERT INTO riwayat_status
                                    (pendaftaran_id, actor_user_id, status_sebelumnya, status_baru, catatan)
                                 VALUES (?, ?, NULL, ?, ?)'
                            );
                            $initialNote = 'Pendaftaran dibuat oleh pendaftar.';
                            $initialHistory->bind_param(
                                'iiss',
                                $registrationId,
                                $userId,
                                $initialStatus,
                                $initialNote
                            );
                            $initialHistory->execute();
                            $initialHistory->close();
                            $mysqli->commit();

                            set_flash('success', 'Pendaftaran berhasil dibuat sebagai draft.');
                            redirect('pendaftar/pendaftaran/detail.php?id=' . $registrationId);
                        }
                    }
                }
            }
        } catch (mysqli_sql_exception $exception) {
            $mysqli->rollback();
            if ($exception->getCode() !== 1062) {
                throw $exception;
            }

            $duplicateCheck = $mysqli->prepare(
                'SELECT id
                 FROM pendaftaran
                 WHERE calon_siswa_id = ? AND gelombang_id = ?
                 LIMIT 1'
            );
            $duplicateCheck->bind_param('ii', $selectedChildId, $selectedWaveId);
            $duplicateCheck->execute();
            $duplicateCheck->store_result();
            $registrationExists = $duplicateCheck->num_rows > 0;
            $duplicateCheck->close();

            if (!$registrationExists) {
                throw $exception;
            }

            $errorMessage = 'Anak tersebut sudah memiliki pendaftaran pada gelombang ini.';
        } catch (Throwable $exception) {
            $mysqli->rollback();
            throw $exception;
        }
    }
}

$baseUrl = rtrim(BASE_URL, '/');
pendaftaran_layout_start('Buat Pendaftaran', $registrantProfile);
?>
        <section class="admin-section">
            <div class="academic-panel">
                <div class="academic-panel-heading">
                    <p class="admin-kicker">PENERIMAAN PESERTA DIDIK</p>
                    <h2>Buat pendaftaran</h2>
                    <p>Tahun ajaran ditentukan otomatis berdasarkan gelombang yang dipilih.</p>
                </div>

                <?php if ($errorMessage !== null): ?>
                    <div class="academic-alert is-error" role="alert"><?= e($errorMessage) ?></div>
                <?php endif; ?>

                <?php if ($children === []): ?>
                    <div class="committee-empty-state registrant-empty-state" role="status">
                        <h3>Tambahkan biodata anak terlebih dahulu</h3>
                        <p>Pendaftaran hanya dapat dibuat untuk biodata anak milik akun Anda.</p>
                        <a class="academic-button" href="<?= e($baseUrl . '/pendaftar/anak/create.php') ?>">Tambah Biodata Anak</a>
                    </div>
                <?php elseif ($waves === []): ?>
                    <div class="committee-empty-state registrant-empty-state" role="status">
                        <h3>Belum ada gelombang pendaftaran aktif</h3>
                        <p>Silakan kembali ketika ada gelombang aktif dalam periode pendaftaran.</p>
                    </div>
                <?php elseif ($paths === []): ?>
                    <div class="committee-empty-state registrant-empty-state" role="status">
                        <h3>Belum ada jalur pendaftaran aktif</h3>
                        <p>Pendaftaran belum dapat dibuat karena jalur belum tersedia.</p>
                    </div>
                <?php else: ?>
                    <form class="academic-form" method="post" action="<?= e($baseUrl . '/pendaftar/pendaftaran/create.php') ?>">
                        <?= csrf_field() ?>
                        <div class="form-field">
                            <label for="calon_siswa_id">Biodata anak</label>
                            <select class="academic-select" id="calon_siswa_id" name="calon_siswa_id" required>
                                <option value="">Pilih anak</option>
                                <?php foreach ($children as $child): ?>
                                    <option value="<?= e((string) $child['id']) ?>"
                                        <?= $selectedChildId === (int) $child['id'] ? 'selected' : '' ?>>
                                        <?= e($child['nama_lengkap']) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div class="form-field">
                            <label for="gelombang_id">Gelombang pendaftaran</label>
                            <select class="academic-select" id="gelombang_id" name="gelombang_id" required>
                                <option value="">Pilih gelombang</option>
                                <?php foreach ($waves as $wave): ?>
                                    <option value="<?= e((string) $wave['id']) ?>"
                                        <?= $selectedWaveId === (int) $wave['id'] ? 'selected' : '' ?>>
                                        <?= e($wave['nama']) ?> — <?= e($wave['tahun_ajaran']) ?>
                                        (<?= e(date('d/m/Y', strtotime($wave['tanggal_buka']))) ?>–<?= e(date('d/m/Y', strtotime($wave['tanggal_tutup']))) ?>)
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div class="form-field">
                            <label for="jalur_id">Jalur pendaftaran</label>
                            <select class="academic-select" id="jalur_id" name="jalur_id" required>
                                <option value="">Pilih jalur</option>
                                <?php foreach ($paths as $path): ?>
                                    <option value="<?= e((string) $path['id']) ?>"
                                        <?= $selectedPathId === (int) $path['id'] ? 'selected' : '' ?>>
                                        <?= e($path['nama']) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div class="academic-form-actions">
                            <button class="academic-button" type="submit">Simpan sebagai Draft</button>
                            <a class="academic-button is-secondary" href="<?= e($baseUrl . '/pendaftar/pendaftaran/index.php') ?>">Batal</a>
                        </div>
                    </form>
                <?php endif; ?>
            </div>
        </section>
<?php
pendaftaran_layout_end();
