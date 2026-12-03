# CHANGELOG

## CRM Marketing & Sales — Universitas Catur Insan Cendekia (UCIC)

Dokumentasi ini mencatat seluruh perubahan, penambahan fitur, perbaikan bug, dan pedoman rilis pada setiap versi CRM Marketing & Sales UCIC mengikuti **Semantic Versioning** (`MAJOR.MINOR.PATCH`).

---

## Panduan Penomoran Versi & Kriteria Perubahan

| Bagian | Arti | Contoh Perubahan |
| :--- | :--- | :--- |
| **`MAJOR`** (angka pertama) | Perubahan besar, perombakan arsitektur, atau *breaking changes* yang tidak kompatibel dengan versi sebelumnya. | `v2.0.0` → `v3.0.0` |
| **`MINOR`** (angka kedua) | Penambahan fitur baru atau perluasan kapabilitas yang tetap kompatibel dengan versi sebelumnya. | `v2.0.0` → `v2.1.0` |
| **`PATCH`** (angka ketiga) | Perbaikan bug, perbaikan query/validasi, atau penyempurnaan kecil tanpa penambahan fitur baru yang signifikan. | `v2.1.0` → `v2.1.1` |

### Ketentuan Kenaikan Versi
- Naikkan angka **`MAJOR`** jika terdapat perubahan besar atau *breaking changes*. Saat `MAJOR` naik, `MINOR` dan `PATCH` diatur kembali menjadi `0`.
- Naikkan angka **`MINOR`** jika menambahkan fitur baru yang tetap kompatibel. Saat `MINOR` naik, `PATCH` diatur kembali menjadi `0`.
- Naikkan angka **`PATCH`** jika hanya melakukan perbaikan bug atau penyempurnaan kecil.

---

## Instruksi Wajib untuk AI / Agent

Setiap kali AI / coding agent mengerjakan perubahan pada project ini, perubahan versi **wajib mengikuti kriteria penomoran versi di atas**:

1. **Evaluasi Dampak Perubahan Terlebih Dahulu:**
   - Hanya memperbaiki bug, typo, query, atau penyesuaian kecil → naikkan **`PATCH`** (`v2.1.0` → `v2.1.1`).
   - Menambahkan fitur baru, endpoint/halaman baru, atau kapabilitas baru yang kompatibel → naikkan **`MINOR`** dan reset `PATCH` ke `0` (`v2.1.x` → `v2.2.0`).
   - Melakukan perombakan sistem besar atau *breaking changes* → naikkan **`MAJOR`** dan reset `MINOR` & `PATCH` ke `0` (`v2.x.x` → `v3.0.0`).
   - Jika beberapa perubahan kecil/bugfix dikonsolidasikan langsung ke rilis fitur yang sedang berjalan (sebelum rilis dipublikasikan), dokumentasikan di bawah versi rilis terkait sesuai kesepakatan tanpa membuat versi lompat tanpa dasar.
2. **Sinkronkan Versi di Semua Lokasi Terkait:**
   - Tambahkan/perbarui catatan perubahan pada file **`CHANGELOG.md`** ini di bagian paling atas riwayat versi dengan kategori yang sesuai (`Added`, `Improved`, `Fixed`, `Removed`).
   - Perbarui label versi di UI agar selalu konsisten dengan versi terbaru di `CHANGELOG.md`:
     - `resources/views/auth/login.blade.php` (badge versi tampilan mobile dan footer desktop)
     - `resources/views/landing.blade.php` (footer landing page)
3. **Jangan Membuat File Changelog Duplikat:** Gunakan hanya satu file **`CHANGELOG.md`** ini sebagai sumber kebenaran versi (*single source of truth*).

---

## [v2.1.0] - 2026-12-03

### Added
- **Rekap Event dan Kegiatan**:
  - Pencatatan dan pemantauan seluruh event/kegiatan PMB lengkap dengan jenis kegiatan, tanggal pelaksanaan, lokasi, penanggung jawab & tim pelaksana, jumlah peserta, calon mahasiswa diperoleh, hasil & capaian, evaluasi/catatan, serta unggah dokumentasi.
  - Halaman Rekap Event (`/events/rekap`) dengan filter periode tanggal, jenis kegiatan, penanggung jawab, status, dan pencarian, serta kartu ringkasan total kegiatan dan capaian.
- **Export Excel Rekap Event**:
  - Ekspor rekap event terstruktur ke format `.xlsx` (`/events/rekap/export` dan `/analyst/export?type=event`) menggunakan PhpSpreadsheet sesuai filter yang aktif.
- **Riwayat Kunjungan Prospek & Kunjungan Lanjutan**:
  - Relasi one-to-many `Prospek` ke `Kunjungan` (`prospek_id`), pihak yang ditemui (`pihak_ditemui`), status tindak lanjut (`status_tindak_lanjut`), dan lampiran dokumentasi (`lampiran_path`).
  - Pencatatan beberapa kunjungan pada satu data sekolah, perusahaan, atau prospek berdasarkan urutan tanggal tanpa menimpa catatan kunjungan sebelumnya.
  - Bagian **Riwayat Kunjungan** berbentuk timeline serta tombol **+ Tambah Kunjungan Lanjutan** pada halaman detail prospek maupun riwayat kunjungan di tempat yang sama.
  - Kolom **Urutan Kunjungan** (`Kunjungan ke-1`, `Kunjungan ke-2`, dst.) pada ekspor laporan kunjungan `.xlsx` (`ExportController::exportKunjungan` dan `AnalystExportService::exportKunjungan`) di seluruh role berwenang berdasarkan riwayat asli.
- **Hak Akses Kunjungan Lintas Role**:
  - Integrasi pencatatan kunjungan untuk seluruh role berwenang (`Admin`, `HM`, `SPV`, `Sales`, `CS`, `EO`) dengan penetapan petugas otomatis di sisi server dari user yang login, akses read-only untuk `Data Analyst`, serta pembatasan edit/hapus di backend melalui `KunjunganPolicy`.

### Improved
- **Monitoring Tindak Lanjut Prospek**: Ringkasan total kunjungan, tanggal kunjungan terakhir, hasil, dan status tindak lanjut terakhir beserta filter tanggal, petugas, dan status tindak lanjut pada detail prospek dan daftar kunjungan.
- **Data Analyst**: Kualifikasi eksplisit nama tabel pada query `$transaksiQuery`, `$salesList`, `$csList`, `$kunjunganBaseQuery`, `$categorySummary`, dan `$typeSummary` di `DataAnalystController`, serta memastikan `$diffRaw` memakai `prospeks.created_at` dan `follow_ups.created_at`.
- Penambahan dukungan ekspor rekap event (`type=event` / `rekap_event`) di `AnalystExportService`.

### Fixed
- **Data Analyst**: Perbaikan error `SQLSTATE[23000]: Integrity constraint violation: 1052 Column 'user_id' in WHERE is ambiguous` pada query kecepatan respon pertama (`$firstFollowUps` dan `$firstCsFollowUps`) di `DataAnalystController::index()` dengan mengualifikasi `follow_ups.user_id`.

---

## [v2.0.0] - Sebelumnya

### Added
- **Integrasi Sistem PMB ke dalam CRM**:
  - Penambahan sistem dan kebutuhan pengelolaan Penerimaan Mahasiswa Baru (PMB) ke dalam CRM Marketing & Sales.
  - Pengelolaan data dan aktivitas PMB melalui lingkungan CRM.
  - Penyediaan informasi PMB untuk mendukung pemantauan aktivitas marketing dan sales.
