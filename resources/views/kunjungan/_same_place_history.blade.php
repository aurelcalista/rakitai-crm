@php
    $samePlaceVisits = $visit['same_place_visits'] ?? [];
    $totalSamePlace = (int) ($visit['visit_total_at_place'] ?? count($samePlaceVisits));
    $statusTlOptions = \App\Models\Kunjungan::STATUS_TINDAK_LANJUT_OPTIONS;
    $userRoleLower = strtolower(auth()->user()->role ?? '');
    $prospekDetailUrl = null;
    if (!empty($visit['prospek_id'])) {
        if ($userRoleLower === 'sales' && \Illuminate\Support\Facades\Route::has('sales.prospek.show')) {
            $prospekDetailUrl = route('sales.prospek.show', $visit['prospek_id']);
        } elseif ($userRoleLower === 'spv' && \Illuminate\Support\Facades\Route::has('spv.prospek.show')) {
            $prospekDetailUrl = route('spv.prospek.show', $visit['prospek_id']);
        } elseif (\Illuminate\Support\Facades\Route::has('prospek.show')) {
            $prospekDetailUrl = route('prospek.show', $visit['prospek_id']);
        }
    }
@endphp

<div class="crm-card bg-white p-5 sm:p-6 space-y-4" x-data="{ modalTambahLanjutan: false }">
    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3 pb-3 border-b border-slate-100">
        <div>
            <div class="flex items-center gap-2 flex-wrap">
                <h3 class="text-sm font-bold text-slate-900 uppercase tracking-wider">Riwayat Kunjungan di Tempat Ini</h3>
                <span class="px-2.5 py-0.5 rounded-full text-[11px] font-bold bg-indigo-100 text-indigo-800">
                    {{ $totalSamePlace }} Kunjungan
                </span>
            </div>
            <p class="text-xs text-slate-500 mt-0.5">Urutan riwayat kunjungan berderet di {{ $visit['name'] ?? 'tempat yang sama' }}.</p>
        </div>

        <div class="flex flex-wrap items-center gap-2">
            @if($prospekDetailUrl)
                <a
                    href="{{ $prospekDetailUrl }}"
                    class="px-3 py-2 rounded-xl bg-slate-100 hover:bg-slate-200 text-slate-700 text-xs font-semibold transition"
                >
                    Lihat Prospek
                </a>
            @endif

            @can('create', \App\Models\Kunjungan::class)
                <button
                    type="button"
                    @click="modalTambahLanjutan = true"
                    class="px-3.5 py-2 rounded-xl bg-indigo-600 hover:bg-indigo-700 text-white text-xs font-semibold shadow-xs transition flex items-center gap-1.5 cursor-pointer"
                >
                    <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4" /></svg>
                    <span>Tambah Kunjungan Lanjutan</span>
                </button>
            @endcan
        </div>
    </div>

    @if(empty($samePlaceVisits))
        <div class="p-4 rounded-xl bg-slate-50 border border-dashed border-slate-200 text-center text-xs text-slate-500">
            Belum ada catatan kunjungan lain di tempat ini.
        </div>
    @else
        <div class="space-y-4 relative before:absolute before:inset-0 before:left-3 before:w-0.5 before:bg-indigo-100">
            @foreach($samePlaceVisits as $item)
                @php $isCurrent = (int) $item['id'] === (int) $visit['id']; @endphp
                <div class="relative flex items-start gap-4">
                    <div class="w-6 h-6 rounded-full {{ $isCurrent ? 'bg-indigo-600 ring-4 ring-indigo-100' : 'bg-slate-600' }} text-white font-bold flex items-center justify-center text-[10px] shrink-0 z-10 shadow-xs">
                        #{{ $item['urutan'] }}
                    </div>

                    <div class="flex-1 p-4 rounded-xl border space-y-2 text-xs {{ $isCurrent ? 'bg-indigo-50/40 border-indigo-300' : 'bg-slate-50/70 border-slate-200/80' }}">
                        <div class="flex flex-wrap items-center justify-between gap-2">
                            <div class="flex flex-wrap items-center gap-2">
                                <span class="font-bold text-slate-900">Kunjungan #{{ $item['urutan'] }} — {{ $item['tujuan_kunjungan'] }}</span>
                                @if($isCurrent)
                                    <span class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-indigo-600 text-white">Sedang Dibuka</span>
                                @endif
                                <span class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-blue-50 text-blue-700 border border-blue-200">
                                    {{ $item['status_tindak_lanjut'] }}
                                </span>
                            </div>
                            <span class="text-[11px] font-medium text-slate-500">{{ $item['tanggal'] }} • {{ $item['waktu'] }}</span>
                        </div>

                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-2 text-slate-700">
                            <div>
                                <span class="text-slate-400">Petugas:</span>
                                <strong class="text-slate-900">{{ $item['petugas'] }}</strong>
                                <span class="text-[10px] px-1.5 py-0.5 rounded bg-slate-200 text-slate-700 font-semibold ml-1">{{ $item['petugas_role'] }}</span>
                            </div>
                            <div>
                                <span class="text-slate-400">Pihak Ditemui:</span>
                                <strong class="text-slate-900">{{ $item['pihak_ditemui'] }}</strong>
                            </div>
                        </div>

                        @if(!empty($item['continuation_note']))
                            <div class="px-2.5 py-1.5 rounded-lg bg-amber-50 border border-amber-200 text-[11px] font-medium text-amber-800">
                                {{ $item['continuation_note'] }}
                            </div>
                        @endif

                        <div class="bg-white p-2.5 rounded-lg border border-slate-100 text-slate-700">
                            <span class="block text-[10px] font-bold text-slate-400 uppercase mb-0.5">Hasil Kunjungan</span>
                            <span>{{ $item['hasil'] }}</span>
                        </div>

                        @if(!empty($item['catatan']))
                            <div class="text-slate-600 italic">Catatan: {{ $item['catatan'] }}</div>
                        @endif

                        <div class="flex flex-wrap items-center justify-between gap-2 pt-1">
                            <div>
                                @if(!empty($item['lampiran_url']))
                                    <a href="{{ $item['lampiran_url'] }}" target="_blank" class="inline-flex items-center gap-1 text-[11px] font-semibold text-indigo-600 hover:underline">
                                        Lihat Lampiran / Dokumentasi
                                    </a>
                                @endif
                            </div>
                            @if(!$isCurrent && !empty($item['detail_url']))
                                <a href="{{ $item['detail_url'] }}" class="inline-flex items-center gap-1 text-[11px] font-bold text-blue-600 hover:underline">
                                    Buka Detail Kunjungan #{{ $item['urutan'] }} →
                                </a>
                            @endif
                        </div>
                    </div>
                </div>
            @endforeach
        </div>
    @endif

    @can('create', \App\Models\Kunjungan::class)
    <!-- MODAL TAMBAH KUNJUNGAN LANJUTAN -->
    <div x-show="modalTambahLanjutan" x-cloak @keydown.escape.window="modalTambahLanjutan = false" class="fixed inset-0 z-50 overflow-y-auto">
        <div class="flex items-center justify-center min-h-screen px-4 py-8">
            <div class="fixed inset-0 bg-slate-900/50 backdrop-blur-xs" @click="modalTambahLanjutan = false"></div>
            <div class="relative z-10 bg-white rounded-2xl shadow-2xl border border-slate-200 w-full max-w-lg p-6">
                <div class="flex items-center justify-between pb-3 border-b border-slate-100 mb-4">
                    <div>
                        <h3 class="text-base font-bold text-slate-900">Tambah Kunjungan Lanjutan</h3>
                        <p class="text-xs text-slate-500">Kunjungan ke-{{ $totalSamePlace + 1 }} untuk {{ $visit['name'] ?? 'Institusi' }}</p>
                    </div>
                    <button type="button" @click="modalTambahLanjutan = false" class="text-slate-400 hover:text-slate-600 cursor-pointer">
                        <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                    </button>
                </div>

                <form action="{{ route('kunjungan.lanjutan.store', $visit['id']) }}" method="POST" enctype="multipart/form-data" class="space-y-3 text-xs">
                    @csrf
                    <div class="grid grid-cols-2 gap-3">
                        <div>
                            <label class="block font-semibold text-slate-700 mb-1">Tanggal Kunjungan *</label>
                            <input type="date" name="tanggal" required value="{{ now()->format('Y-m-d') }}" class="w-full px-3 py-2 rounded-xl border border-slate-200">
                        </div>
                        <div>
                            <label class="block font-semibold text-slate-700 mb-1">Waktu</label>
                            <input type="time" name="waktu" value="{{ now()->format('H:i') }}" class="w-full px-3 py-2 rounded-xl border border-slate-200">
                        </div>
                    </div>

                    <div>
                        <label class="block font-semibold text-slate-700 mb-1">Petugas</label>
                        <input type="text" readonly value="{{ auth()->user()->name }} ({{ auth()->user()->role }})" class="w-full px-3 py-2 rounded-xl border border-slate-200 bg-slate-50 text-slate-600 font-semibold">
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                        <div>
                            <label class="block font-semibold text-slate-700 mb-1">Tujuan Kunjungan *</label>
                            <input type="text" name="tujuan_kunjungan" required placeholder="Contoh: Tindak lanjut MoU / proposal" class="w-full px-3 py-2 rounded-xl border border-slate-200">
                        </div>
                        <div>
                            <label class="block font-semibold text-slate-700 mb-1">Pihak yang Ditemui *</label>
                            <input type="text" name="pihak_ditemui" required value="{{ ($visit['pic'] ?? '-') !== '-' ? $visit['pic'] : '' }}" placeholder="Contoh: Wakasek / HRD" class="w-full px-3 py-2 rounded-xl border border-slate-200">
                        </div>
                    </div>

                    <div>
                        <label class="block font-semibold text-slate-700 mb-1">Status Tindak Lanjut *</label>
                        <select name="status_tindak_lanjut" required class="w-full px-3 py-2 rounded-xl border border-slate-200 bg-white">
                            @foreach($statusTlOptions as $opt)
                                <option value="{{ $opt }}">{{ $opt }}</option>
                            @endforeach
                        </select>
                    </div>

                    <div>
                        <label class="block font-semibold text-slate-700 mb-1">Hasil Kunjungan *</label>
                        <textarea name="hasil" rows="2" required placeholder="Ringkasan hasil audiensi / pertemuan..." class="w-full px-3 py-2 rounded-xl border border-slate-200 resize-none"></textarea>
                    </div>

                    <div>
                        <label class="block font-semibold text-slate-700 mb-1">Catatan Tambahan</label>
                        <textarea name="catatan" rows="2" placeholder="Catatan atau rencana tindak lanjut berikutnya (opsional)" class="w-full px-3 py-2 rounded-xl border border-slate-200 resize-none"></textarea>
                    </div>

                    <div>
                        <label class="block font-semibold text-slate-700 mb-1">Dokumentasi / Lampiran (JPG/PNG/PDF, maks 5MB)</label>
                        <input type="file" name="lampiran" accept=".jpg,.jpeg,.png,.pdf" class="w-full text-[11px] text-slate-500">
                    </div>

                    <div class="pt-3 border-t border-slate-100 flex justify-end gap-2">
                        <button type="button" @click="modalTambahLanjutan = false" class="px-4 py-2 rounded-xl border border-slate-200 text-slate-600 font-semibold cursor-pointer">Batal</button>
                        <button type="submit" class="px-5 py-2 rounded-xl bg-indigo-600 hover:bg-indigo-700 text-white font-semibold cursor-pointer">Simpan Kunjungan</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
    @endcan
</div>
