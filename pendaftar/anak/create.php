<?php

declare(strict_types=1);

require_once __DIR__ . '/_bootstrap.php';
require_once __DIR__ . '/_layout.php';

if (!in_array($_SERVER['REQUEST_METHOD'] ?? 'GET', ['GET', 'HEAD', 'POST'], true)) {
    http_response_code(405);
    header('Allow: GET, HEAD, POST');
    exit('Metode permintaan tidak diizinkan.');
}

$values = anak_empty_values();
$errorMessage = null;

if (is_post()) {
    require_valid_csrf();

    $submittedValues = anak_collect_post_values();
    if ($submittedValues === null) {
        $errorMessage = 'Data biodata tidak valid.';
    } else {
        $values = $submittedValues;
        $errorMessage = anak_validate_values($values);
    }

    if ($errorMessage === null) {
        $errorMessage = anak_unique_identifier_error($values);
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

        try {
            $insert = $mysqli->prepare(
                'INSERT INTO calon_siswa
                    (pendaftar_id, nisn, nik, nama_lengkap, jenis_kelamin, tempat_lahir, tanggal_lahir,
                     alamat, asal_sekolah, no_hp, nama_ayah, nama_ibu, no_hp_orang_tua)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
            );
            $insert->bind_param(
                'i' . str_repeat('s', 12),
                $pendaftarId,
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
                $noHpOrangTua
            );
            $insert->execute();
            $insert->close();

            set_flash('success', 'Biodata calon siswa berhasil ditambahkan.');
            redirect('pendaftar/anak/index.php');
        } catch (mysqli_sql_exception $exception) {
            if ($exception->getCode() !== 1062) {
                throw $exception;
            }

            $errorMessage = 'NISN atau NIK tersebut sudah digunakan.';
        }
    }
}

anak_layout_start('Tambah Biodata Anak', $registrantProfile);
?>
        <section class="admin-section">
            <div class="academic-panel">
                <div class="academic-panel-heading">
                    <p class="admin-kicker">DATA CALON SISWA</p>
                    <h2>Tambah biodata anak</h2>
                    <p>Nama lengkap wajib diisi; isian lainnya dapat dilengkapi sekarang atau diperbarui nanti.</p>
                </div>

                <?php if ($errorMessage !== null): ?>
                    <div class="academic-alert is-error" role="alert"><?= e($errorMessage) ?></div>
                <?php endif; ?>

                <?php
                $childId = null;
                $submitLabel = 'Simpan Biodata';
                $formAction = rtrim(BASE_URL, '/') . '/pendaftar/anak/create.php';
                require __DIR__ . '/_form.php';
                ?>
            </div>
        </section>
<?php
anak_layout_end();
