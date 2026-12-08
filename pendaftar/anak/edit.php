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
$childId = anak_validate_id($idValue);
if ($childId === null) {
    set_flash('error', 'ID biodata anak tidak valid.');
    redirect('pendaftar/anak/index.php');
}

$child = anak_find_owned_child($childId);
if ($child === null) {
    set_flash('error', 'Biodata anak tidak ditemukan.');
    redirect('pendaftar/anak/index.php');
}

$values = anak_empty_values();
foreach (array_keys($values) as $field) {
    $values[$field] = is_string($child[$field]) ? $child[$field] : '';
}
$errorMessage = null;

if (is_post()) {
    $submittedValues = anak_collect_post_values();
    if ($submittedValues === null) {
        $errorMessage = 'Data biodata tidak valid.';
    } else {
        $values = $submittedValues;
        $errorMessage = anak_validate_values($values);
    }

    if ($errorMessage === null) {
        $errorMessage = anak_unique_identifier_error($values, $childId);
    }

    if ($errorMessage === null) {
        $databaseValues = anak_nullable_values($values);
        $nisn = $databaseValues['nisn'];
        $nik = $databaseValues['nik'];
        $namaLengkap = $databaseValues['nama_lengkap'];
        $jenisKelamin = $databaseValues['jenis_kelamin'];
        $tempatLahir = $databaseValues['tempat_lahir'];
        $tanggalLahir = $databaseValues['tanggal_lahir'];
        $alamat = $databaseValues['alamat'];
        $asalSekolah = $databaseValues['asal_sekolah'];
        $noHp = $databaseValues['no_hp'];
        $namaAyah = $databaseValues['nama_ayah'];
        $namaIbu = $databaseValues['nama_ibu'];
        $noHpOrangTua = $databaseValues['no_hp_orang_tua'];

        $mysqli->begin_transaction();

        try {
            $lock = $mysqli->prepare(
                'SELECT id FROM calon_siswa WHERE id = ? AND pendaftar_id = ? FOR UPDATE'
            );
            $lock->bind_param('ii', $childId, $pendaftarId);
            $lock->execute();
            $ownedChild = $lock->get_result()->fetch_assoc();
            $lock->close();

            if ($ownedChild === null) {
                $mysqli->rollback();
                set_flash('error', 'Biodata anak tidak ditemukan.');
                redirect('pendaftar/anak/index.php');
            }

            $update = $mysqli->prepare(
                'UPDATE calon_siswa
                 SET nisn = ?, nik = ?, nama_lengkap = ?, jenis_kelamin = ?, tempat_lahir = ?,
                     tanggal_lahir = ?, alamat = ?, asal_sekolah = ?, no_hp = ?, nama_ayah = ?,
                     nama_ibu = ?, no_hp_orang_tua = ?
                 WHERE id = ? AND pendaftar_id = ?'
            );
            $update->bind_param(
                str_repeat('s', 12) . 'ii',
                $nisn,
                $nik,
                $namaLengkap,
                $jenisKelamin,
                $tempatLahir,
                $tanggalLahir,
                $alamat,
                $asalSekolah,
                $noHp,
                $namaAyah,
                $namaIbu,
                $noHpOrangTua,
                $childId,
                $pendaftarId
            );
            $update->execute();
            $update->close();
            $mysqli->commit();

            set_flash('success', 'Biodata calon siswa berhasil diperbarui.');
            redirect('pendaftar/anak/detail.php?id=' . $childId);
        } catch (mysqli_sql_exception $exception) {
            $mysqli->rollback();
            if ($exception->getCode() !== 1062) {
                throw $exception;
            }

            $errorMessage = 'NISN atau NIK tersebut sudah digunakan.';
        }
    }
}

$baseUrl = rtrim(BASE_URL, '/');
anak_layout_start('Edit Biodata Anak', $registrantProfile);
?>
        <section class="admin-section">
            <div class="academic-panel">
                <div class="academic-panel-heading">
                    <p class="admin-kicker">DATA CALON SISWA</p>
                    <h2>Edit biodata anak</h2>
                    <p>Perbarui data yang dimiliki akun Pendaftar Anda.</p>
                </div>

                <?php if ($errorMessage !== null): ?>
                    <div class="academic-alert is-error" role="alert"><?= e($errorMessage) ?></div>
                <?php endif; ?>

                <?php
                $formAction = $baseUrl . '/pendaftar/anak/edit.php';
                $submitLabel = 'Simpan Perubahan';
                require __DIR__ . '/_form.php';
                ?>
            </div>
        </section>
<?php
anak_layout_end();
