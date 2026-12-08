<?php
if (
    !isset($values, $formAction, $submitLabel)
    || !is_array($values)
    || !is_string($formAction)
    || !is_string($submitLabel)
) {
    http_response_code(404);
    exit;
}
$childId = $childId ?? null;
?>
<form class="academic-form" method="post" action="<?= e($formAction) ?>">
    <?= csrf_field() ?>
    <?php if ($childId !== null): ?>
        <input type="hidden" name="id" value="<?= e((string) $childId) ?>">
    <?php endif; ?>

    <div class="academic-form-grid">
        <div class="form-field">
            <label for="nama_lengkap">Nama lengkap calon siswa</label>
            <input id="nama_lengkap" name="nama_lengkap" type="text" maxlength="120" required
                   value="<?= e($values['nama_lengkap']) ?>" autocomplete="name">
        </div>
        <div class="form-field">
            <label for="jenis_kelamin">Jenis kelamin</label>
            <select class="academic-select" id="jenis_kelamin" name="jenis_kelamin">
                <option value="">Belum diisi</option>
                <option value="L" <?= $values['jenis_kelamin'] === 'L' ? 'selected' : '' ?>>Laki-laki</option>
                <option value="P" <?= $values['jenis_kelamin'] === 'P' ? 'selected' : '' ?>>Perempuan</option>
            </select>
        </div>
        <div class="form-field">
            <label for="nisn">NISN (opsional)</label>
            <input id="nisn" name="nisn" type="text" maxlength="20" inputmode="numeric"
                   value="<?= e($values['nisn']) ?>">
        </div>
        <div class="form-field">
            <label for="nik">NIK (opsional)</label>
            <input id="nik" name="nik" type="text" maxlength="20" inputmode="numeric"
                   value="<?= e($values['nik']) ?>">
        </div>
        <div class="form-field">
            <label for="tempat_lahir">Tempat lahir</label>
            <input id="tempat_lahir" name="tempat_lahir" type="text" maxlength="80"
                   value="<?= e($values['tempat_lahir']) ?>">
        </div>
        <div class="form-field">
            <label for="tanggal_lahir">Tanggal lahir</label>
            <input id="tanggal_lahir" name="tanggal_lahir" type="date"
                   value="<?= e($values['tanggal_lahir']) ?>">
        </div>
        <div class="form-field">
            <label for="asal_sekolah">Asal sekolah</label>
            <input id="asal_sekolah" name="asal_sekolah" type="text" maxlength="150"
                   value="<?= e($values['asal_sekolah']) ?>">
        </div>
        <div class="form-field">
            <label for="no_hp">Nomor HP calon siswa</label>
            <input id="no_hp" name="no_hp" type="tel" maxlength="25"
                   value="<?= e($values['no_hp']) ?>" autocomplete="tel">
        </div>
        <div class="form-field">
            <label for="nama_ayah">Nama ayah</label>
            <input id="nama_ayah" name="nama_ayah" type="text" maxlength="120"
                   value="<?= e($values['nama_ayah']) ?>">
        </div>
        <div class="form-field">
            <label for="nama_ibu">Nama ibu</label>
            <input id="nama_ibu" name="nama_ibu" type="text" maxlength="120"
                   value="<?= e($values['nama_ibu']) ?>">
        </div>
        <div class="form-field">
            <label for="no_hp_orang_tua">Nomor HP orang tua</label>
            <input id="no_hp_orang_tua" name="no_hp_orang_tua" type="tel" maxlength="25"
                   value="<?= e($values['no_hp_orang_tua']) ?>" autocomplete="tel">
        </div>
    </div>

    <div class="form-field">
        <label for="alamat">Alamat</label>
        <textarea class="registrant-biodata-textarea" id="alamat" name="alamat" rows="4"
                  maxlength="65535"><?= e($values['alamat']) ?></textarea>
    </div>

    <div class="academic-form-actions">
        <button class="academic-button" type="submit"><?= e($submitLabel) ?></button>
        <a class="academic-button is-secondary" href="<?= e(rtrim(BASE_URL, '/') . '/pendaftar/anak/index.php') ?>">Batal</a>
    </div>
</form>
