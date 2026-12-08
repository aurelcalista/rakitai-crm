<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Kunjungan;
use App\Models\User;
use App\Models\Sekolah;
use App\Models\Perusahaan;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

class AdminKunjunganController extends Controller
{
    public function index(): View
    {
        Gate::authorize('viewAny', Kunjungan::class);

        $kunjunganModels = Kunjungan::with(['sales', 'user', 'tujuan', 'prospek'])->latest()->get();
        $historyMap = Kunjungan::buildSamePlaceHistoryMap($kunjunganModels, auth()->user());

        $kunjungan = $kunjunganModels->map(function ($k) use ($historyMap) {
            $officer = $k->petugas_user;
            $k->sales_nama = $officer ? $officer->name : '-';
            
            $namaTempat = '-';
            $pic = '-';
            $pic_phone = '-';

            if ($k->jenis === 'Sekolah' && $k->tujuan) {
                $namaTempat = $k->tujuan->nama;
                $pic = $k->pihak_ditemui ?: ($k->pic_name ?: ($k->tujuan->pic_name ?? '-'));
                $pic_phone = $k->pic_whatsapp ?: ($k->tujuan->pic_phone ?? '-');
            } elseif ($k->jenis === 'Perusahaan' && $k->tujuan) {
                $namaTempat = $k->tujuan->nama;
                $pic = $k->pihak_ditemui ?: ($k->pic_name ?: ($k->tujuan->pic_name ?? '-'));
                $pic_phone = $k->pic_whatsapp ?: ($k->tujuan->pic_phone ?? '-');
            } else {
                $namaTempat = $k->nama_institusi ?: ($k->tujuan_kunjungan ?: '-');
                $pic = $k->pihak_ditemui ?: ($k->pic_name ?: '-');
                $pic_phone = $k->pic_whatsapp ?? '-';
            }

            $history = $historyMap[$k->id] ?? [
                'visit_order'          => 1,
                'visit_total_at_place' => 1,
                'same_place_visits'    => [],
            ];

            return [
                'id'                   => $k->id,
                'prospek_id'           => $k->prospek_id,
                'nomor'                => $k->nomor,
                'tanggal'              => \Carbon\Carbon::parse($k->tanggal)->format('d M Y'),
                'tanggal_raw'          => $k->tanggal ? \Carbon\Carbon::parse($k->tanggal)->format('Y-m-d') : '',
                'waktu'                => $k->waktu,
                'sales'                => $k->sales_nama,
                'jenis'                => $k->jenis,
                'nama_tempat'          => $namaTempat,
                'tujuan'               => $k->tujuan_kunjungan ?: $namaTempat,
                'hasil'                => $k->hasil,
                'pic'                  => $pic,
                'pic_phone'            => $pic_phone,
                'catatan'              => $k->catatan,
                'status'               => $k->status,
                'status_tindak_lanjut' => $k->status_tindak_lanjut ?: 'Perlu Tindak Lanjut',
                'dosen_pemateri'       => $k->dosen ? $k->dosen->name : ($k->dosen_pemateri ?? '-'),
                'dosen_pemateri_raw'   => $k->dosen_pemateri ?? '',
                'foto'                 => $k->foto_path ? \Storage::url($k->foto_path) : null,
                'visit_order'          => $history['visit_order'],
                'visit_total_at_place' => $history['visit_total_at_place'],
                'same_place_visits'    => $history['same_place_visits'],
                'riwayat'              => array_map(fn ($item) => [
                    'aksi'  => "Kunjungan #{$item['urutan']}: {$item['tujuan_kunjungan']} ({$item['status_tindak_lanjut']}) oleh {$item['petugas']}",
                    'waktu' => "{$item['tanggal']} • {$item['waktu']}",
                ], $history['same_place_visits']),
            ];
        });

        $salesList = $kunjungan->pluck('sales')
            ->filter(fn ($s) => is_string($s) && $s !== '' && $s !== '-')
            ->unique()
            ->sort()
            ->values()
            ->prepend('Semua Petugas');
        $statusTindakLanjutOptions = Kunjungan::STATUS_TINDAK_LANJUT_OPTIONS;

        return view('admin.kunjungan.index', compact('kunjungan', 'salesList', 'statusTindakLanjutOptions'));
    }

    public function update(Request $request, Kunjungan $kunjungan)
    {
        Gate::authorize('update', $kunjungan);

        if ($request->filled('pic_whatsapp')) {
            $request->merge(['pic_whatsapp' => \App\Support\WhatsAppHelper::prepareForValidation($request->pic_whatsapp)]);
        }

        $validated = $request->validate([
            'tanggal'              => 'required|date',
            'waktu'                => 'nullable|string',
            'jenis'                => 'required|string|in:Sekolah,Perusahaan',
            'tujuan_kunjungan'     => 'required|string',
            'nama_institusi'       => 'nullable|string',
            'pic_name'             => 'nullable|string',
            'pihak_ditemui'        => 'nullable|string|max:255',
            'pic_whatsapp'         => ['nullable', 'string', 'max:25', new \App\Rules\IndonesianWhatsApp(allowEmpty: true)],
            'alamat'               => 'nullable|string',
            'hasil'                => 'nullable|string',
            'catatan'              => 'nullable|string',
            'status'               => 'required|in:Menunggu,Proses,Selesai',
            'status_tindak_lanjut' => ['nullable', 'string', \Illuminate\Validation\Rule::in(Kunjungan::STATUS_TINDAK_LANJUT_OPTIONS)],
            'dosen_pemateri'       => 'nullable|string|max:255',
            'foto'                 => 'nullable|image|mimes:jpg,jpeg|max:5120',
            'lampiran'             => 'nullable|file|mimes:jpg,jpeg,png,pdf|max:5120',
        ]);

        if ($request->hasFile('foto') && $request->file('foto')->isValid()) {
            if ($kunjungan->foto_path) {
                \Storage::disk('public')->delete($kunjungan->foto_path);
            }
            $validated['foto_path'] = $request->file('foto')->store('kunjungan', 'public');
        }

        if ($request->hasFile('lampiran') && $request->file('lampiran')->isValid()) {
            if ($kunjungan->lampiran_path) {
                \Storage::disk('public')->delete($kunjungan->lampiran_path);
            }
            $validated['lampiran_path'] = $request->file('lampiran')->store('kunjungan', 'public');
        }

        if ($request->filled('tujuan_kunjungan') && !$request->filled('nama_institusi')) {
            $validated['nama_institusi'] = $request->tujuan_kunjungan;
        }

        if (array_key_exists('pic_whatsapp', $validated)) {
            $validated['pic_whatsapp'] = \App\Support\WhatsAppHelper::formatForDatabase($validated['pic_whatsapp']);
        }

        $kunjungan->update($validated);

        return redirect()->back()->with('success', 'Kunjungan berhasil diperbarui!');
    }

    public function destroy(Kunjungan $kunjungan)
    {
        Gate::authorize('delete', $kunjungan);

        if ($kunjungan->foto_path) {
            \Storage::disk('public')->delete($kunjungan->foto_path);
        }

        $kunjungan->delete();
        return redirect()->back()->with('success', 'Kunjungan berhasil dihapus!');
    }
}
