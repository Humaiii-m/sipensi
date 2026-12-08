<?php

declare(strict_types=1);

require_once __DIR__ . '/_bootstrap.php';
require_once __DIR__ . '/../../includes/pendaftar_layout.php';

if (!in_array($_SERVER['REQUEST_METHOD'] ?? 'GET', ['GET', 'HEAD', 'POST'], true)) {
    http_response_code(405);
    header('Allow: GET, HEAD, POST');
    exit('Metode permintaan tidak diizinkan.');
}

$registrationsStatement = $mysqli->prepare(
    'SELECT p.id, p.nomor_pendaftaran, p.status, cs.nama_lengkap AS calon_siswa
     FROM pendaftaran p
     INNER JOIN calon_siswa cs ON cs.id = p.calon_siswa_id
     WHERE p.pendaftar_id = ?
       AND cs.pendaftar_id = ?
     ORDER BY p.created_at DESC, p.id DESC'
);
$registrationsStatement->bind_param('ii', $pendaftarId, $pendaftarId);
$registrationsStatement->execute();
$registrations = $registrationsStatement->get_result()->fetch_all(MYSQLI_ASSOC);
$registrationsStatement->close();
$registrationsById = [];
foreach ($registrations as $registration) {
    $registrationsById[(int) $registration['id']] = $registration;
}

$typesStatement = $mysqli->prepare(
    'SELECT id, nama, deskripsi, wajib, format_diizinkan, ukuran_maks_mb
     FROM jenis_dokumen
     WHERE is_active = 1
     ORDER BY wajib DESC, nama ASC, id ASC'
);
$typesStatement->execute();
$documentTypes = $typesStatement->get_result()->fetch_all(MYSQLI_ASSOC);
$typesStatement->close();
$typesById = [];
foreach ($documentTypes as $type) {
    $typesById[(int) $type['id']] = $type;
}

$registrationValue = is_post()
    ? ($_POST['pendaftaran_id'] ?? null)
    : get_string('pendaftaran_id');
$typeValue = is_post()
    ? ($_POST['jenis_dokumen_id'] ?? null)
    : get_string('jenis_dokumen_id');
$selectedRegistrationId = pendaftaran_validate_id($registrationValue);
$selectedTypeId = pendaftaran_validate_id($typeValue);
$selectedRegistration = $selectedRegistrationId !== null
    ? ($registrationsById[$selectedRegistrationId] ?? null)
    : null;
$selectedType = $selectedTypeId !== null ? ($typesById[$selectedTypeId] ?? null) : null;
$errorMessage = null;
$uploadSucceeded = false;
$newFilePath = null;
$oldFilePath = null;

if (is_post()) {
    require_valid_csrf();

    if ($selectedRegistrationId === null || $selectedRegistration === null) {
        $errorMessage = 'Pilih pendaftaran milik akun Anda.';
    } elseif ($selectedTypeId === null || $selectedType === null) {
        $errorMessage = 'Pilih jenis dokumen yang masih aktif.';
    }

    $file = $_FILES['dokumen'] ?? null;
    if ($errorMessage === null && !is_array($file)) {
        $errorMessage = 'Pilih file dokumen yang akan diunggah.';
    }
    if ($errorMessage === null) {
        $uploadError = $file['error'] ?? null;
        if (!is_int($uploadError)) {
            $errorMessage = 'Data file yang diterima tidak valid.';
        } elseif ($uploadError !== UPLOAD_ERR_OK) {
            $uploadMessages = [
                UPLOAD_ERR_INI_SIZE => 'Ukuran file melebihi batas konfigurasi server.',
                UPLOAD_ERR_FORM_SIZE => 'Ukuran file melebihi batas formulir.',
                UPLOAD_ERR_PARTIAL => 'File hanya terunggah sebagian. Silakan coba kembali.',
                UPLOAD_ERR_NO_FILE => 'Pilih file dokumen yang akan diunggah.',
                UPLOAD_ERR_NO_TMP_DIR => 'Penyimpanan sementara server tidak tersedia.',
                UPLOAD_ERR_CANT_WRITE => 'Server tidak dapat menulis file sementara.',
                UPLOAD_ERR_EXTENSION => 'Unggahan dihentikan oleh konfigurasi server.',
            ];
            $errorMessage = $uploadMessages[$uploadError] ?? 'Unggahan gagal karena kesalahan server.';
        }
    }

    $temporaryPath = null;
    $originalName = null;
    $extension = null;
    $detectedMimeType = null;
    $fileSize = null;
    if ($errorMessage === null) {
        $temporaryValue = $file['tmp_name'] ?? null;
        $nameValue = $file['name'] ?? null;
        if (
            !is_string($temporaryValue)
            || !is_string($nameValue)
            || $temporaryValue === ''
            || !is_uploaded_file($temporaryValue)
        ) {
            $errorMessage = 'File unggahan tidak dapat diverifikasi.';
        } else {
            $temporaryPath = $temporaryValue;
            $originalName = basename(str_replace('\\', '/', $nameValue));
            $originalName = preg_replace('/[\x00-\x1F\x7F]/u', '', $originalName);
            $nameLength = is_string($originalName) ? preg_match_all('/./us', $originalName) : false;
            if (
                !is_string($originalName)
                || $originalName === ''
                || $nameLength === false
                || $nameLength > 255
            ) {
                $errorMessage = 'Nama file tidak valid atau terlalu panjang.';
            } else {
                $extension = strtolower(pathinfo($originalName, PATHINFO_EXTENSION));
                $fileSize = filesize($temporaryPath);
                if (!is_int($fileSize) || $fileSize < 1) {
                    $errorMessage = 'File kosong atau ukurannya tidak dapat dibaca.';
                } elseif (!isset(dokumen_supported_mime_types()[$extension])) {
                    $errorMessage = 'Format file ini belum didukung untuk validasi aman.';
                } elseif (!class_exists('finfo')) {
                    error_log('SIPENSI document upload requires the PHP fileinfo extension.');
                    $errorMessage = 'Validasi tipe file tidak tersedia pada server.';
                } else {
                    $fileInfo = new finfo(FILEINFO_MIME_TYPE);
                    $mimeValue = $fileInfo->file($temporaryPath);
                    if (!is_string($mimeValue)) {
                        $errorMessage = 'Tipe file tidak dapat diverifikasi.';
                    } else {
                        $detectedMimeType = $mimeValue;
                    }
                }
            }
        }
    }

    if ($errorMessage === null) {
        $uploadDirectory = APP_ROOT . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR . 'dokumen';
        if (!is_dir($uploadDirectory) && !mkdir($uploadDirectory, 0750, true) && !is_dir($uploadDirectory)) {
            error_log('SIPENSI document upload directory could not be created.');
            $errorMessage = 'Penyimpanan dokumen tidak tersedia. Silakan hubungi administrator.';
        } elseif (!is_writable($uploadDirectory)) {
            error_log('SIPENSI document upload directory is not writable.');
            $errorMessage = 'Penyimpanan dokumen tidak dapat menerima file saat ini.';
        }
    }

    if ($errorMessage === null) {
        $mysqli->begin_transaction();
        try {
            $registrationLock = $mysqli->prepare(
                'SELECT p.id, p.status
                 FROM pendaftaran p
                 INNER JOIN calon_siswa cs ON cs.id = p.calon_siswa_id
                 WHERE p.id = ?
                   AND p.pendaftar_id = ?
                   AND cs.pendaftar_id = ?
                 FOR UPDATE'
            );
            $registrationLock->bind_param(
                'iii',
                $selectedRegistrationId,
                $pendaftarId,
                $pendaftarId
            );
            $registrationLock->execute();
            $lockedRegistration = $registrationLock->get_result()->fetch_assoc();
            $registrationLock->close();

            if ($lockedRegistration === null) {
                $errorMessage = 'Pendaftaran tidak ditemukan pada akun Anda.';
            } else {
                $typeLock = $mysqli->prepare(
                    'SELECT id, format_diizinkan, ukuran_maks_mb
                     FROM jenis_dokumen
                     WHERE id = ? AND is_active = 1
                     FOR UPDATE'
                );
                $typeLock->bind_param('i', $selectedTypeId);
                $typeLock->execute();
                $lockedType = $typeLock->get_result()->fetch_assoc();
                $typeLock->close();

                if ($lockedType === null) {
                    $errorMessage = 'Jenis dokumen tidak aktif atau tidak tersedia.';
                } else {
                    $allowedExtensions = dokumen_allowed_extensions((string) $lockedType['format_diizinkan']);
                    $supportedTypes = dokumen_supported_mime_types();
                    $maxBytes = (int) $lockedType['ukuran_maks_mb'] * 1024 * 1024;
                    if (!in_array($extension, $allowedExtensions, true)) {
                        $errorMessage = 'Ekstensi file tidak diizinkan untuk jenis dokumen ini.';
                    } elseif (
                        !isset($supportedTypes[$extension])
                        || !in_array($detectedMimeType, $supportedTypes[$extension], true)
                    ) {
                        $errorMessage = 'Isi file tidak sesuai dengan ekstensi dokumen.';
                    } elseif ($maxBytes < 1 || $fileSize > $maxBytes) {
                        $errorMessage = 'Ukuran file melebihi batas jenis dokumen (' .
                            (int) $lockedType['ukuran_maks_mb'] . ' MB).';
                    } else {
                        $existingStatement = $mysqli->prepare(
                            'SELECT id, file_path, status_verifikasi
                             FROM dokumen_pendaftaran
                             WHERE pendaftaran_id = ? AND jenis_dokumen_id = ?
                             LIMIT 1
                             FOR UPDATE'
                        );
                        $existingStatement->bind_param(
                            'ii',
                            $selectedRegistrationId,
                            $selectedTypeId
                        );
                        $existingStatement->execute();
                        $existingDocument = $existingStatement->get_result()->fetch_assoc();
                        $existingStatement->close();

                        $registrationStatus = (string) $lockedRegistration['status'];
                        $initialUploadAllowed = in_array($registrationStatus, ['draft', 'revision'], true);
                        $reuploadAllowed = in_array(
                            $registrationStatus,
                            ['draft', 'revision', 'submitted'],
                            true
                        );
                        if (
                            $existingDocument === null
                            && !$initialUploadAllowed
                        ) {
                            $errorMessage = 'Dokumen baru hanya dapat ditambahkan pada pendaftaran draft atau yang perlu revisi.';
                        } elseif (
                            $existingDocument !== null
                            && (
                                $existingDocument['status_verifikasi'] !== 'invalid'
                                || !$reuploadAllowed
                            )
                        ) {
                            $errorMessage = $existingDocument['status_verifikasi'] === 'valid'
                                ? 'Dokumen yang sudah valid tidak dapat ditimpa.'
                                : 'Unggah ulang hanya tersedia untuk dokumen yang diminta revisi.';
                        } else {
                            $newFilename = bin2hex(random_bytes(24)) . '.' . $extension;
                            $destination = $uploadDirectory . DIRECTORY_SEPARATOR . $newFilename;
                            if (file_exists($destination)) {
                                $errorMessage = 'Nama penyimpanan file tidak dapat dibuat. Silakan coba kembali.';
                            } elseif (!move_uploaded_file($temporaryPath, $destination)) {
                                $errorMessage = 'File gagal disimpan. Silakan coba kembali.';
                            } else {
                                $newFilePath = $destination;
                                $storedPath = 'dokumen/' . $newFilename;
                                if ($existingDocument !== null) {
                                    $documentId = (int) $existingDocument['id'];
                                    $oldFilePath = (string) $existingDocument['file_path'];
                                    $updateStatement = $mysqli->prepare(
                                        'UPDATE dokumen_pendaftaran
                                         SET file_path = ?, nama_file_asli = ?, mime_type = ?, ukuran_file = ?,
                                             status_verifikasi = \'pending\', catatan_verifikasi = NULL,
                                             uploaded_at = NOW(), verified_by = NULL, verified_at = NULL
                                         WHERE id = ?
                                           AND pendaftaran_id = ?
                                           AND status_verifikasi = \'invalid\''
                                    );
                                    $updateStatement->bind_param(
                                        'sssiii',
                                        $storedPath,
                                        $originalName,
                                        $detectedMimeType,
                                        $fileSize,
                                        $documentId,
                                        $selectedRegistrationId
                                    );
                                    $updateStatement->execute();
                                    $updated = $updateStatement->affected_rows === 1;
                                    $updateStatement->close();
                                    if (!$updated) {
                                        $errorMessage = 'Dokumen berubah saat unggah ulang diproses. Muat ulang halaman.';
                                        if (is_file($newFilePath) && !unlink($newFilePath)) {
                                            error_log('SIPENSI could not remove an uncommitted uploaded document.');
                                        }
                                        $newFilePath = null;
                                    } else {
                                        $mysqli->commit();
                                        $uploadSucceeded = true;
                                    }
                                } else {
                                    $initialStatus = 'pending';
                                    $insertStatement = $mysqli->prepare(
                                        'INSERT INTO dokumen_pendaftaran
                                            (pendaftaran_id, jenis_dokumen_id, file_path, nama_file_asli,
                                             mime_type, ukuran_file, status_verifikasi)
                                         VALUES (?, ?, ?, ?, ?, ?, ?)'
                                    );
                                    $insertStatement->bind_param(
                                        'iisssis',
                                        $selectedRegistrationId,
                                        $selectedTypeId,
                                        $storedPath,
                                        $originalName,
                                        $detectedMimeType,
                                        $fileSize,
                                        $initialStatus
                                    );
                                    $insertStatement->execute();
                                    $insertStatement->close();
                                    $mysqli->commit();
                                    $uploadSucceeded = true;
                                }
                            }
                        }
                    }
                }
            }

            if (!$uploadSucceeded) {
                $mysqli->rollback();
            }
        } catch (mysqli_sql_exception $exception) {
            $mysqli->rollback();
            if ($newFilePath !== null && is_file($newFilePath) && !unlink($newFilePath)) {
                error_log('SIPENSI could not remove an uncommitted uploaded document.');
            }
            error_log('SIPENSI document upload database operation failed: ' . $exception->getMessage());
            $errorMessage = $exception->getCode() === 1062
                ? 'Dokumen untuk jenis ini sudah ada. Muat ulang halaman sebelum mencoba lagi.'
                : 'Dokumen gagal disimpan. Silakan coba kembali.';
            $newFilePath = null;
        } catch (Throwable $exception) {
            $mysqli->rollback();
            if ($newFilePath !== null && is_file($newFilePath) && !unlink($newFilePath)) {
                error_log('SIPENSI could not remove an uncommitted uploaded document.');
            }
            throw $exception;
        }
    }

    if ($uploadSucceeded) {
        if ($oldFilePath !== null) {
            $oldPhysicalPath = dokumen_find_managed_file($oldFilePath);
            if ($oldPhysicalPath !== null && !unlink($oldPhysicalPath)) {
                error_log('SIPENSI could not remove a replaced document file.');
            }
        }
        set_flash('success', 'Dokumen berhasil diunggah dan menunggu pemeriksaan panitia.');
        redirect('pendaftar/dokumen/index.php?pendaftaran_id=' . $selectedRegistrationId);
    }
}

$baseUrl = rtrim(BASE_URL, '/');
pendaftar_layout_start('Unggah Dokumen', $registrantProfile, 'documents');
?>
        <section class="admin-section">
            <div class="academic-panel registrant-document-form-panel">
                <div class="academic-panel-heading">
                    <p class="admin-kicker">BERKAS PENDAFTARAN</p>
                    <h2>Unggah dokumen persyaratan</h2>
                    <p>File disimpan secara privat dan hanya dapat diakses melalui akun yang memiliki pendaftaran.</p>
                </div>

                <?php if ($errorMessage !== null): ?>
                    <div class="academic-alert is-error" role="alert"><?= e($errorMessage) ?></div>
                <?php endif; ?>

                <?php if ($registrations === []): ?>
                    <div class="committee-empty-state registrant-empty-state" role="status">
                        <h3>Belum ada pendaftaran</h3>
                        <p>Buat pendaftaran terlebih dahulu untuk melampirkan dokumen.</p>
                        <a class="academic-button" href="<?= e($baseUrl . '/pendaftar/pendaftaran/create.php') ?>">Buat Pendaftaran</a>
                    </div>
                <?php elseif ($documentTypes === []): ?>
                    <div class="committee-empty-state registrant-empty-state" role="status">
                        <h3>Belum ada jenis dokumen aktif</h3>
                        <p>Silakan hubungi panitia untuk informasi persyaratan.</p>
                    </div>
                <?php else: ?>
                    <form class="academic-form" method="post" enctype="multipart/form-data"
                          action="<?= e($baseUrl . '/pendaftar/dokumen/create.php') ?>">
                        <?= csrf_field() ?>
                        <div class="form-field">
                            <label for="pendaftaran_id">Pendaftaran</label>
                            <select class="academic-select" id="pendaftaran_id" name="pendaftaran_id" required>
                                <option value="">Pilih pendaftaran</option>
                                <?php foreach ($registrations as $registration): ?>
                                    <option value="<?= e((string) $registration['id']) ?>"
                                        <?= $selectedRegistrationId === (int) $registration['id'] ? 'selected' : '' ?>>
                                        <?= e($registration['nomor_pendaftaran']) ?> — <?= e($registration['calon_siswa']) ?>
                                        (<?= e(pendaftaran_status_label($registration['status'])) ?>)
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="form-field">
                            <label for="jenis_dokumen_id">Jenis dokumen</label>
                            <select class="academic-select" id="jenis_dokumen_id" name="jenis_dokumen_id" required>
                                <option value="">Pilih jenis dokumen</option>
                                <?php foreach ($documentTypes as $type): ?>
                                    <option value="<?= e((string) $type['id']) ?>"
                                        <?= $selectedTypeId === (int) $type['id'] ? 'selected' : '' ?>>
                                        <?= e($type['nama']) ?>
                                        — <?= (int) $type['wajib'] === 1 ? 'Wajib' : 'Opsional' ?>
                                        — <?= e(str_replace(',', ', ', (string) $type['format_diizinkan'])) ?>
                                        — maks <?= e((string) $type['ukuran_maks_mb']) ?> MB
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="form-field">
                            <label for="dokumen">File dokumen</label>
                            <input class="registrant-document-input" id="dokumen" name="dokumen" type="file" required>
                            <span class="academic-help">
                                Format dan batas ukuran mengikuti aturan jenis dokumen. File yang valid tidak dapat ditimpa.
                            </span>
                        </div>
                        <div class="academic-form-actions">
                            <button class="academic-button" type="submit">Unggah Dokumen</button>
                            <a class="academic-button is-secondary"
                               href="<?= e($baseUrl . '/pendaftar/dokumen/index.php') ?>">Batal</a>
                        </div>
                    </form>
                <?php endif; ?>
            </div>
        </section>
<?php
pendaftar_layout_end();
