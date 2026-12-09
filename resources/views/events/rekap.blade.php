@php
    $pageTitle = 'Rekap Event & Kegiatan';
@endphp

<x-app-layout :title="'Rekap Event & Kegiatan - CRM UCIC'">
    <div class="space-y-6" x-data="{
        modalTambah: false,
        modalDetail: false,
        modalRecap: false,
        detailEvent: null,
        recapEvent: null,
        openDetail(evt) {
            this.detailEvent = evt;
            this.modalDetail = true;
        },
        openRecap(evt) {
            this.recapEvent = evt;
            this.modalRecap = true;
        },
        formatDate(val) {
            if (!val) return '-';
            if (typeof val === 'string') {
                if (val.includes('T')) return val.split('T')[0];
                if (val.length >= 10) return val.substring(0, 10);
            }
            return val;
        },
        formatTime(val) {
            if (!val) return '-';
            if (typeof val === 'string' && val.includes('T')) return val.split('T')[1].substring(0, 5);
            if (typeof val === 'string' && val.includes(' ')) return val.split(' ')[1].substring(0, 5);
            return String(val).substring(0, 5);
        }
    }">

        <!-- Page Header -->
        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4 bg-white p-5 sm:p-6 rounded-2xl border border-slate-200/80 shadow-xs">
            <div>
                <h2 class="text-xl sm:text-2xl font-bold text-slate-900 tracking-tight">Rekap Event &amp; Kegiatan PMB</h2>
                <p class="text-xs sm:text-sm text-slate-500 mt-1">Pemantauan kegiatan, jumlah peserta, perolehan calon mahasiswa, hasil capaian, dan evaluasi tim.</p>
            </div>
            <div class="flex flex-wrap items-center gap-2">
                <a
                    href="{{ route('events.rekap.export', request()->query()) }}"
                    class="inline-flex items-center gap-2 px-3.5 py-2.5 bg-emerald-600 hover:bg-emerald-700 text-white rounded-xl text-xs font-semibold transition shadow-xs cursor-pointer"
                    title="Export Excel Rekap Event (.xlsx)"
                >
                    <svg class="w-4 h-4 text-emerald-100" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 10v6m0 0l-3-3m3 3l3-3m2 8H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z" />
                    </svg>
                    <span>Export Excel (.xlsx)</span>
                </a>

                @can('create', \App\Models\Event::class)
                <button
                    type="button"
                    @click="modalTambah = true"
                    class="inline-flex items-center gap-2 px-4 py-2.5 bg-blue-600 hover:bg-blue-700 text-white rounded-xl text-xs font-semibold transition shadow-sm cursor-pointer"
                >
                    <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M12 4v16m8-8H4" /></svg>
                    <span>Tambah Kegiatan</span>
                </button>
                @endcan
            </div>
        </div>

        <!-- Summary Cards -->
        <div class="grid grid-cols-2 lg:grid-cols-5 gap-4">
            <div class="bg-white p-4 sm:p-5 rounded-2xl border border-slate-200/80 shadow-xs">
                <div class="text-[11px] font-bold text-slate-400 uppercase tracking-wider">Total Kegiatan</div>
                <div class="text-2xl sm:text-3xl font-extrabold text-slate-900 mt-1">{{ number_format($summary['total_kegiatan']) }}</div>
                <div class="text-xs text-slate-500 mt-1">Sesuai filter aktif</div>
            </div>
            <div class="bg-white p-4 sm:p-5 rounded-2xl border border-emerald-200/80 shadow-xs">
                <div class="text-[11px] font-bold text-emerald-600 uppercase tracking-wider">Kegiatan Selesai</div>
                <div class="text-2xl sm:text-3xl font-extrabold text-emerald-700 mt-1">{{ number_format($summary['kegiatan_selesai']) }}</div>
                <div class="text-xs text-slate-500 mt-1">{{ number_format($summary['kegiatan_terjadwal']) }} terjadwal / berjalan</div>
            </div>
            <div class="bg-white p-4 sm:p-5 rounded-2xl border border-blue-200/80 shadow-xs">
                <div class="text-[11px] font-bold text-blue-600 uppercase tracking-wider">Peserta Terdaftar</div>
                <div class="text-2xl sm:text-3xl font-extrabold text-blue-700 mt-1">{{ number_format($summary['total_peserta']) }}</div>
                <div class="text-xs text-slate-500 mt-1">Tidak hadir: {{ number_format($summary['total_tidak_hadir'] ?? 0) }}</div>
            </div>
            <div class="bg-white p-4 sm:p-5 rounded-2xl border border-teal-200/80 shadow-xs">
                <div class="text-[11px] font-bold text-teal-600 uppercase tracking-wider">Hadir (Scan QR)</div>
                <div class="text-2xl sm:text-3xl font-extrabold text-teal-700 mt-1">{{ number_format($summary['total_hadir'] ?? 0) }}</div>
                @php
                    $avgRateSummary = ($summary['total_peserta'] ?? 0) > 0
                        ? round((($summary['total_hadir'] ?? 0) / $summary['total_peserta']) * 100, 1)
                        : 0;
                @endphp
                <div class="text-xs text-slate-500 mt-1">Kehadiran {{ number_format($avgRateSummary, 1) }}%</div>
            </div>
            <div class="bg-white p-4 sm:p-5 rounded-2xl border border-indigo-200/80 shadow-xs">
                <div class="text-[11px] font-bold text-indigo-600 uppercase tracking-wider">Calon Mahasiswa</div>
                <div class="text-2xl sm:text-3xl font-extrabold text-indigo-700 mt-1">{{ number_format($summary['total_calon_mahasiswa']) }}</div>
                <div class="text-xs text-slate-500 mt-1">Prospek terjaring</div>
            </div>
        </div>

        <!-- Filter Form -->
        <form method="GET" action="{{ route('events.rekap.index') }}" class="bg-white p-4 sm:p-5 rounded-2xl border border-slate-200/80 shadow-xs space-y-3">
            <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-6 gap-3 text-xs">
                <div>
                    <label class="block text-[11px] font-bold text-slate-500 uppercase mb-1">Dari Tanggal</label>
                    <input type="date" name="from_date" value="{{ $filters['from_date'] ?? '' }}" class="w-full px-3 py-2 rounded-xl border border-slate-200 bg-slate-50 focus:bg-white focus:outline-none focus:border-blue-500">
                </div>
                <div>
                    <label class="block text-[11px] font-bold text-slate-500 uppercase mb-1">Sampai Tanggal</label>
                    <input type="date" name="to_date" value="{{ $filters['to_date'] ?? '' }}" class="w-full px-3 py-2 rounded-xl border border-slate-200 bg-slate-50 focus:bg-white focus:outline-none focus:border-blue-500">
                </div>
                <div>
                    <label class="block text-[11px] font-bold text-slate-500 uppercase mb-1">Jenis Kegiatan</label>
                    <select name="type_id" class="w-full px-3 py-2 rounded-xl border border-slate-200 bg-slate-50 focus:bg-white focus:outline-none focus:border-blue-500">
                        <option value="all">Semua Jenis</option>
                        @foreach($eventTypes as $t)
                            <option value="{{ $t->id }}" {{ ($filters['type_id'] ?? '') == $t->id ? 'selected' : '' }}>{{ $t->nama }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="block text-[11px] font-bold text-slate-500 uppercase mb-1">Penanggung Jawab</label>
                    <select name="penanggung_jawab_id" class="w-full px-3 py-2 rounded-xl border border-slate-200 bg-slate-50 focus:bg-white focus:outline-none focus:border-blue-500">
                        <option value="all">Semua Petugas</option>
                        @foreach($picOptions as $pic)
                            <option value="{{ $pic->id }}" {{ ($filters['penanggung_jawab_id'] ?? '') == $pic->id ? 'selected' : '' }}>{{ $pic->name }} ({{ $pic->role }})</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="block text-[11px] font-bold text-slate-500 uppercase mb-1">Status</label>
                    <select name="status" class="w-full px-3 py-2 rounded-xl border border-slate-200 bg-slate-50 focus:bg-white focus:outline-none focus:border-blue-500">
                        <option value="all">Semua Status</option>
                        @foreach(['Scheduled' => 'Terjadwal', 'Rencana' => 'Rencana', 'Sedang Berjalan' => 'Sedang Berjalan', 'Selesai' => 'Selesai', 'Completed' => 'Completed', 'Cancelled' => 'Dibatalkan'] as $stVal => $stLabel)
                            <option value="{{ $stVal }}" {{ ($filters['status'] ?? '') === $stVal ? 'selected' : '' }}>{{ $stLabel }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="block text-[11px] font-bold text-slate-500 uppercase mb-1">Cari Kegiatan / Lokasi</label>
                    <input type="text" name="search" value="{{ $filters['search'] ?? '' }}" placeholder="Nama event, lokasi, hasil..." class="w-full px-3 py-2 rounded-xl border border-slate-200 bg-slate-50 focus:bg-white focus:outline-none focus:border-blue-500">
                </div>
            </div>
            <div class="flex flex-wrap items-center justify-end gap-2 pt-1">
                <a href="{{ route('events.rekap.index') }}" class="px-3.5 py-2 rounded-xl border border-slate-200 text-slate-600 hover:bg-slate-50 text-xs font-semibold transition">Reset Filter</a>
                <button type="submit" class="px-4 py-2 rounded-xl bg-blue-600 hover:bg-blue-700 text-white text-xs font-semibold transition cursor-pointer">Terapkan Filter</button>
            </div>
        </form>

        <!-- Data Table -->
        <div class="bg-white border border-slate-200 rounded-2xl shadow-xs overflow-hidden">
            <div class="overflow-x-auto">
                <table class="w-full text-left border-collapse text-xs sm:text-sm">
                    <thead>
                        <tr class="bg-slate-50/90 border-b border-slate-200 text-[11px] font-bold text-slate-500 uppercase tracking-wider">
                            <th class="px-4 py-3.5 w-10 text-center">No</th>
                            <th class="px-4 py-3.5">Kegiatan &amp; Jenis</th>
                            <th class="px-4 py-3.5">Tanggal &amp; Lokasi</th>
                            <th class="px-4 py-3.5">Penanggung Jawab / Tim</th>
                            <th class="px-4 py-3.5 text-center">Terdaftar</th>
                            <th class="px-4 py-3.5 text-center">Hadir (QR)</th>
                            <th class="px-4 py-3.5 text-center">Calon Maba</th>
                            <th class="px-4 py-3.5">Hasil &amp; Capaian</th>
                            <th class="px-4 py-3.5">Status</th>
                            <th class="px-4 py-3.5 text-center">Aksi</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @forelse($events as $index => $event)
                            <tr class="hover:bg-slate-50/60 transition">
                                <td class="px-4 py-3.5 text-center text-slate-500 font-medium">{{ $events->firstItem() + $index }}</td>
                                <td class="px-4 py-3.5">
                                    <div class="font-bold text-slate-900">{{ $event->name ?: $event->nama }}</div>
                                    <div class="text-xs text-slate-500 mt-0.5">{{ $event->type?->nama ?? '-' }}</div>
                                    @if($event->dokumentasi)
                                        <a href="{{ \Illuminate\Support\Facades\Storage::url($event->dokumentasi) }}" target="_blank" class="inline-flex items-center gap-1 mt-1 text-[11px] font-semibold text-blue-600 hover:underline">
                                            <svg class="w-3.5 h-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15.172 7l-6.586 6.586a2 2 0 102.828 2.828l6.414-6.586a4 4 0 00-5.656-5.656l-6.415 6.585a6 6 0 108.486 8.486L20.5 13" /></svg>
                                            Dokumentasi
                                        </a>
                                    @endif
                                </td>
                                <td class="px-4 py-3.5">
                                    <div class="font-semibold text-slate-800">{{ \Carbon\Carbon::parse($event->tanggal ?: $event->tanggal_mulai)->translatedFormat('d M Y') }}</div>
                                    <div class="text-xs text-slate-500">{{ $event->lokasi ?: '-' }}</div>
                                </td>
                                <td class="px-4 py-3.5">
                                    <div class="font-semibold text-slate-800">{{ $event->penanggung_jawab_label }}</div>
                                    <div class="text-[11px] text-slate-500 line-clamp-2">{{ $event->tim_pelaksana_label }}</div>
                                </td>
                                <td class="px-4 py-3.5 text-center">
                                    <div class="font-bold text-blue-700">{{ number_format($event->effective_registered_count) }}</div>
                                    <div class="text-[10px] text-slate-400">Tdk hadir: {{ number_format($event->absent_count) }}</div>
                                </td>
                                <td class="px-4 py-3.5 text-center">
                                    <div class="font-bold text-emerald-700">{{ number_format($event->attended_count) }}</div>
                                    <div class="text-[10px] font-semibold text-emerald-600">{{ number_format($event->attendance_percentage, 1) }}%</div>
                                </td>
                                <td class="px-4 py-3.5 text-center font-bold text-indigo-700">{{ number_format($event->effective_calon_mahasiswa_count) }}</td>
                                <td class="px-4 py-3.5 max-w-[220px]">
                                    <div class="text-xs text-slate-700 line-clamp-2">{{ $event->hasil_capaian ?: '-' }}</div>
                                    @if($event->evaluasi_catatan)
                                        <div class="text-[11px] text-slate-400 italic line-clamp-1 mt-0.5">{{ $event->evaluasi_catatan }}</div>
                                    @endif
                                </td>
                                <td class="px-4 py-3.5">
                                    @if(in_array($event->status, ['Selesai', 'Completed']))
                                        <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-[11px] font-semibold bg-emerald-50 text-emerald-700 border border-emerald-200">{{ $event->status }}</span>
                                    @elseif(in_array($event->status, ['Cancelled', 'Batal']))
                                        <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-[11px] font-semibold bg-rose-50 text-rose-700 border border-rose-200">{{ $event->status }}</span>
                                    @else
                                        <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-[11px] font-semibold bg-blue-50 text-blue-700 border border-blue-200">{{ $event->status ?: 'Terjadwal' }}</span>
                                    @endif
                                </td>
                                <td class="px-4 py-3.5 text-center">
                                    <div class="inline-flex items-center gap-1">
                                        <a href="{{ route('events.rekap.show', $event->id) }}" class="p-1.5 text-slate-400 hover:text-indigo-600 transition cursor-pointer" title="Halaman Detail &amp; Peserta QR">
                                            <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0z" /></svg>
                                        </a>
                                        <button type="button" @click='openDetail(@json($event))' class="p-1.5 text-slate-400 hover:text-emerald-600 transition cursor-pointer" title="Ringkasan Cepat">
                                            <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z" /><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z" /></svg>
                                        </button>
                                        @can('update', $event)
                                        <button type="button" @click='openRecap(@json($event))' class="p-1.5 text-slate-400 hover:text-blue-600 transition cursor-pointer" title="Update Hasil &amp; Capaian">
                                            <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z" /></svg>
                                        </button>
                                        @endcan
                                        @can('delete', $event)
                                        @if(in_array(strtolower(auth()->user()->role), ['eo', 'admin']))
                                        <form action="{{ strtolower(auth()->user()->role) === 'eo' ? route('eo.events.destroy', $event->id) : route('admin.events.destroy', $event->id) }}" method="POST" class="inline-block" onsubmit="return confirm('Hapus event ini?')">
                                            @csrf
                                            @method('DELETE')
                                            <input type="hidden" name="redirect_to" value="rekap">
                                            <button type="submit" class="p-1.5 text-slate-400 hover:text-rose-600 transition cursor-pointer" title="Hapus Kegiatan">
                                                <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16" /></svg>
                                            </button>
                                        </form>
                                        @endif
                                        @endcan
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="10" class="px-5 py-10 text-center text-slate-400">
                                    Belum ada data event/kegiatan sesuai filter yang dipilih.
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            @if($events->hasPages())
                <div class="px-5 py-4 border-t border-slate-100 bg-slate-50/50">
                    {{ $events->links() }}
                </div>
            @endif
        </div>

        <!-- Modal Detail Kegiatan -->
        <div x-show="modalDetail" x-cloak class="fixed inset-0 z-50 flex items-center justify-center p-4">
            <div class="fixed inset-0 bg-slate-900/50 backdrop-blur-xs" @click="modalDetail = false"></div>
            <div class="relative z-10 bg-white rounded-2xl shadow-xl w-full max-w-2xl max-h-[90vh] flex flex-col overflow-hidden border border-slate-200">
                <div class="px-6 py-4 border-b border-slate-100 bg-slate-50 flex items-center justify-between">
                    <h3 class="text-base font-bold text-slate-900">Detail Rekap Kegiatan</h3>
                    <button type="button" @click="modalDetail = false" class="text-slate-400 hover:text-slate-600">&times;</button>
                </div>
                <div class="p-6 overflow-y-auto space-y-4 text-sm" x-show="detailEvent">
                    <div>
                        <div class="text-xs text-slate-400 uppercase font-bold">Nama Event / Kegiatan</div>
                        <div class="text-lg font-extrabold text-slate-900" x-text="detailEvent?.name || detailEvent?.nama"></div>
                        <div class="text-xs text-blue-600 font-semibold mt-0.5" x-text="detailEvent?.type ? detailEvent.type.nama : '-'"></div>
                    </div>
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4 bg-slate-50 p-4 rounded-xl border border-slate-200/80">
                        <div>
                            <div class="text-[11px] font-bold text-slate-400 uppercase">Tanggal &amp; Waktu</div>
                            <div class="font-semibold text-slate-800" x-text="formatDate(detailEvent?.tanggal) + ' (' + formatTime(detailEvent?.waktu_mulai) + ' - ' + formatTime(detailEvent?.waktu_selesai) + ')'"></div>
                        </div>
                        <div>
                            <div class="text-[11px] font-bold text-slate-400 uppercase">Lokasi</div>
                            <div class="font-semibold text-slate-800" x-text="detailEvent?.lokasi || '-'"></div>
                        </div>
                        <div>
                            <div class="text-[11px] font-bold text-slate-400 uppercase">Penanggung Jawab</div>
                            <div class="font-semibold text-slate-800" x-text="detailEvent?.penanggung_jawab ? detailEvent.penanggung_jawab.name : (detailEvent?.eo ? detailEvent.eo.name : '-')"></div>
                        </div>
                        <div>
                            <div class="text-[11px] font-bold text-slate-400 uppercase">Status</div>
                            <div class="font-semibold text-slate-800" x-text="detailEvent?.status || '-'"></div>
                        </div>
                        <div>
                            <div class="text-[11px] font-bold text-slate-400 uppercase">Peserta Terdaftar / Hadir (QR)</div>
                            <div class="font-extrabold text-blue-700">
                                <span x-text="detailEvent?.effective_registered_count ?? detailEvent?.jumlah_peserta ?? 0"></span> Terdaftar •
                                <span class="text-emerald-700" x-text="(detailEvent?.attended_count ?? 0) + ' Hadir (' + (detailEvent?.attendance_percentage ?? 0) + '%)'"></span>
                            </div>
                        </div>
                        <div>
                            <div class="text-[11px] font-bold text-slate-400 uppercase">Calon Mahasiswa Diperoleh</div>
                            <div class="font-extrabold text-indigo-700" x-text="detailEvent?.effective_calon_mahasiswa_count ?? detailEvent?.jumlah_calon_mahasiswa ?? 0"></div>
                        </div>
                        <div class="sm:col-span-2 flex items-center justify-between pt-2 border-t border-slate-200/70">
                            <span class="text-xs font-mono text-slate-600" x-text="detailEvent?.qr_code ? ('Token QR: ' + detailEvent.qr_code) : ''"></span>
                            <a :href="'/events/rekap/' + detailEvent?.id" class="px-3 py-1.5 rounded-lg bg-indigo-600 hover:bg-indigo-700 text-white text-xs font-semibold">
                                Buka Daftar Peserta &amp; Scan QR &rarr;
                            </a>
                        </div>
                    </div>
                    <div>
                        <div class="text-[11px] font-bold text-slate-400 uppercase mb-1">Hasil &amp; Capaian</div>
                        <div class="p-3 bg-slate-50 rounded-xl border border-slate-200 text-slate-700 whitespace-pre-wrap" x-text="detailEvent?.hasil_capaian || 'Belum diisi'"></div>
                    </div>
                    <div>
                        <div class="text-[11px] font-bold text-slate-400 uppercase mb-1">Evaluasi / Catatan</div>
                        <div class="p-3 bg-slate-50 rounded-xl border border-slate-200 text-slate-700 whitespace-pre-wrap" x-text="detailEvent?.evaluasi_catatan || detailEvent?.deskripsi || 'Belum ada catatan evaluasi'"></div>
                    </div>
                    <template x-if="detailEvent?.dokumentasi">
                        <div>
                            <div class="text-[11px] font-bold text-slate-400 uppercase mb-1">Dokumentasi</div>
                            <a :href="'/storage/' + detailEvent.dokumentasi" target="_blank" class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg bg-blue-50 text-blue-700 border border-blue-200 text-xs font-semibold hover:bg-blue-100">
                                Buka Lampiran Dokumentasi
                            </a>
                        </div>
                    </template>
                </div>
                <div class="px-6 py-3.5 border-t border-slate-100 bg-slate-50 flex justify-end">
                    <button type="button" @click="modalDetail = false" class="px-4 py-2 rounded-xl border border-slate-300 bg-white text-xs font-semibold text-slate-700">Tutup</button>
                </div>
            </div>
        </div>

        <!-- Modal Update Rekap / Capaian Kegiatan -->
        <div x-show="modalRecap" x-cloak class="fixed inset-0 z-50 flex items-center justify-center p-4">
            <div class="fixed inset-0 bg-slate-900/50 backdrop-blur-xs" @click="modalRecap = false"></div>
            <div class="relative z-10 bg-white rounded-2xl shadow-xl w-full max-w-xl max-h-[90vh] flex flex-col overflow-hidden border border-slate-200">
                <form :action="'/events/rekap/' + recapEvent?.id" method="POST" enctype="multipart/form-data" class="flex flex-col h-full overflow-hidden">
                    @csrf
                    @method('PUT')
                    <div class="px-6 py-4 border-b border-slate-100 bg-slate-50 flex items-center justify-between">
                        <div>
                            <h3 class="text-base font-bold text-slate-900">Update Capaian &amp; Evaluasi Kegiatan</h3>
                            <p class="text-xs text-slate-500" x-text="recapEvent?.name || recapEvent?.nama"></p>
                        </div>
                        <button type="button" @click="modalRecap = false" class="text-slate-400 hover:text-slate-600">&times;</button>
                    </div>
                    <div class="p-6 overflow-y-auto space-y-4 text-xs">
                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                            <div>
                                <label class="block font-bold text-slate-700 mb-1">Penanggung Jawab</label>
                                <select name="penanggung_jawab_id" :value="recapEvent?.penanggung_jawab_id" class="w-full px-3 py-2 rounded-xl border border-slate-200 bg-slate-50">
                                    <option value="">-- Pilih Penanggung Jawab --</option>
                                    @foreach($picOptions as $pic)
                                        <option value="{{ $pic->id }}" :selected="recapEvent?.penanggung_jawab_id == {{ $pic->id }}">{{ $pic->name }} ({{ $pic->role }})</option>
                                    @endforeach
                                </select>
                            </div>
                            <div>
                                <label class="block font-bold text-slate-700 mb-1">Status Kegiatan <span class="text-rose-500">*</span></label>
                                <select name="status" :value="recapEvent?.status" required class="w-full px-3 py-2 rounded-xl border border-slate-200 bg-slate-50">
                                    @foreach(['Scheduled', 'Rencana', 'Sedang Berjalan', 'Selesai', 'Completed', 'Cancelled', 'Batal'] as $stOpt)
                                        <option value="{{ $stOpt }}" :selected="recapEvent?.status === '{{ $stOpt }}'">{{ $stOpt }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div>
                                <label class="block font-bold text-slate-700 mb-1">Jumlah Peserta</label>
                                <input type="number" name="jumlah_peserta" min="0" :value="recapEvent?.jumlah_peserta ?? 0" class="w-full px-3 py-2 rounded-xl border border-slate-200 bg-slate-50">
                            </div>
                            <div>
                                <label class="block font-bold text-slate-700 mb-1">Calon Mahasiswa Diperoleh</label>
                                <input type="number" name="jumlah_calon_mahasiswa" min="0" :value="recapEvent?.jumlah_calon_mahasiswa ?? 0" class="w-full px-3 py-2 rounded-xl border border-slate-200 bg-slate-50">
                            </div>
                        </div>
                        <div>
                            <label class="block font-bold text-slate-700 mb-1">Hasil &amp; Capaian</label>
                            <textarea name="hasil_capaian" rows="3" x-text="recapEvent?.hasil_capaian" class="w-full px-3 py-2 rounded-xl border border-slate-200 bg-slate-50" placeholder="Contoh: 120 siswa hadir, 35 mengisi formulir minat PMB..."></textarea>
                        </div>
                        <div>
                            <label class="block font-bold text-slate-700 mb-1">Evaluasi / Catatan</label>
                            <textarea name="evaluasi_catatan" rows="3" x-text="recapEvent?.evaluasi_catatan" class="w-full px-3 py-2 rounded-xl border border-slate-200 bg-slate-50" placeholder="Catatan evaluasi pelaksanaan kegiatan..."></textarea>
                        </div>
                        <div>
                            <label class="block font-bold text-slate-700 mb-1">Upload Dokumentasi (JPG/PNG/PDF, maks 5MB)</label>
                            <input type="file" name="dokumentasi" accept=".jpg,.jpeg,.png,.pdf" class="w-full text-xs text-slate-600 file:mr-3 file:py-1.5 file:px-3 file:rounded-lg file:border-0 file:bg-blue-50 file:text-blue-700 file:font-semibold">
                        </div>
                    </div>
                    <div class="px-6 py-4 border-t border-slate-100 bg-slate-50 flex justify-end gap-2">
                        <button type="button" @click="modalRecap = false" class="px-4 py-2 rounded-xl border border-slate-300 bg-white text-xs font-semibold text-slate-700">Batal</button>
                        <button type="submit" class="px-4 py-2 rounded-xl bg-blue-600 hover:bg-blue-700 text-white text-xs font-semibold cursor-pointer">Simpan Rekap</button>
                    </div>
                </form>
            </div>
        </div>

        @can('create', \App\Models\Event::class)
        <!-- Modal Tambah Kegiatan (Khusus EO) -->
        <div x-show="modalTambah" x-cloak class="fixed inset-0 z-50 flex items-center justify-center p-4">
            <div class="fixed inset-0 bg-slate-900/50 backdrop-blur-xs" @click="modalTambah = false"></div>
            <div class="relative z-10 bg-white rounded-2xl shadow-xl w-full max-w-2xl max-h-[90vh] flex flex-col overflow-hidden border border-slate-200">
                <form action="{{ route('eo.events.store') }}" method="POST" enctype="multipart/form-data" class="flex flex-col h-full overflow-hidden">
                    @csrf
                    <input type="hidden" name="redirect_to" value="rekap">
                    <div class="px-6 py-4 border-b border-slate-100 bg-slate-50 flex items-center justify-between">
                        <h3 class="text-base font-bold text-slate-900">Tambah Event / Kegiatan Baru</h3>
                        <button type="button" @click="modalTambah = false" class="text-slate-400 hover:text-slate-600">&times;</button>
                    </div>
                    <div class="p-6 overflow-y-auto space-y-4 text-xs">
                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                            <div class="sm:col-span-2">
                                <label class="block font-bold text-slate-700 mb-1">Nama Kegiatan <span class="text-rose-500">*</span></label>
                                <input type="text" name="name" required class="w-full px-3 py-2 rounded-xl border border-slate-200 bg-slate-50" placeholder="Contoh: Edu Expo SMA Negeri 1">
                            </div>
                            <div>
                                <label class="block font-bold text-slate-700 mb-1">Jenis Kegiatan <span class="text-rose-500">*</span></label>
                                <select name="type_id" required class="w-full px-3 py-2 rounded-xl border border-slate-200 bg-slate-50">
                                    <option value="">-- Pilih Jenis --</option>
                                    @foreach($eventTypes as $t)
                                        <option value="{{ $t->id }}">{{ $t->nama }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div>
                                <label class="block font-bold text-slate-700 mb-1">Penanggung Jawab</label>
                                <select name="penanggung_jawab_id" class="w-full px-3 py-2 rounded-xl border border-slate-200 bg-slate-50">
                                    <option value="">-- Otomatis (Saya) --</option>
                                    @foreach($picOptions as $pic)
                                        <option value="{{ $pic->id }}">{{ $pic->name }} ({{ $pic->role }})</option>
                                    @endforeach
                                </select>
                            </div>
                            <div>
                                <label class="block font-bold text-slate-700 mb-1">Tanggal Pelaksanaan <span class="text-rose-500">*</span></label>
                                <input type="date" name="tanggal" value="{{ date('Y-m-d') }}" required class="w-full px-3 py-2 rounded-xl border border-slate-200 bg-slate-50">
                            </div>
                            <div class="grid grid-cols-2 gap-2">
                                <div>
                                    <label class="block font-bold text-slate-700 mb-1">Mulai <span class="text-rose-500">*</span></label>
                                    <input type="time" name="waktu_mulai" value="08:00" required class="w-full px-3 py-2 rounded-xl border border-slate-200 bg-slate-50">
                                </div>
                                <div>
                                    <label class="block font-bold text-slate-700 mb-1">Selesai <span class="text-rose-500">*</span></label>
                                    <input type="time" name="waktu_selesai" value="12:00" required class="w-full px-3 py-2 rounded-xl border border-slate-200 bg-slate-50">
                                </div>
                            </div>
                            <div class="sm:col-span-2">
                                <label class="block font-bold text-slate-700 mb-1">Lokasi <span class="text-rose-500">*</span></label>
                                <input type="text" name="lokasi" required class="w-full px-3 py-2 rounded-xl border border-slate-200 bg-slate-50" placeholder="Alamat / gedung pelaksanaan">
                            </div>
                            <div>
                                <label class="block font-bold text-slate-700 mb-1">Jumlah Peserta</label>
                                <input type="number" name="jumlah_peserta" min="0" value="0" class="w-full px-3 py-2 rounded-xl border border-slate-200 bg-slate-50">
                            </div>
                            <div>
                                <label class="block font-bold text-slate-700 mb-1">Calon Mahasiswa Diperoleh</label>
                                <input type="number" name="jumlah_calon_mahasiswa" min="0" value="0" class="w-full px-3 py-2 rounded-xl border border-slate-200 bg-slate-50">
                            </div>
                            <div class="sm:col-span-2">
                                <label class="block font-bold text-slate-700 mb-1">Hasil &amp; Capaian</label>
                                <textarea name="hasil_capaian" rows="2" class="w-full px-3 py-2 rounded-xl border border-slate-200 bg-slate-50"></textarea>
                            </div>
                            <div class="sm:col-span-2">
                                <label class="block font-bold text-slate-700 mb-1">Evaluasi / Catatan</label>
                                <textarea name="evaluasi_catatan" rows="2" class="w-full px-3 py-2 rounded-xl border border-slate-200 bg-slate-50"></textarea>
                            </div>
                            <div class="sm:col-span-2">
                                <label class="block font-bold text-slate-700 mb-1">Dokumentasi (JPG/PNG/PDF, maks 5MB)</label>
                                <input type="file" name="dokumentasi" accept=".jpg,.jpeg,.png,.pdf" class="w-full text-xs text-slate-600 file:mr-3 file:py-1.5 file:px-3 file:rounded-lg file:border-0 file:bg-blue-50 file:text-blue-700 file:font-semibold">
                            </div>
                        </div>
                    </div>
                    <div class="px-6 py-4 border-t border-slate-100 bg-slate-50 flex justify-end gap-2">
                        <button type="button" @click="modalTambah = false" class="px-4 py-2 rounded-xl border border-slate-300 bg-white text-xs font-semibold text-slate-700">Batal</button>
                        <button type="submit" class="px-4 py-2 rounded-xl bg-blue-600 hover:bg-blue-700 text-white text-xs font-semibold cursor-pointer">Simpan Kegiatan</button>
                    </div>
                </form>
            </div>
        </div>
        @endcan

    </div>
</x-app-layout>
