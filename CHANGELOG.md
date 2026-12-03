# CHANGELOG

## CRM Marketing & Sales

Dokumentasi ini mencatat perubahan dan penambahan fitur pada setiap versi CRM Marketing & Sales mengikuti **Semantic Versioning** (`MAJOR.MINOR.PATCH`).

---

## [v2.1.1] - 2026-12-02

### Fixed
- **Data Analyst**: Perbaikan error `SQLSTATE[23000]: Integrity constraint violation: 1052 Column 'user_id' in WHERE is ambiguous` pada query kecepatan respon pertama (`$firstFollowUps` dan `$firstCsFollowUps`) di `DataAnalystController::index()` dengan mengualifikasi `follow_ups.user_id`.

### Improved
- **Data Analyst**: Kualifikasi eksplisit nama tabel pada query `$transaksiQuery`, `$salesList`, `$csList`, `$kunjunganBaseQuery`, `$categorySummary`, dan `$typeSummary` di `DataAnalystController`, serta memastikan `$diffRaw` memakai `prospeks.created_at` dan `follow_ups.created_at`.
- Penambahan dukungan ekspor rekap event (`type=event` / `rekap_event`) di `AnalystExportService`.

---

## [v2.1.0] - 2026-12-02

### Added
- **Rekap Event dan Kegiatan**:
  - Pencatatan dan pemantauan seluruh event/kegiatan PMB lengkap dengan jenis kegiatan, tanggal pelaksanaan, lokasi, penanggung jawab & tim pelaksana, jumlah peserta, calon mahasiswa diperoleh, hasil & capaian, evaluasi/catatan, serta unggah dokumentasi.
  - Halaman Rekap Event (`/events/rekap`) dengan filter periode tanggal, jenis kegiatan, penanggung jawab, status, dan pencarian, serta kartu ringkasan total kegiatan dan capaian.
- **Export Excel Rekap Event**:
  - Ekspor rekap event terstruktur ke format `.xlsx` (`/events/rekap/export` dan `/analyst/export?type=event`) menggunakan PhpSpreadsheet sesuai filter yang aktif.
- **Riwayat Kunjungan Prospek & Kunjungan Lanjutan**:
  - Relasi one-to-many `Prospek` ke `Kunjungan` (`prospek_id`), pihak yang ditemui, status tindak lanjut, dan lampiran dokumentasi.
  - Bagian **Riwayat Kunjungan** berbentuk timeline dan tombol **+ Tambah Kunjungan Lanjutan** pada halaman detail prospek tanpa menimpa kunjungan sebelumnya.
- **Hak Akses Kunjungan Lintas Role**:
  - Integrasi pencatatan kunjungan untuk seluruh role berwenang (`Admin`, `HM`, `SPV`, `Sales`, `CS`, `EO`) dengan penetapan petugas otomatis di sisi server dari user yang login, akses read-only untuk `Data Analyst`, serta pembatasan edit/hapus di backend melalui `KunjunganPolicy`.

### Improved
- **Monitoring Tindak Lanjut Prospek**: Ringkasan total kunjungan, tanggal kunjungan terakhir, hasil, dan status tindak lanjut terakhir beserta filter tanggal, petugas, dan status tindak lanjut pada detail prospek dan daftar kunjungan.

---

## [v2.0.0] - Sebelumnya

### Added
- **Integrasi Sistem PMB ke dalam CRM**:
  - Penambahan sistem dan kebutuhan pengelolaan Penerimaan Mahasiswa Baru (PMB) ke dalam CRM Marketing & Sales.
  - Pengelolaan data dan aktivitas PMB melalui lingkungan CRM.
  - Penyediaan informasi PMB untuk mendukung pemantauan aktivitas marketing dan sales.
