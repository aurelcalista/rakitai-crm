@php
    $kunjunganData = $kunjunganMonitoring ?? \App\Models\Kunjungan::formatProspekVisitHistory($prospekModel, auth()->user());
    $visitItems = $kunjunganData['items'] ?? [];
    $petugasOpts = $kunjunganData['petugas_options'] ?? [];
    $statusTlOptions = \App\Models\Kunjungan::STATUS_TINDAK_LANJUT_OPTIONS;
@endphp

<!-- KARTU RIWAYAT KUNJUNGAN & KUNJUNGAN LANJUTAN (v2.1.0) -->
<div class="crm-card bg-white p-6 space-y-4" x-data="{
    visits: {{ json_encode($visitItems) }},
    filterFrom: '',
    filterTo: '',
    filterPetugas: '',
    filterStatusTl: '',
    modalTambahKunjunganProspek: false,
    modalEditKunjunganProspek: false,
    editingVisit: null,
    get filteredVisits() {
        return this.visits.filter(v => {
            if (this.filterFrom && v.tanggal_raw && v.tanggal_raw < this.filterFrom) return false;
            if (this.filterTo && v.tanggal_raw && v.tanggal_raw > this.filterTo) return false;
            if (this.filterPetugas && String(v.petugas_id) !== String(this.filterPetugas)) return false;
            if (this.filterStatusTl && v.status_tindak_lanjut !== this.filterStatusTl) return false;
            return true;
        });
    },
    openEditVisitModal(v) {
        this.editingVisit = Object.assign({}, v);
        this.modalEditKunjunganProspek = true;
    },
    resetFilters() {
        this.filterFrom = '';
        this.filterTo = '';
        this.filterPetugas = '';
        this.filterStatusTl = '';
    }
}">
    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3 pb-3 border-b border-slate-100">
        <div>
            <div class="flex items-center gap-2 flex-wrap">
                <h3 class="text-sm font-bold text-slate-900 uppercase tracking-wider">Riwayat Kunjungan</h3>
                <span class="px-2.5 py-0.5 rounded-full text-[11px] font-bold bg-indigo-100 text-indigo-800">
                    {{ $kunjunganData['total_kunjungan'] ?? 0 }} Kunjungan
                </span>
            </div>
            <p class="text-xs text-slate-500 mt-0.5">Timeline seluruh kunjungan lapangan dan tindak lanjut kerja sama untuk prospek ini.</p>
        </div>

        @can('create', \App\Models\Kunjungan::class)
        <button
            type="button"
            @click="modalTambahKunjunganProspek = true"
            class="px-3.5 py-2 rounded-xl bg-indigo-600 hover:bg-indigo-700 text-white text-xs font-semibold shadow-xs transition flex items-center gap-1.5 cursor-pointer self-start sm:self-auto"
        >
            <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4" /></svg>
            <span>Tambah Kunjungan Lanjutan</span>
        </button>
        @endcan
    </div>

    <!-- Monitoring Ringkas Perkembangan Kerja Sama -->
    <div class="grid grid-cols-1 sm:grid-cols-3 gap-3 bg-slate-50/80 border border-slate-200/80 rounded-xl p-3.5 text-xs">
        <div>
            <span class="block text-[10px] font-bold text-slate-400 uppercase">Total Kunjungan</span>
            <span class="font-extrabold text-slate-900 text-sm">{{ $kunjunganData['total_kunjungan'] ?? 0 }}x Kunjungan</span>
        </div>
        <div>
            <span class="block text-[10px] font-bold text-slate-400 uppercase">Kunjungan Terakhir</span>
            <span class="font-bold text-slate-800">{{ $kunjunganData['last_tanggal'] ?? '-' }}</span>
            @if(!empty($kunjunganData['last_petugas']) && $kunjunganData['last_petugas'] !== '-')
                <span class="text-[11px] text-slate-500 block">oleh {{ $kunjunganData['last_petugas'] }}</span>
            @endif
        </div>
        <div>
            <span class="block text-[10px] font-bold text-slate-400 uppercase">Status Tindak Lanjut Terakhir</span>
            <span class="inline-flex items-center mt-0.5 px-2 py-0.5 rounded-md text-[11px] font-bold bg-blue-50 text-blue-700 border border-blue-200">
                {{ $kunjunganData['last_status'] ?? '-' }}
            </span>
            @if(!empty($kunjunganData['last_hasil']) && $kunjunganData['last_hasil'] !== '-')
                <span class="text-[11px] text-slate-500 block mt-0.5 line-clamp-1" title="{{ $kunjunganData['last_hasil'] }}">{{ $kunjunganData['last_hasil'] }}</span>
            @endif
        </div>
    </div>

    <!-- Filter Riwayat Kunjungan -->
    @if(!empty($visitItems))
    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-5 gap-2.5 text-xs bg-white p-3 rounded-xl border border-slate-200/80">
        <div>
            <label class="block text-[10px] font-bold text-slate-400 uppercase mb-1">Dari Tanggal</label>
            <input type="date" x-model="filterFrom" class="w-full px-2.5 py-1.5 rounded-lg border border-slate-200 bg-slate-50">
        </div>
        <div>
            <label class="block text-[10px] font-bold text-slate-400 uppercase mb-1">Sampai Tanggal</label>
            <input type="date" x-model="filterTo" class="w-full px-2.5 py-1.5 rounded-lg border border-slate-200 bg-slate-50">
        </div>
        <div>
            <label class="block text-[10px] font-bold text-slate-400 uppercase mb-1">Petugas</label>
            <select x-model="filterPetugas" class="w-full px-2.5 py-1.5 rounded-lg border border-slate-200 bg-slate-50">
                <option value="">Semua Petugas</option>
                @foreach($petugasOpts as $po)
                    <option value="{{ $po['id'] }}">{{ $po['name'] }} ({{ $po['role'] }})</option>
                @endforeach
            </select>
        </div>
        <div>
            <label class="block text-[10px] font-bold text-slate-400 uppercase mb-1">Status Tindak Lanjut</label>
            <select x-model="filterStatusTl" class="w-full px-2.5 py-1.5 rounded-lg border border-slate-200 bg-slate-50">
                <option value="">Semua Status</option>
                @foreach($statusTlOptions as $tlOpt)
                    <option value="{{ $tlOpt }}">{{ $tlOpt }}</option>
                @endforeach
            </select>
        </div>
        <div class="flex items-end">
            <button type="button" @click="resetFilters()" class="w-full px-3 py-1.5 rounded-lg border border-slate-200 text-slate-600 hover:bg-slate-50 font-semibold cursor-pointer">
                Reset Filter
            </button>
        </div>
    </div>
    @endif

    <!-- Timeline Riwayat Kunjungan -->
    <template x-if="filteredVisits.length === 0">
        <div class="py-8 text-center bg-slate-50 rounded-xl border border-dashed border-slate-200 text-slate-400 text-xs">
            Belum ada riwayat kunjungan yang tercatat atau sesuai filter pada prospek ini.
        </div>
    </template>

    <div x-show="filteredVisits.length > 0" class="space-y-4 relative before:absolute before:inset-0 before:left-3 before:w-0.5 before:bg-indigo-100">
        <template x-for="visit in filteredVisits" :key="visit.id">
            <div class="relative flex items-start gap-4">
                <div class="w-6 h-6 rounded-full bg-indigo-600 text-white font-bold flex items-center justify-center text-[10px] shrink-0 z-10 shadow-xs" x-text="'#' + visit.urutan"></div>

                <div class="flex-1 bg-slate-50/70 p-4 rounded-xl border border-slate-200/80 space-y-2 text-xs">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <div class="flex flex-wrap items-center gap-2">
                            <span class="font-bold text-slate-900" x-text="'Kunjungan #' + visit.urutan + ' — ' + visit.tujuan_kunjungan"></span>
                            <span class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-blue-50 text-blue-700 border border-blue-200" x-text="visit.status_tindak_lanjut"></span>
                        </div>
                        <span class="text-[11px] font-medium text-slate-500" x-text="visit.tanggal + ' • ' + visit.waktu"></span>
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-2 text-slate-700">
                        <div>
                            <span class="text-slate-400">Petugas:</span>
                            <strong class="text-slate-900" x-text="visit.petugas"></strong>
                            <span class="text-[10px] px-1.5 py-0.5 rounded bg-slate-200 text-slate-700 font-semibold ml-1" x-text="visit.petugas_role"></span>
                        </div>
                        <div>
                            <span class="text-slate-400">Pihak Ditemui:</span>
                            <strong class="text-slate-900" x-text="visit.pihak_ditemui"></strong>
                        </div>
                    </div>

                    <template x-if="visit.continuation_note">
                        <div class="px-2.5 py-1.5 rounded-lg bg-amber-50 border border-amber-200 text-[11px] font-medium text-amber-800" x-text="visit.continuation_note"></div>
                    </template>

                    <div class="bg-white p-2.5 rounded-lg border border-slate-100 text-slate-700">
                        <span class="block text-[10px] font-bold text-slate-400 uppercase mb-0.5">Hasil Kunjungan</span>
                        <span x-text="visit.hasil"></span>
                    </div>

                    <template x-if="visit.catatan">
                        <div class="text-slate-600 italic">
                            Catatan: <span x-text="visit.catatan"></span>
                        </div>
                    </template>

                    <div class="flex flex-wrap items-center justify-between gap-2 pt-1">
                        <div>
                            <template x-if="visit.lampiran_url">
                                <a :href="visit.lampiran_url" target="_blank" class="inline-flex items-center gap-1 text-[11px] font-semibold text-indigo-600 hover:underline">
                                    Lihat Lampiran / Dokumentasi
                                </a>
                            </template>
                        </div>
                        <div class="flex items-center gap-2">
                            <template x-if="visit.can_update">
                                <button type="button" @click="openEditVisitModal(visit)" class="px-2.5 py-1 rounded-lg bg-amber-50 text-amber-700 border border-amber-200 hover:bg-amber-100 text-[11px] font-semibold cursor-pointer">
                                    Edit
                                </button>
                            </template>
                            <template x-if="visit.can_delete">
                                <form :action="'/prospek-kunjungan/' + visit.id" method="POST" class="inline-block" onsubmit="return confirm('Hapus catatan kunjungan ini?')">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="px-2.5 py-1 rounded-lg bg-rose-50 text-rose-700 border border-rose-200 hover:bg-rose-100 text-[11px] font-semibold cursor-pointer">
                                        Hapus
                                    </button>
                                </form>
                            </template>
                        </div>
                    </div>
                </div>
            </div>
        </template>
    </div>

    @can('create', \App\Models\Kunjungan::class)
    <!-- Modal Tambah Kunjungan Lanjutan -->
    <div x-show="modalTambahKunjunganProspek" x-cloak class="fixed inset-0 z-50 flex items-center justify-center p-4">
        <div class="fixed inset-0 bg-slate-900/50 backdrop-blur-xs" @click="modalTambahKunjunganProspek = false"></div>
        <div class="relative z-10 bg-white rounded-2xl shadow-xl w-full max-w-xl max-h-[90vh] flex flex-col overflow-hidden border border-slate-200">
            <form action="{{ route('prospek.kunjungan.store', $prospekModel->id) }}" method="POST" enctype="multipart/form-data" class="flex flex-col h-full overflow-hidden">
                @csrf
                <div class="px-6 py-4 border-b border-slate-100 bg-slate-50 flex items-center justify-between">
                    <div>
                        <h3 class="text-base font-bold text-slate-900">Tambah Kunjungan Lanjutan</h3>
                        <p class="text-xs text-slate-500">Prospek: {{ $prospect['name'] ?? $prospekModel->name }} • Petugas: {{ auth()->user()->name }}</p>
                    </div>
                    <button type="button" @click="modalTambahKunjunganProspek = false" class="text-slate-400 hover:text-slate-600">&times;</button>
                </div>
                <div class="p-6 overflow-y-auto space-y-4 text-xs">
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                        <div>
                            <label class="block font-bold text-slate-700 mb-1">Tanggal Kunjungan <span class="text-rose-500">*</span></label>
                            <input type="date" name="tanggal" value="{{ date('Y-m-d') }}" required class="w-full px-3 py-2 rounded-xl border border-slate-200 bg-slate-50">
                        </div>
                        <div>
                            <label class="block font-bold text-slate-700 mb-1">Waktu</label>
                            <input type="time" name="waktu" value="{{ date('H:i') }}" class="w-full px-3 py-2 rounded-xl border border-slate-200 bg-slate-50">
                        </div>
                        <div class="sm:col-span-2">
                            <label class="block font-bold text-slate-700 mb-1">Tujuan Kunjungan <span class="text-rose-500">*</span></label>
                            <input type="text" name="tujuan_kunjungan" required class="w-full px-3 py-2 rounded-xl border border-slate-200 bg-slate-50" placeholder="Contoh: Pembahasan peluang kerja sama / tindak lanjut proposal">
                        </div>
                        <div>
                            <label class="block font-bold text-slate-700 mb-1">Pihak yang Ditemui <span class="text-rose-500">*</span></label>
                            <input type="text" name="pihak_ditemui" value="{{ $prospect['pic'] !== '-' ? ($prospect['pic'] ?? '') : '' }}" required class="w-full px-3 py-2 rounded-xl border border-slate-200 bg-slate-50" placeholder="Nama kepala sekolah / HRD / PIC">
                        </div>
                        <div>
                            <label class="block font-bold text-slate-700 mb-1">Status Tindak Lanjut <span class="text-rose-500">*</span></label>
                            <select name="status_tindak_lanjut" required class="w-full px-3 py-2 rounded-xl border border-slate-200 bg-slate-50">
                                @foreach($statusTlOptions as $tlOpt)
                                    <option value="{{ $tlOpt }}">{{ $tlOpt }}</option>
                                @endforeach
                            </select>
                        </div>
                    </div>
                    <div>
                        <label class="block font-bold text-slate-700 mb-1">Hasil Kunjungan <span class="text-rose-500">*</span></label>
                        <textarea name="hasil" rows="3" required class="w-full px-3 py-2 rounded-xl border border-slate-200 bg-slate-50" placeholder="Ringkasan hasil audiensi / pertemuan..."></textarea>
                    </div>
                    <div>
                        <label class="block font-bold text-slate-700 mb-1">Catatan Tambahan</label>
                        <textarea name="catatan" rows="2" class="w-full px-3 py-2 rounded-xl border border-slate-200 bg-slate-50" placeholder="Catatan lanjutan untuk kunjungan berikutnya..."></textarea>
                    </div>
                    <div>
                        <label class="block font-bold text-slate-700 mb-1">Dokumentasi / Lampiran (JPG/PNG/PDF, maks 5MB)</label>
                        <input type="file" name="lampiran" accept=".jpg,.jpeg,.png,.pdf" class="w-full text-xs text-slate-600 file:mr-3 file:py-1.5 file:px-3 file:rounded-lg file:border-0 file:bg-indigo-50 file:text-indigo-700 file:font-semibold">
                    </div>
                </div>
                <div class="px-6 py-4 border-t border-slate-100 bg-slate-50 flex justify-end gap-2">
                    <button type="button" @click="modalTambahKunjunganProspek = false" class="px-4 py-2 rounded-xl border border-slate-300 bg-white text-xs font-semibold text-slate-700">Batal</button>
                    <button type="submit" class="px-4 py-2 rounded-xl bg-indigo-600 hover:bg-indigo-700 text-white text-xs font-semibold cursor-pointer">Simpan Kunjungan</button>
                </div>
            </form>
        </div>
    </div>
    @endcan

    <!-- Modal Edit Kunjungan Prospek -->
    <div x-show="modalEditKunjunganProspek" x-cloak class="fixed inset-0 z-50 flex items-center justify-center p-4">
        <div class="fixed inset-0 bg-slate-900/50 backdrop-blur-xs" @click="modalEditKunjunganProspek = false"></div>
        <div class="relative z-10 bg-white rounded-2xl shadow-xl w-full max-w-xl max-h-[90vh] flex flex-col overflow-hidden border border-slate-200">
            <form :action="'/prospek-kunjungan/' + editingVisit?.id" method="POST" enctype="multipart/form-data" class="flex flex-col h-full overflow-hidden">
                @csrf
                @method('PUT')
                <div class="px-6 py-4 border-b border-slate-100 bg-slate-50 flex items-center justify-between">
                    <h3 class="text-base font-bold text-slate-900">Edit Catatan Kunjungan</h3>
                    <button type="button" @click="modalEditKunjunganProspek = false" class="text-slate-400 hover:text-slate-600">&times;</button>
                </div>
                <div class="p-6 overflow-y-auto space-y-4 text-xs">
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                        <div>
                            <label class="block font-bold text-slate-700 mb-1">Tanggal Kunjungan <span class="text-rose-500">*</span></label>
                            <input type="date" name="tanggal" :value="editingVisit?.tanggal_raw" required class="w-full px-3 py-2 rounded-xl border border-slate-200 bg-slate-50">
                        </div>
                        <div>
                            <label class="block font-bold text-slate-700 mb-1">Waktu</label>
                            <input type="time" name="waktu" :value="editingVisit?.waktu !== '-' ? editingVisit?.waktu : ''" class="w-full px-3 py-2 rounded-xl border border-slate-200 bg-slate-50">
                        </div>
                        <div class="sm:col-span-2">
                            <label class="block font-bold text-slate-700 mb-1">Tujuan Kunjungan <span class="text-rose-500">*</span></label>
                            <input type="text" name="tujuan_kunjungan" :value="editingVisit?.tujuan_kunjungan" required class="w-full px-3 py-2 rounded-xl border border-slate-200 bg-slate-50">
                        </div>
                        <div>
                            <label class="block font-bold text-slate-700 mb-1">Pihak yang Ditemui <span class="text-rose-500">*</span></label>
                            <input type="text" name="pihak_ditemui" :value="editingVisit?.pihak_ditemui" required class="w-full px-3 py-2 rounded-xl border border-slate-200 bg-slate-50">
                        </div>
                        <div>
                            <label class="block font-bold text-slate-700 mb-1">Status Tindak Lanjut <span class="text-rose-500">*</span></label>
                            <select name="status_tindak_lanjut" :value="editingVisit?.status_tindak_lanjut" required class="w-full px-3 py-2 rounded-xl border border-slate-200 bg-slate-50">
                                @foreach($statusTlOptions as $tlOpt)
                                    <option value="{{ $tlOpt }}" :selected="editingVisit?.status_tindak_lanjut === '{{ $tlOpt }}'">{{ $tlOpt }}</option>
                                @endforeach
                            </select>
                        </div>
                    </div>
                    <div>
                        <label class="block font-bold text-slate-700 mb-1">Hasil Kunjungan <span class="text-rose-500">*</span></label>
                        <textarea name="hasil" rows="3" required x-text="editingVisit?.hasil" class="w-full px-3 py-2 rounded-xl border border-slate-200 bg-slate-50"></textarea>
                    </div>
                    <div>
                        <label class="block font-bold text-slate-700 mb-1">Catatan Tambahan</label>
                        <textarea name="catatan" rows="2" x-text="editingVisit?.catatan" class="w-full px-3 py-2 rounded-xl border border-slate-200 bg-slate-50"></textarea>
                    </div>
                    <div>
                        <label class="block font-bold text-slate-700 mb-1">Ganti Lampiran (Opsional)</label>
                        <input type="file" name="lampiran" accept=".jpg,.jpeg,.png,.pdf" class="w-full text-xs text-slate-600 file:mr-3 file:py-1.5 file:px-3 file:rounded-lg file:border-0 file:bg-amber-50 file:text-amber-700 file:font-semibold">
                    </div>
                </div>
                <div class="px-6 py-4 border-t border-slate-100 bg-slate-50 flex justify-end gap-2">
                    <button type="button" @click="modalEditKunjunganProspek = false" class="px-4 py-2 rounded-xl border border-slate-300 bg-white text-xs font-semibold text-slate-700">Batal</button>
                    <button type="submit" class="px-4 py-2 rounded-xl bg-amber-600 hover:bg-amber-700 text-white text-xs font-semibold cursor-pointer">Perbarui Kunjungan</button>
                </div>
            </form>
        </div>
    </div>
</div>
