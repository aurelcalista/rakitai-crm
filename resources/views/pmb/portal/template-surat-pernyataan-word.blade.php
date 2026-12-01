<html xmlns:o='urn:schemas-microsoft-com:office:office' xmlns:w='urn:schemas-microsoft-com:office:word' xmlns='http://www.w3.org/TR/REC-html40'>
<head>
    <meta charset="utf-8">
    <title>Surat Pernyataan PMB UCIC</title>
    <!--[if gte mso 9]>
    <xml>
        <w:WordDocument>
            <w:View>Print</w:View>
            <w:Zoom>100</w:Zoom>
            <w:DoNotOptimizeForBrowser/>
        </w:WordDocument>
    </xml>
    <![endif]-->
    <style>
        @page {
            size: A4 portrait;
            margin: 2.5cm 2.5cm 2.5cm 2.5cm;
            mso-header-margin: 1.5cm;
            mso-footer-margin: 1.5cm;
            mso-paper-source: 0;
        }
        body {
            font-family: 'Times New Roman', Times, serif;
            font-size: 11pt;
            line-height: 1.4;
            color: #000;
        }
        .text-center { text-align: center; }
        .text-justify { text-align: justify; }
        .font-bold { font-weight: bold; }
        .title {
            font-size: 14pt;
            font-weight: bold;
            text-decoration: underline;
            text-align: center;
            margin-bottom: 20px;
            letter-spacing: 0.5px;
        }
        table.fields {
            width: 100%;
            margin-bottom: 12px;
            border-collapse: collapse;
        }
        table.fields td {
            vertical-align: top;
            padding: 3px 0;
            font-size: 11pt;
        }
        ol {
            margin-top: 4px;
            margin-bottom: 8px;
            padding-left: 22px;
        }
        li {
            margin-bottom: 6px;
            text-align: justify;
        }
        .signature-table {
            width: 100%;
            margin-top: 25px;
            border-collapse: collapse;
        }
        .signature-table td {
            vertical-align: top;
        }
        .materai-box {
            width: 110px;
            height: 70px;
            border: 1px dashed #777;
            text-align: center;
            vertical-align: middle;
            font-size: 8pt;
            color: #555;
            margin-bottom: 8px;
            padding-top: 18px;
        }
    </style>
</head>
<body>

    <div class="title">SURAT PERNYATAAN</div>

    <p style="margin-bottom: 6px;">Yang bertanda tangan di bawah ini:</p>

    <table class="fields">
        <tr>
            <td style="width: 200px;">Nama Orangtua/Wali</td>
            <td style="width: 15px;">:</td>
            <td>....................................................................................................</td>
        </tr>
        <tr>
            <td>Nomor Telepon/WA</td>
            <td>:</td>
            <td>....................................................................................................</td>
        </tr>
        <tr>
            <td>Alamat</td>
            <td>:</td>
            <td>....................................................................................................</td>
        </tr>
    </table>

    <p style="margin-top: 10px; margin-bottom: 6px;">
        Yang merupakan orangtua/wali dari calon mahasiswa Universitas Catur Insan Cendekia (UCIC), atas nama:
    </p>

    <table class="fields">
        <tr>
            <td style="width: 200px;">Nama Calon Mahasiswa</td>
            <td style="width: 15px;">:</td>
            <td>{{ !empty($namaCalon) && !str_starts_with($namaCalon, '..') ? $namaCalon : '....................................................................................................' }}</td>
        </tr>
        <tr>
            <td>Tempat, Tanggal Lahir</td>
            <td>:</td>
            <td>{{ !empty($ttl) && !str_starts_with($ttl, '..') ? $ttl : '....................................................................................................' }}</td>
        </tr>
        <tr>
            <td>Nomor Telepon/WA</td>
            <td>:</td>
            <td>{{ !empty($telepon) && !str_starts_with($telepon, '..') ? $telepon : '....................................................................................................' }}</td>
        </tr>
        <tr>
            <td>Program Studi</td>
            <td>:</td>
            <td>{{ !empty($prodi) && !str_starts_with($prodi, '..') ? $prodi : '....................................................................................................' }}</td>
        </tr>
        <tr>
            <td>Nomor Pendaftaran</td>
            <td>:</td>
            <td>{{ !empty($noDaftar) && !str_starts_with($noDaftar, '..') ? $noDaftar : '....................................................................................................' }}</td>
        </tr>
    </table>

    <p style="margin-top: 12px; margin-bottom: 4px;">Dengan ini saya menyatakan bahwa saya bersedia untuk:</p>

    <ol>
        <li>Melunasi biaya kuliah sesuai dengan ketentuan yang berlaku di Universitas Catur Insan Cendekia (UCIC).</li>
        <li>Melakukan pembayaran secara penuh paling lambat pada tanggal …… bulan ….. tahun …..</li>
        <li>Mematuhi segala ketentuan dan peraturan terkait administrasi keuangan yang berlaku di UCIC:
            <ul style="list-style-type: disc; margin-top: 4px; margin-bottom: 4px; padding-left: 20px;">
                <li>Biaya yang sudah masuk tidak dapat dikembalikan apabila mengundurkan diri, pindah ke kampus lainnya, bekerja, dll.</li>
                <li>Biaya dapat dikembalikan 100% apabila calon mahasiswa diterima di Perguruan Tinggi Negeri (PTN) seluruh Indonesia (bukan kelas Internasional/kelas karyawan), melalui jalur SNBP dan SNBT gelombang 1 (Biaya yang dikembalikan adalah biaya tahapan, tidak termasuk biaya pendaftaran, biaya perlengekapan, biaya gedung, dan biaya DPP). Dengan syarat mengisi surat penyataan mengikuti seleksi PTN yang disediakan oleh tim PMB UCIC.</li>
            </ul>
        </li>
        <li>Apabila saya tidak memenuhi kewajiban ini sesuai dengan pernyataan di atas, saya akan mengikuti skema pembayaran sesuai dengan gelombang yang berjalan di UCIC.</li>
    </ol>

    <p class="text-justify" style="margin-top: 12px;">
        Demikian surat pernyataan ini saya buat dengan sebenar-benarnya tanpa ada paksaan dari pihak manapun.
    </p>

    <table class="signature-table">
        <tr>
            <td style="width: 50%;"></td>
            <td style="width: 50%; text-align: center;">
                <p style="margin-bottom: 4px;">Cirebon, ……………………… 2025</p>
                <p style="margin-top: 0; margin-bottom: 6px;">Yang Membuat Pernyataan<br>Orang Tua/Wali,</p>
                <div style="margin: 12px auto; width: 110px; height: 65px; border: 1px dashed #666; text-align: center; font-size: 8pt; color: #666; padding-top: 20px;">
                    Materai<br>Rp 10.000
                </div>
                <p style="margin-top: 10px;">[ ……………………………………………… ]</p>
            </td>
        </tr>
    </table>

</body>
</html>
