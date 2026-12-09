<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Prospek;
use App\Models\ProspekTimeline;
use App\Models\Sekolah;
use App\Models\Perusahaan;
use App\Services\EventAttendanceService;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use App\Support\WhatsAppHelper;
use App\Rules\IndonesianWhatsApp;
use Illuminate\Support\Facades\DB;

class PresensiController extends Controller
{
    /**
     * Store presensi sekolah via API.
     */
    public function storeSchool(Request $request)
    {
        $request->merge(['jenis_instansi' => 'Sekolah']);

        if ($request->filled('no_whatsapp')) {
            $request->merge(['no_whatsapp' => WhatsAppHelper::prepareForValidation($request->no_whatsapp)]);
        }
        if ($request->filled('wa_ortu')) {
            $request->merge(['wa_ortu' => WhatsAppHelper::prepareForValidation($request->wa_ortu)]);
        }

        $validated = $request->validate([
            'jenis_instansi'    => 'required|in:Sekolah,PT',
            'sekolah_id'        => 'nullable|exists:sekolahs,id',
            'sekolah_manual'    => 'nullable|string|max:255',
            'perusahaan_id'     => 'nullable|exists:perusahaans,id',
            'perusahaan_manual' => 'nullable|string|max:255',
            'nama'              => 'required|string|max:255',
            'no_whatsapp'       => ['required', 'string', 'max:25', new IndonesianWhatsApp(allowEmpty: false)],
            'wa_ortu'           => ['nullable', 'string', 'max:25', new IndonesianWhatsApp(allowEmpty: true)],
            'asal_kelas'        => 'nullable|string|max:255',
            'prodi_id' => ['required','string','exclude_if:prodi_id,lainnya','exists:prodis,id'],
            'prodi_lainnya'     => 'nullable|required_if:prodi_id,lainnya|string|max:255',
            'kelas'             => 'required|in:Reguler,Karyawan',
            'event_qr'          => 'nullable|string|max:120',
            'qr_code'           => 'nullable|string|max:120',
            'email'             => 'nullable|email|max:255',
        ]);

        $qrToken = trim((string) ($validated['event_qr'] ?? $validated['qr_code'] ?? ''));
        $event = null;
        if ($qrToken !== '') {
            $event = app(EventAttendanceService::class)->resolveEventByQrToken($qrToken);
            if (!$event) {
                return response()->json(['message' => 'Kode QR Event tidak valid atau tidak ditemukan.'], 422);
            }
        }

        if ($validated['jenis_instansi'] === 'Sekolah' && empty($validated['sekolah_id']) && empty($validated['sekolah_manual'])) {
            return response()->json(['message' => 'Nama sekolah wajib dipilih atau diisi manual jika belum terdaftar.'], 422);
        }

        $name = $validated['nama'];
        $sekolahId = null;
        $perusahaanId = null;
        $wilayahId = null;
        $manualNotes = null;

        if ($validated['jenis_instansi'] === 'Sekolah') {
            if (!empty($validated['sekolah_id'])) {
                $sekolah = Sekolah::find($validated['sekolah_id']);
                if ($sekolah) {
                    $name = $sekolah->nama;
                    $sekolahId = $sekolah->id;
                    $wilayahId = $sekolah->wilayah_id;
                }
            } elseif (!empty($validated['sekolah_manual'])) {
                $manualName = trim($validated['sekolah_manual']);
                $matched = Sekolah::whereRaw('LOWER(nama) = ?', [strtolower($manualName)])->first();
                if ($matched) {
                    $name = $matched->nama;
                    $sekolahId = $matched->id;
                    $wilayahId = $matched->wilayah_id;
                } else {
                    $newSchool = Sekolah::create([
                        'kode'   => 'SCH-' . strtoupper(Str::random(6)),
                        'nama'   => $manualName,
                        'status' => 'Aktif',
                    ]);
                    $name = $newSchool->nama;
                    $sekolahId = $newSchool->id;
                    $wilayahId = null;
                    $manualNotes = 'Sekolah baru otomatis ditambahkan ke Master Data: ' . $manualName;
                }
            }
        } elseif ($validated['jenis_instansi'] === 'PT') {
            if (!empty($validated['perusahaan_id'])) {
                $perusahaan = Perusahaan::find($validated['perusahaan_id']);
                if ($perusahaan) {
                    $name = $perusahaan->nama;
                    $perusahaanId = $perusahaan->id;
                    $wilayahId = $perusahaan->wilayah_id;
                }
            } elseif (!empty($validated['perusahaan_manual'])) {
                $name = trim($validated['perusahaan_manual']) ?: $validated['nama'];
                $manualNotes = 'Perusahaan (Belum Terdaftar): ' . trim($validated['perusahaan_manual']);
            }
        }

        $notes = 'Diinput mandiri melalui API Presensi Siswa';
        if ($manualNotes) {
            $notes .= ' | ' . $manualNotes;
        }

        $formattedWa = WhatsAppHelper::formatForDatabase($validated['no_whatsapp']);
        $existing = Prospek::where('whatsapp', $formattedWa)->first();

        if ($existing) {
            $existing->update([
                'pic'           => $validated['nama'],
                'pic_phone'     => $formattedWa,
                'wa_ortu'       => WhatsAppHelper::formatForDatabase($validated['wa_ortu'] ?? null) ?: $existing->wa_ortu,
                'asal_kelas'    => $validated['asal_kelas'] ?? $existing->asal_kelas,
                'prodi_id'      => $validated['prodi_id'] === 'lainnya' ? $existing->prodi_id : ($validated['prodi_id'] ?? $existing->prodi_id),
                'prodi_lainnya' => $validated['prodi_id'] === 'lainnya' ? ($validated['prodi_lainnya'] ?? $existing->prodi_lainnya) : $existing->prodi_lainnya,
                'kelas'         => $validated['kelas'] ?? $existing->kelas,
                'sekolah_id'      => $sekolahId ?: $existing->sekolah_id,
                'wilayah_id'      => $wilayahId ?: $existing->wilayah_id,
                'perusahaan_id'   => $perusahaanId ?: $existing->perusahaan_id,
                'source_event_id' => $existing->source_event_id ?: $event?->id,
            ]);

            ProspekTimeline::create([
                'prospek_id'   => $existing->id,
                'user_id'      => null,
                'title'        => 'Presensi Siswa Masuk Kembali',
                'notes'        => 'Data presensi siswa masuk kembali melalui API presensi sekolah. Data diperbarui tanpa membuat duplikat.' . ($notes ? ' | ' . $notes : ''),
                'status_after' => $existing->status,
                'time'         => now(),
            ]);

            $attendance = null;
            if ($event) {
                $attendance = app(EventAttendanceService::class)->checkInByQr($event->qr_code, [
                    'prospek_id'    => $existing->id,
                    'nama'          => $validated['nama'],
                    'email'         => $validated['email'] ?? null,
                    'no_whatsapp'   => $formattedWa,
                    'asal_instansi' => $name,
                    'asal_kelas'    => $validated['asal_kelas'] ?? null,
                    'prodi_id'      => $validated['prodi_id'] === 'lainnya' ? null : $validated['prodi_id'],
                    'kelas'         => $validated['kelas'],
                ], null, 'qr_scan');
            }

            return response()->json([
                'message'          => 'Prospek presensi sekolah berhasil diperbarui',
                'data'             => $existing->fresh(),
                'already_attended' => (bool) ($attendance['already_attended'] ?? false),
                'participant'      => $attendance['participant'] ?? null,
            ], 200);
        }

        $prospek = DB::transaction(function () use ($validated, $event, $name, $sekolahId, $perusahaanId, $wilayahId, $formattedWa, $notes) {
            // Create prospect
            $prospek = Prospek::create([
                'name'             => $name,
                'whatsapp'         => $formattedWa,
                'wa_ortu'          => WhatsAppHelper::formatForDatabase($validated['wa_ortu'] ?? null),
                'pic'              => $validated['nama'],
                'pic_phone'        => $formattedWa,
                'type'             => $validated['jenis_instansi'] === 'PT' ? 'Corporate' : 'Sekolah',
                'sekolah_id'       => $sekolahId,
                'wilayah_id'       => $wilayahId,
                'asal_kelas'       => $validated['asal_kelas'] ?? null,
                'perusahaan_id'    => $perusahaanId,
                'prodi_id'         => $validated['prodi_id'] === 'lainnya' ? null : $validated['prodi_id'],
                'prodi_lainnya'    => $validated['prodi_id'] === 'lainnya' ? $validated['prodi_lainnya'] : null,
                'kelas'            => $validated['kelas'],
                'status'           => 'BARU',
                'stage_number'     => 1,
                'source'           => Prospek::SOURCE_PRESENSI_SISWA,
                'source_event_id'  => $event?->id,
                'notes'            => $notes,
                'owner_id'         => null,
                'sales_id'         => null,
                'cs_id'            => null,
                'status_takeover'  => 'Belum Di-takeover',
                'takeover_by_id'   => null,
                'takeover_at'      => null,
            ]);

            // Create timeline entry
            ProspekTimeline::create([
                'prospek_id'   => $prospek->id,
                'user_id'      => null,
                'title'        => 'Presensi Siswa Masuk',
                'notes'        => 'Data presensi siswa berhasil masuk ke CRM dari API presensi sekolah.',
                'status_after' => $prospek->status,
                'time'         => now(),
            ]);

            return $prospek;
        });

        $attendance = null;
        if ($event) {
            $attendance = app(EventAttendanceService::class)->checkInByQr($event->qr_code, [
                'prospek_id'    => $prospek->id,
                'nama'          => $validated['nama'],
                'email'         => $validated['email'] ?? null,
                'no_whatsapp'   => $formattedWa,
                'asal_instansi' => $name,
                'asal_kelas'    => $validated['asal_kelas'] ?? null,
                'prodi_id'      => $validated['prodi_id'] === 'lainnya' ? null : $validated['prodi_id'],
                'kelas'         => $validated['kelas'],
            ], null, 'qr_scan');
        }

        return response()->json([
            'message'          => 'Prospek presensi sekolah berhasil dibuat',
            'data'             => $prospek,
            'already_attended' => (bool) ($attendance['already_attended'] ?? false),
            'participant'      => $attendance['participant'] ?? null,
        ], 201);
    }

    /**
     * Store presensi corporate via API.
     */
    public function storeCorporate(Request $request)
    {
        $request->merge(['jenis_instansi' => 'PT']);

        if ($request->filled('no_whatsapp')) {
            $request->merge(['no_whatsapp' => WhatsAppHelper::prepareForValidation($request->no_whatsapp)]);
        }
        if ($request->filled('wa_ortu')) {
            $request->merge(['wa_ortu' => WhatsAppHelper::prepareForValidation($request->wa_ortu)]);
        }

        $validated = $request->validate([
            'perusahaan_id'     => 'nullable|exists:perusahaans,id',
            'perusahaan_manual' => 'nullable|string|max:255',
            'nama'              => 'required|string|max:255',
            'no_whatsapp'       => ['required', 'string', 'max:25', new IndonesianWhatsApp(allowEmpty: false)],
            'wa_ortu'           => ['nullable', 'string', 'max:25', new IndonesianWhatsApp(allowEmpty: true)],
            'asal_kelas'        => 'nullable|string|max:255',
            'prodi_id' => ['required','string','exclude_if:prodi_id,lainnya','exists:prodis,id'],
            'prodi_lainnya'     => 'nullable|required_if:prodi_id,lainnya|string|max:255',
            'kelas'             => 'required|in:Reguler,Karyawan',
            'event_qr'          => 'nullable|string|max:120',
            'qr_code'           => 'nullable|string|max:120',
            'email'             => 'nullable|email|max:255',
        ]);

        $qrToken = trim((string) ($validated['event_qr'] ?? $validated['qr_code'] ?? ''));
        $event = null;
        if ($qrToken !== '') {
            $event = app(EventAttendanceService::class)->resolveEventByQrToken($qrToken);
            if (!$event) {
                return response()->json(['message' => 'Kode QR Event tidak valid atau tidak ditemukan.'], 422);
            }
        }

        $name = $validated['nama'];
        $perusahaanId = null;
        $wilayahId = null;
        $manualNotes = null;

        if (!empty($validated['perusahaan_id'])) {
            $perusahaan = Perusahaan::find($validated['perusahaan_id']);
            if ($perusahaan) {
                $name = $perusahaan->nama;
                $perusahaanId = $perusahaan->id;
                $wilayahId = $perusahaan->wilayah_id;
            }
        } elseif (!empty($validated['perusahaan_manual'])) {
            $name = trim($validated['perusahaan_manual']);
            $manualNotes = 'Perusahaan (Belum Terdaftar): ' . $name;
        }

        $notes = 'Diinput mandiri melalui API Presensi Corporate';
        if ($manualNotes) {
            $notes .= ' | ' . $manualNotes;
        }

        $formattedWa = WhatsAppHelper::formatForDatabase($validated['no_whatsapp']);
        $existing = Prospek::where('whatsapp', $formattedWa)->first();

        if ($existing) {
            $existing->update([
                'pic'           => $validated['nama'],
                'pic_phone'     => $formattedWa,
                'wa_ortu'       => WhatsAppHelper::formatForDatabase($validated['wa_ortu'] ?? null) ?: $existing->wa_ortu,
                'asal_kelas'    => $validated['asal_kelas'] ?? $existing->asal_kelas,
                'prodi_id'      => $validated['prodi_id'] === 'lainnya' ? $existing->prodi_id : ($validated['prodi_id'] ?? $existing->prodi_id),
                'prodi_lainnya' => $validated['prodi_id'] === 'lainnya' ? ($validated['prodi_lainnya'] ?? $existing->prodi_lainnya) : $existing->prodi_lainnya,
                'kelas'         => $validated['kelas'] ?? $existing->kelas,
                'wilayah_id'    => $wilayahId ?: $existing->wilayah_id,
                'perusahaan_id' => $perusahaanId ?: $existing->perusahaan_id,
            ]);

            ProspekTimeline::create([
                'prospek_id'   => $existing->id,
                'user_id'      => null,
                'title'        => 'Presensi Corporate Masuk Kembali',
                'notes'        => 'Data presensi corporate masuk kembali melalui API presensi corporate. Data diperbarui tanpa membuat duplikat.' . ($notes ? ' | ' . $notes : ''),
                'status_after' => $existing->status,
                'time'         => now(),
            ]);

            return response()->json([
                'message' => 'Prospek presensi corporate berhasil diperbarui',
                'data'    => $existing,
            ], 200);
        }

        $prospek = DB::transaction(function () use ($validated, $request, $name, $perusahaanId, $wilayahId, $manualNotes, $formattedWa, $notes) {
            // Create prospect
            $prospek = Prospek::create([
                'name'             => $name,
                'whatsapp'         => $formattedWa,
                'wa_ortu'          => WhatsAppHelper::formatForDatabase($validated['wa_ortu'] ?? null),
                'pic'              => $validated['nama'],
                'pic_phone'        => $formattedWa,
                'type'             => 'Corporate',
                'sekolah_id'       => null,
                'wilayah_id'       => $wilayahId,
                'asal_kelas'       => $validated['asal_kelas'] ?? null,
                'perusahaan_id'    => $perusahaanId,
                'prodi_id'         => $validated['prodi_id'] === 'lainnya' ? null : $validated['prodi_id'],
                'prodi_lainnya'    => $validated['prodi_id'] === 'lainnya' ? $validated['prodi_lainnya'] : null,
                'kelas'            => $validated['kelas'],
                'status'           => 'BARU',
                'stage_number'     => 1,
                'source'           => Prospek::SOURCE_PRESENSI_SISWA,
                'notes'            => $notes,
                'owner_id'         => null,
                'sales_id'         => null,
                'cs_id'            => null,
                'status_takeover'  => 'Belum Di-takeover',
                'takeover_by_id'   => null,
                'takeover_at'      => null,
            ]);

            // Create timeline entry
            ProspekTimeline::create([
                'prospek_id'   => $prospek->id,
                'user_id'      => null,
                'title'        => 'Presensi Corporate Masuk',
                'notes'        => 'Data presensi corporate berhasil masuk ke CRM dari API presensi corporate.',
                'status_after' => $prospek->status,
                'time'         => now(),
            ]);

            return $prospek;
        });

        return response()->json([
            'message' => 'Prospek presensi corporate berhasil dibuat',
            'data'    => $prospek,
        ], 201);
    }

    /**
     * Dedicated QR Code event attendance scan endpoint.
     */
    public function scanQrCheckIn(Request $request)
    {
        if ($request->filled('no_whatsapp')) {
            $request->merge(['no_whatsapp' => WhatsAppHelper::prepareForValidation($request->no_whatsapp)]);
        }

        $validated = $request->validate([
            'qr_code'       => 'required|string|max:120',
            'prospek_id'    => 'nullable|exists:prospeks,id',
            'nama'          => 'required_without:prospek_id|string|max:255',
            'email'         => 'nullable|email|max:255',
            'no_whatsapp'   => ['required_without:prospek_id', 'nullable', 'string', 'max:25', new IndonesianWhatsApp(allowEmpty: true)],
            'asal_instansi' => 'nullable|string|max:255',
            'asal_kelas'    => 'nullable|string|max:100',
            'prodi_id'      => 'nullable|exists:prodis,id',
            'kelas'         => 'nullable|in:Reguler,Karyawan',
        ]);

        $result = app(EventAttendanceService::class)->checkInByQr(
            $validated['qr_code'],
            $validated,
            $request->user(),
            'qr_scan'
        );

        if (in_array($result['status'] ?? '', ['invalid_qr', 'cancelled_event'], true)) {
            return response()->json(['message' => $result['message']], 422);
        }

        return response()->json([
            'message'          => $result['message'],
            'already_attended' => (bool) ($result['already_attended'] ?? false),
            'event'            => [
                'id'                      => $result['event']->id,
                'name'                    => $result['event']->name ?: $result['event']->nama,
                'qr_code'                 => $result['event']->qr_code,
                'effective_registered_count' => $result['event']->effective_registered_count,
                'attended_count'          => $result['event']->attended_count,
            ],
            'participant'      => $result['participant'],
            'prospek'          => $result['prospek'],
        ], ($result['already_attended'] ?? false) ? 200 : 201);
    }
}
