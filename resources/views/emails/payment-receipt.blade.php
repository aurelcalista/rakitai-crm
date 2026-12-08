<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Bukti Pembayaran PMB UCIC</title>
</head>
<body style="margin:0;padding:0;background-color:#f1f5f9;font-family:'Segoe UI',Arial,Helvetica,sans-serif;color:#1e293b;">
@php
    $prospek = $transaksi->prospek;
    $orderNo = $transaksi->order_id ?: ('TRX-' . $transaksi->id);
    $camabaName = $prospek?->pic ?: ($prospek?->name ?: 'Calon Mahasiswa');
    $noReg = $prospek?->no_registrasi ?: '-';
    $prodiName = $prospek?->prodi ? trim(($prospek->prodi->jenjang ? $prospek->prodi->jenjang . ' ' : '') . $prospek->prodi->nama) : '-';
    $jenisPembayaran = $transaksi->detail_pembayaran ?: ($transaksi->kategori ?: $transaksi->jenis);
    $metodePembayaran = $transaksi->metode_detail;
    $paidAt = $transaksi->verified_at ?: ($transaksi->transaction_time ?: $transaksi->tanggal);
    $paidAtFormatted = $paidAt ? \Carbon\Carbon::parse($paidAt)->format('d M Y, H:i') . ' WIB' : '-';
@endphp
<table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="background-color:#f1f5f9;padding:24px 12px;">
    <tr>
        <td align="center">
            <table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="max-width:620px;background-color:#ffffff;border-radius:16px;overflow:hidden;border:1px solid #e2e8f0;">
                <!-- Header -->
                <tr>
                    <td style="background:linear-gradient(135deg,#0b3d82,#1e40af);padding:28px 32px;color:#ffffff;">
                        <p style="margin:0 0 6px;font-size:11px;letter-spacing:1.2px;text-transform:uppercase;color:#bfdbfe;font-weight:700;">
                            Universitas Catur Insan Cendekia (UCIC)
                        </p>
                        <h1 style="margin:0;font-size:22px;font-weight:800;line-height:1.3;">
                            Bukti Pembayaran
                        </h1>
                        <p style="margin:8px 0 0;font-size:13px;color:#dbeafe;">
                            Nomor Transaksi: <strong style="color:#ffffff;">{{ $orderNo }}</strong>
                        </p>
                    </td>
                </tr>

                <!-- Status Banner -->
                <tr>
                    <td style="padding:20px 32px 0;">
                        <div style="background-color:#ecfdf5;border:1px solid #a7f3d0;border-radius:12px;padding:14px 18px;">
                            <div style="font-size:13px;font-weight:700;color:#065f46;">
                                Status Transaksi: TERVERIFIKASI / LUNAS
                            </div>
                            <div style="font-size:12px;color:#047857;margin-top:4px;">
                                Pembayaran Anda telah diterima dan tercatat sah pada sistem PMB Universitas Catur Insan Cendekia.
                            </div>
                        </div>
                    </td>
                </tr>

                <!-- Detail Table -->
                <tr>
                    <td style="padding:20px 32px;">
                        <table role="presentation" width="100%" cellspacing="0" cellpadding="8" style="border-collapse:collapse;font-size:13px;">
                            <tr>
                                <td style="border-bottom:1px solid #f1f5f9;color:#64748b;width:42%;">Nama Calon Mahasiswa</td>
                                <td style="border-bottom:1px solid #f1f5f9;font-weight:700;color:#0f172a;">{{ $camabaName }}</td>
                            </tr>
                            <tr>
                                <td style="border-bottom:1px solid #f1f5f9;color:#64748b;">No. Registrasi</td>
                                <td style="border-bottom:1px solid #f1f5f9;font-weight:600;color:#0f172a;">{{ $noReg }}</td>
                            </tr>
                            <tr>
                                <td style="border-bottom:1px solid #f1f5f9;color:#64748b;">Program Studi</td>
                                <td style="border-bottom:1px solid #f1f5f9;font-weight:600;color:#0f172a;">{{ $prodiName }}</td>
                            </tr>
                            <tr>
                                <td style="border-bottom:1px solid #f1f5f9;color:#64748b;">Jenis Pembayaran</td>
                                <td style="border-bottom:1px solid #f1f5f9;font-weight:600;color:#0f172a;">{{ $jenisPembayaran }}</td>
                            </tr>
                            <tr>
                                <td style="border-bottom:1px solid #f1f5f9;color:#64748b;">Metode Pembayaran</td>
                                <td style="border-bottom:1px solid #f1f5f9;font-weight:600;color:#0f172a;">{{ $metodePembayaran }}</td>
                            </tr>
                            <tr>
                                <td style="border-bottom:1px solid #f1f5f9;color:#64748b;">Tanggal &amp; Waktu Pembayaran</td>
                                <td style="border-bottom:1px solid #f1f5f9;font-weight:600;color:#0f172a;">{{ $paidAtFormatted }}</td>
                            </tr>
                            @if($transaksi->snapshot_bank_name || $transaksi->snapshot_account_number || $transaksi->snapshot_institution_name)
                            <tr>
                                <td style="border-bottom:1px solid #f1f5f9;color:#64748b;">Tujuan Rekening / Institusi</td>
                                <td style="border-bottom:1px solid #f1f5f9;font-weight:600;color:#0f172a;">
                                    {{ $transaksi->snapshot_bank_name ?: $transaksi->snapshot_institution_name }}
                                    @if($transaksi->snapshot_account_number)
                                        ({{ $transaksi->snapshot_account_number }})
                                    @endif
                                    @if($transaksi->snapshot_account_name)
                                        — A/N {{ $transaksi->snapshot_account_name }}
                                    @endif
                                </td>
                            </tr>
                            @endif
                            @if($transaksi->verifier)
                            <tr>
                                <td style="border-bottom:1px solid #f1f5f9;color:#64748b;">Diverifikasi Oleh</td>
                                <td style="border-bottom:1px solid #f1f5f9;font-weight:600;color:#0f172a;">{{ $transaksi->verifier->name }} ({{ $transaksi->verifier->role }})</td>
                            </tr>
                            @endif
                            <tr>
                                <td style="padding-top:14px;font-weight:700;color:#0f172a;">Total Nominal Dibayarkan</td>
                                <td style="padding-top:14px;font-size:18px;font-weight:800;color:#0b3d82;">
                                    Rp {{ number_format((float) $transaksi->nominal, 0, ',', '.') }}
                                </td>
                            </tr>
                        </table>
                    </td>
                </tr>

                <!-- Footer -->
                <tr>
                    <td style="background-color:#f8fafc;border-top:1px solid #e2e8f0;padding:20px 32px;font-size:12px;color:#475569;line-height:1.6;">
                        <p style="margin:0 0 8px;">
                            Terima kasih telah menyelesaikan proses pembayaran PMB di Universitas Catur Insan Cendekia (UCIC). Simpan email ini sebagai bukti pembayaran resmi Anda.
                        </p>
                        <p style="margin:0;color:#64748b;">
                            Butuh bantuan? Hubungi Sekretariat PMB UCIC di <strong>pmb@cic.ac.id</strong> atau kunjungi portal akun PMB Anda.
                        </p>
                    </td>
                </tr>
            </table>
        </td>
    </tr>
</table>
</body>
</html>
