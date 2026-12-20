@php
    $pageTitle = 'Detail Pendaftar';
    $pageSubtitle = 'Informasi Lengkap Pendaftar PMB UCIC';
    $userRole = strtolower(auth()->user()->role ?? '');

    $verifiedTrx = $pendaftar->transaksis?->first(function ($t) {
        $status = strtolower($t->payment_status ?? '');
        return in_array($status, ['verified', 'paid']);
    });

    $pendingMidtransTrx = $pendaftar->transaksis?->first(function ($t) {
        $status = strtolower($t->payment_status ?? '');
        return in_array($status, ['pending']) && strtoupper($t->metode_pembayaran ?? '') === 'MIDTRANS';
    });

    $snapJsUrl = config('services.midtrans.is_production')
        ? 'https://app.midtrans.com/snap/snap.js'
        : 'https://app.sandbox.midtrans.com/snap/snap.js';
    $midtransClientKey = (string) config('services.midtrans.client_key');
@endphp

<x-app-layout :title="'Detail Pendaftar - ' . $pendaftar->name . ' - PMB UCIC'">
    <div class="space-y-6" x-data="{
        editModalOpen: false,
        resetModalOpen: false,
        isProcessingMidtrans: false,
        toastMessage: '',
        toastType: 'success',
        activeOrderId: '{{ $pendingMidtransTrx?->order_id ?? '' }}',
        paymentUrl: '{{ $pendingMidtransTrx ? route('pmb.bayar', $pendingMidtransTrx->order_id) : '' }}',

        showToast(msg, type = 'success') {
            this.toastMessage = msg;
            this.toastType = type;
            setTimeout(() => { this.toastMessage = ''; }, 4500);
        },

        async ensureCheckout() {
            if (this.paymentUrl && this.activeOrderId) {
                return { order_id: this.activeOrderId, payment_url: this.paymentUrl };
            }
            this.isProcessingMidtrans = true;
            try {
                const res = await fetch('{{ route('pmb.checkout', $pendaftar->id) }}', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': '{{ csrf_token() }}'
                    }
                });
                const data = await res.json();
                if (!data.success) {
                    throw new Error(data.message || 'Gagal membuat tagihan pembayaran.');
                }
                this.activeOrderId = data.order_id;
                this.paymentUrl = '{{ url('/pmb/bayar') }}/' + data.order_id;
                return data;
            } finally {
                this.isProcessingMidtrans = false;
            }
        },

        async copyPaymentLink() {
            try {
                const data = await this.ensureCheckout();
                const url = '{{ url('/pmb/bayar') }}/' + (data.order_id || this.activeOrderId);
                await navigator.clipboard.writeText(url);
                this.showToast('Tautan pembayaran CAMABA berhasil disalin ke clipboard!');
            } catch (e) {
                this.showToast(e.message || 'Gagal menyalin tautan.', 'error');
            }
        },

        async openPaymentPage() {
            try {
                const data = await this.ensureCheckout();
                const url = '{{ url('/pmb/bayar') }}/' + (data.order_id || this.activeOrderId);
                window.open(url, '_blank');
            } catch (e) {
                this.showToast(e.message || 'Gagal membuka halaman.', 'error');
            }
        },

        async payWithSnap() {
            try {
                const data = await this.ensureCheckout();
                if (typeof window.snap === 'undefined') {
                    this.showToast('Layanan pembayaran online gagal dimuat. Periksa koneksi internet.', 'error');
                    return;
                }
                const token = data.snap_token;
                if (!token) {
                    window.open('{{ url('/pmb/bayar') }}/' + (data.order_id || this.activeOrderId), '_blank');
                    return;
                }
                const self = this;
                window.snap.pay(token, {
                    onSuccess: function(result) {
                        self.showToast('Pembayaran berhasil diverifikasi!', 'success');
                        setTimeout(() => window.location.reload(), 1500);
                    },
                    onPending: function(result) {
                        self.showToast('Menunggu penyelesaian pembayaran oleh calon mahasiswa.', 'info');
                        setTimeout(() => window.location.reload(), 1500);
                    },
                    onError: function(result) {
                        self.showToast('Pembayaran tidak berhasil diselesaikan.', 'error');
                    },
                    onClose: function() {
                        window.location.reload();
                    }
                });
            } catch (e) {
                this.showToast(e.message || 'Gagal membuka popup pembayaran online.', 'error');
            }
        },

        async shareWhatsApp() {
            try {
                const data = await this.ensureCheckout();
                const orderId = data.order_id || this.activeOrderId;
                const payUrl = '{{ url('/pmb/bayar') }}/' + orderId;
                const rawPhone = '{{ preg_replace('/[^0-9]/', '', $pendaftar->whatsapp) }}';
                const formattedPhone = rawPhone.startsWith('0') ? '62' + rawPhone.substring(1) : rawPhone;
                const text = encodeURIComponent(
                    'Halo {{ $pendaftar->name }},\n\n' +
                    'Berikut adalah tautan resmi pembayaran biaya formulir & pendaftaran PMB Universitas Catur Insan Cendekia (UCIC):\n\n' +
                    payUrl + '\n\n' +
                    'Nominal: Rp 300.000\n' +
                    'Metode: QRIS, GoPay, ShopeePay, Virtual Account BCA/BNI/BRI/Mandiri, dan Kartu Kredit.\n\n' +
                    'Terima kasih,\nSekretariat PMB UCIC'
                );
                window.open('https://wa.me/' + formattedPhone + '?text=' + text, '_blank');
            } catch (e) {
                this.showToast(e.message || 'Gagal membuat tautan WhatsApp.', 'error');
            }
        }
    }">

        <!-- Flash Messages -->
        @if(session('success'))
            <div class="bg-emerald-50 border border-emerald-200 text-emerald-800 px-4 py-3 rounded-2xl flex items-center justify-between text-sm shadow-xs">
                <div class="flex items-center gap-2.5">
                    <svg class="w-5 h-5 text-emerald-600 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7" />
                    </svg>
                    <span class="font-medium">{{ session('success') }}</span>
                </div>
                <button type="button" @click="$el.parentElement.remove()" class="text-emerald-600 hover:text-emerald-800">
                    <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                </button>
            </div>
        @endif

        @if(session('error'))
            <div class="bg-rose-50 border border-rose-200 text-rose-800 px-4 py-3 rounded-2xl flex items-center justify-between text-sm shadow-xs">
                <div class="flex items-center gap-2.5">
                    <svg class="w-5 h-5 text-rose-600 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" />
                    </svg>
                    <span class="font-medium">{{ session('error') }}</span>
                </div>
                <button type="button" @click="$el.parentElement.remove()" class="text-rose-600 hover:text-rose-800">
                    <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                </button>
            </div>
        @endif

        <!-- Applicant Header Card (Matching Screenshot 4) -->
        <div class="bg-white p-6 rounded-2xl border border-slate-200/80 shadow-xs">
            <div class="flex flex-col md:flex-row md:items-center justify-between gap-4">
                <div>
                    <h1 class="text-2xl font-bold text-slate-800 tracking-tight">{{ $pendaftar->name }}</h1>
                    <p class="text-slate-500 text-sm mt-0.5">{{ $pendaftar->email ?: ($pendaftar->whatsapp . '@pmb.cic.ac.id') }}</p>

                    <div class="mt-2.5">
                        @if(($pendaftar->status_formulir ?? 'Belum Isi') === 'Sudah Isi')
                            <span class="inline-flex items-center px-3 py-1 rounded-md text-xs font-semibold bg-emerald-600 text-white shadow-xs">
                                Sudah Mengisi Form
                            </span>
                        @else
                            <span class="inline-flex items-center px-3 py-1 rounded-md text-xs font-semibold bg-amber-500 text-white shadow-xs">
                                Belum Mengisi Form
                            </span>
                        @endif

                        @if($pendaftar->no_registrasi)
                            <span class="ml-2 inline-flex items-center px-2.5 py-1 rounded-md text-xs font-mono font-medium bg-slate-100 text-slate-700">
                                Reg: {{ $pendaftar->no_registrasi }}
                            </span>
                        @endif
                    </div>
                </div>

                <div class="flex flex-wrap items-center gap-2.5">
                    <!-- Edit Button -->
                    <button
                        type="button"
                        @click="editModalOpen = true"
                        class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl text-xs font-semibold bg-slate-100 hover:bg-slate-200 text-slate-700 transition"
                        title="Edit Data Pendaftar"
                    >
                        <svg class="w-4 h-4 text-slate-600" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15.232 5.232l3.536 3.536m-2.036-5.036a2.5 2.5 0 113.536 3.536L6.5 21.036H3v-3.572L16.732 3.732z" />
                        </svg>
                        <span>Edit Data</span>
                    </button>

                    <!-- Reset Password Button (Red as in PMB) -->
                    <button
                        type="button"
                        @click="resetModalOpen = true"
                        class="inline-flex items-center gap-1.5 px-4 py-2 rounded-xl text-xs font-bold bg-rose-600 hover:bg-rose-700 text-white shadow-xs transition"
                        title="Reset password akun calon mahasiswa"
                    >
                        <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 7a2 2 0 012 2m4 0a6 6 0 01-7.743 5.743L11 17H9v2H7v2H4a1 1 0 01-1-1v-2.586a1 1 0 01.293-.707l5.964-5.964A6 6 0 1121 9z" />
                        </svg>
                        <span>Reset Password</span>
                    </button>

                    <!-- Back Button -->
                    <a
                        href="{{ route('pmb.pendaftar.index') }}"
                        class="inline-flex items-center gap-1.5 px-4 py-2 rounded-xl text-xs font-semibold border border-blue-400 text-blue-600 hover:bg-blue-50 transition"
                    >
                        <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 19l-7-7m0 0l7-7m-7 7h18" />
                        </svg>
                        <span>Kembali</span>
                    </a>
                </div>
            </div>
        </div>

        <!-- 2 Main Cards Grid (Matching Screenshot 4) -->
        <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">

            <!-- Card 1: Status Pendaftaran -->
            <div class="bg-white rounded-2xl border border-slate-200/80 shadow-xs flex flex-col">
                <!-- Header with Blue Icon -->
                <div class="p-6 pb-4 border-b border-slate-100 flex items-center gap-3.5">
                    <div class="w-10 h-10 rounded-xl bg-blue-600 text-white flex items-center justify-center shrink-0 shadow-xs">
                        <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z" />
                        </svg>
                    </div>
                    <div>
                        <h2 class="text-base font-bold text-slate-800">Status Pendaftaran</h2>
                        <p class="text-xs text-slate-500">Kelengkapan formulir dan profil pendaftar</p>
                    </div>
                </div>

                <!-- Body Content -->
                <div class="p-6 flex-1 flex flex-col justify-between">
                    @if(($pendaftar->status_formulir ?? 'Belum Isi') === 'Belum Isi')
                        <!-- State 1: Belum Mengisi Form Pendaftaran (Matches Screenshot 4) -->
                        <div class="py-8 flex flex-col items-center justify-center text-center">
                            <!-- Yellow Alert User Icon -->
                            <div class="w-16 h-16 rounded-full bg-amber-50 text-amber-500 flex items-center justify-center mb-3">
                                <svg class="w-8 h-8" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z" />
                                </svg>
                            </div>

                            <h3 class="text-lg font-bold text-slate-800 tracking-tight">Belum Mengisi Form Pendaftaran</h3>
                            <p class="text-xs text-slate-500 max-w-md mt-1.5 leading-relaxed">
                                User belum mengisi form pendaftaran. Silakan gunakan tombol <span class="text-rose-600 font-semibold">Reset Password</span> untuk memberikan akses login kepada user.
                            </p>

                            <!-- Alert Box with Password -->
                            <div class="w-full mt-6 bg-sky-50 border border-sky-200 text-sky-900 rounded-xl p-3.5 text-xs sm:text-sm font-medium flex items-center justify-center gap-2 shadow-xs">
                                <svg class="w-5 h-5 text-sky-600 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z" />
                                </svg>
                                <span>Password setelah reset: <strong class="font-mono text-sky-950">{{ $pendaftar->email ?: ($pendaftar->whatsapp . '@pmb.cic.ac.id') }}</strong></span>
                            </div>
                        </div>
                    @else
                        <!-- State 2: Sudah Mengisi Form Pendaftaran -->
                        <div class="space-y-4">
                            <div class="grid grid-cols-2 gap-3 text-xs">
                                <div class="bg-slate-50 p-3 rounded-xl border border-slate-100">
                                    <span class="text-slate-500 block text-[11px] font-bold uppercase">Program Studi Pilihan 1</span>
                                    <span class="font-semibold text-slate-800 mt-0.5 block">{{ $pendaftar->prodi?->nama ?? '- Belum Pilih' }}</span>
                                </div>
                                <div class="bg-slate-50 p-3 rounded-xl border border-slate-100">
                                    <span class="text-slate-500 block text-[11px] font-bold uppercase">Program Studi Pilihan 2</span>
                                    <span class="font-semibold text-slate-800 mt-0.5 block">{{ $pendaftar->prodiPilihan2?->nama ?? '-' }}</span>
                                </div>
                                <div class="bg-slate-50 p-3 rounded-xl border border-slate-100">
                                    <span class="text-slate-500 block text-[11px] font-bold uppercase">Gelombang Pendaftaran</span>
                                    <span class="font-semibold text-slate-800 mt-0.5 block">{{ $pendaftar->gelombang ?? '- Data Lama' }}</span>
                                </div>
                                <div class="bg-slate-50 p-3 rounded-xl border border-slate-100">
                                    <span class="text-slate-500 block text-[11px] font-bold uppercase">Tahun Akademik</span>
                                    <span class="font-bold text-blue-700 mt-0.5 block">{{ $pendaftar->tahun_akademik ?? ($pendaftar->academicYear?->nama ?? '- Belum Ditentukan') }}</span>
                                </div>
                                <div class="bg-slate-50 p-3 rounded-xl border border-slate-100">
                                    <span class="text-slate-500 block text-[11px] font-bold uppercase">Status Berkas</span>
                                    <div class="mt-1 flex items-center justify-between">
                                        @php
                                            $berkas = $pendaftar->status_berkas ?? 'Belum Upload';
                                        @endphp
                                        @if($berkas === 'Sudah Upload')
                                            <span class="inline-flex items-center px-2 py-0.5 rounded text-[11px] font-semibold bg-emerald-600 text-white">Sudah Upload</span>
                                        @elseif($berkas === 'Pending')
                                            <span class="inline-flex items-center px-2 py-0.5 rounded text-[11px] font-semibold bg-amber-500 text-white">Pending</span>
                                        @else
                                            <span class="inline-flex items-center px-2 py-0.5 rounded text-[11px] font-semibold bg-slate-600 text-white">Belum Upload</span>
                                        @endif
                                        <a href="#berkas" class="text-[11px] font-bold text-[#0b3d82] hover:underline flex items-center gap-0.5">
                                            <span>Lihat Berkas</span>
                                            <span>&darr;</span>
                                        </a>
                                    </div>
                                </div>
                            </div>

                            @if($pendaftar->notes)
                                <div class="bg-slate-50 p-3.5 rounded-xl border border-slate-100 text-xs">
                                    <span class="text-slate-500 font-bold uppercase text-[10px] block mb-1">Catatan Tambahan</span>
                                    <p class="text-slate-700 leading-relaxed">{{ $pendaftar->notes }}</p>
                                </div>
                            @endif
                        </div>
                    @endif

                    <!-- Common Basic Information Footer -->
                    <div class="mt-6 pt-4 border-t border-slate-100 grid grid-cols-2 gap-3 text-xs">
                        <div>
                            <span class="text-slate-400 block text-[11px]">No. WhatsApp / HP:</span>
                            <a href="https://wa.me/{{ preg_replace('/[^0-9]/', '', $pendaftar->whatsapp) }}" target="_blank" class="font-medium text-blue-600 hover:underline">
                                {{ $pendaftar->whatsapp }}
                            </a>
                        </div>
                        <div>
                            <span class="text-slate-400 block text-[11px]">Asal Sekolah:</span>
                            <span class="font-medium text-slate-700">{{ $pendaftar->sekolah?->nama ?? $pendaftar->school_name ?? '-' }}</span>
                        </div>
                        <div class="col-span-2 pt-2 border-t border-slate-50 flex items-center justify-between">
                            <span class="text-slate-400 text-[11px]">Jalur Referral / Agent:</span>
                            @if(!empty($pendaftar->agent))
                                <span class="font-bold text-blue-700 bg-blue-50 px-2.5 py-0.5 rounded-md border border-blue-200 inline-flex items-center gap-1.5 text-xs">
                                    <svg class="w-3.5 h-3.5 text-blue-600" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 10V3L4 14h7v7l9-11h-7z"/></svg>
                                    <span>Agent: {{ $pendaftar->agent }}</span>
                                </span>
                            @else
                                <span class="text-slate-500 font-medium text-xs bg-slate-100 px-2 py-0.5 rounded">Tanpa Agent (Pendaftaran Mandiri)</span>
                            @endif
                        </div>
                        <div class="col-span-2 pt-2 border-t border-slate-50 flex items-center justify-between">
                            <span class="text-slate-400 text-[11px]">Petugas CS Penanggung Jawab:</span>
                            @if($pendaftar->cs)
                                <span class="font-medium text-teal-800 bg-teal-50 px-2.5 py-0.5 rounded-md border border-teal-200 inline-flex items-center gap-1.5 text-xs">
                                    <svg class="w-3.5 h-3.5 text-teal-600" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z"/></svg>
                                    <span class="font-bold">{{ $pendaftar->cs->name }}</span>
                                </span>
                            @else
                                <span class="text-slate-400 text-xs italic">- Belum Ditugaskan</span>
                            @endif
                        </div>
                    </div>
                </div>
            </div>

            <!-- Card 2: Hasil Ujian (Matches Screenshot 4) -->
            <div class="space-y-6">
                <div class="bg-white rounded-2xl border border-slate-200/80 shadow-xs">
                    <!-- Header with Blue Icon -->
                    <div class="p-6 pb-4 border-b border-slate-100 flex items-center gap-3.5">
                        <div class="w-10 h-10 rounded-xl bg-blue-600 text-white flex items-center justify-center shrink-0 shadow-xs">
                            <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2m-3 7h3m-3 4h3m-6-4h.01M9 16h.01" />
                            </svg>
                        </div>
                        <div>
                            <h2 class="text-base font-bold text-slate-800">Hasil Ujian</h2>
                            <p class="text-xs text-slate-500">Nilai tes seleksi masuk calon mahasiswa</p>
                        </div>
                    </div>

                    <!-- Exam Detail Rows (Matching Screenshot 4) -->
                    <div class="divide-y divide-slate-100">
                        <!-- Row 1: Status Ujian -->
                        <div class="p-4 sm:px-6 flex items-center justify-between text-xs">
                            <span class="text-slate-600 font-medium">Status Ujian</span>
                            <div>
                                @if(($pendaftar->status_ujian ?? 'Belum Mengerjakan') === 'Sudah Mengerjakan')
                                    <span class="inline-flex items-center px-3 py-1 rounded text-xs font-semibold bg-emerald-600 text-white">
                                        Sudah Mengerjakan
                                    </span>
                                @else
                                    <span class="inline-flex items-center px-3 py-1 rounded text-xs font-semibold bg-slate-600 text-white">
                                        Belum Mengerjakan
                                    </span>
                                @endif
                            </div>
                        </div>

                        <!-- Row 2: Nilai Total -->
                        <div class="p-4 sm:px-6 flex items-center justify-between text-xs">
                            <span class="text-slate-600 font-medium">Nilai Total</span>
                            <span class="font-bold text-slate-800 text-sm">
                                @if($pendaftar->nilai_ujian !== null)
                                    {{ number_format($pendaftar->nilai_ujian, 2) }}
                                @else
                                    --
                                @endif
                            </span>
                        </div>

                        <!-- Row 3: Tanggal Ujian -->
                        <div class="p-4 sm:px-6 flex items-center justify-between text-xs">
                            <span class="text-slate-600 font-medium">Tanggal Ujian</span>
                            <span class="text-slate-700 font-medium">
                                @if($pendaftar->tanggal_ujian)
                                    {{ $pendaftar->tanggal_ujian->format('d M Y, H:i') }}
                                @else
                                    --
                                @endif
                            </span>
                        </div>
                    </div>
                </div>

                <!-- Card 3: Riwayat Transaksi / Pembayaran PMB Terkait -->
                <div class="bg-white rounded-2xl border border-slate-200/80 shadow-xs">
                    <div class="p-6 pb-4 border-b border-slate-100 flex items-center justify-between">
                        <div class="flex items-center gap-3">
                            <div class="w-8 h-8 rounded-lg bg-emerald-50 text-emerald-600 flex items-center justify-center shrink-0">
                                <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8c-1.657 0-3 .895-3 2s1.343 2 3 2 3 .895 3 2-1.343 2-3 2m0-8c1.11 0 2.08.402 2.599 1M12 8V7m0 1v8m0 0v1m0-1c-1.11 0-2.08-.402-2.599-1M21 12a9 9 0 11-18 0 9 9 0 0118 0z" />
                                </svg>
                            </div>
                            <h3 class="text-sm font-bold text-slate-800">Riwayat Pembayaran PMB</h3>
                        </div>
                        <a href="{{ route('pmb.pembayaran.index', ['search' => $pendaftar->name]) }}" class="text-xs font-semibold text-blue-600 hover:text-blue-800">
                            Lihat di Pembayaran &rarr;
                        </a>
                    </div>

                    @if($verifiedTrx)
                        <!-- Verified Banner -->
                        <div class="p-4 sm:p-5 m-4 sm:m-6 mb-0 rounded-2xl bg-emerald-50 border border-emerald-200 text-emerald-950 flex flex-col sm:flex-row sm:items-center justify-between gap-3 shadow-xs">
                            <div class="flex items-center gap-3">
                                <div class="w-10 h-10 rounded-xl bg-emerald-600 text-white flex items-center justify-center shrink-0 shadow-xs">
                                    <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M5 13l4 4L19 7"/></svg>
                                </div>
                                <div>
                                    <div class="flex items-center gap-2">
                                        <span class="font-bold text-sm text-emerald-950">Biaya Pendaftaran LUNAS</span>
                                        <span class="px-2 py-0.5 rounded text-[10px] font-extrabold bg-emerald-600 text-white uppercase tracking-wider">Terverifikasi Sah</span>
                                    </div>
                                    <p class="text-xs text-emerald-800 mt-0.5">
                                        Order: <span class="font-mono font-semibold">{{ $verifiedTrx->order_id ?: ('TRX-' . $verifiedTrx->id) }}</span> â€¢ Rp {{ number_format($verifiedTrx->nominal, 0, ',', '.') }} â€¢ {{ $verifiedTrx->payment_type ? strtoupper($verifiedTrx->payment_type) : ($verifiedTrx->metode_pembayaran ?? 'MIDTRANS') }}
                                    </p>
                                </div>
                            </div>
                            <div class="text-left sm:text-right shrink-0">
                                <span class="text-[11px] text-emerald-700 block">Diverifikasi:</span>
                                <span class="text-xs font-bold text-emerald-900">{{ $verifiedTrx->verified_at ? $verifiedTrx->verified_at->format('d M Y, H:i') : ($verifiedTrx->tanggal ? $verifiedTrx->tanggal->format('d M Y, H:i') : '-') }}</span>
                            </div>
                        </div>
                    @else
                        <!-- Midtrans Online Payment Section -->
                        <div class="p-4 sm:p-5 m-4 sm:m-6 mb-0 rounded-2xl bg-gradient-to-br from-blue-50/80 via-indigo-50/40 to-white border border-blue-200/80 shadow-xs">
                            <div class="flex flex-col sm:flex-row sm:items-start justify-between gap-4">
                                <div>
                                    <div class="flex items-center gap-2">
                                        <span class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full text-[11px] font-bold bg-blue-600 text-white shadow-2xs">
                                            <svg class="w-3.5 h-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 10h18M7 15h1m4 0h1m-7 4h12a3 3 0 003-3V8a3 3 0 00-3-3H6a3 3 0 00-3 3v8a3 3 0 003 3z"/></svg>
                                            Midtrans Online Snap
                                        </span>
                                        @if($pendingMidtransTrx)
                                            <span class="inline-flex items-center px-2 py-0.5 rounded text-[10px] font-bold bg-amber-100 text-amber-800 border border-amber-200">
                                                Pending (Aktif)
                                            </span>
                                        @endif
                                    </div>
                                    <h4 class="text-sm font-bold text-slate-800 mt-1.5">Biaya Formulir & Pendaftaran PMB</h4>
                                    <p class="text-xs text-slate-600 mt-0.5">
                                        Nominal Tagihan: <strong class="text-blue-700 font-bold">Rp 300.000</strong>
                                        @if($pendingMidtransTrx)
                                            â€¢ <span class="font-mono text-slate-600 font-semibold">{{ $pendingMidtransTrx->order_id }}</span>
                                        @endif
                                    </p>
                                </div>

                                <div class="flex flex-wrap items-center gap-2">
                                    <!-- Bayar via Snap -->
                                    <button
                                        type="button"
                                        @click="payWithSnap()"
                                        :disabled="isProcessingMidtrans"
                                        class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-xl text-xs font-bold bg-blue-600 hover:bg-blue-700 active:scale-[0.98] text-white shadow-xs transition disabled:opacity-50 cursor-pointer"
                                        title="Buka popup Pembayaran Online untuk pembayaran langsung di tempat"
                                    >
                                        <svg x-show="isProcessingMidtrans" class="animate-spin h-3.5 w-3.5 text-white" fill="none" viewBox="0 0 24 24">
                                            <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                                            <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path>
                                        </svg>
                                        <svg x-show="!isProcessingMidtrans" class="w-3.5 h-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 10h18M7 15h1m4 0h1m-7 4h12a3 3 0 003-3V8a3 3 0 00-3-3H6a3 3 0 00-3 3v8a3 3 0 003 3z" />
                                        </svg>
                                        <span>Bayar Online</span>
                                    </button>

                                    <!-- Salin Link -->
                                    <button
                                        type="button"
                                        @click="copyPaymentLink()"
                                        :disabled="isProcessingMidtrans"
                                        class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-xl text-xs font-semibold bg-white border border-slate-300 hover:bg-slate-50 text-slate-700 shadow-2xs transition disabled:opacity-50 cursor-pointer"
                                        title="Salin tautan pembayaran online untuk diberikan kepada calon mahasiswa"
                                    >
                                        <svg class="w-3.5 h-3.5 text-slate-500" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 16H6a2 2 0 01-2-2V6a2 2 0 012-2h8a2 2 0 012 2v2m-6 12h8a2 2 0 002-2v-8a2 2 0 00-2-2h-8a2 2 0 00-2 2v8a2 2 0 002 2z" />
                                        </svg>
                                        <span>Salin Link</span>
                                    </button>

                                    <!-- Buka Portal -->
                                    <button
                                        type="button"
                                        @click="openPaymentPage()"
                                        :disabled="isProcessingMidtrans"
                                        class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-xl text-xs font-semibold bg-white border border-slate-300 hover:bg-slate-50 text-slate-700 shadow-2xs transition disabled:opacity-50 cursor-pointer"
                                        title="Buka portal pembayaran CAMABA di tab baru"
                                    >
                                        <svg class="w-3.5 h-3.5 text-slate-500" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 6H6a2 2 0 00-2 2v10a2 2 0 002 2h10a2 2 0 002-2v-4M14 4h6m0 0v6m0-6L10 14" />
                                        </svg>
                                        <span>Buka Portal</span>
                                    </button>

                                    <!-- Kirim WA -->
                                    <button
                                        type="button"
                                        @click="shareWhatsApp()"
                                        :disabled="isProcessingMidtrans"
                                        class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-xl text-xs font-bold bg-emerald-600 hover:bg-emerald-700 text-white shadow-xs transition disabled:opacity-50 cursor-pointer"
                                        title="Kirim link pembayaran via WhatsApp ke calon mahasiswa"
                                    >
                                        <svg class="w-3.5 h-3.5 text-white" fill="currentColor" viewBox="0 0 24 24">
                                            <path d="M17.472 14.382c-.297-.149-1.758-.867-2.03-.967-.273-.099-.471-.148-.67.15-.197.297-.767.966-.94 1.164-.173.199-.347.223-.644.075-.297-.15-1.255-.463-2.39-1.475-.883-.788-1.48-1.761-1.653-2.059-.173-.297-.018-.458.13-.606.134-.133.298-.347.446-.52.149-.174.198-.298.298-.497.099-.198.05-.371-.025-.52-.075-.149-.669-1.612-.916-2.207-.242-.579-.487-.5-.669-.51-.173-.008-.371-.01-.57-.01-.198 0-.52.074-.792.372-.272.297-1.04 1.016-1.04 2.479 0 1.462 1.065 2.875 1.213 3.074.149.198 2.096 3.2 5.077 4.487.709.306 1.262.489 1.694.625.712.227 1.36.195 1.871.118.571-.085 1.758-.719 2.006-1.413.248-.694.248-1.289.173-1.413-.074-.124-.272-.198-.57-.347m-5.421 7.403h-.004a9.87 9.87 0 01-5.031-1.378l-.361-.214-3.741.982.998-3.648-.235-.374a9.86 9.86 0 01-1.51-5.26c.001-5.45 4.436-9.884 9.888-9.884 2.64 0 5.122 1.03 6.988 2.898a9.825 9.825 0 012.893 6.994c-.003 5.45-4.437 9.884-9.885 9.884m8.413-18.297A11.815 11.815 0 0012.05 0C5.495 0 .16 5.335.157 11.892c0 2.096.547 4.142 1.588 5.945L.057 24l6.305-1.654a11.882 11.882 0 005.683 1.448h.005c6.554 0 11.89-5.335 11.893-11.893a11.821 11.821 0 00-3.48-8.413z"/>
                                        </svg>
                                        <span>Kirim WA</span>
                                    </button>
                                </div>
                            </div>
                        </div>
                    @endif

                    <div class="p-4 sm:p-6">
                        @if($pendaftar->transaksis && $pendaftar->transaksis->count() > 0)
                            <div class="space-y-3">
                                @foreach($pendaftar->transaksis as $trx)
                                    @php
                                        $statusClass = match(strtolower($trx->payment_status ?? 'pending')) {
                                            'verified', 'paid' => 'bg-emerald-50 text-emerald-700 border-emerald-200',
                                            'rejected', 'failed', 'batal' => 'bg-rose-50 text-rose-700 border-rose-200',
                                            default => 'bg-amber-50 text-amber-700 border-amber-200'
                                        };
                                        $statusBadge = match(strtolower($trx->payment_status ?? 'pending')) {
                                            'verified', 'paid', 'success', 'settlement', 'capture' => 'Berhasil',
                                            'rejected', 'failed', 'batal', 'expire', 'deny', 'cancel' => 'Gagal',
                                            default => 'Pending'
                                        };

                                        $metodeTrx = $trx->metode_detail;
                                    @endphp
                                    <div class="p-3.5 rounded-xl border border-slate-200/80 bg-slate-50/50 flex flex-col sm:flex-row sm:items-center justify-between gap-3 text-xs">
                                        <div>
                                            <div class="flex items-center gap-2">
                                                <span class="font-mono font-semibold text-slate-800">{{ $trx->order_id ?: ('TRX-' . $trx->id) }}</span>
                                                <span class="px-2 py-0.5 rounded text-[10px] font-bold border {{ $statusClass }}">
                                                    {{ $statusBadge }}
                                                </span>
                                            </div>
                                            <p class="text-slate-500 text-[11px] mt-0.5">
                                                {{ $trx->detail_pembayaran ?: ($trx->jenis ?? 'Pendaftaran PMB') }} • {{ $metodeTrx }}
                                            </p>
                                        </div>
                                        <div class="text-right sm:shrink-0">
                                            <span class="font-bold text-slate-900 text-sm">Rp {{ number_format($trx->nominal, 0, ',', '.') }}</span>
                                            <span class="text-slate-400 text-[10px] block">{{ $trx->tanggal ? \Carbon\Carbon::parse($trx->tanggal)->format('d M Y, H:i') : '-' }}</span>
                                        </div>
                                    </div>
                                @endforeach
                            </div>
                        @else
                            <div class="text-center py-6 text-slate-400 text-xs">
                                <svg class="w-8 h-8 mx-auto mb-2 text-slate-300" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 14l6-6m-5.5.5h.01m4.99 5h.01M19 21V5a2 2 0 00-2-2H7a2 2 0 00-2 2v16l3.5-2 3.5 2 3.5-2 3.5 2z" />
                                </svg>
                                Belum ada riwayat transaksi pembayaran tercatat untuk pendaftar ini.
                            </div>
                        @endif
                    </div>
                </div>
            </div>

        </div>

        <!-- =================================================================== -->
        <!-- Card 4: Dokumen Persyaratan Calon Mahasiswa (PMB UCIC)             -->
        <!-- Manajemen Upload, Preview, Download, Verifikasi & Audit Log        -->
        <!-- =================================================================== -->
        @php
            $allDocs = $dokumenList ?? \App\Http\Controllers\Pmb\CamabaPortalController::DOKUMEN_PERSYARATAN;
            $docMap = $dokumenMap ?? collect();
            $summary = $dokumenSummary ?? [
                'total_mandatory'        => 7,
                'accepted_mandatory'     => 0,
                'uploaded_mandatory'     => 0,
                'waiting_mandatory'      => 0,
                'rejected_mandatory'     => 0,
                'not_uploaded_mandatory' => 7,
                'waiting_all'            => 0,
                'accepted_all'           => 0,
                'rejected_all'           => 0,
                'total_uploaded_all'     => 0,
                'progress_percent'       => 0,
            ];
            $canDeleteDoc = in_array($userRole, ['admin', 'hm'], true);
            $canRevertAccepted = in_array($userRole, ['admin', 'hm'], true);
        @endphp

        <div id="berkas"
             class="bg-white rounded-3xl border border-slate-200/90 shadow-xs overflow-hidden scroll-mt-6"
             x-data="{
                uploadModalOpen: false,
                previewModalOpen: false,
                verifyModalOpen: false,
                deleteModalOpen: false,
                logsOpen: false,
                isSubmitting: false,
                errorMsg: '',

                activeDocKey: '',
                activeDocTitle: '',
                activeDocMimes: '',
                activeDocMimesLabel: '',
                activeDocIsReplace: false,
                activeFileName: '',
                selectedFile: null,
                confirmUploadChecked: false,

                previewUrl: '',
                previewDownloadUrl: '',
                previewIsPdf: false,
                previewTitle: '',

                verifyAction: 'diterima',
                verifyIsRevert: false,
                rejectionNote: '',

                openUploadModal(key, title, mimes, mimesLabel, isReplace) {
                    this.activeDocKey = key;
                    this.activeDocTitle = title;
                    this.activeDocMimes = mimes;
                    this.activeDocMimesLabel = mimesLabel;
                    this.activeDocIsReplace = !!isReplace;
                    this.selectedFile = null;
                    this.activeFileName = '';
                    this.confirmUploadChecked = false;
                    this.errorMsg = '';
                    this.uploadModalOpen = true;
                    this.$nextTick(() => {
                        if (this.$refs.docFileInput) this.$refs.docFileInput.value = '';
                    });
                },

                handleFileChange(e) {
                    this.errorMsg = '';
                    const file = e.target.files[0];
                    if (!file) {
                        this.selectedFile = null;
                        this.activeFileName = '';
                        return;
                    }
                    const allowedExts = this.activeDocMimes.split(',').map(s => s.trim().toLowerCase());
                    const ext = (file.name.split('.').pop() || '').toLowerCase();
                    if (!allowedExts.includes(ext)) {
                        this.errorMsg = 'Format file tidak didukung. Gunakan: ' + this.activeDocMimesLabel;
                        e.target.value = '';
                        this.selectedFile = null;
                        this.activeFileName = '';
                        return;
                    }
                    if (file.size > 2 * 1024 * 1024) {
                        this.errorMsg = 'Ukuran file melebihi batas maksimal 2 MB.';
                        e.target.value = '';
                        this.selectedFile = null;
                        this.activeFileName = '';
                        return;
                    }
                    this.selectedFile = file;
                    this.activeFileName = file.name;
                },

                async submitUpload() {
                    if (!this.selectedFile) {
                        this.errorMsg = 'Silakan pilih file dokumen terlebih dahulu.';
                        return;
                    }
                    if (!this.confirmUploadChecked) {
                        this.errorMsg = 'Centang konfirmasi terlebih dahulu sebelum mengunggah.';
                        return;
                    }
                    this.isSubmitting = true;
                    this.errorMsg = '';
                    try {
                        const fd = new FormData();
                        fd.append('dokumen_file', this.selectedFile);
                        const url = '{{ url('/pmb/pendaftar/' . $pendaftar->id . '/dokumen') }}/' + this.activeDocKey + '/upload';
                        const res = await fetch(url, {
                            method: 'POST',
                            headers: {
                                'Accept': 'application/json',
                                'X-CSRF-TOKEN': '{{ csrf_token() }}'
                            },
                            body: fd
                        });
                        const data = await res.json();
                        if (!res.ok || !data.success) {
                            throw new Error(data.message || 'Gagal mengunggah dokumen.');
                        }
                        this.uploadModalOpen = false;
                        showToast(data.message || 'Dokumen berhasil diunggah.', 'success');
                        setTimeout(() => window.location.reload(), 700);
                    } catch (err) {
                        this.errorMsg = err.message || 'Terjadi kesalahan saat mengunggah dokumen.';
                    } finally {
                        this.isSubmitting = false;
                    }
                },

                openPreviewModal(title, previewUrl, downloadUrl, isPdf) {
                    this.previewTitle = title;
                    this.previewUrl = previewUrl;
                    this.previewDownloadUrl = downloadUrl;
                    this.previewIsPdf = !!isPdf;
                    this.previewModalOpen = true;
                },

                openVerifyModal(key, title, action, isRevert = false) {
                    this.activeDocKey = key;
                    this.activeDocTitle = title;
                    this.verifyAction = action;
                    this.verifyIsRevert = !!isRevert;
                    this.rejectionNote = '';
                    this.errorMsg = '';
                    this.verifyModalOpen = true;
                },

                async submitVerify() {
                    if (this.verifyAction === 'ditolak' && !this.rejectionNote.trim()) {
                        this.errorMsg = 'Alasan penolakan wajib diisi.';
                        return;
                    }
                    this.isSubmitting = true;
                    this.errorMsg = '';
                    try {
                        const url = '{{ url('/pmb/pendaftar/' . $pendaftar->id . '/dokumen') }}/' + this.activeDocKey + '/verify';
                        const res = await fetch(url, {
                            method: 'POST',
                            headers: {
                                'Content-Type': 'application/json',
                                'Accept': 'application/json',
                                'X-CSRF-TOKEN': '{{ csrf_token() }}'
                            },
                            body: JSON.stringify({
                                status: this.verifyAction,
                                rejection_note: this.rejectionNote.trim()
                            })
                        });
                        const data = await res.json();
                        if (!res.ok || !data.success) {
                            throw new Error(data.message || 'Gagal memverifikasi dokumen.');
                        }
                        this.verifyModalOpen = false;
                        showToast(data.message || 'Status dokumen diperbarui.', 'success');
                        setTimeout(() => window.location.reload(), 700);
                    } catch (err) {
                        this.errorMsg = err.message || 'Terjadi kesalahan saat memverifikasi dokumen.';
                    } finally {
                        this.isSubmitting = false;
                    }
                },

                openDeleteModal(key, title, fileName) {
                    this.activeDocKey = key;
                    this.activeDocTitle = title;
                    this.activeFileName = fileName;
                    this.errorMsg = '';
                    this.deleteModalOpen = true;
                },

                async submitDelete() {
                    this.isSubmitting = true;
                    this.errorMsg = '';
                    try {
                        const url = '{{ url('/pmb/pendaftar/' . $pendaftar->id . '/dokumen') }}/' + this.activeDocKey;
                        const res = await fetch(url, {
                            method: 'DELETE',
                            headers: {
                                'Accept': 'application/json',
                                'X-CSRF-TOKEN': '{{ csrf_token() }}'
                            }
                        });
                        const data = await res.json();
                        if (!res.ok || !data.success) {
                            throw new Error(data.message || 'Gagal menghapus dokumen.');
                        }
                        this.deleteModalOpen = false;
                        showToast(data.message || 'Dokumen berhasil dihapus.', 'success');
                        setTimeout(() => window.location.reload(), 700);
                    } catch (err) {
                        this.errorMsg = err.message || 'Terjadi kesalahan saat menghapus dokumen.';
                    } finally {
                        this.isSubmitting = false;
                    }
                }
             }">
            <!-- Header Card Dokumen -->
            <div class="p-6 pb-5 border-b border-slate-100 flex flex-col lg:flex-row lg:items-center justify-between gap-4 bg-slate-50/40">
                <div class="flex items-start sm:items-center gap-3.5">
                    <div class="w-11 h-11 rounded-2xl bg-[#0b3d82] text-white flex items-center justify-center shrink-0 shadow-xs">
                        <svg class="w-6 h-6" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/>
                        </svg>
                    </div>
                    <div>
                        <div class="flex flex-wrap items-center gap-2">
                            <h2 class="text-base sm:text-lg font-bold text-slate-900 font-display">Dokumen Persyaratan Calon Mahasiswa</h2>
                            @if($summary['accepted_mandatory'] >= $summary['total_mandatory'])
                                <span class="px-2.5 py-0.5 rounded-full text-[10px] font-extrabold bg-emerald-50 text-emerald-700 border border-emerald-200">
                                    Terverifikasi Lengkap ({{ $summary['accepted_mandatory'] }}/{{ $summary['total_mandatory'] }})
                                </span>
                            @elseif($summary['total_uploaded_all'] > 0)
                                <span class="px-2.5 py-0.5 rounded-full text-[10px] font-extrabold bg-amber-50 text-amber-700 border border-amber-200">
                                    Proses Kelengkapan ({{ $summary['accepted_mandatory'] }}/{{ $summary['total_mandatory'] }} Diterima)
                                </span>
                            @else
                                <span class="px-2.5 py-0.5 rounded-full text-[10px] font-extrabold bg-slate-100 text-slate-600 border border-slate-200">
                                    Belum Ada Dokumen
                                </span>
                            @endif
                        </div>
                        <p class="text-xs text-slate-500 mt-0.5">Kelola unggahan, pratinjau, dan verifikasi berkas persyaratan pendaftaran</p>

                        <!-- Breakdown Status Berkas -->
                        <div class="flex flex-wrap items-center gap-1.5 mt-2">
                            <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-md text-[10px] font-semibold bg-emerald-50 text-emerald-700 border border-emerald-200/80">
                                <span class="w-1.5 h-1.5 rounded-full bg-emerald-500"></span>
                                Diterima: {{ $summary['accepted_all'] }}
                            </span>
                            <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-md text-[10px] font-semibold bg-amber-50 text-amber-700 border border-amber-200/80">
                                <span class="w-1.5 h-1.5 rounded-full bg-amber-500"></span>
                                Menunggu Verifikasi: {{ $summary['waiting_all'] }}
                            </span>
                            <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-md text-[10px] font-semibold bg-rose-50 text-rose-700 border border-rose-200/80">
                                <span class="w-1.5 h-1.5 rounded-full bg-rose-500"></span>
                                Ditolak: {{ $summary['rejected_all'] }}
                            </span>
                            <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-md text-[10px] font-semibold bg-slate-100 text-slate-600 border border-slate-200">
                                Belum Upload (Wajib): {{ $summary['not_uploaded_mandatory'] }}
                            </span>
                        </div>
                    </div>
                </div>

                <!-- Progres Kelengkapan Berkas Wajib (Berdasarkan Dokumen Diterima) -->
                <div class="flex items-center gap-4 bg-white px-4 py-3 rounded-2xl border border-slate-200 shadow-2xs shrink-0">
                    <div class="text-right">
                        <span class="block text-[10px] font-bold text-slate-400 uppercase tracking-wider">Kelengkapan Berkas Wajib</span>
                        <span class="block text-xs font-black text-slate-800">{{ $summary['accepted_mandatory'] }} dari {{ $summary['total_mandatory'] }} Dokumen ({{ $summary['progress_percent'] }}%)</span>
                        <span class="block text-[10px] text-slate-500 mt-0.5">{{ $summary['uploaded_mandatory'] }}/{{ $summary['total_mandatory'] }} wajib sudah diunggah</span>
                    </div>
                    <div class="w-20 bg-slate-100 rounded-full h-2.5 overflow-hidden">
                        <div class="bg-[#0b3d82] h-full rounded-full transition-all duration-300" style="width: {{ $summary['progress_percent'] }}%;"></div>
                    </div>
                </div>
            </div>

            <!-- Grid Dokumen Persyaratan -->
            <div class="p-6 grid grid-cols-1 md:grid-cols-2 xl:grid-cols-4 gap-4">
                @foreach($allDocs as $key => $doc)
                    @php
                        /** @var \App\Models\PmbDokumenPendaftar|null $docModel */
                        $docModel = $docMap->get($key);
                        $isUploaded = $docModel !== null;
                        $docStatus = $docModel?->status ?? \App\Models\PmbDokumenPendaftar::STATUS_BELUM_UPLOAD;
                        $isOptional = !empty($doc['is_optional']);
                        $isAccepted = $docStatus === \App\Models\PmbDokumenPendaftar::STATUS_DITERIMA;
                        $isRejected = $docStatus === \App\Models\PmbDokumenPendaftar::STATUS_DITOLAK;
                        $isWaiting  = $docStatus === \App\Models\PmbDokumenPendaftar::STATUS_MENUNGGU_VERIFIKASI;

                        $cardBorderClass = match($docStatus) {
                            'diterima'            => 'bg-white border-emerald-200 shadow-2xs',
                            'ditolak'             => 'bg-white border-rose-200 shadow-2xs',
                            'menunggu_verifikasi' => 'bg-white border-amber-200 shadow-2xs',
                            default               => 'bg-slate-50/60 border-dashed border-slate-200',
                        };
                        $previewUrl = $isUploaded ? route('pmb.pendaftar.dokumen.preview', [$pendaftar->id, $key]) : '';
                        $downloadUrl = $isUploaded ? route('pmb.pendaftar.dokumen.download', [$pendaftar->id, $key]) : '';
                        $isPdfFile = $docModel?->isPdf() ?? false;
                    @endphp

                    <div class="rounded-2xl border transition-all duration-200 flex flex-col justify-between p-4 {{ $cardBorderClass }}">
                        <div class="space-y-3">
                            <!-- Top: Icon & Status Badge -->
                            <div class="flex items-start justify-between gap-2">
                                <div class="w-9 h-9 rounded-xl flex items-center justify-center shrink-0 {{ $isUploaded ? 'bg-blue-50 text-[#0b3d82] border border-blue-100' : 'bg-slate-200/70 text-slate-400' }}">
                                    @if($doc['icon'] === 'user')
                                        <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor"><circle cx="12" cy="12" r="9" stroke-width="1.8"/><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M12 11a3 3 0 100-6 3 3 0 000 6zm-4.5 7c.8-2 2.5-3 4.5-3s3.7 1 4.5 3"/></svg>
                                    @elseif($doc['icon'] === 'id-card')
                                        <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor"><rect x="3" y="6" width="18" height="12" rx="2" stroke-width="1.8"/><circle cx="7" cy="11" r="1.5" stroke-width="1.8"/><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M11 10h6m-6 3h4"/></svg>
                                    @elseif($doc['icon'] === 'users')
                                        <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0zm6 3a2 2 0 11-4 0 2 2 0 014 0zM7 10a2 2 0 11-4 0 2 2 0 014 0z"/></svg>
                                    @elseif($doc['icon'] === 'academic')
                                        <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M12 14l9-5-9-5-9 5 9 5z"/><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M12 14l6.16-3.422a12.083 12.083 0 01.665 6.479A11.952 11.952 0 0012 20.055a11.952 11.952 0 00-5.824-2.998 12.078 12.078 0 01.665-6.479L12 14z"/></svg>
                                    @elseif($doc['icon'] === 'clipboard-list')
                                        <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2m-3 7h3m-3 4h3m-6-4h.01M9 16h.01"/></svg>
                                    @elseif($doc['icon'] === 'trophy')
                                        <svg class="w-4 h-4 text-amber-500" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M5 3v4a5 5 0 005 5h4a5 5 0 005-5V3M3 7h2m14 0h2m-9 5v4m-4 4h8"/></svg>
                                    @else
                                        <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/></svg>
                                    @endif
                                </div>

                                <div class="flex flex-wrap items-center justify-end gap-1">
                                    @if($isOptional)
                                        <span class="inline-flex items-center px-2 py-0.5 rounded-full text-[10px] font-medium bg-amber-50 text-amber-700 border border-amber-200">
                                            Opsional
                                        </span>
                                    @else
                                        <span class="inline-flex items-center px-1.5 py-0.5 rounded-full text-[9px] font-bold bg-blue-50 text-[#0b3d82] border border-blue-100">
                                            Wajib
                                        </span>
                                    @endif

                                    @if($isAccepted)
                                        <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-[10px] font-bold bg-emerald-50 text-emerald-700 border border-emerald-200">
                                            <svg class="w-3 h-3" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M5 13l4 4L19 7"/></svg>
                                            Diterima
                                        </span>
                                    @elseif($isWaiting)
                                        <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-[10px] font-bold bg-amber-50 text-amber-700 border border-amber-200">
                                            Menunggu Verifikasi
                                        </span>
                                    @elseif($isRejected)
                                        <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-[10px] font-bold bg-rose-50 text-rose-700 border border-rose-200">
                                            Ditolak
                                        </span>
                                    @else
                                        <span class="inline-flex items-center px-2 py-0.5 rounded-full text-[10px] font-medium bg-slate-100 text-slate-500 border border-slate-200">
                                            Belum Upload
                                        </span>
                                    @endif
                                </div>
                            </div>

                            <!-- Title & Subtitle -->
                            <div>
                                <h4 class="text-xs sm:text-sm font-bold text-slate-800 font-display leading-snug">
                                    {{ $doc['title'] }}
                                </h4>
                                <p class="text-[10px] text-slate-500 line-clamp-1 mt-0.5">{{ $doc['subtitle'] }}</p>
                            </div>

                            <!-- Document Meta or Placeholder -->
                            @if($isUploaded)
                                <div class="bg-slate-50 rounded-xl p-2.5 border border-slate-100 text-[11px] space-y-1.5">
                                    <div class="flex items-center gap-1.5 overflow-hidden">
                                        <svg class="w-3.5 h-3.5 text-slate-400 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15.172 7l-6.586 6.586a2 2 0 102.828 2.828l6.414-6.586a4 4 0 00-5.656-5.656l-6.415 6.585a6 6 0 108.486 8.486L20.5 13" />
                                        </svg>
                                        <span class="font-semibold text-slate-700 truncate text-[10px]" title="{{ $docModel->original_name }}">
                                            {{ $docModel->original_name }}
                                        </span>
                                    </div>
                                    <div class="flex items-center justify-between text-[9px] text-slate-400 pt-1 border-t border-slate-200/60">
                                        <span>
                                            @if($docModel->file_size)
                                                {{ $docModel->file_size >= 1048576 ? round($docModel->file_size / 1048576, 2) . ' MB' : round($docModel->file_size / 1024, 0) . ' KB' }}
                                            @else
                                                -
                                            @endif
                                        </span>
                                        <span>{{ $docModel->uploaded_at ? $docModel->uploaded_at->format('d M Y, H:i') : '-' }}</span>
                                    </div>
                                    @if($docModel->uploader)
                                        <div class="text-[9px] text-slate-500">
                                            Diunggah: <span class="font-semibold text-slate-700">{{ $docModel->uploader->name }}</span>
                                        </div>
                                    @endif
                                    @if($isAccepted && $docModel->verifier)
                                        <div class="text-[9px] text-emerald-700 bg-emerald-50/70 px-2 py-1 rounded-lg border border-emerald-100">
                                            Diterima oleh <span class="font-bold">{{ $docModel->verifier->name }}</span>
                                            @if($docModel->verified_at)
                                                • {{ $docModel->verified_at->format('d M Y, H:i') }}
                                            @endif
                                        </div>
                                    @endif
                                </div>

                                @if($isRejected && $docModel->rejection_note)
                                    <div class="bg-rose-50 border border-rose-200 rounded-xl p-2.5 text-[10px] text-rose-800">
                                        <span class="font-bold block text-rose-900 mb-0.5">Alasan Penolakan:</span>
                                        <p class="leading-relaxed">{{ $docModel->rejection_note }}</p>
                                    </div>
                                @endif
                            @else
                                <div class="py-3 px-2 rounded-xl bg-slate-100/60 border border-dashed border-slate-200 text-center text-[10px] text-slate-400">
                                    Dokumen belum diunggah ({{ $doc['mimes_label'] }}, maks 2 MB)
                                </div>
                            @endif
                        </div>

                        <!-- Actions Footer -->
                        <div class="pt-3 mt-3 border-t border-slate-100 space-y-2">
                            @if(!$isUploaded)
                                <button type="button"
                                        @click="openUploadModal('{{ $key }}', '{{ addslashes($doc['title']) }}', '{{ $doc['mimes'] }}', '{{ $doc['mimes_label'] }}', false)"
                                        class="w-full inline-flex items-center justify-center gap-1.5 px-3 py-2 rounded-xl text-[11px] font-bold bg-[#0b3d82] hover:bg-blue-900 text-white shadow-2xs transition cursor-pointer">
                                    <svg class="w-3.5 h-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-8l-4-4m0 0L8 8m4-4v12"/></svg>
                                    <span>Upload Dokumen</span>
                                </button>
                            @else
                                <!-- Row 1: Preview, Download, Ganti/Upload Ulang, Hapus -->
                                <div class="flex flex-wrap items-center gap-1.5">
                                    <button type="button"
                                            @click="openPreviewModal('{{ addslashes($doc['title']) }}', '{{ $previewUrl }}', '{{ $downloadUrl }}', {{ $isPdfFile ? 'true' : 'false' }})"
                                            class="inline-flex items-center gap-1 px-2.5 py-1.5 rounded-lg text-[10px] font-bold bg-blue-50 text-[#0b3d82] hover:bg-[#0b3d82] hover:text-white border border-blue-200 transition cursor-pointer"
                                            title="Pratinjau dokumen">
                                        <svg class="w-3 h-3" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/>
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"/>
                                        </svg>
                                        <span>Preview</span>
                                    </button>

                                    <a href="{{ $downloadUrl }}"
                                       class="inline-flex items-center gap-1 px-2 py-1.5 rounded-lg text-[10px] font-bold bg-white text-slate-600 hover:text-slate-900 hover:bg-slate-100 border border-slate-200 transition cursor-pointer"
                                       title="Unduh dokumen">
                                        <svg class="w-3 h-3" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-4l-4 4m0 0l-4-4m4 4V4"/>
                                        </svg>
                                    </a>

                                    @if(!$isAccepted)
                                        <button type="button"
                                                @click="openUploadModal('{{ $key }}', '{{ addslashes($doc['title']) }}', '{{ $doc['mimes'] }}', '{{ $doc['mimes_label'] }}', true)"
                                                class="inline-flex items-center gap-1 px-2.5 py-1.5 rounded-lg text-[10px] font-bold bg-slate-100 text-slate-700 hover:bg-slate-200 border border-slate-200 transition cursor-pointer"
                                                title="{{ $isRejected ? 'Upload ulang dokumen' : 'Ganti dokumen' }}">
                                            <span>{{ $isRejected ? 'Upload Ulang' : 'Ganti' }}</span>
                                        </button>

                                        @if($canDeleteDoc)
                                            <button type="button"
                                                    @click="openDeleteModal('{{ $key }}', '{{ addslashes($doc['title']) }}', '{{ addslashes($docModel->original_name) }}')"
                                                    class="ml-auto inline-flex items-center p-1.5 rounded-lg text-[10px] font-bold bg-rose-50 text-rose-600 hover:bg-rose-600 hover:text-white border border-rose-200 transition cursor-pointer"
                                                    title="Hapus dokumen">
                                                <svg class="w-3.5 h-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/>
                                                </svg>
                                            </button>
                                        @endif
                                    @endif
                                </div>

                                <!-- Row 2: Verification Actions -->
                                @if($isWaiting)
                                    <div class="grid grid-cols-2 gap-1.5">
                                        <button type="button"
                                                @click="openVerifyModal('{{ $key }}', '{{ addslashes($doc['title']) }}', 'diterima', false)"
                                                class="inline-flex items-center justify-center gap-1 px-2 py-1.5 rounded-lg text-[10px] font-bold bg-emerald-600 hover:bg-emerald-700 text-white transition cursor-pointer">
                                            <svg class="w-3 h-3" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M5 13l4 4L19 7"/></svg>
                                            <span>Terima</span>
                                        </button>
                                        <button type="button"
                                                @click="openVerifyModal('{{ $key }}', '{{ addslashes($doc['title']) }}', 'ditolak', false)"
                                                class="inline-flex items-center justify-center gap-1 px-2 py-1.5 rounded-lg text-[10px] font-bold bg-rose-600 hover:bg-rose-700 text-white transition cursor-pointer">
                                            <svg class="w-3 h-3" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M6 18L18 6M6 6l12 12"/></svg>
                                            <span>Tolak</span>
                                        </button>
                                    </div>
                                @elseif($isAccepted)
                                    <div class="flex items-center justify-between text-[10px] text-emerald-700 bg-emerald-50/50 px-2.5 py-1 rounded-lg border border-emerald-100">
                                        <span class="font-semibold flex items-center gap-1">
                                            <svg class="w-3 h-3" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z"/></svg>
                                            Dokumen Terkunci
                                        </span>
                                        @if($canRevertAccepted)
                                            <button type="button"
                                                    @click="openVerifyModal('{{ $key }}', '{{ addslashes($doc['title']) }}', 'ditolak', true)"
                                                    class="text-[10px] font-bold text-rose-600 hover:underline cursor-pointer">
                                                Batalkan
                                            </button>
                                        @endif
                                    </div>
                                @endif
                            @endif
                        </div>
                    </div>
                @endforeach
            </div>

            <!-- Riwayat Aktivitas Dokumen (Audit Log) -->
            <div class="border-t border-slate-100 bg-slate-50/50 px-6 py-4">
                <button type="button"
                        @click="logsOpen = !logsOpen"
                        class="w-full flex items-center justify-between text-xs font-bold text-slate-700 hover:text-[#0b3d82] transition cursor-pointer">
                    <span class="flex items-center gap-2">
                        <svg class="w-4 h-4 text-[#0b3d82]" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"/>
                        </svg>
                        Riwayat Aktivitas Dokumen ({{ ($dokumenLogs ?? collect())->count() }})
                    </span>
                    <span class="text-[11px] text-slate-500" x-text="logsOpen ? 'Sembunyikan' : 'Tampilkan'"></span>
                </button>

                <div x-show="logsOpen" x-cloak class="mt-3 space-y-2 max-h-64 overflow-y-auto pr-1">
                    @forelse($dokumenLogs ?? collect() as $log)
                        @php
                            $logDef = $allDocs[$log->jenis_dokumen] ?? null;
                            $logDocTitle = $logDef['title'] ?? $log->jenis_dokumen;
                            $logBadgeClass = match($log->action) {
                                'approve' => 'bg-emerald-50 text-emerald-700 border-emerald-200',
                                'reject'  => 'bg-rose-50 text-rose-700 border-rose-200',
                                'delete'  => 'bg-slate-100 text-slate-700 border-slate-300',
                                'replace' => 'bg-amber-50 text-amber-700 border-amber-200',
                                default   => 'bg-blue-50 text-blue-700 border-blue-200',
                            };
                        @endphp
                        <div class="bg-white rounded-xl border border-slate-200/80 p-3 flex flex-col sm:flex-row sm:items-center justify-between gap-2 text-[11px]">
                            <div class="space-y-0.5">
                                <div class="flex flex-wrap items-center gap-1.5">
                                    <span class="px-2 py-0.5 rounded text-[10px] font-bold border {{ $logBadgeClass }}">
                                        {{ $log->action_label }}
                                    </span>
                                    <span class="font-bold text-slate-800">{{ $logDocTitle }}</span>
                                    <span class="text-slate-400">•</span>
                                    <span class="text-slate-600">oleh <strong>{{ $log->actor?->name ?? 'Sistem' }}</strong> ({{ $log->actor_role ?? '-' }})</span>
                                </div>
                                @if($log->note)
                                    <p class="text-slate-500 text-[10px]">{{ $log->note }}</p>
                                @endif
                            </div>
                            <span class="text-[10px] text-slate-400 shrink-0">
                                {{ $log->created_at ? $log->created_at->format('d M Y, H:i') : '-' }}
                            </span>
                        </div>
                    @empty
                        <p class="text-xs text-slate-400 italic py-2">Belum ada riwayat aktivitas dokumen yang tercatat.</p>
                    @endforelse
                </div>
            </div>

            <!-- Modal: Upload / Ganti Dokumen -->
            <div x-show="uploadModalOpen" x-cloak class="fixed inset-0 z-50 overflow-y-auto" role="dialog" aria-modal="true">
                <div class="flex items-end justify-center min-h-screen pt-4 px-4 pb-20 text-center sm:block sm:p-0">
                    <div x-show="uploadModalOpen" x-transition.opacity class="fixed inset-0 bg-slate-900/60 backdrop-blur-xs" @click="if(!isSubmitting) uploadModalOpen = false"></div>
                    <span class="hidden sm:inline-block sm:align-middle sm:h-screen">&#8203;</span>
                    <div x-show="uploadModalOpen" x-transition.scale.origin.bottom class="inline-block align-bottom bg-white rounded-3xl text-left overflow-hidden shadow-2xl transform transition-all sm:my-8 sm:align-middle sm:max-w-md sm:w-full border border-slate-100">
                        <div class="p-6 border-b border-slate-100 flex items-center justify-between">
                            <div>
                                <h3 class="text-base font-bold text-slate-800" x-text="activeDocIsReplace ? 'Ganti / Upload Ulang Dokumen' : 'Upload Dokumen'"></h3>
                                <p class="text-xs text-slate-500 mt-0.5" x-text="activeDocTitle"></p>
                            </div>
                            <button type="button" @click="if(!isSubmitting) uploadModalOpen = false" class="text-slate-400 hover:text-slate-600 cursor-pointer">
                                <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                            </button>
                        </div>

                        <div class="p-6 space-y-4">
                            <template x-if="activeDocIsReplace">
                                <div class="bg-amber-50 border border-amber-200 text-amber-900 rounded-xl p-3 text-xs">
                                    <strong>Perhatian:</strong> Mengganti dokumen akan menimpa file sebelumnya setelah upload baru berhasil, dan status akan kembali menjadi <strong>Menunggu Verifikasi</strong>.
                                </div>
                            </template>

                            <div>
                                <label class="block text-xs font-semibold text-slate-700 mb-1.5">Pilih File (<span x-text="activeDocMimesLabel"></span>, Maks 2 MB)</label>
                                <input type="file"
                                       x-ref="docFileInput"
                                       @change="handleFileChange($event)"
                                       :accept="activeDocMimes.split(',').map(e => '.' + e.trim()).join(',')"
                                       class="w-full text-xs text-slate-600 file:mr-3 file:py-2 file:px-3.5 file:rounded-xl file:border-0 file:text-xs file:font-bold file:bg-blue-50 file:text-[#0b3d82] hover:file:bg-blue-100 border border-slate-200 rounded-xl p-1.5 cursor-pointer">
                                <p x-show="activeFileName" class="text-[11px] text-emerald-700 font-semibold mt-1.5" x-text="'File dipilih: ' + activeFileName"></p>
                            </div>

                            <label class="flex items-start gap-2 text-xs text-slate-600 cursor-pointer select-none">
                                <input type="checkbox" x-model="confirmUploadChecked" class="mt-0.5 rounded border-slate-300 text-[#0b3d82] focus:ring-[#0b3d82]">
                                <span x-text="activeDocIsReplace ? 'Saya yakin ingin mengganti dokumen ini dengan file yang baru dipilih.' : 'Saya memastikan file dokumen ini sesuai dengan identitas pendaftar.'"></span>
                            </label>

                            <div x-show="errorMsg" class="bg-rose-50 border border-rose-200 text-rose-700 rounded-xl p-3 text-xs font-medium" x-text="errorMsg"></div>
                        </div>

                        <div class="bg-slate-50 px-6 py-4 flex items-center justify-end gap-2.5 border-t border-slate-100">
                            <button type="button" @click="uploadModalOpen = false" :disabled="isSubmitting" class="px-4 py-2 text-xs font-semibold text-slate-600 hover:bg-slate-200/60 rounded-xl transition cursor-pointer">
                                Batal
                            </button>
                            <button type="button" @click="submitUpload()" :disabled="isSubmitting" class="px-5 py-2 text-xs font-bold text-white bg-[#0b3d82] hover:bg-blue-900 rounded-xl shadow-xs transition disabled:opacity-50 cursor-pointer">
                                <span x-show="!isSubmitting" x-text="activeDocIsReplace ? 'Ya, Ganti Dokumen' : 'Upload Sekarang'"></span>
                                <span x-show="isSubmitting">Mengunggah...</span>
                            </button>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Modal: Preview Dokumen -->
            <div x-show="previewModalOpen" x-cloak class="fixed inset-0 z-50 overflow-y-auto" role="dialog" aria-modal="true">
                <div class="flex items-center justify-center min-h-screen p-4">
                    <div x-show="previewModalOpen" x-transition.opacity class="fixed inset-0 bg-slate-900/70 backdrop-blur-xs" @click="previewModalOpen = false"></div>
                    <div x-show="previewModalOpen" x-transition.scale.origin.bottom class="relative bg-white rounded-3xl overflow-hidden shadow-2xl w-full max-w-4xl border border-slate-200 z-10">
                        <div class="px-6 py-4 border-b border-slate-100 flex items-center justify-between bg-slate-50">
                            <div>
                                <h3 class="text-sm sm:text-base font-bold text-slate-800" x-text="'Preview: ' + previewTitle"></h3>
                            </div>
                            <div class="flex items-center gap-2">
                                <a :href="previewUrl" target="_blank" class="px-3 py-1.5 rounded-xl text-xs font-semibold bg-white border border-slate-200 text-slate-700 hover:bg-slate-100 transition">
                                    Tab Baru
                                </a>
                                <a :href="previewDownloadUrl" class="px-3 py-1.5 rounded-xl text-xs font-bold bg-[#0b3d82] text-white hover:bg-blue-900 transition">
                                    Download
                                </a>
                                <button type="button" @click="previewModalOpen = false" class="p-1.5 text-slate-400 hover:text-slate-600 cursor-pointer">
                                    <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                                </button>
                            </div>
                        </div>
                        <div class="p-4 bg-slate-100 flex items-center justify-center min-h-[60vh] max-h-[75vh] overflow-auto">
                            <template x-if="previewModalOpen && previewIsPdf">
                                <iframe :src="previewUrl" class="w-full h-[68vh] rounded-xl border border-slate-200 bg-white"></iframe>
                            </template>
                            <template x-if="previewModalOpen && !previewIsPdf">
                                <img :src="previewUrl" :alt="previewTitle" class="max-w-full max-h-[68vh] rounded-xl shadow-md object-contain bg-white">
                            </template>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Modal: Konfirmasi Terima / Tolak Dokumen -->
            <div x-show="verifyModalOpen" x-cloak class="fixed inset-0 z-50 overflow-y-auto" role="dialog" aria-modal="true">
                <div class="flex items-end justify-center min-h-screen pt-4 px-4 pb-20 text-center sm:block sm:p-0">
                    <div x-show="verifyModalOpen" x-transition.opacity class="fixed inset-0 bg-slate-900/60 backdrop-blur-xs" @click="if(!isSubmitting) verifyModalOpen = false"></div>
                    <span class="hidden sm:inline-block sm:align-middle sm:h-screen">&#8203;</span>
                    <div x-show="verifyModalOpen" x-transition.scale.origin.bottom class="inline-block align-bottom bg-white rounded-3xl text-left overflow-hidden shadow-2xl transform transition-all sm:my-8 sm:align-middle sm:max-w-md sm:w-full border border-slate-100">
                        <div class="p-6 space-y-3">
                            <h3 class="text-base font-bold text-slate-800"
                                x-text="verifyAction === 'diterima' ? 'Terima Dokumen?' : (verifyIsRevert ? 'Batalkan Verifikasi & Tolak Dokumen?' : 'Tolak Dokumen?')"></h3>
                            <p class="text-xs text-slate-500 leading-relaxed">
                                Dokumen: <strong class="text-slate-800" x-text="activeDocTitle"></strong>.
                                <span x-show="verifyAction === 'diterima'">Setelah diterima, dokumen akan terkunci dan dihitung dalam kelengkapan wajib.</span>
                                <span x-show="verifyAction === 'ditolak'">Mohon berikan alasan penolakan agar pendaftar atau CS dapat mengunggah ulang dokumen yang sesuai.</span>
                            </p>

                            <div x-show="verifyAction === 'ditolak'">
                                <label class="block text-xs font-semibold text-slate-700 mb-1">Alasan Penolakan <span class="text-rose-600">*</span></label>
                                <textarea x-model="rejectionNote" rows="3" placeholder="Contoh: Foto buram / terpotong, silakan upload ulang dengan jelas." class="w-full text-xs rounded-xl border border-slate-200 px-3.5 py-2.5 focus:border-rose-500 focus:ring-2 focus:ring-rose-100"></textarea>
                            </div>

                            <div x-show="errorMsg" class="bg-rose-50 border border-rose-200 text-rose-700 rounded-xl p-3 text-xs font-medium" x-text="errorMsg"></div>
                        </div>

                        <div class="bg-slate-50 px-6 py-4 flex items-center justify-end gap-2.5 border-t border-slate-100">
                            <button type="button" @click="verifyModalOpen = false" :disabled="isSubmitting" class="px-4 py-2 text-xs font-semibold text-slate-600 hover:bg-slate-200/60 rounded-xl transition cursor-pointer">
                                Batal
                            </button>
                            <button type="button" @click="submitVerify()" :disabled="isSubmitting"
                                    :class="verifyAction === 'diterima' ? 'bg-emerald-600 hover:bg-emerald-700' : 'bg-rose-600 hover:bg-rose-700'"
                                    class="px-5 py-2 text-xs font-bold text-white rounded-xl shadow-xs transition disabled:opacity-50 cursor-pointer">
                                <span x-show="!isSubmitting" x-text="verifyAction === 'diterima' ? 'Ya, Terima Dokumen' : 'Ya, Tolak Dokumen'"></span>
                                <span x-show="isSubmitting">Memproses...</span>
                            </button>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Modal: Konfirmasi Hapus Dokumen -->
            <div x-show="deleteModalOpen" x-cloak class="fixed inset-0 z-50 overflow-y-auto" role="dialog" aria-modal="true">
                <div class="flex items-end justify-center min-h-screen pt-4 px-4 pb-20 text-center sm:block sm:p-0">
                    <div x-show="deleteModalOpen" x-transition.opacity class="fixed inset-0 bg-slate-900/60 backdrop-blur-xs" @click="if(!isSubmitting) deleteModalOpen = false"></div>
                    <span class="hidden sm:inline-block sm:align-middle sm:h-screen">&#8203;</span>
                    <div x-show="deleteModalOpen" x-transition.scale.origin.bottom class="inline-block align-bottom bg-white rounded-3xl text-left overflow-hidden shadow-2xl transform transition-all sm:my-8 sm:align-middle sm:max-w-md sm:w-full border border-slate-100">
                        <div class="p-6 space-y-3">
                            <h3 class="text-base font-bold text-slate-800">Hapus Dokumen Persyaratan?</h3>
                            <p class="text-xs text-slate-500 leading-relaxed">
                                Anda akan menghapus dokumen <strong class="text-slate-800" x-text="activeDocTitle"></strong> (<span class="font-mono" x-text="activeFileName"></span>). Aktivitas penghapusan akan dicatat di audit log.
                            </p>
                            <div x-show="errorMsg" class="bg-rose-50 border border-rose-200 text-rose-700 rounded-xl p-3 text-xs font-medium" x-text="errorMsg"></div>
                        </div>

                        <div class="bg-slate-50 px-6 py-4 flex items-center justify-end gap-2.5 border-t border-slate-100">
                            <button type="button" @click="deleteModalOpen = false" :disabled="isSubmitting" class="px-4 py-2 text-xs font-semibold text-slate-600 hover:bg-slate-200/60 rounded-xl transition cursor-pointer">
                                Batal
                            </button>
                            <button type="button" @click="submitDelete()" :disabled="isSubmitting" class="px-5 py-2 text-xs font-bold text-white bg-rose-600 hover:bg-rose-700 rounded-xl shadow-xs transition disabled:opacity-50 cursor-pointer">
                                <span x-show="!isSubmitting">Ya, Hapus Dokumen</span>
                                <span x-show="isSubmitting">Menghapus...</span>
                            </button>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Modal: Reset Password Confirmation -->
        <div
            x-show="resetModalOpen"
            x-cloak
            class="fixed inset-0 z-50 overflow-y-auto"
            aria-labelledby="modal-title" role="dialog" aria-modal="true"
        >
            <div class="flex items-end justify-center min-h-screen pt-4 px-4 pb-20 text-center sm:block sm:p-0">
                <div x-show="resetModalOpen" x-transition.opacity class="fixed inset-0 bg-slate-900/60 backdrop-blur-xs transition-opacity" @click="resetModalOpen = false"></div>
                <span class="hidden sm:inline-block sm:align-middle sm:h-screen">&#8203;</span>

                <div
                    x-show="resetModalOpen"
                    x-transition.scale.origin.bottom
                    class="inline-block align-bottom bg-white rounded-3xl text-left overflow-hidden shadow-2xl transform transition-all sm:my-8 sm:align-middle sm:max-w-md sm:w-full border border-slate-100"
                >
                    <form action="{{ route('pmb.pendaftar.reset-password', $pendaftar->id) }}" method="POST">
                        @csrf
                        <div class="p-6">
                            <div class="w-12 h-12 rounded-2xl bg-rose-50 text-rose-600 flex items-center justify-center mb-4">
                                <svg class="w-6 h-6" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 7a2 2 0 012 2m4 0a6 6 0 01-7.743 5.743L11 17H9v2H7v2H4a1 1 0 01-1-1v-2.586a1 1 0 01.293-.707l5.964-5.964A6 6 0 1121 9z" />
                                </svg>
                            </div>

                            <h3 class="text-lg font-bold text-slate-800">Reset Password Akun PMB?</h3>
                            <p class="text-xs text-slate-500 mt-1 leading-relaxed">
                                Tindakan ini akan me-reset password akun pendaftar <strong>{{ $pendaftar->name }}</strong>. Password sementara akan disetel sesuai email/nomor kontak pendaftar:
                            </p>

                            <div class="bg-rose-50 border border-rose-200 text-rose-900 rounded-xl p-3 font-mono text-xs font-semibold mt-3 text-center">
                                {{ $pendaftar->email ?: ($pendaftar->whatsapp . '@pmb.cic.ac.id') }}
                            </div>
                        </div>

                        <div class="bg-slate-50 px-6 py-4 flex items-center justify-end gap-2.5 border-t border-slate-100">
                            <button
                                type="button"
                                @click="resetModalOpen = false"
                                class="px-4 py-2 text-xs font-semibold text-slate-600 hover:text-slate-800 hover:bg-slate-200/60 rounded-xl transition"
                            >
                                Batal
                            </button>
                            <button
                                type="submit"
                                class="px-5 py-2 text-xs font-bold text-white bg-rose-600 hover:bg-rose-700 rounded-xl shadow-xs transition"
                            >
                                Ya, Reset Password
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        </div>

        <!-- Modal: Quick Edit Data Pendaftar -->
        <div
            x-show="editModalOpen"
            x-cloak
            class="fixed inset-0 z-50 overflow-y-auto"
            aria-labelledby="modal-title" role="dialog" aria-modal="true"
        >
            <div class="flex items-end justify-center min-h-screen pt-4 px-4 pb-20 text-center sm:block sm:p-0">
                <div x-show="editModalOpen" x-transition.opacity class="fixed inset-0 bg-slate-900/60 backdrop-blur-xs transition-opacity" @click="editModalOpen = false"></div>
                <span class="hidden sm:inline-block sm:align-middle sm:h-screen">&#8203;</span>

                <div
                    x-show="editModalOpen"
                    x-transition.scale.origin.bottom
                    class="inline-block align-bottom bg-white rounded-3xl text-left overflow-hidden shadow-2xl transform transition-all sm:my-8 sm:align-middle sm:max-w-xl sm:w-full border border-slate-100"
                >
                    <form action="{{ route('pmb.pendaftar.update', $pendaftar->id) }}" method="POST">
                        @csrf
                        @method('PUT')

                        <div class="p-6 border-b border-slate-100">
                            <div class="flex items-center justify-between">
                                <h3 class="text-base font-bold text-slate-800">Edit Data Pendaftar</h3>
                                <button type="button" @click="editModalOpen = false" class="text-slate-400 hover:text-slate-600">
                                    <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                                </button>
                            </div>
                            <p class="text-xs text-slate-500 mt-0.5">Perbarui informasi calon mahasiswa baru</p>
                        </div>

                        <div class="p-6 space-y-4 max-h-[70vh] overflow-y-auto">
                            <!-- Nama Lengkap -->
                            <div>
                                <label class="block text-xs font-semibold text-slate-700 mb-1">Nama Lengkap</label>
                                <input type="text" name="name" value="{{ $pendaftar->name }}" required class="w-full text-xs rounded-xl border border-slate-200 px-3.5 py-2.5 focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                            </div>

                            <!-- Email & No HP -->
                            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                                <div>
                                    <label class="block text-xs font-semibold text-slate-700 mb-1">Email</label>
                                    <input type="email" name="email" value="{{ $pendaftar->email }}" class="w-full text-xs rounded-xl border border-slate-200 px-3.5 py-2.5 focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                                </div>
                                <div>
                                    <label class="block text-xs font-semibold text-slate-700 mb-1">No. WhatsApp / HP</label>
                                    <input type="number" name="whatsapp" value="{{ $pendaftar->whatsapp }}" required class="w-full text-xs rounded-xl border border-slate-200 px-3.5 py-2.5 focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                                </div>
                            </div>

                            <!-- Status Formulir & Status Berkas -->
                            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                                <div>
                                    <label class="block text-xs font-semibold text-slate-700 mb-1">Status Formulir</label>
                                    <select name="status_formulir" class="w-full text-xs rounded-xl border border-slate-200 px-3.5 py-2.5 focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                                        <option value="Belum Isi" {{ ($pendaftar->status_formulir ?? 'Belum Isi') === 'Belum Isi' ? 'selected' : '' }}>Belum Isi</option>
                                        <option value="Sudah Isi" {{ $pendaftar->status_formulir === 'Sudah Isi' ? 'selected' : '' }}>Sudah Isi</option>
                                    </select>
                                </div>
                                <div>
                                    <label class="block text-xs font-semibold text-slate-700 mb-1">Status Berkas</label>
                                    <select name="status_berkas" class="w-full text-xs rounded-xl border border-slate-200 px-3.5 py-2.5 focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                                        <option value="Belum Upload" {{ ($pendaftar->status_berkas ?? 'Belum Upload') === 'Belum Upload' ? 'selected' : '' }}>Belum Upload</option>
                                        <option value="Pending" {{ $pendaftar->status_berkas === 'Pending' ? 'selected' : '' }}>Pending</option>
                                        <option value="Sudah Upload" {{ $pendaftar->status_berkas === 'Sudah Upload' ? 'selected' : '' }}>Sudah Upload</option>
                                    </select>
                                </div>
                            </div>

                            <!-- Status Ujian & Nilai Ujian -->
                            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                                <div>
                                    <label class="block text-xs font-semibold text-slate-700 mb-1">Status Ujian</label>
                                    <select name="status_ujian" class="w-full text-xs rounded-xl border border-slate-200 px-3.5 py-2.5 focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                                        <option value="Belum Mengerjakan" {{ ($pendaftar->status_ujian ?? 'Belum Mengerjakan') === 'Belum Mengerjakan' ? 'selected' : '' }}>Belum Mengerjakan</option>
                                        <option value="Sudah Mengerjakan" {{ $pendaftar->status_ujian === 'Sudah Mengerjakan' ? 'selected' : '' }}>Sudah Mengerjakan</option>
                                    </select>
                                </div>
                                <div>
                                    <label class="block text-xs font-semibold text-slate-700 mb-1">Nilai Ujian (0 - 100)</label>
                                    <input type="number" step="0.01" min="0" max="100" name="nilai_ujian" value="{{ $pendaftar->nilai_ujian }}" placeholder="Contoh: 85.50" class="w-full text-xs rounded-xl border border-slate-200 px-3.5 py-2.5 focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                                </div>
                            </div>

                            <!-- Gelombang -->
                            <div>
                                <label class="block text-xs font-semibold text-slate-700 mb-1">Gelombang</label>
                                <input type="text" name="gelombang" value="{{ $pendaftar->gelombang ?? '- Data Lama' }}" class="w-full text-xs rounded-xl border border-slate-200 px-3.5 py-2.5 focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                            </div>

                            <!-- Tahun Akademik -->
                            <div>
                                <label class="block text-xs font-semibold text-slate-700 mb-1">Tahun Akademik</label>
                                <select name="academic_year_id" class="w-full text-xs rounded-xl border border-slate-200 px-3.5 py-2.5 focus:border-blue-500 focus:ring-2 focus:ring-blue-100 bg-white">
                                    <option value="">-- Pilih Tahun Akademik --</option>
                                    @foreach($tahunAkademiks ?? \App\Models\TahunAkademik::orderBy('nama', 'desc')->get() as $ta)
                                        <option value="{{ $ta->id }}" {{ ($pendaftar->academic_year_id ?? '') == $ta->id ? 'selected' : '' }}>
                                            {{ $ta->nama }} {{ $ta->status === 'Aktif' ? '(Aktif)' : '' }}
                                        </option>
                                    @endforeach
                                </select>
                            </div>

                            <!-- Catatan -->
                            <div>
                                <label class="block text-xs font-semibold text-slate-700 mb-1">Catatan</label>
                                <textarea name="notes" rows="2" class="w-full text-xs rounded-xl border border-slate-200 px-3.5 py-2.5">{{ $pendaftar->notes }}</textarea>
                            </div>
                        </div>

                        <div class="bg-slate-50 px-6 py-4 flex items-center justify-end gap-2.5 border-t border-slate-100">
                            <button type="button" @click="editModalOpen = false" class="px-4 py-2 text-xs font-semibold text-slate-600 hover:bg-slate-200/60 rounded-xl transition">
                                Batal
                            </button>
                            <button type="submit" class="px-5 py-2 text-xs font-bold text-white bg-blue-600 hover:bg-blue-700 rounded-xl shadow-xs transition">
                                Simpan Perubahan
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        </div>

        <!-- Toast Notification Feedback Popup -->
        <div x-show="toastMessage" x-cloak class="fixed bottom-6 right-6 z-50 flex items-center gap-3 px-4 py-3 rounded-2xl shadow-xl text-xs font-semibold text-white transition-all transform"
             :class="toastType === 'success' ? 'bg-emerald-600 shadow-emerald-600/30' : (toastType === 'error' ? 'bg-rose-600 shadow-rose-600/30' : 'bg-blue-600 shadow-blue-600/30')">
            <svg class="w-4 h-4 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z" />
            </svg>
            <span x-text="toastMessage"></span>
            <button type="button" @click="toastMessage = ''" class="ml-2 hover:opacity-75 font-bold text-sm cursor-pointer">&times;</button>
        </div>

    </div>

    <!-- Midtrans Snap Client Script -->
    <script src="{{ $snapJsUrl }}" data-client-key="{{ $midtransClientKey }}"></script>
</x-app-layout>
