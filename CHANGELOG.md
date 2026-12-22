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

## [v2.3.2] - 2026-12-22

### Fixed
- **Pencarian Kelola Pengguna Admin (`resources/views/admin/users/index.blade.php`)**: Memperbaiki `TypeError` saat mencari pengguna yang memiliki kolom `phone` (atau field lain) bernilai `null`, mendukung pencarian berdasarkan `kode` user, serta menambahkan tombol filter role `Camaba`.
- **Reset Password Pendaftar PMB (`PmbPendaftarController`, `resources/views/pmb/pendaftar/show.blade.php`)**: Memperbaiki aksi `resetPassword()` agar benar-benar mengubah password akun `Camaba` pada tabel `users` menjadi `password123` (atau membuatkan akun `Camaba` baru jika belum tertaut) dan menyelaraskan teks informasi di halaman Detail Pendaftar.
- **Deteksi Duplikat Akun Camaba saat Import CSV (`ProspectImportService`)**: Mengubah pengecekan user `Camaba` existing agar hanya mencocokkan berdasarkan `email` (`LOWER(email)`), sehingga pendaftar dengan email berbeda tetap dibuatkan akun masing-masing meski nomor HP sama.

---

## [v2.3.1] - 2026-12-21

### Improved
- **Penyederhanaan Alur Upload Dokumen PMB (`PmbDokumenService`, `PmbDokumenController`, `pmb/pendaftar/show.blade.php`)**:
  - Menghapus tahapan verifikasi manual (`Menunggu Verifikasi`, `Diterima`, `Ditolak`, serta tombol Terima/Tolak/Batalkan dan modal penolakan).
  - Dokumen yang diunggah dari CRM Detail Pendaftar maupun Portal CAMABA langsung berstatus **Sudah Upload** dan otomatis terhitung ke progres kelengkapan berkas wajib (`X dari 7 Dokumen`).
  - Mempertahankan tombol **Preview**, **Download**, **Ganti** (Admin, CS, HM), **Hapus** (khusus Admin & HM), serta pencatatan **Riwayat Aktivitas Dokumen (Audit Log)**.
  - Menambahkan migration sinkronisasi status dokumen existing menjadi `sudah_upload`.

---

## [v2.3.0] - 2026-12-20

### Added
- **Manajemen Upload Dokumen Persyaratan Calon Mahasiswa PMB (`PmbDokumenController`, `PmbDokumenService`)**:
  - Menambahkan tabel relasional `pmb_dokumen_pendaftars` (beserta backfill otomatis dari `prospeks.berkas_data`) dan `pmb_dokumen_logs` untuk mencatat seluruh riwayat aktivitas dokumen secara permanen (`upload`, `replace`, `approve`, `reject`, `delete`) sekaligus terintegrasi ke `ProspekTimeline` (Audit Logs).
  - Mengimplementasikan alur upload, penggantian atomik (file lama baru dihapus setelah upload baru & transaksi DB berhasil), preview modal inline (PDF & gambar), download aman melalui Laravel Storage disk `local`, serta validasi format & ukuran maksimal 2 MB di frontend dan backend.
  - Menambahkan sistem status & verifikasi dokumen (`Belum Upload`, `Menunggu Verifikasi`, `Diterima`, `Ditolak` dengan alasan wajib) serta indikator kelengkapan otomatis berdasarkan 7 dokumen wajib yang berstatus `Diterima` (dokumen opsional `Bukti Prestasi` tidak memengaruhi persentase wajib).
  - Menerapkan penguncian dokumen berstatus `Diterima` agar tidak dapat diganti/dihapus langsung, pembatasan hapus & pembatalan verifikasi khusus `Admin` & `HM`, serta sinkronisasi penuh dengan Portal CAMABA (`CamabaPortalController`) dan modul PMB existing.

### Fixed
- **Output Teks `git` pada Response Laravel (`config/services.php`)**: Menghapus teks `git ` sebelum tag `<?php` pada baris pertama `config/services.php` yang menyebabkan kegagalan parsing JSON saat upload dokumen dan munculnya teks `git` di halaman login/refresh.
- **Toast Notifikasi Berulang (`AppServiceProvider`, `NotificationController`, `resources/js/app.js`)**: Menyamakan limit muatan awal notifikasi dengan endpoint polling (50 item) serta menambahkan filter `created_ts` pada `initPolling()` agar toast dan suara notifikasi hanya muncul untuk notifikasi yang benar-benar baru.
- **Tampilan Nama Pendaftar Bertipe Sekolah/Corporate (`PmbPendaftarController`, `pmb/pendaftar/index.blade.php`, `pmb/pendaftar/show.blade.php`)**: Menggunakan accessor `camaba_name` dan `sekolah_nama` agar nama siswa/PIC tampil pada Data Pendaftar, Detail Pendaftar, pencarian, dan Export CSV (tidak lagi tertukar dengan nama sekolah/instansi).

---

## [v2.2.2] - 2026-12-09

### Improved
- **Integrasi Presensi Siswa & Presensi Corporate dengan Rekap Event & Data Analyst**:
  - Menyambungkan form Presensi Corporate (`/presensi-corporate` & jalur QR baru `/presensi-corporate/qr/{qrCode}`) ke `source_event_id` dan `EventAttendanceService` agar peserta corporate otomatis tercatat di daftar hadir Event dan muncul di Rekap Event serta Dashboard Data Analyst.
  - Mempertahankan form `/presensi` dan `/presensi-corporate` tanpa dropdown event ketika dibuka tanpa tautan QR (penautan event khusus melalui QR Code Event).
  - Menampilkan gambar QR Code siap unduh (`.png`) serta tautan salin untuk **Presensi Siswa** dan **Presensi Corporate** pada halaman detail Rekap Event (`/events/rekap/{event}`), beserta perbaikan kontras tombol **Salin Link Corporate**.
  - Menggabungkan form **Daftarkan Peserta Event** dan **Scan / Check-in Kehadiran QR** menjadi satu form terpadu **Daftarkan & Check-in Peserta Event** (dilengkapi opsi *Langsung catat Hadir (Check-in Event)*) serta menambahkan tombol 1-klik **Tandai Hadir** pada tabel peserta.
- **Penyesuaian Verifikasi 1-Klik di Data Pembayaran**: Menjadikan tombol **Verifikasi** pada tabel mutasi di `/pmb/pembayaran` langsung diproses dalam 1 klik tanpa modal konfirmasi tambahan.

---

## [v2.2.1] - 2026-12-08

### Improved
- **Penyatuan Alur Accept CS & Sinkronisasi Pembayaran Online (`PaymentVerificationService`)**: Menyatukan verifikasi pembayaran di `Cs\VerifikasiController` dan `Pmb\PmbPembayaranController` dalam `DB::transaction` + `lockForUpdate`, menampilkan seluruh jenis pembayaran di halaman verifikasi CS (dengan tombol **Cek Status Online** untuk sinkronisasi otomatis Midtrans, tanpa override paksa), serta menambahkan tautan menu **Verifikasi Pembayaran** langsung di sidebar CS/HM/Admin dan viewer bukti transfer di modal Data Pembayaran.
- **Pemisahan Bukti Pembayaran Transfer Rekening vs Offline Kasir**: Transfer bank (`bank_transfer`) tetap mewajibkan upload bukti transfer untuk direview CS/HM, sedangkan pembayaran offline kasir (`offline_cash`) tidak perlu mengunggah file bukti dan langsung diajukan via sistem.
- **Kunjungan Lintas Role & Keterangan Petugas Berbeda (`KunjunganPolicy`, `Kunjungan`)**: Membuka akses `view` dan penambahan kunjungan/kunjungan lanjutan lintas role (`Sales`, `CS`, `SPV`, `HM`, `Admin`, `EO`) berdasarkan hak akses tanpa sekat kepemilikan, menambahkan kolom `created_by_role`, menyatukan pengelompokan tempat yang sama berdasarkan `jenis + tujuan_id`, serta menampilkan keterangan petugas berbeda (`Dilanjutkan oleh ... — sebelumnya oleh ...`).

### Fixed
- **Pencegahan Pembayaran Dobel & Deteksi DPP Lunas**: Mengunci komponen biaya berstatus `menunggu_verifikasi` di checklist portal Camaba & backend agar tidak bisa dibayar ulang, memperbaiki `VoucherDiscountService::getVerifiedDppPaidAmount()` agar membaca `selected_items`, menutup otomatis tagihan `pending` yang komponennya sudah lunas/diproses di transaksi lain, serta menambahkan label komponen spesifik (`display_title`, `display_badge_label`) di riwayat pembayaran.
- **Keunikan Nomor Registrasi PMB (`Prospek::generateUniqueNoRegistrasi`)**: Mencegah duplikasi `no_registrasi` ketika terdapat data di Trash (`withTrashed()`) dan mencegah pembuatan prospek duplikat bila data akun Camaba sedang berada di Trash.
- **Pengaturan Metode Pembayaran**: Memangkas duplikat sub-kanal (`virtual_account`, `qris`, `ewallet`) sehingga Admin hanya mengelola 3 metode utama (`Pembayaran Online`, `Transfer Bank (Manual)`, dan `Pembayaran Offline (Kasir Kampus)`).

---

## [v2.2.0] - 2026-12-04

### Added
- **Integrasi Peserta Event & Absensi QR Code**:
  - Penambahan tabel `event_participants` dengan constraint unik `(event_id, participant_key)` dan kolom `prospeks.source_event_id` untuk menghubungkan peserta event, hasil scan QR Code (`events.qr_code`), dan prospek PMB secara otomatis tanpa duplikasi scan ganda.
  - Halaman detail rekap event (`/events/rekap/{event}`) menampilkan token & tautan QR Code absensi, form pendaftaran peserta, form check-in QR, daftar peserta terdaftar vs hadir (`hadir`/`terdaftar`), serta timestamp scan QR (`attended_at`).
  - Integrasi endpoint presensi publik (`/presensi/qr/{qrCode}`) dan API (`/api/v1/presensi/scan-qr`) dengan `EventAttendanceService` agar scan QR otomatis mencatat kehadiran dan menautkan/membuat prospek PMB (`source_event_id`), serta menampilkan rekap event dan prospek dari acara langsung pada dashboard `Data Analyst`.
- **Pengaturan Metode Pembayaran & Pembayaran Offline**:
  - Penambahan tabel `payment_methods` (`Pembayaran Online`, `Transfer Bank`, `Pembayaran Offline (Kasir Kampus)`, `Virtual Account`, `QRIS`, `E-Wallet`) serta kolom `method_type` dan `institution_name` pada `bank_accounts` dengan fitur aktif/nonaktif seluruh metode di panel Admin (`/admin/bank-accounts`).
  - Penambahan kolom snapshot rekening/institusi, metode, dan path bukti pembayaran privat (`local` disk) pada `transaksis`, serta tabel `transaksi_status_logs` untuk audit riwayat perubahan status pembayaran.
  - Alur unggah bukti pembayaran offline oleh Camaba (`/pmb/akun/pembayaran/offline`, `/pmb/akun/pembayaran/{transaksi}/upload-proof`), akses berkas bukti otorisasi ketat (`/pmb/pembayaran/proof/{transaksi}`), dan verifikasi/penolakan transaksi offline oleh `CS`, `HM`, dan `Admin` dengan `DB::transaction` dan `lockForUpdate`.
- **Email Bukti Pembayaran Otomatis**:
  - Penambahan `payment_email_logs` (unique per `transaksi_id` + `email_type`), `PaymentReceiptMail`, `SendPaymentReceiptJob`, `PaymentReceiptService`, dan template HTML `emails.payment-receipt`.
  - Pengiriman otomatis bukti pembayaran setelah transaksi berubah menjadi `verified` baik melalui webhook pembayaran online maupun verifikasi manual `CS`/`HM`/`Admin`, lengkap dengan tombol kirim ulang manual (`/pmb/pembayaran/{id}/send-receipt`).

### Improved
- **Tampilan Pembayaran Online**: Menghapus istilah teknis `Midtrans` / `Midtrans Snap` dari antarmuka pengguna PMB (`camaba-pay`, `portal/pembayaran`, `portal/dashboard`, `portal/bantuan`, `portal/status`, `pendaftar/show`, `cs/verifikasi`) menjadi `Pembayaran Online` dengan tetap mempertahankan integrasi gateway dan verifikasi signature SHA-512.
- **Riwayat Kunjungan & Hak Akses**: Penambahan `Gate::forUser()->authorize('create', ...)` dan penetapan petugas otomatis di sisi server pada `MobileFormController`, penambahan filter petugas dan status tindak lanjut pada `kunjungan/index`, `admin/kunjungan/index`, serta `ExportController::exportKunjungan`.
- **Ekspor Excel Event Recap**: Penambahan kolom hadir QR, tidak hadir, persentase kehadiran, dan sheet kedua `Daftar Peserta Event` pada `/events/rekap/export` dan `AnalystExportService::exportEvent`.

### Fixed
- **Data Analyst Event Filter**: Resolusi tahun akademik pada query rekap event di `DataAnalystController` agar mendukung nama maupun ID tahun akademik sesuai filter aktif.
- **Guard Status Pembayaran**: Pencegahan penurunan status transaksi yang sudah `verified` ke `pending` akibat callback terlambat di `MidtransService::processNotification()`.

---

## [v2.1.1] - 2026-12-04

### Fixed
- **Data Analyst**: Penyempurnaan menyeluruh kualifikasi nama tabel eksplisit (`prospeks.*`, `follow_ups.*`, `transaksis.*`, `kunjungans.*`, `users.*`, `sekolahs.*`, `prodis.*`, `wilayahs.*`) di seluruh query `DataAnalystController` dan `AnalystExportService` untuk mencegah error `ambiguous column` (`user_id`, `status`, `created_at`, `tanggal`, `id`, dll.).
- **Data Analyst**: Perbaikan literal string SQL berpetik ganda (`"Prodi Lainnya"`, `"Belum Memilih Prodi"`, `"Luar Wilayah Terdaftar"`) menjadi petik tunggal agar kompatibel di MySQL strict mode dan SQLite.
- **Data Analyst**: Perbaikan perhitungan `$duplicateWaCount` di `DataAnalystController::index()` dan `AnalystExportService::exportSummary()` menggunakan subquery `fromSub` agar menghitung jumlah nomor WhatsApp unik yang duplikat secara akurat (bukan jumlah baris pada grup pertama).
- **Otorisasi Read-Only Data Analyst & Prospek**: Penambahan `Gate::authorize('create', Prospek::class)` pada `CrmController::prospekStore()` dan `CrmController::prospekPresensiManual()` serta pembatasan `ProspekPolicy::delete()` agar `Sales` hanya dapat menghapus prospek miliknya sendiri.

### Improved
- **Data Analyst**: Penyempurnaan kalkulasi kecepatan respon pertama (`$firstFollowUps` & `$firstCsFollowUps`) menggunakan `MIN(follow_ups.created_at)` per prospek dengan tetap mempertahankan filter `follow_ups.user_id` agar metrik mencerminkan kinerja aktual petugas bersangkutan.
- **Data Analyst**: Sinkronisasi filter aktif (`wilayah_id`, `sales_id`, `ta`, `from_date`, `to_date`, `gelombang`) pada ekspor `AnalystExportService` (`exportTransaksi`, `exportPerformaSales`, `exportSekolah`, `exportSummary`) serta dukungan `COALESCE(kunjungans.user_id, kunjungans.sales_id)` pada rekap kunjungan lintas role.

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
