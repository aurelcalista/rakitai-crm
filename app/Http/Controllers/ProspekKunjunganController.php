<?php

namespace App\Http\Controllers;

use App\Models\Kunjungan;
use App\Models\Prospek;
use App\Models\ProspekTimeline;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;

class ProspekKunjunganController extends Controller
{
    /**
     * Store a new follow-up / subsequent visit linked to an existing Prospek.
     * Preserves all prior visit history and assigns the authenticated officer server-side.
     */
    public function store(Request $request, Prospek $prospek): RedirectResponse
    {
        Gate::authorize('create', Kunjungan::class);
        Gate::authorize('view', $prospek);

        $validated = $this->validateVisitPayload($request);
        $user = auth()->user();
        [$lampiranPath, $fotoPath] = $this->storeAttachment($request);

        $jenis = $prospek->type === 'Corporate' ? 'Perusahaan' : 'Sekolah';
        $tujuanId = $jenis === 'Perusahaan'
            ? ($prospek->perusahaan_id ?? 0)
            : ($prospek->sekolah_id ?? 0);
        $namaInstitusi = $prospek->sekolah?->nama
            ?? $prospek->perusahaan?->nama
            ?? $prospek->name;

        $waktu = !empty($validated['waktu'])
            ? $validated['waktu'] . ':00'
            : now()->format('H:i:s');

        $existingCount = $prospek->kunjungans()->count();
        $nomor = 'KNJ-' . $user->id . '-' . now()->format('YmdHis') . '-' . strtoupper(\Illuminate\Support\Str::random(4));

        Kunjungan::create([
            'prospek_id'           => $prospek->id,
            'nomor'                => $nomor,
            'tanggal'              => $validated['tanggal'],
            'waktu'                => $waktu,
            'sales_id'             => $user->id,
            'user_id'              => $user->id,
            'created_by_role'      => $user->role,
            'prodi_id'             => $prospek->prodi_id,
            'jenis'                => $jenis,
            'tujuan_id'            => $tujuanId,
            'nama_institusi'       => $namaInstitusi,
            'tujuan_kunjungan'     => $validated['tujuan_kunjungan'],
            'pic_name'             => $validated['pihak_ditemui'],
            'pihak_ditemui'        => $validated['pihak_ditemui'],
            'pic_whatsapp'         => $prospek->whatsapp ?: ($prospek->pic_phone ?: '-'),
            'hasil'                => $validated['hasil'],
            'catatan'              => $validated['catatan'] ?? null,
            'status'               => 'Selesai',
            'status_tindak_lanjut' => $validated['status_tindak_lanjut'],
            'status_verifikasi'    => 'Terverifikasi',
            'is_verified'          => true,
            'foto_path'            => $fotoPath,
            'lampiran_path'        => $lampiranPath,
        ]);

        $visitOrder = $existingCount + 1;
        $this->syncProspekAfterVisit($prospek, $user->id, $visitOrder, $validated);

        return redirect()->back()->with('success', 'Catatan kunjungan ke-' . $visitOrder . ' berhasil ditambahkan.');
    }

    /**
     * Store a follow-up visit at the same place/prospek directly from a Kunjungan page.
     */
    public function storeFollowUpFromVisit(Request $request, Kunjungan $kunjungan): RedirectResponse
    {
        Gate::authorize('create', Kunjungan::class);
        Gate::authorize('view', $kunjungan);

        $validated = $this->validateVisitPayload($request);
        $user = auth()->user();
        [$lampiranPath, $fotoPath] = $this->storeAttachment($request);

        $waktu = !empty($validated['waktu'])
            ? $validated['waktu'] . ':00'
            : now()->format('H:i:s');

        $nomor = 'KNJ-' . $user->id . '-' . now()->format('YmdHis') . '-' . strtoupper(\Illuminate\Support\Str::random(4));
        $namaInstitusi = $kunjungan->nama_institusi
            ?: ($kunjungan->sekolah?->nama ?? $kunjungan->perusahaan?->nama ?? $kunjungan->tujuan_kunjungan ?? 'Kunjungan');

        $historyBefore = Kunjungan::getSamePlaceHistoryForVisit($kunjungan, $user);
        $visitOrder = ((int) ($historyBefore['visit_total_at_place'] ?? 1)) + 1;

        Kunjungan::create([
            'prospek_id'           => $kunjungan->prospek_id,
            'nomor'                => $nomor,
            'tanggal'              => $validated['tanggal'],
            'waktu'                => $waktu,
            'sales_id'             => $user->id,
            'user_id'              => $user->id,
            'created_by_role'      => $user->role,
            'prodi_id'             => $kunjungan->prodi_id,
            'jenis'                => $kunjungan->jenis ?: 'Sekolah',
            'tujuan_id'            => (int) ($kunjungan->tujuan_id ?? 0),
            'nama_institusi'       => $namaInstitusi,
            'alamat'               => $kunjungan->alamat,
            'tier'                 => $kunjungan->tier,
            'budget_maksimum'      => $kunjungan->budget_maksimum,
            'tujuan_kunjungan'     => $validated['tujuan_kunjungan'],
            'pic_name'             => $validated['pihak_ditemui'],
            'pihak_ditemui'        => $validated['pihak_ditemui'],
            'pic_whatsapp'         => $kunjungan->pic_whatsapp ?: '-',
            'hasil'                => $validated['hasil'],
            'catatan'              => $validated['catatan'] ?? null,
            'status'               => 'Selesai',
            'status_tindak_lanjut' => $validated['status_tindak_lanjut'],
            'status_verifikasi'    => 'Terverifikasi',
            'is_verified'          => true,
            'foto_path'            => $fotoPath,
            'lampiran_path'        => $lampiranPath,
        ]);

        if ($kunjungan->prospek_id && $kunjungan->prospek) {
            $this->syncProspekAfterVisit($kunjungan->prospek, $user->id, $visitOrder, $validated);
        }

        return redirect()->back()->with('success', 'Kunjungan lanjutan ke-' . $visitOrder . ' di ' . $namaInstitusi . ' berhasil ditambahkan.');
    }

    private function validateVisitPayload(Request $request): array
    {
        return $request->validate([
            'tanggal'              => 'required|date',
            'waktu'                => 'nullable|date_format:H:i',
            'tujuan_kunjungan'     => 'required|string|max:255',
            'pihak_ditemui'        => 'required|string|max:255',
            'hasil'                => 'required|string|max:2000',
            'status_tindak_lanjut' => ['required', 'string', Rule::in(Kunjungan::STATUS_TINDAK_LANJUT_OPTIONS)],
            'catatan'              => 'nullable|string|max:2000',
            'lampiran'             => 'nullable|file|mimes:jpg,jpeg,png,pdf|max:5120',
        ]);
    }

    private function storeAttachment(Request $request): array
    {
        if (!$request->hasFile('lampiran') || !$request->file('lampiran')->isValid()) {
            return [null, null];
        }

        $file = $request->file('lampiran');
        $lampiranPath = $file->store('kunjungan', 'public');
        $ext = strtolower($file->getClientOriginalExtension());
        $fotoPath = in_array($ext, ['jpg', 'jpeg', 'png'], true) ? $lampiranPath : null;

        return [$lampiranPath, $fotoPath];
    }

    private function syncProspekAfterVisit(Prospek $prospek, int $userId, int $visitOrder, array $validated): void
    {
        if ($prospek->needs_visit_report || $prospek->status === 'BARU') {
            $prospek->needs_visit_report = false;
            if ($prospek->status === 'BARU') {
                $prospek->status = 'KONTAK';
                $prospek->stage_number = 2;
            }
            $prospek->save();
        }

        ProspekTimeline::create([
            'prospek_id'   => $prospek->id,
            'user_id'      => $userId,
            'title'        => $visitOrder === 1 ? 'Kunjungan #1 Dicatat' : "Kunjungan Lanjutan #{$visitOrder} Dicatat",
            'notes'        => "{$validated['tujuan_kunjungan']} — Pihak ditemui: {$validated['pihak_ditemui']} ({$validated['status_tindak_lanjut']}). Hasil: {$validated['hasil']}",
            'status_after' => $prospek->status,
            'time'         => now(),
        ]);
    }

    /**
     * Update an existing prospect visit history record (permission checked by KunjunganPolicy).
     */
    public function update(Request $request, Kunjungan $kunjungan): RedirectResponse
    {
        Gate::authorize('update', $kunjungan);

        $validated = $request->validate([
            'tanggal'              => 'required|date',
            'waktu'                => 'nullable|date_format:H:i',
            'tujuan_kunjungan'     => 'required|string|max:255',
            'pihak_ditemui'        => 'required|string|max:255',
            'hasil'                => 'required|string|max:2000',
            'status_tindak_lanjut' => ['required', 'string', Rule::in(Kunjungan::STATUS_TINDAK_LANJUT_OPTIONS)],
            'catatan'              => 'nullable|string|max:2000',
            'lampiran'             => 'nullable|file|mimes:jpg,jpeg,png,pdf|max:5120',
        ]);

        $payload = [
            'tanggal'              => $validated['tanggal'],
            'tujuan_kunjungan'     => $validated['tujuan_kunjungan'],
            'pic_name'             => $validated['pihak_ditemui'],
            'pihak_ditemui'        => $validated['pihak_ditemui'],
            'hasil'                => $validated['hasil'],
            'status_tindak_lanjut' => $validated['status_tindak_lanjut'],
            'catatan'              => $validated['catatan'] ?? null,
        ];

        if (!empty($validated['waktu'])) {
            $payload['waktu'] = $validated['waktu'] . ':00';
        }

        if ($request->hasFile('lampiran') && $request->file('lampiran')->isValid()) {
            if ($kunjungan->lampiran_path) {
                Storage::disk('public')->delete($kunjungan->lampiran_path);
            }
            if ($kunjungan->foto_path && $kunjungan->foto_path !== $kunjungan->lampiran_path) {
                Storage::disk('public')->delete($kunjungan->foto_path);
            }
            $file = $request->file('lampiran');
            $lampiranPath = $file->store('kunjungan', 'public');
            $payload['lampiran_path'] = $lampiranPath;
            if (in_array(strtolower($file->getClientOriginalExtension()), ['jpg', 'jpeg', 'png'], true)) {
                $payload['foto_path'] = $lampiranPath;
            }
        }

        $kunjungan->update($payload);

        return redirect()->back()->with('success', 'Catatan kunjungan berhasil diperbarui.');
    }

    /**
     * Delete a visit history record (permission checked by KunjunganPolicy).
     */
    public function destroy(Kunjungan $kunjungan): RedirectResponse
    {
        Gate::authorize('delete', $kunjungan);

        if ($kunjungan->lampiran_path) {
            Storage::disk('public')->delete($kunjungan->lampiran_path);
        }
        if ($kunjungan->foto_path && $kunjungan->foto_path !== $kunjungan->lampiran_path) {
            Storage::disk('public')->delete($kunjungan->foto_path);
        }

        $kunjungan->delete();

        return redirect()->back()->with('success', 'Catatan kunjungan berhasil dihapus.');
    }
}
