<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Template Surat Pernyataan - PMB UCIC</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <style>
        @media print {
            .no-print { display: none !important; }
            body { background: white !important; padding: 0 !important; }
            .sheet {
                box-shadow: none !important;
                border: none !important;
                margin: 0 !important;
                width: 100% !important;
                padding: 1.5cm 2cm !important;
            }
            @page {
                size: A4 portrait;
                margin: 1.5cm 1.5cm 1.5cm 1.5cm;
            }
        }
        body {
            font-family: 'Times New Roman', Times, serif;
            color: #111;
        }
    </style>
</head>
<body class="bg-slate-100 min-h-screen py-8 text-slate-800">

    <!-- Top Action Bar for Screen -->
    <div class="no-print max-w-3xl mx-auto mb-6 px-4 flex flex-wrap items-center justify-between gap-3 font-sans">
        <a href="{{ route('pmb.akun.upload-dokumen') }}" class="text-xs sm:text-sm font-bold text-slate-600 hover:text-slate-900 flex items-center gap-1.5 transition">
            &larr; Kembali ke Upload Dokumen
        </a>
        <div class="flex items-center gap-2">
            <a href="{{ route('pmb.akun.dokumen.template', 'surat_pernyataan') }}" class="px-3 py-2 rounded-xl text-xs font-bold bg-white text-[#0b3d82] border border-slate-300 hover:bg-slate-50 transition shadow-xs flex items-center gap-1.5">
                <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-4l-4 4m0 0l-4-4m4 4V4"/>
                </svg>
                <span>Unduh Word (.doc)</span>
            </a>
            <button type="button" onclick="window.print()" class="px-4 py-2 rounded-xl text-xs font-bold bg-[#0b3d82] text-white hover:bg-[#072b5c] transition shadow-xs flex items-center gap-1.5 cursor-pointer">
                <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 17h2a2 2 0 002-2v-4a2 2 0 00-2-2H5a2 2 0 00-2 2v4a2 2 0 002 2h2m2 4h6a2 2 0 002-2v-4a2 2 0 00-2-2H9a2 2 0 00-2 2v4a2 2 0 002 2zm8-12V5a2 2 0 00-2-2H9a2 2 0 00-2 2v4h10z"/>
                </svg>
                <span>Cetak / Simpan PDF</span>
            </button>
        </div>
    </div>

    <!-- Sheet Paper Preview -->
    <div class="sheet max-w-3xl mx-auto bg-white p-8 sm:p-14 rounded-2xl shadow-md border border-slate-200 text-sm leading-relaxed">

        <h1 class="text-center font-bold text-base sm:text-lg underline tracking-wider mb-6">
            SURAT PERNYATAAN
        </h1>

        <p class="mb-2">Yang bertanda tangan di bawah ini:</p>

        <table class="w-full mb-3 text-sm">
            <tr>
                <td class="w-52 py-1 align-top">Nama Orangtua/Wali</td>
                <td class="w-4 py-1 align-top">:</td>
                <td class="py-1">....................................................................................................</td>
            </tr>
            <tr>
                <td class="py-1 align-top">Nomor Telepon/WA</td>
                <td class="py-1 align-top">:</td>
                <td class="py-1">....................................................................................................</td>
            </tr>
            <tr>
                <td class="py-1 align-top">Alamat</td>
                <td class="py-1 align-top">:</td>
                <td class="py-1">....................................................................................................</td>
            </tr>
        </table>

        <p class="mt-3 mb-2">
            Yang merupakan orangtua/wali dari calon mahasiswa Universitas Catur Insan Cendekia (UCIC), atas nama:
        </p>

        <table class="w-full mb-4 text-sm">
            <tr>
                <td class="w-52 py-1 align-top">Nama Calon Mahasiswa</td>
                <td class="w-4 py-1 align-top">:</td>
                <td class="py-1 font-semibold">{{ !empty($namaCalon) && !str_starts_with($namaCalon, '..') ? $namaCalon : '....................................................................................................' }}</td>
            </tr>
            <tr>
                <td class="py-1 align-top">Tempat, Tanggal Lahir</td>
                <td class="py-1 align-top">:</td>
                <td class="py-1">{{ !empty($ttl) && !str_starts_with($ttl, '..') ? $ttl : '....................................................................................................' }}</td>
            </tr>
            <tr>
                <td class="py-1 align-top">Nomor Telepon/WA</td>
                <td class="py-1 align-top">:</td>
                <td class="py-1">{{ !empty($telepon) && !str_starts_with($telepon, '..') ? $telepon : '....................................................................................................' }}</td>
            </tr>
            <tr>
                <td class="py-1 align-top">Program Studi</td>
                <td class="py-1 align-top">:</td>
                <td class="py-1 font-semibold">{{ !empty($prodi) && !str_starts_with($prodi, '..') ? $prodi : '....................................................................................................' }}</td>
            </tr>
            <tr>
                <td class="py-1 align-top">Nomor Pendaftaran</td>
                <td class="py-1 align-top">:</td>
                <td class="py-1 font-mono font-semibold">{{ !empty($noDaftar) && !str_starts_with($noDaftar, '..') ? $noDaftar : '....................................................................................................' }}</td>
            </tr>
        </table>

        <p class="mb-2">Dengan ini saya menyatakan bahwa saya bersedia untuk:</p>

        <ol class="list-decimal pl-6 space-y-2 mb-3 text-justify">
            <li>Melunasi biaya kuliah sesuai dengan ketentuan yang berlaku di Universitas Catur Insan Cendekia (UCIC).</li>
            <li>Melakukan pembayaran secara penuh paling lambat pada tanggal …… bulan ….. tahun …..</li>
            <li>
                Mematuhi segala ketentuan dan peraturan terkait administrasi keuangan yang berlaku di UCIC:
                <ul class="list-disc pl-5 mt-1 space-y-1">
                    <li>Biaya yang sudah masuk tidak dapat dikembalikan apabila mengundurkan diri, pindah ke kampus lainnya, bekerja, dll.</li>
                    <li>Biaya dapat dikembalikan 100% apabila calon mahasiswa diterima di Perguruan Tinggi Negeri (PTN) seluruh Indonesia (bukan kelas Internasional/kelas karyawan), melalui jalur SNBP dan SNBT gelombang 1 (Biaya yang dikembalikan adalah biaya tahapan, tidak termasuk biaya pendaftaran, biaya perlengekapan, biaya gedung, dan biaya DPP). Dengan syarat mengisi surat penyataan mengikuti seleksi PTN yang disediakan oleh tim PMB UCIC.</li>
                </ul>
            </li>
            <li>Apabila saya tidak memenuhi kewajiban ini sesuai dengan pernyataan di atas, saya akan mengikuti skema pembayaran sesuai dengan gelombang yang berjalan di UCIC.</li>
        </ol>

        <p class="text-justify mt-3 mb-6">
            Demikian surat pernyataan ini saya buat dengan sebenar-benarnya tanpa ada paksaan dari pihak manapun.
        </p>

        <div class="flex justify-end mt-8">
            <div class="text-center w-64 space-y-2">
                <p>Cirebon, ……………………… 2025</p>
                <p class="font-normal">Yang Membuat Pernyataan<br>Orang Tua/Wali,</p>
                <div class="w-28 h-16 border border-dashed border-slate-400 mx-auto rounded flex items-center justify-center text-[10px] text-slate-500 uppercase tracking-widest my-3">
                    Materai<br>Rp 10.000
                </div>
                <p class="pt-2">[ ……………………………………………… ]</p>
            </div>
        </div>

    </div>

</body>
</html>
