@extends('pmb.portal.layout')

@section('title', 'Detail Biaya Kuliah - Portal PMB UCIC')

@section('content')
<div class="space-y-8">

    @php
        $isPaid = ($transaksiDaftar?->payment_status ?? '') === \App\Models\Transaksi::STATUS_VERIFIED;
    @endphp

    <!-- Top Blue Hero Banner -->
    <div class="relative overflow-hidden rounded-3xl bg-[#0b3d82] text-white py-12 px-6 sm:px-12 text-center shadow-lg">
        <!-- Background decorative translucent circles -->
        <div class="absolute -top-12 -left-12 w-48 h-48 rounded-full bg-white/5 pointer-events-none"></div>
        <div class="absolute top-1/2 -right-8 w-40 h-40 rounded-full bg-white/5 pointer-events-none"></div>
        <div class="absolute bottom-2 left-1/3 w-32 h-32 rounded-full bg-white/5 pointer-events-none"></div>

        <div class="relative z-10 max-w-2xl mx-auto space-y-3">
            <span class="inline-flex items-center gap-1 px-3.5 py-1 rounded-full text-xs font-semibold bg-white/15 text-white">
                <svg class="w-3.5 h-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/>
                </svg>
                <span>Informasi Pembayaran</span>
            </span>

            <h1 class="text-3xl sm:text-4xl font-black font-display tracking-tight text-white">
                Detail Biaya Kuliah
            </h1>

            <p class="text-xs sm:text-sm text-blue-100 max-w-xl mx-auto">
                Informasi lengkap mengenai biaya pendidikan dan cara pembayaran di Universitas Catur Insan Cendekia
            </p>

            <div class="pt-4 flex flex-wrap items-center justify-center gap-3">


                <a href="#dokumen-biaya"
                   class="inline-flex items-center gap-2 px-5 py-2.5 rounded-xl font-bold text-xs bg-white text-[#0b3d82] hover:bg-slate-100 shadow-sm transition">
                    <svg class="w-4 h-4 text-[#0b3d82]" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 7h6m0 10v-3m-3 3h.01M9 17h.01M9 14h.01M12 14h.01M15 11h.01M12 11h.01M9 11h.01M7 21h10a2 2 0 002-2V5a2 2 0 00-2-2H7a2 2 0 00-2 2v14a2 2 0 002 2z"/>
                    </svg>
                    <span>Lihat Rincian Biaya</span>
                </a>
                <a href="https://api.whatsapp.com/send/?phone=6281216700519&text=Halo%20Admin%20PMB%20UCIC%2C%20saya%20ingin%20konsultasi%20mengenai%20rincian%20biaya%20kuliah"
                   target="_blank"
                   class="inline-flex items-center gap-2 px-5 py-2.5 rounded-xl font-bold text-xs bg-transparent border border-white text-white hover:bg-white/10 transition">
                    <svg class="w-4 h-4 text-white" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 12h.01M12 12h.01M16 12h.01M21 12c0 4.418-4.03 8-9 8a9.863 9.863 0 01-4.255-.949L3 20l1.395-3.72C3.512 15.042 3 13.574 3 12c0-4.418 4.03-8 9-8s9 3.582 9 8z"/>
                    </svg>
                    <span>Konsultasi CS</span>
                </a>
            </div>
        </div>
    </div>

    <!-- 3 Highlight Cards -->
    <div class="grid grid-cols-1 md:grid-cols-3 gap-6">
        <!-- 1. Biaya Transparan -->
        <div class="bg-white rounded-3xl p-8 border border-slate-200/90 shadow-sm text-center flex flex-col items-center">
            <div class="w-16 h-16 rounded-full bg-blue-500 text-white flex items-center justify-center mb-5 shadow-xs">
                <svg class="w-8 h-8" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 7h6m0 10v-3m-3 3h.01M9 17h.01M9 14h.01M12 14h.01M15 11h.01M12 11h.01M9 11h.01M7 21h10a2 2 0 002-2V5a2 2 0 00-2-2H7a2 2 0 00-2 2v14a2 2 0 002 2z"/>
                </svg>
            </div>
            <h3 class="text-lg font-bold text-slate-900 font-display">Biaya Transparan</h3>
            <p class="text-xs text-slate-500 mt-2 max-w-xs leading-relaxed">
                Tanpa biaya tersembunyi, seluruh rincian komponen biaya tertera jelas dan resmi.
            </p>
        </div>

        <!-- 2. Program Beasiswa -->
        <div class="bg-white rounded-3xl p-8 border border-slate-200/90 shadow-sm text-center flex flex-col items-center">
            <div class="w-16 h-16 rounded-full bg-blue-500 text-white flex items-center justify-center mb-5 shadow-xs">
                <svg class="w-8 h-8" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 3v4M3 5h4M6 17v4m-2-2h4m5-16l2.286 6.857L21 12l-5.714 2.143L13 21l-2.286-6.857L5 12l5.714-2.143L13 3z"/>
                </svg>
            </div>
            <h3 class="text-lg font-bold text-slate-900 font-display">Program Beasiswa</h3>
            <p class="text-xs text-slate-500 mt-2 max-w-xs leading-relaxed">
                Tersedia Beasiswa Rektor, KIP Kuliah, dan Beasiswa Prestasi bagi calon mahasiswa unggul.
            </p>
        </div>

        <!-- 3. Konsultasi 24/7 -->
        <div class="bg-white rounded-3xl p-8 border border-slate-200/90 shadow-sm text-center flex flex-col items-center">
            <div class="w-16 h-16 rounded-full bg-blue-500 text-white flex items-center justify-center mb-5 shadow-xs">
                <svg class="w-8 h-8" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 11a7 7 0 01-7 7m0 0a7 7 0 01-7-7m7 7v4m0 0H8m4 0h4m-4-8a3 3 0 100-6 3 3 0 000 6z"/>
                </svg>
            </div>
            <h3 class="text-lg font-bold text-slate-900 font-display">Konsultasi 24/7</h3>
            <p class="text-xs text-slate-500 mt-2 max-w-xs leading-relaxed">
                Tim panitia PMB UCIC siap melayani konsultasi pemilihan prodi dan skema angsuran.
            </p>
        </div>
    </div>

    <!-- =================================================================== -->
    <!-- RINCIAN BIAYA KULIAH (DINAMIS DARI DATA PRODI)                      -->
    <!-- =================================================================== -->
    <div id="dokumen-biaya"
         class="bg-white rounded-3xl p-6 sm:p-8 border border-slate-200/90 shadow-sm space-y-6">

        <!-- Header -->
        <div class="flex flex-col lg:flex-row lg:items-center justify-between gap-4 pb-4 border-b border-slate-100">
            <div>
                <div class="flex items-center gap-2.5">
                    <span class="w-8 h-8 rounded-lg bg-blue-100 text-blue-600 flex items-center justify-center shrink-0">
                        <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 7h6m0 10v-3m-3 3h.01M9 17h.01M9 14h.01M12 14h.01M15 11h.01M12 11h.01M9 11h.01M7 21h10a2 2 0 002-2V5a2 2 0 00-2-2H7a2 2 0 00-2 2v14a2 2 0 002 2z"/>
                        </svg>
                    </span>
                    <h2 class="text-xl font-extrabold text-[#0b3d82] font-display">
                        Rincian Biaya Kuliah
                    </h2>
                </div>
                <p class="text-xs sm:text-sm text-slate-500 mt-1">
                    Biaya resmi per program studi aktif UCIC — diperbarui langsung dari sistem
                </p>
            </div>

        </div>

                <a href="{{ route('pmb.akun.bayar') }}"
                   class="inline-flex items-center gap-1.5 px-4 py-2.5 rounded-xl text-xs font-bold bg-[#0b3d82] text-white hover:bg-[#072b5c] transition shadow-xs shrink-0">
                    <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                              d="M3 10h18M7 15h1m4 0h1m-7 4h12a3 3 0 003-3V8a3 3 0 00-3-3H6a3 3 0 00-3 3v8a3 3 0 003 3z"/>
                    </svg>
                    <span>Lakukan Pembayaran</span>
                </a>
                <!-- Tabel Dinamis -->
        <div class="overflow-x-auto rounded-2xl border border-slate-200">
            <table class="w-full text-left text-xs">
                <thead class="bg-[#0b3d82] text-white font-semibold">
                    <tr>
                        <th class="px-4 py-3.5">Program Studi</th>
                        <th class="px-4 py-3.5 text-center">Jenjang</th>
                        <th class="px-4 py-3.5 text-right">Biaya Pendaftaran</th>
                        <th class="px-4 py-3.5 text-right">Perlengkapan</th>
                        <th class="px-4 py-3.5 text-right">DPP</th>
                        <th class="px-4 py-3.5 text-right">Uang Gedung</th>
                        <th class="px-4 py-3.5 text-right">UKT / Semester</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100 text-slate-700">
                    @forelse($prodisAll as $i => $p)
                        @php
                            $activeUkt = collect($p->ukt_options)->filter(fn($o) => !empty($o['is_active']))->sortBy('nominal')->first();
                            $uktLabel = $activeUkt ? 'Rp ' . number_format($activeUkt['nominal'], 0, ',', '.') : ($p->ukt > 0 ? 'Rp ' . number_format($p->ukt, 0, ',', '.') : '-');
                            $bgRow = $i % 2 === 1 ? 'bg-slate-50/60' : '';
                            $badgeClass = match(strtoupper($p->jenjang ?? '')) {
                                'D3'    => 'bg-amber-50 text-amber-700',
                                'S2'    => 'bg-purple-50 text-purple-700',
                                'S3'    => 'bg-rose-50 text-rose-700',
                                default => 'bg-blue-50 text-blue-700',
                            };
                        @endphp
                        <tr class="hover:bg-slate-50 transition {{ $bgRow }}">
                            <td class="px-4 py-3 font-semibold text-slate-900">{{ $p->nama }}</td>
                            <td class="px-4 py-3 text-center">
                                <span class="px-2 py-0.5 rounded font-bold {{ $badgeClass }}">{{ $p->jenjang ?? '-' }}</span>
                            </td>
                            <td class="px-4 py-3 text-right font-semibold text-emerald-700">
                                {{ $p->biaya_pendaftaran > 0 ? 'Rp ' . number_format($p->biaya_pendaftaran, 0, ',', '.') : 'Gratis' }}
                            </td>
                            <td class="px-4 py-3 text-right">
                                {{ $p->biaya_perlengkapan > 0 ? 'Rp ' . number_format($p->biaya_perlengkapan, 0, ',', '.') : 'Gratis' }}
                            </td>
                            <td class="px-4 py-3 text-right">
                                {{ $p->biaya_dpp > 0 ? 'Rp ' . number_format($p->biaya_dpp, 0, ',', '.') : 'Gratis' }}
                            </td>
                            <td class="px-4 py-3 text-right">
                                {{ $p->biaya_uang_gedung > 0 ? 'Rp ' . number_format($p->biaya_uang_gedung, 0, ',', '.') : 'Gratis' }}
                            </td>
                            <td class="px-4 py-3 text-right font-bold text-slate-900">@php
    $activeOpts = collect($p->ukt_options)->filter(fn($o) => !empty($o['is_active']));
@endphp
@if($activeOpts->isNotEmpty())
    <select class="text-xs border rounded transition-colors duration-200 ease-in-out hover:bg-gray-100 focus:outline-none focus:ring-2 focus:ring-[#0b3d82] cursor-pointer" onchange="
        var sel=this; var txt=sel.nextElementSibling; txt.textContent='Rp '+Number(sel.value).toLocaleString('id-ID');">
        @foreach($activeOpts as $key=>$opt)
            <option value="{{ $opt['nominal'] }}" {{ $loop->first ? 'selected' : '' }}>{{ $opt['label'] }}</option>
        @endforeach
    </select>
    <span class="ml-2 font-bold">Rp {{ number_format($activeOpts->first()['nominal'],0,',','.') }}</span>
@else
    {{ $p->ukt ?? 'Gratis' }}
@endif</td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="7" class="px-4 py-8 text-center text-slate-400 text-xs">
                                Belum ada data program studi aktif.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        <!-- Info Card -->
        <div class="p-5 rounded-2xl bg-blue-50 border border-blue-200 flex flex-col sm:flex-row sm:items-center justify-between gap-4">
            <div>
                <h4 class="text-sm font-bold text-blue-900">Lanjutkan Proses Pembayaran</h4>
                <p class="text-xs text-blue-700 mt-0.5">Biaya di atas sesuai program studi pilihan Anda dan diproses aman melalui sistem Pembayaran Online &amp; Keuangan resmi UCIC.</p>
            </div>
            @if($isPaid)
                <span class="inline-flex items-center gap-1.5 px-4 py-2 rounded-xl text-xs font-bold bg-emerald-600 text-white">
                    ✓ Sudah Lunas
                </span>
            @else
                <a href="{{ route('pmb.akun.bayar') }}"
                   class="inline-flex items-center justify-center px-5 py-2.5 rounded-xl text-xs font-bold bg-[#0b3d82] hover:bg-[#082a5c] text-white shadow-xs transition shrink-0">
                    Bayar Sekarang &rarr;
                </a>
            @endif
        </div>
    </div>

</div>
@endsection
