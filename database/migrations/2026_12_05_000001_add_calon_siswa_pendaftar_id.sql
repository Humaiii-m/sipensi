-- For existing databases only; do not run after loading the updated sipensi_db.sql dump.
ALTER TABLE `calon_siswa`
  ADD COLUMN `pendaftar_id` bigint(20) UNSIGNED DEFAULT NULL AFTER `id`,
  ADD KEY `pendaftar_id` (`pendaftar_id`),
  ADD CONSTRAINT `calon_siswa_ibfk_1`
    FOREIGN KEY (`pendaftar_id`) REFERENCES `pendaftar` (`id`) ON DELETE RESTRICT;
