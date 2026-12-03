@php
    $var = $visitVar ?? 'selectedVisit';
    $closeExpr = $closeExpr ?? 'modalDetailVisit = false';
@endphp
<div class="pt-3 border-t border-slate-100 space-y-2.5">
    <div class="flex items-center justify-between gap-2">
        <div class="flex items-center gap-2">
            <p class="text-[11px] font-bold text-slate-800 uppercase tracking-wider">Riwayat Kunjungan di Tempat Ini</p>
            <span
                class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-indigo-100 text-indigo-800"
                x-text="({{ $var }}.visit_total_at_place || ({{ $var }}.same_place_visits ? {{ $var }}.same_place_visits.length : 1)) + 'x Kunjungan'"
            ></span>
        </div>
        @can('create', \App\Models\Kunjungan::class)
            <button
                type="button"
                @click="lanjutanTarget = {{ $var }}; {{ $closeExpr }}; modalLanjutanVisit = true;"
                class="px-2.5 py-1 rounded-lg bg-indigo-600 hover:bg-indigo-700 text-white text-[11px] font-semibold transition cursor-pointer"
            >
                + Kunjungan Lanjutan
            </button>
        @endcan
    </div>

    <div class="space-y-2 max-h-56 overflow-y-auto pr-1">
        <template x-for="item in ({{ $var }}.same_place_visits || [])" :key="item.id">
            <div
                class="p-2.5 rounded-xl border text-[11px] space-y-1"
                :class="item.id === {{ $var }}.id ? 'bg-indigo-50/60 border-indigo-300' : 'bg-slate-50 border-slate-200/80'"
            >
                <div class="flex items-center justify-between gap-2">
                    <div class="flex items-center gap-1.5 flex-wrap">
                        <span class="px-1.5 py-0.5 rounded bg-indigo-600 text-white font-bold text-[10px]" x-text="'#' + item.urutan"></span>
                        <span class="font-bold text-slate-800" x-text="item.tujuan_kunjungan"></span>
                        <template x-if="item.id === {{ $var }}.id">
                            <span class="px-1.5 py-0.5 rounded bg-indigo-100 text-indigo-800 font-bold text-[9px]">Dibuka</span>
                        </template>
                    </div>
                    <span class="text-[10px] text-slate-500 shrink-0" x-text="item.tanggal + ' • ' + item.waktu"></span>
                </div>
                <div class="text-slate-600 flex flex-wrap items-center gap-x-3 gap-y-0.5">
                    <span>Petugas: <strong class="text-slate-800" x-text="item.petugas + ' (' + item.petugas_role + ')'"></strong></span>
                    <span>Ditemui: <strong class="text-slate-800" x-text="item.pihak_ditemui"></strong></span>
                </div>
                <p class="text-slate-700" x-text="item.hasil"></p>
                <div class="flex items-center justify-between gap-2 pt-0.5">
                    <span class="px-1.5 py-0.5 rounded bg-blue-50 text-blue-700 border border-blue-200 font-semibold text-[10px]" x-text="item.status_tindak_lanjut"></span>
                    <template x-if="item.detail_url && item.id !== {{ $var }}.id">
                        <a :href="item.detail_url" class="text-[10px] font-bold text-blue-600 hover:underline">Buka Detail →</a>
                    </template>
                </div>
            </div>
        </template>
    </div>
</div>
