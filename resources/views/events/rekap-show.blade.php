@php
    $pageTitle = 'Detail Event & Absensi QR';
    $eventTitle = $event->name ?: ($event->nama ?: 'Kegiatan PMB');
    $registered = $event->effective_registered_count;
    $attended = $event->attended_count;
    $absent = $event->absent_count;
    $pct = $event->attendance_percentage;
    $calonMaba = $event->effective_calon_mahasiswa_count;
    $qrCorporateUrl = route('presensi.corporate.qr', $event->qr_code);
@endphp

<x-app-layout :title="$eventTitle . ' - Detail Rekap Event'">
    <div class="space-y-6" x-data="{
        tab: 'participants',
        copiedLink: false,
        copiedCorpLink: false,
        copiedToken: false,
        copyText(text, type) {
            navigator.clipboard.writeText(text);
            if (type === 'link') { this.copiedLink = true; setTimeout(() => this.copiedLink = false, 2000); }
            else if (type === 'corp') { this.copiedCorpLink = true; setTimeout(() => this.copiedCorpLink = false, 2000); }
            else { this.copiedToken = true; setTimeout(() => this.copiedToken = false, 2000); }
        },
        downloadQr(containerId, filename) {
            const container = document.getElementById(containerId);
            if (!container) return;
            const srcCanvas = container.querySelector('canvas');
            const srcImg = container.querySelector('img');
            let dataUrl = null;
            if (srcCanvas) {
                const pad = 16;
                const out = document.createElement('canvas');
                out.width = srcCanvas.width + pad * 2;
                out.height = srcCanvas.height + pad * 2;
                const ctx = out.getContext('2d');
                ctx.fillStyle = '#ffffff';
                ctx.fillRect(0, 0, out.width, out.height);
                ctx.drawImage(srcCanvas, pad, pad);
                dataUrl = out.toDataURL('image/png');
            } else if (srcImg && srcImg.src) {
                dataUrl = srcImg.src;
            }
            if (!dataUrl) return;
            const link = document.createElement('a');
            link.download = filename;
            link.href = dataUrl;
            link.click();
        }
    }">
        @if(session('success'))
            <div class="bg-emerald-50 border border-emerald-200 text-emerald-800 px-4 py-3 rounded-xl text-sm font-medium">
                {{ session('success') }}
            </div>
        @endif
        @if(session('error'))
            <div class="bg-amber-50 border border-amber-200 text-amber-900 px-4 py-3 rounded-xl text-sm font-medium">
                {{ session('error') }}
            </div>
        @endif
        @if($errors->any())
            <div class="bg-rose-50 border border-rose-200 text-rose-700 px-4 py-3 rounded-xl text-sm font-medium">
                <ul class="list-disc list-inside space-y-1">
                    @foreach($errors->all() as $err)
                        <li>{{ $err }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        <!-- Header -->
        <div class="flex flex-col lg:flex-row lg:items-center justify-between gap-4 bg-white p-5 sm:p-6 rounded-2xl border border-slate-200/80 shadow-xs">
            <div class="space-y-1">
                <div class="flex items-center gap-2 text-xs text-slate-500">
                    <a href="{{ route('events.rekap.index') }}" class="text-indigo-600 hover:underline font-semibold">&larr; Kembali ke Rekap Event</a>
                    <span>/</span>
                    <span>{{ $event->type?->nama ?? 'Kegiatan PMB' }}</span>
                </div>
                <h1 class="text-xl sm:text-2xl font-extrabold text-slate-900 tracking-tight">{{ $eventTitle }}</h1>
                <p class="text-xs sm:text-sm text-slate-500">
                    {{ \Carbon\Carbon::parse($event->tanggal ?: $event->tanggal_mulai)->translatedFormat('d F Y') }}
                    • {{ $event->lokasi ?: '-' }}
                    • Penanggung Jawab: <strong class="text-slate-700">{{ $event->penanggung_jawab_label }}</strong>
                </p>
            </div>
            <div class="flex flex-wrap items-center gap-2">
                <a href="{{ route('events.rekap.export', ['search' => $eventTitle]) }}" target="_blank" class="px-3.5 py-2 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white font-semibold text-xs transition shadow-xs">
                    Export Excel (.xlsx)
                </a>
                <a href="{{ $qrScanUrl }}" target="_blank" class="px-3.5 py-2 rounded-xl bg-indigo-600 hover:bg-indigo-700 text-white font-semibold text-xs transition shadow-xs">
                    Buka Form Absensi QR
                </a>
            </div>
        </div>

        <!-- Ringkasan Kehadiran & Capaian -->
        <div class="grid grid-cols-2 lg:grid-cols-5 gap-4">
            <div class="bg-white p-4 rounded-2xl border border-slate-200/80 shadow-xs">
                <div class="text-[11px] font-bold uppercase text-slate-400">Terdaftar</div>
                <div class="text-2xl font-black text-blue-700 mt-1">{{ number_format($registered) }}</div>
                @if($event->participants_count === 0 && ($event->jumlah_peserta ?? 0) > 0)
                    <div class="text-[10px] text-slate-400 mt-0.5">Data input manual lama</div>
                @endif
            </div>
            <div class="bg-white p-4 rounded-2xl border border-emerald-200 shadow-xs">
                <div class="text-[11px] font-bold uppercase text-emerald-600">Hadir (Scan QR)</div>
                <div class="text-2xl font-black text-emerald-700 mt-1">{{ number_format($attended) }}</div>
            </div>
            <div class="bg-white p-4 rounded-2xl border border-slate-200/80 shadow-xs">
                <div class="text-[11px] font-bold uppercase text-slate-400">Belum / Tidak Hadir</div>
                <div class="text-2xl font-black text-slate-700 mt-1">{{ number_format($absent) }}</div>
            </div>
            <div class="bg-white p-4 rounded-2xl border border-amber-200 shadow-xs">
                <div class="text-[11px] font-bold uppercase text-amber-600">Persentase Kehadiran</div>
                <div class="text-2xl font-black text-amber-700 mt-1">{{ number_format($pct, 1) }}%</div>
            </div>
            <div class="bg-white p-4 rounded-2xl border border-indigo-200 shadow-xs">
                <div class="text-[11px] font-bold uppercase text-indigo-600">Calon Mahasiswa Terhubung</div>
                <div class="text-2xl font-black text-indigo-700 mt-1">{{ number_format($calonMaba) }}</div>
            </div>
        </div>

        <!-- Panel QR Code Absensi & Informasi Rekap -->
        <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
            <div class="bg-white p-5 rounded-2xl border border-slate-200/80 shadow-xs space-y-4">
                <div>
                    <h2 class="text-sm font-bold text-slate-900 uppercase tracking-wider">QR Code Absensi Event</h2>
                    <p class="text-xs text-slate-500 mt-0.5">Peserta scan QR / buka tautan berikut agar otomatis tercatat hadir &amp; terhubung sebagai prospek.</p>
                </div>
                <div class="bg-slate-50 border border-slate-200 rounded-xl p-4 flex flex-col items-center text-center space-y-3">
                    <div class="p-3 bg-white rounded-xl border border-slate-200 shadow-2xs">
                        <div class="font-mono text-sm font-black tracking-wider text-slate-900">{{ $event->qr_code }}</div>
                    </div>
                    <div class="w-full grid grid-cols-2 gap-2.5">
                        <div class="bg-white p-2.5 rounded-xl border border-slate-200 flex flex-col items-center gap-2">
                            <span class="text-[10px] font-bold text-indigo-700 uppercase">QR Presensi Siswa</span>
                            <div id="qr-canvas-siswa" class="w-28 h-28 flex items-center justify-center"></div>
                            <button type="button" @click="downloadQr('qr-canvas-siswa', 'qr-siswa-{{ $event->qr_code }}.png')" class="w-full px-2 py-1.5 rounded-lg bg-indigo-50 hover:bg-indigo-100 text-indigo-700 border border-indigo-200 text-[11px] font-bold cursor-pointer">
                                Download PNG
                            </button>
                        </div>
                        <div class="bg-white p-2.5 rounded-xl border border-slate-200 flex flex-col items-center gap-2">
                            <span class="text-[10px] font-bold text-emerald-700 uppercase">QR Corporate</span>
                            <div id="qr-canvas-corp" class="w-28 h-28 flex items-center justify-center"></div>
                            <button type="button" @click="downloadQr('qr-canvas-corp', 'qr-corporate-{{ $event->qr_code }}.png')" class="w-full px-2 py-1.5 rounded-lg bg-emerald-50 hover:bg-emerald-100 text-emerald-700 border border-emerald-200 text-[11px] font-bold cursor-pointer">
                                Download PNG
                            </button>
                        </div>
                    </div>
                    <div class="w-full text-[11px] text-slate-600 break-all bg-white p-2.5 rounded-lg border border-slate-100 text-left space-y-1.5">
                        <div>
                            <span class="block text-[10px] font-bold text-slate-400 uppercase">Presensi Siswa / Sekolah</span>
                            <span>{{ $qrScanUrl }}</span>
                        </div>
                        <div class="pt-1 border-t border-slate-100">
                            <span class="block text-[10px] font-bold text-slate-400 uppercase">Presensi Corporate</span>
                            <span>{{ $qrCorporateUrl }}</span>
                        </div>
                    </div>
                    <div class="flex flex-wrap justify-center gap-2">
                        <button type="button" @click="copyText('{{ $event->qr_code }}', 'token')" class="px-3 py-1.5 rounded-lg bg-slate-800 hover:bg-slate-900 text-white text-xs font-semibold cursor-pointer">
                            <span x-text="copiedToken ? 'Token Tersalin!' : 'Salin Token QR'"></span>
                        </button>
                        <button type="button" @click="copyText('{{ $qrScanUrl }}', 'link')" class="px-3 py-1.5 rounded-lg bg-indigo-600 hover:bg-indigo-700 text-white text-xs font-semibold cursor-pointer">
                            <span x-text="copiedLink ? 'Tautan Siswa Tersalin!' : 'Salin Link Siswa'"></span>
                        </button>
                        <button type="button" @click="copyText('{{ $qrCorporateUrl }}', 'corp')" class="px-3 py-1.5 rounded-lg bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-semibold cursor-pointer">
                            <span x-text="copiedCorpLink ? 'Tautan Corporate Tersalin!' : 'Salin Link Corporate'"></span>
                        </button>
                    </div>
                </div>
                <div class="text-xs space-y-1.5 border-t border-slate-100 pt-3">
                    <div><span class="text-slate-400">Hasil &amp; Capaian:</span> <span class="font-semibold text-slate-800">{{ $event->hasil_capaian ?: '-' }}</span></div>
                    <div><span class="text-slate-400">Evaluasi / Catatan:</span> <span class="text-slate-700">{{ $event->evaluasi_catatan ?: ($event->deskripsi ?: '-') }}</span></div>
                    @if($event->dokumentasi)
                        <div>
                            <a href="{{ \Illuminate\Support\Facades\Storage::url($event->dokumentasi) }}" target="_blank" class="inline-flex items-center gap-1 text-blue-600 font-semibold hover:underline">
                                Lihat Dokumentasi Kegiatan
                            </a>
                        </div>
                    @endif
                </div>
            </div>

            <!-- Kelola Peserta & Check-in QR -->
            <div class="lg:col-span-2 space-y-6">
                @can('update', $event)
                <!-- Form Gabungan Daftarkan & Check-in Peserta Event -->
                <div class="bg-white p-5 rounded-2xl border border-slate-200/80 shadow-xs">
                    <div class="flex flex-wrap items-center justify-between gap-2 mb-3">
                        <div>
                            <h3 class="text-sm font-bold text-slate-900">Daftarkan &amp; Check-in Peserta Event</h3>
                            <p class="text-[11px] text-slate-500">Pilih dari Prospek CRM atau isi peserta baru. Centang opsi hadir bila peserta langsung melakukan check-in di lokasi.</p>
                        </div>
                        <span class="px-2.5 py-1 rounded-lg bg-slate-100 text-slate-700 text-[11px] font-mono font-bold">{{ $event->qr_code }}</span>
                    </div>
                    <form action="{{ route('events.rekap.participants.store', $event->id) }}" method="POST" class="space-y-3 text-xs">
                        @csrf
                        <input type="hidden" name="qr_code" value="{{ $event->qr_code }}">
                        <div>
                            <label class="block font-semibold text-slate-700 mb-1">Dari Prospek CRM (Opsional)</label>
                            <select name="prospek_id" class="w-full px-3 py-2 rounded-xl border border-slate-200 bg-slate-50">
                                <option value="">-- Atau isi data peserta baru di bawah --</option>
                                @foreach($availableProspeks as $pr)
                                    <option value="{{ $pr->id }}">{{ $pr->pic ?: $pr->name }} ({{ $pr->whatsapp }})</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-2.5">
                            <div>
                                <label class="block font-semibold text-slate-700 mb-1">Nama Peserta</label>
                                <input type="text" name="nama" placeholder="Nama lengkap peserta" class="w-full px-3 py-2 rounded-xl border border-slate-200 bg-slate-50">
                            </div>
                            <div>
                                <label class="block font-semibold text-slate-700 mb-1">No. WhatsApp</label>
                                <input type="text" name="no_whatsapp" placeholder="+628123456789" class="w-full px-3 py-2 rounded-xl border border-slate-200 bg-slate-50">
                            </div>
                            <div>
                                <label class="block font-semibold text-slate-700 mb-1">Sekolah / Instansi</label>
                                <input type="text" name="asal_instansi" placeholder="SMAN / Instansi" class="w-full px-3 py-2 rounded-xl border border-slate-200 bg-slate-50">
                            </div>
                            <div>
                                <label class="block font-semibold text-slate-700 mb-1">Prodi Minat</label>
                                <select name="prodi_id" class="w-full px-3 py-2 rounded-xl border border-slate-200 bg-slate-50">
                                    <option value="">-- Pilih Prodi --</option>
                                    @foreach($prodis as $prodi)
                                        <option value="{{ $prodi->id }}">{{ $prodi->jenjang }} {{ $prodi->nama }}</option>
                                    @endforeach
                                </select>
                            </div>
                        </div>
                        <div class="flex flex-wrap items-center gap-4 pt-1">
                            <label class="flex items-center gap-2 text-slate-600 cursor-pointer">
                                <input type="checkbox" name="create_prospek" value="1" checked class="rounded border-slate-300 text-indigo-600">
                                <span>Otomatis hubungkan / buat Prospek PMB</span>
                            </label>
                            <label class="flex items-center gap-2 text-emerald-700 font-semibold cursor-pointer">
                                <input type="checkbox" name="check_in_now" value="1" class="rounded border-slate-300 text-emerald-600">
                                <span>Langsung catat Hadir (Check-in Event)</span>
                            </label>
                        </div>
                        <button type="submit" class="w-full sm:w-auto px-5 py-2 rounded-xl bg-blue-600 hover:bg-blue-700 text-white font-semibold cursor-pointer">
                            + Simpan Peserta Event
                        </button>
                    </form>
                </div>
                @endcan

                <!-- Tabel Daftar Peserta -->
                <div class="bg-white rounded-2xl border border-slate-200/80 shadow-xs overflow-hidden">
                    <div class="px-5 py-4 border-b border-slate-100 flex items-center justify-between">
                        <div>
                            <h3 class="text-sm font-bold text-slate-900">Daftar Peserta &amp; Waktu Scan QR</h3>
                            <p class="text-xs text-slate-500">Setiap peserta hanya dihitung hadir satu kali per event meskipun melakukan scan berulang.</p>
                        </div>
                        <span class="px-2.5 py-1 rounded-lg bg-slate-100 text-slate-700 text-xs font-bold">{{ $event->participants->count() }} Peserta</span>
                    </div>
                    <div class="overflow-x-auto">
                        <table class="w-full text-left border-collapse text-xs">
                            <thead>
                                <tr class="bg-slate-50 border-b border-slate-200 text-[11px] font-bold text-slate-500 uppercase">
                                    <th class="px-4 py-3">Peserta</th>
                                    <th class="px-4 py-3">Instansi / Prodi</th>
                                    <th class="px-4 py-3">Prospek Terhubung</th>
                                    <th class="px-4 py-3">Status Kehadiran</th>
                                    <th class="px-4 py-3">Waktu Scan QR</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-100">
                                @forelse($event->participants as $part)
                                    <tr class="hover:bg-slate-50/60">
                                        <td class="px-4 py-3">
                                            <div class="font-bold text-slate-900">{{ $part->nama }}</div>
                                            <div class="text-[11px] text-slate-500">{{ $part->no_whatsapp }}</div>
                                        </td>
                                        <td class="px-4 py-3">
                                            <div class="text-slate-800 font-medium">{{ $part->asal_instansi ?: '-' }}</div>
                                            <div class="text-[11px] text-slate-500">{{ $part->prodi ? ($part->prodi->jenjang . ' ' . $part->prodi->nama) : '-' }}</div>
                                        </td>
                                        <td class="px-4 py-3">
                                            @if($part->prospek)
                                                <a href="{{ route('prospek.show', $part->prospek->id) }}" class="text-indigo-600 font-semibold hover:underline">
                                                    {{ $part->prospek->pic ?: $part->prospek->name }} ({{ $part->prospek->status }})
                                                </a>
                                            @else
                                                <span class="text-slate-400">-</span>
                                            @endif
                                        </td>
                                        <td class="px-4 py-3">
                                            @if($part->status_kehadiran === \App\Models\EventParticipant::STATUS_HADIR)
                                                <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-[11px] font-bold bg-emerald-50 text-emerald-700 border border-emerald-200">Hadir (Scan QR)</span>
                                            @else
                                                <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-[11px] font-bold bg-amber-50 text-amber-700 border border-amber-200">Terdaftar (Belum Scan)</span>
                                            @endif
                                        </td>
                                        <td class="px-4 py-3 text-slate-600">
                                            @if($part->attended_at)
                                                <div class="font-semibold text-slate-800">{{ $part->attended_at->format('d M Y, H:i') }} WIB</div>
                                                <div class="text-[10px] text-slate-400">{{ $part->qr_token_used ?: $part->attendance_source }}</div>
                                            @else
                                                <div class="flex items-center gap-2">
                                                    <span class="text-slate-400">Belum scan</span>
                                                    @can('update', $event)
                                                    <form action="{{ route('events.rekap.scan-qr', $event->id) }}" method="POST" class="inline">
                                                        @csrf
                                                        <input type="hidden" name="qr_code" value="{{ $event->qr_code }}">
                                                        <input type="hidden" name="participant_id" value="{{ $part->id }}">
                                                        <button type="submit" class="px-2 py-0.5 rounded bg-emerald-600 hover:bg-emerald-700 text-white text-[10px] font-bold cursor-pointer">
                                                            Tandai Hadir
                                                        </button>
                                                    </form>
                                                    @endcan
                                                </div>
                                            @endif
                                        </td>
                                    </tr>
                                @empty
                                    <tr>
                                        <td colspan="5" class="px-4 py-8 text-center text-slate-400">
                                            Belum ada peserta terdaftar secara individual pada event ini.
                                        </td>
                                    </tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <script src="{{ asset('js/qrcode.min.js') }}"></script>
    <script>
        document.addEventListener('DOMContentLoaded', function () {
            if (typeof QRCode === 'undefined') return;
            const siswaEl = document.getElementById('qr-canvas-siswa');
            const corpEl = document.getElementById('qr-canvas-corp');
            if (siswaEl) {
                new QRCode(siswaEl, {
                    text: @json($qrScanUrl),
                    width: 112,
                    height: 112,
                    colorDark: '#0f172a',
                    colorLight: '#ffffff',
                    correctLevel: QRCode.CorrectLevel.M
                });
            }
            if (corpEl) {
                new QRCode(corpEl, {
                    text: @json($qrCorporateUrl),
                    width: 112,
                    height: 112,
                    colorDark: '#0f172a',
                    colorLight: '#ffffff',
                    correctLevel: QRCode.CorrectLevel.M
                });
            }
        });
    </script>
</x-app-layout>
