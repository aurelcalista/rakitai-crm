# CHANGELOG

## CRM Marketing & Sales

Dokumentasi ini mencatat perubahan dan penambahan fitur pada setiap
versi CRM Marketing & Sales. Format versi mengikuti **Semantic
Versioning** (`MAJOR.MINOR.PATCH`).

------------------------------------------------------------------------

# \(v2.1.1\) - 2026-12-01
# Fixed
- Data Analyst
  - Perbaikan bug pada fitur Data Analyst yang menyebabkan query
    database gagal ketika kolom user_id digunakan pada kondisi
    WHERE dan terdapat lebih dari satu tabel dengan kolom bernama
    sama (ambiguous column).
  - Pastikan kondisi query menggunakan nama tabel atau alias tabel
    yang eksplisit, misalnya users.user_id atau
    prospects.user_id, sesuai relasi dan struktur database yang
    sebenarnya.
  - Verifikasi filter, rekap, grafik, dan data analitik tetap
    berjalan sesuai hak akses serta cakupan data pengguna.
Notes
- Entri ini mencatat perbaikan untuk error
  SQLSTATE[23000]: Integrity constraint violation: 1052 Column 'user_id' in WHERE is ambiguous.
- Pastikan perubahan telah diuji pada skenario Data Analyst yang
  relevan sebelum rilis dinyatakan selesai.

## \[v2.1.0\] - 2026-12-01

### Added

-   **Rekap Event dan Kegiatan**
    -   Pencatatan event atau kegiatan PMB yang telah dilaksanakan.
    -   Penyimpanan informasi kegiatan, tanggal, lokasi, penanggung
        jawab, hasil, dan capaian.
    -   Rekap kegiatan untuk kebutuhan laporan dan evaluasi.
-   **Export Excel Rekap Event**
    -   Ekspor data event dan kegiatan ke format `.xlsx`.
-   **Riwayat Kunjungan Prospek**
    -   Pencatatan beberapa kunjungan pada satu data sekolah atau
        perusahaan.
    -   Riwayat kunjungan ditampilkan berdasarkan urutan tanggal.
-   **Kunjungan Lanjutan (Follow-up Visit)**
    -   Penambahan catatan kunjungan baru pada prospek yang sudah
        terdaftar.
    -   Setiap kunjungan menyimpan informasi dan hasilnya sendiri, tanpa
        menimpa catatan kunjungan sebelumnya.

### Improved

-   Pemantauan perkembangan tindak lanjut prospek melalui riwayat
    kunjungan.
-   Ketersediaan data kegiatan dan kunjungan untuk kebutuhan pelaporan
    serta evaluasi tim.

------------------------------------------------------------------------

## \[v2.0.0\] - Tanggal rilis belum dicatat

### Added

-   **Integrasi Sistem PMB ke dalam CRM**
    -   Penambahan sistem dan kebutuhan pengelolaan Penerimaan Mahasiswa
        Baru (PMB) ke dalam CRM Marketing & Sales.
    -   Pengelolaan data dan aktivitas PMB melalui lingkungan CRM.
    -   Penyediaan informasi PMB untuk mendukung pemantauan aktivitas
        marketing dan sales.

### Notes

-   Rincian modul, halaman, dan perubahan teknis pada rilis ini dapat
    dilengkapi berdasarkan implementasi aktual versi `v2.0.0`.

------------------------------------------------------------------------

## Panduan Penomoran Versi

  -----------------------------------------------------------------------
  Bagian                  Arti                    Contoh perubahan
  ----------------------- ----------------------- -----------------------
  `MAJOR` (angka pertama) Perubahan besar atau    `v2.0.0` menjadi
                          perubahan yang tidak    `v3.0.0`
                          kompatibel dengan versi 
                          sebelumnya.             

  `MINOR` (angka kedua)   Penambahan fitur baru   `v2.0.0` menjadi
                          yang tetap kompatibel   `v2.1.0`
                          dengan versi            
                          sebelumnya.             

  `PATCH` (angka ketiga)  Perbaikan bug atau      `v2.0.0` menjadi
                          penyempurnaan kecil     `v2.0.1`
                          tanpa penambahan fitur  
                          baru yang signifikan.   
  -----------------------------------------------------------------------

### Ketentuan

-   Naikkan angka **MAJOR** jika terdapat perubahan besar atau breaking
    changes.
-   Naikkan angka **MINOR** jika menambahkan fitur baru yang tetap
    kompatibel.
-   Naikkan angka **PATCH** jika hanya melakukan perbaikan bug atau
    penyempurnaan kecil.
-   Saat angka MAJOR dinaikkan, angka MINOR dan PATCH diatur kembali
    menjadi `0`.
-   Saat angka MINOR dinaikkan, angka PATCH diatur kembali menjadi `0`.

------------------------------------------------------------------------

> **Catatan:** Entri `v2.1.0` mendokumentasikan kebutuhan penambahan
> fitur rekap event, export Excel, dan riwayat kunjungan lanjutan yang
> sedang diminta. Sesuaikan status dan tanggal rilis setelah fitur
> benar-benar selesai diterapkan dan dirilis.
