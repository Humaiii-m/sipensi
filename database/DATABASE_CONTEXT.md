# Konteks Database SIPENSI

## Ringkasan

Database `sipensi_db` pada dump SQL yang menjadi acuan berisi 13 tabel. Skema mencakup autentikasi dan RBAC, data tahun ajaran dan pendaftaran, profil pendaftar, serta data transaksi calon siswa dan dokumennya. Semua ID utama menggunakan `BIGINT(20) UNSIGNED`.

File SQL sumber acuan utama untuk struktur dan seed database adalah [`sipensi_db.sql`](./sipensi_db.sql). Jika dokumentasi ini dan dump SQL berbeda, gunakan definisi dalam file SQL sebagai acuan.

## Daftar tabel dan struktur

Kolom di bawah mencantumkan nama, tipe, dan nullability/default sesuai dump. `NOT NULL` ditulis eksplisit; kolom yang tidak ditandai `NOT NULL` menerima `NULL`.

### 1. `calon_siswa`

Data biodata calon siswa yang dimiliki oleh profil pendaftar.

- `id` — `BIGINT(20) UNSIGNED`, `NOT NULL`, primary key, auto-increment.
- `pendaftar_id` — `BIGINT(20) UNSIGNED`, nullable untuk kompatibilitas data lama; biodata baru dari aplikasi wajib dihubungkan ke pemiliknya.
- `nisn` — `VARCHAR(20)`, nullable, unique.
- `nik` — `VARCHAR(20)`, nullable, unique.
- `nama_lengkap` — `VARCHAR(120)`, `NOT NULL`.
- `jenis_kelamin` — `ENUM('L','P')`, nullable.
- `tempat_lahir` — `VARCHAR(80)`, nullable.
- `tanggal_lahir` — `DATE`, nullable.
- `alamat` — `TEXT`, nullable.
- `asal_sekolah` — `VARCHAR(150)`, nullable.
- `no_hp` — `VARCHAR(25)`, nullable.
- `nama_ayah`, `nama_ibu` — masing-masing `VARCHAR(120)`, nullable.
- `no_hp_orang_tua` — `VARCHAR(25)`, nullable.
- `created_at` — `TIMESTAMP NOT NULL DEFAULT current_timestamp()`.
- `updated_at` — `TIMESTAMP NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()`.

Foreign key: `pendaftar_id` → `pendaftar.id` (`ON DELETE RESTRICT`). `pendaftaran.calon_siswa_id` juga merujuk ke tabel ini.
Untuk database yang sudah dibuat dari dump lama, gunakan `migrations/2026_12_05_000001_add_calon_siswa_pendaftar_id.sql`; jangan jalankan migrasi itu setelah memuat dump yang sudah diperbarui.

### 2. `dokumen_pendaftaran`

Dokumen yang diunggah untuk suatu pendaftaran beserta status verifikasinya.

- `id` — `BIGINT(20) UNSIGNED`, `NOT NULL`, primary key, auto-increment.
- `pendaftaran_id`, `jenis_dokumen_id` — `BIGINT(20) UNSIGNED NOT NULL`.
- `file_path`, `nama_file_asli` — masing-masing `VARCHAR(255) NOT NULL`.
- `mime_type` — `VARCHAR(100)`, nullable.
- `ukuran_file` — `BIGINT(20) UNSIGNED`, nullable.
- `status_verifikasi` — `ENUM('pending','valid','invalid') NOT NULL DEFAULT 'pending'`.
- `catatan_verifikasi` — `TEXT`, nullable.
- `uploaded_at` — `TIMESTAMP NOT NULL DEFAULT current_timestamp()`.
- `verified_by` — `BIGINT(20) UNSIGNED`, nullable.
- `verified_at` — `DATETIME`, nullable.

Foreign key: `pendaftaran_id` → `pendaftaran.id` (`ON DELETE CASCADE`); `jenis_dokumen_id` → `jenis_dokumen.id`; `verified_by` → `users.id` (`ON DELETE SET NULL`). Unique gabungan `uq_dokumen (pendaftaran_id, jenis_dokumen_id)` membatasi satu jenis dokumen per pendaftaran.

### 3. `gelombang`

Periode pendaftaran di dalam tahun ajaran.

- `id` — `BIGINT(20) UNSIGNED`, `NOT NULL`, primary key, auto-increment.
- `tahun_ajaran_id` — `BIGINT(20) UNSIGNED NOT NULL`.
- `nama` — `VARCHAR(80) NOT NULL`.
- `tanggal_buka`, `tanggal_tutup` — masing-masing `DATE NOT NULL`.
- `is_active` — `TINYINT(1) NOT NULL DEFAULT 1`.

Foreign key: `tahun_ajaran_id` → `tahun_ajaran.id`. Unique gabungan `uq_gelombang_tahun_nama (tahun_ajaran_id, nama)`.

### 4. `jalur_pendaftaran`

Pilihan jalur untuk pendaftaran.

- `id` — `BIGINT(20) UNSIGNED`, `NOT NULL`, primary key, auto-increment.
- `nama` — `VARCHAR(80) NOT NULL`, unique.
- `deskripsi` — `TEXT`, nullable.
- `is_active` — `TINYINT(1) NOT NULL DEFAULT 1`.

Direferensikan oleh `pendaftaran.jalur_id`.

### 5. `jenis_dokumen`

Daftar jenis dokumen dan aturan unggah yang disimpan di database.

- `id` — `BIGINT(20) UNSIGNED`, `NOT NULL`, primary key, auto-increment.
- `nama` — `VARCHAR(100) NOT NULL`, unique.
- `deskripsi` — `TEXT`, nullable.
- `wajib` — `TINYINT(1) NOT NULL DEFAULT 1`.
- `format_diizinkan` — `VARCHAR(100) NOT NULL DEFAULT 'pdf,jpg,jpeg,png'`.
- `ukuran_maks_mb` — `TINYINT(3) UNSIGNED NOT NULL DEFAULT 2`.
- `is_active` — `TINYINT(1) NOT NULL DEFAULT 1`.

Direferensikan oleh `dokumen_pendaftaran.jenis_dokumen_id`.

### 6. `pendaftar`

Profil orang tua/wali yang menjadi pendaftar; profil ini terpisah dari akun login `users`.

- `id` — `BIGINT(20) UNSIGNED`, `NOT NULL`, primary key, auto-increment.
- `nama_lengkap` — `VARCHAR(120) NOT NULL`.
- `hubungan_dengan_siswa` — `ENUM('Ayah','Ibu','Wali') NOT NULL DEFAULT 'Wali'`.
- `no_hp` — `VARCHAR(25) NOT NULL`.
- `email` — `VARCHAR(150)`, nullable.
- `alamat` — `TEXT`, nullable.
- `created_at` — `TIMESTAMP NOT NULL DEFAULT current_timestamp()`.
- `updated_at` — `TIMESTAMP NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()`.

Direferensikan oleh `users.pendaftar_id` dan `pendaftaran.pendaftar_id`.

### 7. `pendaftaran`

Catatan pendaftaran calon siswa, termasuk jalur, gelombang, status, dan waktu proses.

- `id` — `BIGINT(20) UNSIGNED`, `NOT NULL`, primary key, auto-increment.
- `nomor_pendaftaran` — `VARCHAR(40) NOT NULL`, unique.
- `pendaftar_id`, `calon_siswa_id`, `gelombang_id`, `jalur_id` — masing-masing `BIGINT(20) UNSIGNED NOT NULL`.
- `status` — `ENUM('draft','submitted','revision','verified','accepted','rejected') NOT NULL DEFAULT 'draft'`.
- `catatan_panitia` — `TEXT`, nullable.
- `submitted_at`, `verified_at`, `decided_at` — masing-masing `DATETIME`, nullable.
- `created_at` — `TIMESTAMP NOT NULL DEFAULT current_timestamp()`.
- `updated_at` — `TIMESTAMP NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()`.

Foreign key: `pendaftar_id` → `pendaftar.id`; `calon_siswa_id` → `calon_siswa.id`; `gelombang_id` → `gelombang.id`; `jalur_id` → `jalur_pendaftaran.id`. Unique gabungan `uq_calon_gelombang (calon_siswa_id, gelombang_id)` membatasi satu pendaftaran calon siswa pada gelombang yang sama.

### 8. `permissions`

Katalog permission aplikasi.

- `id` — `BIGINT(20) UNSIGNED`, `NOT NULL`, primary key, auto-increment.
- `code` — `VARCHAR(100) NOT NULL`, unique.
- `name` — `VARCHAR(120) NOT NULL`.
- `description` — `TEXT`, nullable.

Terhubung ke `roles` melalui tabel penghubung `role_permissions`.

### 9. `riwayat_status`

Riwayat perubahan status pendaftaran dan aktor yang mencatat perubahan.

- `id` — `BIGINT(20) UNSIGNED`, `NOT NULL`, primary key, auto-increment.
- `pendaftaran_id` — `BIGINT(20) UNSIGNED NOT NULL`.
- `actor_user_id` — `BIGINT(20) UNSIGNED`, nullable.
- `status_sebelumnya` — `VARCHAR(30)`, nullable.
- `status_baru` — `VARCHAR(30) NOT NULL`.
- `catatan` — `TEXT`, nullable.
- `created_at` — `TIMESTAMP NOT NULL DEFAULT current_timestamp()`.

Foreign key: `pendaftaran_id` → `pendaftaran.id` (`ON DELETE CASCADE`); `actor_user_id` → `users.id` (`ON DELETE SET NULL`).

### 10. `roles`

Daftar role pengguna.

- `id` — `BIGINT(20) UNSIGNED`, `NOT NULL`, primary key, auto-increment.
- `name` — `VARCHAR(50) NOT NULL`, unique.
- `description` — `TEXT`, nullable.
- `created_at` — `TIMESTAMP NOT NULL DEFAULT current_timestamp()`.

Terhubung ke `permissions` melalui tabel penghubung `role_permissions`; direferensikan oleh `users.role_id`.

### 11. `role_permissions`

Tabel penghubung many-to-many antara role dan permission.

- `role_id`, `permission_id` — masing-masing `BIGINT(20) UNSIGNED NOT NULL`.
- Primary key gabungan: `(role_id, permission_id)`.
- Foreign key: `role_id` → `roles.id` (`ON DELETE CASCADE`); `permission_id` → `permissions.id` (`ON DELETE CASCADE`).

### 12. `tahun_ajaran`

Periode tahun ajaran.

- `id` — `BIGINT(20) UNSIGNED`, `NOT NULL`, primary key, auto-increment.
- `nama` — `VARCHAR(20) NOT NULL`, unique.
- `tanggal_mulai`, `tanggal_selesai` — masing-masing `DATE NOT NULL`.
- `is_active` — `TINYINT(1) NOT NULL DEFAULT 0`.
- `created_at` — `TIMESTAMP NOT NULL DEFAULT current_timestamp()`.

Direferensikan oleh `gelombang.tahun_ajaran_id`.

### 13. `users`

Akun autentikasi pengguna dan kaitannya dengan role serta, bila ada, profil pendaftar.

- `id` — `BIGINT(20) UNSIGNED`, `NOT NULL`, primary key, auto-increment.
- `role_id` — `BIGINT(20) UNSIGNED NOT NULL`.
- `pendaftar_id` — `BIGINT(20) UNSIGNED`, nullable, unique.
- `name` — `VARCHAR(120) NOT NULL`.
- `email` — `VARCHAR(150) NOT NULL`, unique.
- `password` — `VARCHAR(255) NOT NULL` (dump menyimpan hash).
- `is_active` — `TINYINT(1) NOT NULL DEFAULT 1`.
- `last_login_at` — `DATETIME`, nullable.
- `created_at` — `TIMESTAMP NOT NULL DEFAULT current_timestamp()`.
- `updated_at` — `TIMESTAMP NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()`.

Foreign key: `role_id` → `roles.id`; `pendaftar_id` → `pendaftar.id` (`ON DELETE SET NULL`). Unique pada `pendaftar_id` membuat satu profil pendaftar dapat terkait paling banyak dengan satu akun; karena kolom nullable, akun tanpa profil pendaftar dapat memiliki nilai `NULL`.

## Relasi utama

- Satu `role` dapat dimiliki banyak `users`; setiap `users` wajib merujuk tepat satu role.
- `users.pendaftar_id` bersifat opsional dan unik: akun pendaftar dapat terhubung ke profil pada `pendaftar`; akun admin/panitia pada seed tidak memiliki profil tersebut.
- `pendaftar` dapat menjadi pendaftar pada beberapa baris `pendaftaran`; setiap pendaftaran menunjuk satu profil pendaftar dan satu `calon_siswa`.
- Satu `pendaftar` dapat memiliki beberapa biodata `calon_siswa` melalui `calon_siswa.pendaftar_id`; data lama dengan pemilik `NULL` tidak boleh ditampilkan atau diubah oleh akun Pendaftar.
- Setiap `pendaftaran` menunjuk satu `gelombang` dan satu `jalur_pendaftaran`. Kombinasi calon siswa dan gelombang tidak boleh berulang.
- `gelombang` termasuk dalam satu `tahun_ajaran`; nama gelombang unik dalam tahun ajaran tersebut.
- `dokumen_pendaftaran` dan `riwayat_status` adalah anak dari `pendaftaran`; keduanya dihapus berantai jika pendaftaran dihapus.
- `dokumen_pendaftaran` menunjuk satu `jenis_dokumen`, dan opsional menunjuk `users` yang memverifikasi.
- `riwayat_status.actor_user_id` opsional menunjuk akun `users`; penghapusan akun mengosongkan referensi aktor.
- `roles` dan `permissions` berelasi many-to-many melalui `role_permissions`.

## Data awal dalam dump SQL

Jumlah berikut adalah jumlah baris `INSERT` yang disediakan oleh dump, bukan hasil pemeriksaan database yang sedang berjalan.

| Tabel | Jumlah baris seed |
|---|---:|
| `calon_siswa` | 0 |
| `dokumen_pendaftaran` | 0 |
| `gelombang` | 2 |
| `jalur_pendaftaran` | 3 |
| `jenis_dokumen` | 4 |
| `pendaftar` | 1 |
| `pendaftaran` | 0 |
| `permissions` | 20 |
| `riwayat_status` | 0 |
| `roles` | 3 |
| `role_permissions` | 35 |
| `tahun_ajaran` | 1 |
| `users` | 3 |
| **Total** | **72** |

Rincian seed:

- **Roles (3):** `admin` (Administrator), `panitia` (Panitia PPDB), `pendaftar` (Orang tua/wali calon siswa).
- **Permissions (20):** `dashboard.view`, `users.manage`, `rbac.manage`, `tahun_ajaran.manage`, `gelombang.manage`, `jalur.manage`, `jenis_dokumen.manage`, `calon_siswa.view`, `calon_siswa.manage`, `pendaftaran.create`, `pendaftaran.own.view`, `pendaftaran.all.view`, `pendaftaran.submit`, `dokumen.upload`, `dokumen.verify`, `pendaftaran.review`, `pendaftaran.revision`, `pendaftaran.verify`, `pendaftaran.decide`, `report.view`.
- **Role-permission (35):** admin memiliki semua 20 permission; panitia memiliki `dashboard.view`, `calon_siswa.view`, `calon_siswa.manage`, `pendaftaran.all.view`, `dokumen.verify`, `pendaftaran.review`, `pendaftaran.revision`, `pendaftaran.verify`, `pendaftaran.decide`, `report.view`; pendaftar memiliki `dashboard.view`, `pendaftaran.create`, `pendaftaran.own.view`, `pendaftaran.submit`, `dokumen.upload`.
- **Akun dummy (3):** `admin@sipensi.test` — admin; `panitia@sipensi.test` — panitia; `pendaftar@sipensi.test` — pendaftar. Ketiganya aktif dalam seed. Dump berisi hash password, bukan kata sandi dalam teks biasa.
- **Profil pendaftar (1):** `Pendaftar Demo`, hubungan `Wali`, email `pendaftar@sipensi.test`; terhubung ke akun pendaftar melalui `users.pendaftar_id`.
- **Tahun ajaran (1):** `2026/2027`, tanggal `2026-07-01` sampai `2027-06-30`, aktif.
- **Gelombang (2):** Gelombang 1 (`2026-12-01`–`2026-12-31`, aktif) dan Gelombang 2 (`2027-01-01`–`2027-01-31`, tidak aktif), keduanya untuk tahun ajaran `2026/2027`.
- **Jalur pendaftaran (3):** Reguler, Afirmasi, Prestasi; ketiganya aktif.
- **Jenis dokumen (4):** Kartu Keluarga, Akta Kelahiran, Ijazah atau Surat Keterangan Lulus, Pas Foto. Seed menandai semuanya wajib dan aktif; format `pdf,jpg,jpeg,png`, ukuran maksimum 2 MB.

## Tabel transaksi yang sengaja kosong

`calon_siswa`, `pendaftaran`, `dokumen_pendaftaran`, dan `riwayat_status` tidak memiliki baris seed. Tabel-tabel ini memang disediakan untuk data transaksi yang dibuat melalui aplikasi; keadaan kosong tersebut bukan kesalahan pada dump.

## Aturan penting untuk query dan fitur baru

- Baca skema dan constraint terbaru di [`sipensi_db.sql`](./sipensi_db.sql) sebelum mengasumsikan struktur. Jangan memakai nama kolom, tabel, atau enum dari versi lama.
- Gunakan `users` untuk akun autentikasi/role, dan `pendaftar` untuk profil orang tua/wali. Jangan menganggap satu baris pada kedua tabel ini sebagai entitas yang sama.
- Akun panitia/admin tidak memiliki `pendaftar_id` pada seed; perlakukan kolom itu sebagai nullable.
- Hubungkan pendaftaran ke siswa melalui `calon_siswa_id`, bukan dengan menganggap `pendaftar` sebagai calon siswa.
- Setiap biodata calon siswa yang dibuat dari aplikasi harus menyimpan `pendaftar_id` dari akun Pendaftar yang tervalidasi. Kolom tersebut nullable hanya agar migrasi tidak mengarang pemilik untuk data lama.
- Gunakan nilai enum yang persis seperti definisi SQL untuk status pendaftaran, status verifikasi dokumen, jenis kelamin, dan hubungan dengan siswa.
- Hormati unique constraint: email akun, profil pendaftar per akun, NISN/NIK, nomor pendaftaran, satu calon siswa per gelombang, satu jenis dokumen per pendaftaran, dan nama pada tabel yang menetapkannya unik.
- Perhatikan tindakan foreign key saat menghapus data: penghapusan pendaftaran menghapus dokumen dan riwayatnya; penghapusan user verifier/aktor mengosongkan referensi terkait; penghapusan role atau permission menghapus relasi pada `role_permissions`.
- `is_active` dan `wajib` bertipe `TINYINT(1)`; status aktif tidak sama dengan status proses pendaftaran.
- Kolom waktu memiliki default/perilaku pembaruan yang dinyatakan di SQL. Kolom `submitted_at`, `verified_at`, `decided_at`, dan `verified_at` dokumen nullable, jadi jangan menganggap semua tahap sudah terjadi.
- Jangan mengisi data transaksi seed atau menganggap tabel transaksi kosong perlu diperbaiki.
