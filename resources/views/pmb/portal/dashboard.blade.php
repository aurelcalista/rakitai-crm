@extends('pmb.portal.layout')

@section('title', 'Dashboard - Portal PMB UCIC')

@section('content')
<div class="space-y-6">

    @php
        $isFormFilled = !empty($prospek->prodi_id) && ($prospek->status_formulir ?? '') === 'Sudah Isi';

        // Evaluasi Pembayaran Full (Lunas)
        $catalog = \App\Services\MidtransService::getBiayaCatalog($prospek ?? null);
        $paidItems = \App\Services\MidtransService::resolvePaidItems($prospek ?? null);
        $isPaymentFull = false;

        if ($prospek && $isFormFilled) {
            $isLunasDirect = ($prospek->isMabaLunas() ?? false) || (strtoupper($prospek->status ?? '') === 'LUNAS');
            if ($isLunasDirect) {
                $isPaymentFull = true;
            } else {
                // Semua komponen PMB harus sudah dibayar ATAU harganya gratis / Rp 0
                $isPaymentFull = collect(['pendaftaran', 'perlengkapan', 'dpp', 'uang_gedung', 'ukt'])->every(function($comp) use ($catalog, $paidItems) {
                    if (!empty($paidItems[$comp])) {
                        return true;
                    }
                    $price = $comp === 'dpp'
                        ? (int) ($catalog['dpp']['base_price'] ?? ($catalog['dpp']['price'] ?? 0))
                        : (int) ($catalog[$comp]['price'] ?? 0);
                    return $price <= 0;
                });
            }
        }
        $isPaid = $isPaymentFull;

        // Evaluasi Upload Dokumen Persyaratan Lengkap
        $berkasData = is_array($prospek?->berkas_data) ? $prospek->berkas_data : [];
        if (!isset($berkasData['surat_pernyataan']) && isset($berkasData['surat_keterangan'])) {
            $berkasData['surat_pernyataan'] = $berkasData['surat_keterangan'];
        }
        $dokumenList = \App\Http\Controllers\Pmb\CamabaPortalController::DOKUMEN_PERSYARATAN;
        $mandatoryDocs = array_filter($dokumenList, fn($d) => empty($d['is_optional']));
        $totalMandatoryDocs = count($mandatoryDocs);
        $uploadedDocsCount = 0;
        foreach ($mandatoryDocs as $key => $doc) {
            if (!empty($berkasData[$key]['file_path'])) {
                $uploadedDocsCount++;
            }
        }
        $isBerkasUploaded = ($prospek?->status_berkas ?? '') === 'Sudah Upload' || ($totalMandatoryDocs > 0 && $uploadedDocsCount >= $totalMandatoryDocs);
    @endphp

    <!-- Card 1: Banner Sambutan (Matching Screenshot 1) -->
    <div class="bg-white rounded-3xl p-8 sm:p-10 border border-slate-200/90 shadow-sm text-center">
        <h1 class="text-2xl sm:text-3xl font-extrabold text-[#0b3d82] font-display">
            Selamat Datang di Portal PMB UCIC
        </h1>
        <p class="text-slate-600 text-sm mt-3 max-w-2xl mx-auto leading-relaxed">
            Halo <strong class="text-slate-900 font-bold">{{ $prospek->name ?? $user->name }}</strong>,
            @if($isPaid)
                seluruh pembayaran pendaftaran Anda telah berhasil diverifikasi! 🎉
            @elseif($isFormFilled)
                formulir pendaftaran dan pilihan program studi Anda sudah lengkap! 📝 Silakan lanjutkan ke tahap pembayaran untuk menyelesaikan proses pendaftaran.
            @else
                akun pendaftaran Anda sudah aktif! 📝 <strong>Silakan lengkapi Formulir Pendaftaran dan pilih Program Studi</strong> terlebih dahulu agar rincian biaya perkuliahan dapat disesuaikan.
            @endif
        </p>
    </div>

    <!-- Card 2: Gelombang Info Box with Green PMB BUKA Badge (Matching Screenshot 1) -->
    <div class="bg-white rounded-2xl p-6 sm:p-7 border-l-4 border-l-[#0b3d82] border-y border-r border-slate-200/90 shadow-sm flex flex-col sm:flex-row sm:items-center justify-between gap-4">
        <div>
            <h2 class="text-base sm:text-lg font-bold text-[#0b3d82] font-display">
                {{ $prospek->gelombang ?? ($tahunAkademik ? 'Gelombang 1 - ' . $tahunAkademik->nama : 'Gelombang 1 PMB') }}
            </h2>
            <div class="text-xs text-slate-500 mt-1 space-y-0.5">
                <p>{{ !empty($prospek?->tahun_akademik) ? 'Tahun Akademik ' . $prospek->tahun_akademik : ($tahunAkademik ? 'Tahun Akademik ' . $tahunAkademik->nama : 'Tahun Akademik ' . date('Y') . '/' . (date('Y') + 1)) }}</p>
                <p>Periode: {{ $periodeText ?? 'Sep 2026 - Okt 2026' }}</p>
            </div>
        </div>

        <div class="flex flex-col sm:items-end gap-1">
            <span class="inline-flex items-center justify-center px-4 py-1.5 rounded-lg text-xs font-bold {{ ($isPmbBuka ?? true) ? 'bg-[#15803d]' : 'bg-slate-500' }} text-white tracking-wide shadow-xs">
                {{ ($isPmbBuka ?? true) ? 'PMB BUKA' : 'PMB DITUTUP' }}
            </span>
            <span class="text-[11px] {{ ($isPmbBuka ?? true) ? 'text-[#ca8a04]' : 'text-slate-400' }} font-semibold">
                {{ $sisaHariText ?? 'Pendaftaran Dibuka' }}
            </span>
        </div>
    </div>

    <!-- Card 3: 3 Action Grid Cards with Big Circular Icons -->
    <div class="grid grid-cols-1 sm:grid-cols-2 md:grid-cols-3 gap-5">
        <!-- 1. Form Pendaftaran -->
        <a href="{{ route('pmb.akun.form-pendaftaran') }}"
           class="group bg-white rounded-3xl p-7 border border-slate-200/90 shadow-sm hover:shadow-md transition text-center flex flex-col items-center justify-between">
            <div class="w-18 h-18 rounded-full {{ $isFormFilled ? 'bg-[#16a34a]' : 'bg-[#0b3d82]' }} text-white flex items-center justify-center mb-5 shadow-xs group-hover:scale-105 transition">
                @if($isFormFilled)
                    <svg class="w-9 h-9" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.8" d="M5 13l4 4L19 7"/>
                    </svg>
                @else
                    <svg class="w-9 h-9" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"/>
                    </svg>
                @endif
            </div>
            <div>
                <h3 class="text-base font-bold text-slate-900 group-hover:text-[#0b3d82] transition font-display">
                    Form Pendaftaran
                </h3>
                <span class="text-xs {{ $isFormFilled ? 'text-emerald-600 font-semibold' : 'text-amber-600 font-semibold' }} mt-1 block">
                    {{ $isFormFilled ? 'Sudah Diselesaikan' : 'Wajib Diisi Dahulu' }}
                </span>
            </div>
        </a>

        <!-- 2. Pembayaran -->
        @if(!$isFormFilled)
            <a href="{{ route('pmb.akun.profil') }}"
               title="Harap lengkapi formulir pendaftaran dan pilih program studi terlebih dahulu"
               class="group bg-slate-50/70 rounded-3xl p-7 border border-dashed border-slate-300 shadow-2xs hover:border-amber-400 hover:bg-amber-50/30 transition text-center flex flex-col items-center justify-between cursor-pointer">
                <div class="w-18 h-18 rounded-full bg-slate-200 text-slate-400 flex items-center justify-center mb-5 shadow-xs group-hover:scale-105 transition">
                    <svg class="w-8 h-8" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z"/>
                    </svg>
                </div>
                <div>
                    <h3 class="text-base font-bold text-slate-700 font-display">
                        Pembayaran
                    </h3>
                    <span class="text-xs text-amber-600 font-bold mt-1 block">
                        Isi Formulir Dahulu
                    </span>
                </div>
            </a>
        @else
            <a href="{{ route('pmb.akun.bayar') }}"
               class="group bg-white rounded-3xl p-7 border border-slate-200/90 shadow-sm hover:shadow-md transition text-center flex flex-col items-center justify-between">
                <div class="w-18 h-18 rounded-full {{ $isPaid ? 'bg-[#16a34a]' : 'bg-[#0b3d82]' }} text-white flex items-center justify-center mb-5 shadow-xs group-hover:scale-105 transition">
                    @if($isPaid)
                        <svg class="w-9 h-9" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.8" d="M5 13l4 4L19 7"/>
                        </svg>
                    @else
                        <svg class="w-9 h-9" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 10h18M7 15h1m4 0h1m-7 4h12a3 3 0 003-3V8a3 3 0 00-3-3H6a3 3 0 00-3 3v8a3 3 0 003 3z"/>
                        </svg>
                    @endif
                </div>
                <div>
                    <h3 class="text-base font-bold text-slate-900 group-hover:text-[#0b3d82] transition font-display">
                        Pembayaran
                    </h3>
                    <span class="text-xs {{ $isPaid ? 'text-emerald-600 font-semibold' : 'text-slate-500' }} mt-1 block">
                        {{ $isPaid ? 'Sudah Diselesaikan' : 'Silahkan Lakukan Pembayaran' }}
                    </span>
                </div>
            </a>
        @endif

        <!-- 4. Upload Dokumen -->
        <a href="{{ route('pmb.akun.upload-dokumen') }}"
           class="group bg-white rounded-3xl p-7 border border-slate-200/90 shadow-sm hover:shadow-md transition text-center flex flex-col items-center justify-between cursor-pointer">
                <div class="w-18 h-18 rounded-full {{ $isBerkasUploaded ? 'bg-[#16a34a]' : 'bg-[#0b3d82]' }} text-white flex items-center justify-center mb-5 shadow-xs group-hover:scale-105 transition">
                    @if($isBerkasUploaded)
                        <svg class="w-9 h-9" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.8" d="M5 13l4 4L19 7"/>
                        </svg>
                    @else
                        <svg class="w-9 h-9" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M7 16a4 4 0 01-.88-7.903A5 5 0 1115.9 6L16 6a5 5 0 011 9.9M15 13l-3-3m0 0l-3 3m3-3v12"/>
                        </svg>
                    @endif
                </div>
            <div>
                <h3 class="text-base font-bold text-slate-900 group-hover:text-[#0b3d82] transition font-display">
                    Upload Dokumen
                </h3>
                <span class="text-xs {{ $isBerkasUploaded ? 'text-emerald-600 font-semibold' : 'text-slate-500' }} mt-1 block">
                    {{ $isBerkasUploaded ? 'Sudah Diselesaikan' : ($uploadedDocsCount > 0 ? "{$uploadedDocsCount}/{$totalMandatoryDocs} Diupload" : 'Silahkan Upload Dokumen') }}
                </span>
            </div>
        </a>
    </div>

    <!-- Section: Status Progress Pendaftaran (Matching Screenshot 2) -->
    <div class="mt-8 space-y-4">
        <h2 class="text-lg font-bold text-slate-800 font-display flex items-center gap-2">
            <span>Status Progress Pendaftaran</span>
        </h2>

        <div class="space-y-3">
            <!-- Step 1: Registrasi Akun (Done) -->
            <div class="bg-white rounded-2xl p-4 sm:p-5 border-l-4 border-l-[#16a34a] border-y border-r border-slate-200/90 shadow-2xs flex items-center justify-between gap-4">
                <div class="flex items-center gap-4">
                    <div class="w-10 h-10 rounded-full bg-[#16a34a] text-white flex items-center justify-center shrink-0">
                        <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.8" d="M5 13l4 4L19 7"/>
                        </svg>
                    </div>
                    <div>
                        <h4 class="text-sm font-bold text-slate-900 font-display">Registrasi Akun</h4>
                        <p class="text-xs text-slate-500 mt-0.5">
                            Akun berhasil dibuat pada {{ $user->created_at ? $user->created_at->format('d M Y') : '05 Oct 2026' }}
                        </p>
                    </div>
                </div>
                <span class="px-3 py-1 rounded-md text-xs font-bold bg-[#dcfce7] text-[#15803d]">
                    Selesai
                </span>
            </div>

            <!-- Step 2: Form Pendaftaran (Done) -->
            <div class="bg-white rounded-2xl p-4 sm:p-5 border-l-4 border-l-[#16a34a] border-y border-r border-slate-200/90 shadow-2xs flex items-center justify-between gap-4">
                <div class="flex items-center gap-4">
                    <div class="w-10 h-10 rounded-full bg-[#16a34a] text-white flex items-center justify-center shrink-0">
                        <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.8" d="M5 13l4 4L19 7"/>
                        </svg>
                    </div>
                    <div>
                        <h4 class="text-sm font-bold text-slate-900 font-display">Form Pendaftaran</h4>
                        <p class="text-xs text-slate-500 mt-0.5">
                            Data pendaftaran berhasil disubmit pada {{ ($prospek?->created_at ?? now())->format('d M Y H:i') }}
                        </p>
                    </div>
                </div>
                <span class="px-3 py-1 rounded-md text-xs font-bold bg-[#dcfce7] text-[#15803d]">
                    Selesai
                </span>
            </div>

            <!-- Step 3: Upload Dokumen (Berlangsung / Selesai) -->
            <a href="{{ route('pmb.akun.upload-dokumen') }}"
               class="bg-white rounded-2xl p-4 sm:p-5 border-l-4 {{ $isBerkasUploaded ? 'border-l-[#16a34a]' : 'border-l-[#0b3d82]' }} border-y border-r border-slate-200/90 shadow-2xs flex items-center justify-between gap-4 hover:bg-slate-50 transition cursor-pointer">
                <div class="flex items-center gap-4">
                    <div class="w-10 h-10 rounded-full {{ $isBerkasUploaded ? 'bg-[#16a34a]' : 'bg-[#0b3d82]' }} text-white flex items-center justify-center shrink-0">
                        @if($isBerkasUploaded)
                            <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.8" d="M5 13l4 4L19 7"/>
                            </svg>
                        @else
                            <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M7 16a4 4 0 01-.88-7.903A5 5 0 1115.9 6L16 6a5 5 0 011 9.9M15 13l-3-3m0 0l-3 3m3-3v12"/>
                            </svg>
                        @endif
                    </div>
                    <div>
                        <h4 class="text-sm font-bold text-slate-900 font-display">Upload Dokumen</h4>
                        <p class="text-xs text-slate-500 mt-0.5">
                            {{ $isBerkasUploaded ? 'Seluruh dokumen persyaratan telah berhasil diunggah' : 'Silakan upload dokumen pendukung yang diperlukan (' . $uploadedDocsCount . '/' . $totalMandatoryDocs . ' diupload)' }}
                        </p>
                    </div>
                </div>
                <span class="px-3 py-1 rounded-md text-xs font-bold {{ $isBerkasUploaded ? 'bg-[#dcfce7] text-[#15803d]' : 'bg-[#dbeafe] text-[#1d4ed8]' }}">
                    {{ $isBerkasUploaded ? 'Selesai' : 'Berlangsung' }}
                </span>
            </a>
        </div>
    </div>

    <!-- Quick Access Card: Katalog Program Studi -->
    <div class="bg-gradient-to-r from-blue-50/80 via-indigo-50/50 to-slate-50 rounded-2xl p-5 border border-blue-200/80 flex flex-col sm:flex-row sm:items-center justify-between gap-4 shadow-2xs">
        <div class="flex items-center gap-3.5">
            <div class="w-12 h-12 rounded-2xl bg-[#0b3d82] text-white flex items-center justify-center shrink-0 shadow-xs">
                <svg class="w-6 h-6" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 6.253v13m0-13C10.832 5.477 9.246 5 7.5 5S4.168 5.477 3 6.253v13C4.168 18.477 5.754 18 7.5 18s3.332.477 4.5 1.253m0-13C13.168 5.477 14.754 5 16.5 5c1.747 0 3.332.477 4.5 1.253v13C19.832 18.477 18.247 18 16.5 18c-1.746 0-3.332.477-4.5 1.253"/>
                </svg>
            </div>
            <div>
                <h4 class="text-sm font-bold text-slate-900 font-display">Katalog Program Studi & Brosur UCIC</h4>
                <p class="text-xs text-slate-600 mt-0.5">Jelajahi fakultas, jenjang pendidikan (S1, D3, S2), dan prospek karir setiap jurusan di UCIC.</p>
            </div>
        </div>
        <a href="{{ route('pmb.akun.katalog') }}"
           class="inline-flex items-center justify-center gap-1.5 px-4 py-2.5 rounded-xl text-xs font-bold bg-[#0b3d82] text-white hover:bg-[#072b5c] shadow-xs transition shrink-0">
            <span>Buka Katalog</span>
            <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M9 5l7 7-7 7"/>
            </svg>
        </a>
    </div>

    <!-- Quick Action Step Guide Card -->
    @if(!$isFormFilled)
        <div class="bg-blue-50 rounded-2xl p-5 border border-blue-200 flex flex-col sm:flex-row sm:items-center justify-between gap-4">
            <div class="flex items-center gap-3.5">
                <div class="w-11 h-11 rounded-2xl bg-blue-100 text-[#0b3d82] flex items-center justify-center shrink-0">
                    <svg class="w-6 h-6" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"/>
                    </svg>
                </div>
                <div>
                    <h4 class="text-sm font-bold text-slate-900 font-display">Langkah 1: Lengkapi Formulir & Pilih Program Studi</h4>
                    <p class="text-xs text-slate-600 mt-0.5">Pilih program studi yang Anda minati agar rincian biaya kuliah dapat dihitung secara akurat.</p>
                </div>
            </div>
            <a href="{{ route('pmb.akun.profil') }}"
               class="inline-flex items-center justify-center px-4 py-2.5 rounded-xl text-xs font-bold bg-[#0b3d82] text-white hover:bg-[#082a5c] shadow-xs transition shrink-0">
                Lengkapi Formulir &rarr;
            </a>
        </div>
    @elseif(!$isPaid)
        <div class="bg-amber-50 rounded-2xl p-5 border border-amber-200 flex flex-col sm:flex-row sm:items-center justify-between gap-4">
            <div class="flex items-center gap-3.5">
                <div class="w-11 h-11 rounded-2xl bg-amber-100 text-amber-800 flex items-center justify-center shrink-0">
                    <svg class="w-6 h-6" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 10h18M7 15h1m4 0h1m-7 4h12a3 3 0 003-3V8a3 3 0 00-3-3H6a3 3 0 00-3 3v8a3 3 0 003 3z"/>
                    </svg>
                </div>
                <div>
                    <h4 class="text-sm font-bold text-amber-900 font-display">Langkah 2: Selesaikan Pembayaran PMB</h4>
                    <p class="text-xs text-amber-700 mt-0.5">Selesaikan pembayaran secara resmi melalui Pembayaran Online (Virtual Account / QRIS), Transfer Bank, atau Kasir Kampus.</p>
                </div>
            </div>
            <a href="{{ route('pmb.akun.bayar') }}"
               class="inline-flex items-center justify-center px-4 py-2.5 rounded-xl text-xs font-bold bg-[#0b3d82] text-white hover:bg-[#082a5c] shadow-xs transition shrink-0">
                Bayar Sekarang &rarr;
            </a>
        </div>
    @endif

</div>
@endsection
