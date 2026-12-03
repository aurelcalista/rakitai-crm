@can('create', \App\Models\Kunjungan::class)
@php
    $statusTlOptions = \App\Models\Kunjungan::STATUS_TINDAK_LANJUT_OPTIONS;
@endphp
<div
    x-show="modalLanjutanVisit"
    x-cloak
    @keydown.escape.window="modalLanjutanVisit = false; lanjutanTarget = null"
    class="fixed inset-0 z-50 overflow-y-auto"
    role="dialog"
    aria-modal="true"
>
    <div class="flex items-center justify-center min-h-screen px-4 py-8">
        <div class="fixed inset-0 bg-slate-900/50 backdrop-blur-xs" @click="modalLanjutanVisit = false; lanjutanTarget = null"></div>
        <div class="relative z-10 bg-white rounded-2xl shadow-2xl border border-slate-200 w-full max-w-lg p-6">
            <div class="flex items-center justify-between pb-3 border-b border-slate-100 mb-4">
                <div>
                    <h3 class="text-base font-bold text-slate-900">Tambah Kunjungan Lanjutan</h3>
                    <p class="text-xs text-slate-500">
                        Tempat: <strong class="text-slate-700" x-text="lanjutanTarget ? (lanjutanTarget.name || lanjutanTarget.nama_tempat || '-') : '-'"></strong>
                        <span x-show="lanjutanTarget && lanjutanTarget.visit_total_at_place">
                            (Kunjungan ke-<span x-text="Number((lanjutanTarget && lanjutanTarget.visit_total_at_place) || 1) + 1"></span>)
                        </span>
                    </p>
                </div>
                <button type="button" @click="modalLanjutanVisit = false; lanjutanTarget = null" class="text-slate-400 hover:text-slate-600 cursor-pointer">
                    <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                </button>
            </div>

            <form :action="'/kunjungan/' + (lanjutanTarget ? lanjutanTarget.id : '') + '/lanjutan'" method="POST" enctype="multipart/form-data" class="space-y-3 text-xs">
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
                        <input type="text" name="tujuan_kunjungan" required placeholder="Contoh: Tindak lanjut proposal kerja sama" class="w-full px-3 py-2 rounded-xl border border-slate-200">
                    </div>
                    <div>
                        <label class="block font-semibold text-slate-700 mb-1">Pihak yang Ditemui *</label>
                        <input type="text" name="pihak_ditemui" required :value="lanjutanTarget && lanjutanTarget.pic && lanjutanTarget.pic !== '-' ? lanjutanTarget.pic : ''" placeholder="Contoh: Wakasek / HRD" class="w-full px-3 py-2 rounded-xl border border-slate-200">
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
                    <button type="button" @click="modalLanjutanVisit = false; lanjutanTarget = null" class="px-4 py-2 rounded-xl border border-slate-200 text-slate-600 font-semibold cursor-pointer">Batal</button>
                    <button type="submit" class="px-5 py-2 rounded-xl bg-indigo-600 hover:bg-indigo-700 text-white font-semibold cursor-pointer">Simpan Kunjungan</button>
                </div>
            </form>
        </div>
    </div>
</div>
@endcan
