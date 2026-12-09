<?php

namespace App\Http\Controllers;

use App\Models\Event;
use App\Models\EventParticipant;
use App\Models\MasterData;
use App\Models\Prodi;
use App\Models\Prospek;
use App\Models\Perusahaan;
use App\Models\Sekolah;
use App\Models\User;
use App\Services\EventAttendanceService;
use App\Support\WhatsAppHelper;
use App\Rules\IndonesianWhatsApp;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Style\NumberFormat;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Symfony\Component\HttpFoundation\StreamedResponse;

class EventRecapController extends Controller
{
    /**
     * Display the Event & Kegiatan Recap page with filters, summary metrics, and monitoring table.
     */
    public function index(Request $request): View
    {
        $filters = $this->resolveFilters($request);
        $baseQuery = $this->buildEventQuery($filters);

        $summaryEvents = (clone $baseQuery)
            ->withCount([
                'participants',
                'attendedParticipants',
                'participants as linked_prospeks_count' => fn($q) => $q->whereNotNull('prospek_id'),
            ])
            ->get(['events.id', 'events.jumlah_peserta', 'events.jumlah_calon_mahasiswa', 'events.status']);

        $totalKegiatan = $summaryEvents->count();
        $kegiatanSelesai = $summaryEvents->whereIn('status', ['Selesai', 'Completed'])->count();
        $kegiatanTerjadwal = $summaryEvents->whereIn('status', ['Scheduled', 'Rencana', 'Sedang Berjalan'])->count();
        $totalPeserta = (int) $summaryEvents->sum(fn($e) => $e->effective_registered_count);
        $totalHadir = (int) $summaryEvents->sum(fn($e) => $e->attended_count);
        $totalTidakHadir = (int) $summaryEvents->sum(fn($e) => $e->absent_count);
        $totalCalonMahasiswa = (int) $summaryEvents->sum(fn($e) => $e->effective_calon_mahasiswa_count);

        $events = (clone $baseQuery)
            ->with(['type', 'eo', 'penanggungJawab', 'spvs.wilayah', 'sales', 'dosen', 'prodi', 'sekolah', 'perusahaan'])
            ->withCount([
                'participants',
                'attendedParticipants',
                'participants as linked_prospeks_count' => fn($q) => $q->whereNotNull('prospek_id'),
            ])
            ->orderByDesc('events.tanggal')
            ->orderByDesc('events.tanggal_mulai')
            ->orderByDesc('events.id')
            ->paginate(20)
            ->withQueryString();

        $eventTypes = MasterData::where('type', 'jenis_event')
            ->where('status', 'Aktif')
            ->orderBy('nama')
            ->get();

        $picOptions = User::whereIn('role', ['EO', 'SPV', 'Admin', 'HM', 'Sales'])
            ->where('status', 'Aktif')
            ->orderBy('name')
            ->get(['id', 'name', 'role']);

        $spvs = User::whereIn('role', ['SPV', 'Supervisor Marketing', 'Supervisor'])
            ->where('status', 'Aktif')
            ->with('wilayah')
            ->orderBy('name')
            ->get();
        $otherEos = User::where('role', 'EO')
            ->where('status', 'Aktif')
            ->where('id', '!=', Auth::id())
            ->orderBy('name')
            ->get();
        $dosens = User::whereIn('role', ['Dosen', 'Staff', 'Admin', 'SPV'])
            ->where('status', 'Aktif')
            ->orderBy('name')
            ->get();
        $prodis = Prodi::where('status', 'Aktif')->orderBy('nama')->get();
        $sekolahs = Sekolah::where('status', 'Aktif')->orderBy('nama')->get();
        $perusahaans = Perusahaan::where('status', 'Aktif')->orderBy('nama')->get();

        $summary = [
            'total_kegiatan'         => $totalKegiatan,
            'kegiatan_selesai'       => $kegiatanSelesai,
            'kegiatan_terjadwal'     => $kegiatanTerjadwal,
            'total_peserta'          => $totalPeserta,
            'total_hadir'            => $totalHadir,
            'total_tidak_hadir'      => $totalTidakHadir,
            'total_calon_mahasiswa'  => $totalCalonMahasiswa,
        ];

        return view('events.rekap', compact(
            'events',
            'filters',
            'summary',
            'eventTypes',
            'picOptions',
            'spvs',
            'otherEos',
            'dosens',
            'prodis',
            'sekolahs',
            'perusahaans'
        ));
    }

    /**
     * Update recap metrics, outcomes, evaluation, status, and documentation for an event.
     */
    public function updateRecap(Request $request, Event $event): RedirectResponse
    {
        Gate::authorize('update', $event);

        $validated = $request->validate([
            'penanggung_jawab_id'    => 'nullable|exists:users,id',
            'status'                 => 'required|string|in:Scheduled,Rencana,Sedang Berjalan,Selesai,Completed,Cancelled,Batal',
            'jumlah_peserta'         => 'nullable|integer|min:0|max:1000000',
            'jumlah_calon_mahasiswa' => 'nullable|integer|min:0|max:1000000',
            'hasil_capaian'          => 'nullable|string|max:5000',
            'evaluasi_catatan'       => 'nullable|string|max:5000',
            'dokumentasi'            => 'nullable|file|mimes:jpg,jpeg,png,pdf|max:5120',
        ]);

        $payload = [
            'penanggung_jawab_id'    => $validated['penanggung_jawab_id'] ?? $event->penanggung_jawab_id,
            'status'                 => $validated['status'],
            'jumlah_peserta'         => (int) ($validated['jumlah_peserta'] ?? 0),
            'jumlah_calon_mahasiswa' => (int) ($validated['jumlah_calon_mahasiswa'] ?? 0),
            'hasil_capaian'          => $validated['hasil_capaian'] ?? null,
            'evaluasi_catatan'       => $validated['evaluasi_catatan'] ?? null,
        ];

        if ($request->hasFile('dokumentasi') && $request->file('dokumentasi')->isValid()) {
            if ($event->dokumentasi) {
                Storage::disk('public')->delete($event->dokumentasi);
            }
            $payload['dokumentasi'] = $request->file('dokumentasi')->store('events/dokumentasi', 'public');
        }

        $event->update($payload);

        return redirect()->back()->with('success', 'Rekap hasil & evaluasi event berhasil diperbarui.');
    }

    /**
     * Show detailed Event Recap page with participant list, QR attendance token/URL, and scan check-in.
     */
    public function show(Event $event): View
    {
        $event->load([
            'type', 'eo', 'penanggungJawab', 'spvs.wilayah', 'sales',
            'dosen', 'prodi', 'sekolah', 'perusahaan',
            'participants.prospek', 'participants.prodi', 'sourceProspeks.prodi',
        ])->loadCount([
            'participants',
            'attendedParticipants',
            'participants as linked_prospeks_count' => fn($q) => $q->whereNotNull('prospek_id'),
        ]);

        $registeredProspekIds = $event->participants->pluck('prospek_id')->filter()->values()->toArray();
        $availableProspeks = Prospek::active()
            ->when(!empty($registeredProspekIds), fn($q) => $q->whereNotIn('id', $registeredProspekIds))
            ->orderByDesc('id')
            ->limit(150)
            ->get(['id', 'name', 'pic', 'whatsapp', 'type', 'prodi_id', 'kelas']);

        $prodis = Prodi::where('status', 'Aktif')->orderBy('nama')->get();
        $qrScanUrl = route('presensi.qr', $event->qr_code);

        return view('events.rekap-show', compact('event', 'availableProspeks', 'prodis', 'qrScanUrl'));
    }

    /**
     * Register a participant on this Event (pre-registration; not marked hadir until QR scan).
     */
    public function registerParticipant(Request $request, Event $event): RedirectResponse
    {
        Gate::authorize('update', $event);

        if ($request->filled('no_whatsapp')) {
            $request->merge(['no_whatsapp' => WhatsAppHelper::prepareForValidation($request->no_whatsapp)]);
        }

        $validated = $request->validate([
            'prospek_id'     => 'nullable|exists:prospeks,id',
            'nama'           => 'required_without:prospek_id|nullable|string|max:255',
            'no_whatsapp'    => ['required_without:prospek_id', 'nullable', 'string', 'max:25', new IndonesianWhatsApp(allowEmpty: true)],
            'email'          => 'nullable|email|max:255',
            'asal_instansi'  => 'nullable|string|max:255',
            'asal_kelas'     => 'nullable|string|max:100',
            'prodi_id'       => 'nullable|exists:prodis,id',
            'kelas'          => 'nullable|in:Reguler,Karyawan',
            'create_prospek' => 'nullable|boolean',
            'check_in_now'   => 'nullable|boolean',
            'qr_code'        => 'nullable|string|max:120',
            'notes'          => 'nullable|string|max:1000',
        ]);

        if ($request->boolean('check_in_now')) {
            $token = trim((string) (($validated['qr_code'] ?? null) ?: $event->qr_code));
            if ($token !== $event->qr_code) {
                return redirect()->back()->withErrors(['qr_code' => 'Token QR Code tidak cocok dengan event ini.']);
            }

            $checkIn = app(EventAttendanceService::class)->checkInByQr(
                $event->qr_code,
                array_merge($validated, ['create_prospek' => $request->boolean('create_prospek')]),
                Auth::user(),
                'manual_qr_form'
            );

            return redirect()->back()->with(
                ($checkIn['already_attended'] ?? false) ? 'info' : 'success',
                $checkIn['message'] ?? 'Peserta berhasil didaftarkan dan dicatat hadir.'
            );
        }

        $result = app(EventAttendanceService::class)->registerParticipant(
            $event,
            array_merge($validated, ['create_prospek' => $request->boolean('create_prospek')]),
            Auth::user(),
            'manual'
        );

        if ($result['already_registered'] ?? false) {
            return redirect()->back()->with('error', 'Peserta tersebut sudah terdaftar pada event ini.');
        }

        return redirect()->back()->with('success', 'Peserta berhasil didaftarkan ke event.');
    }

    /**
     * Check-in a participant on this Event using QR token validation (prevents duplicate check-ins).
     */
    public function scanQrCheckIn(Request $request, Event $event): RedirectResponse
    {
        Gate::authorize('update', $event);

        if ($request->filled('no_whatsapp')) {
            $request->merge(['no_whatsapp' => WhatsAppHelper::prepareForValidation($request->no_whatsapp)]);
        }

        $validated = $request->validate([
            'qr_code'        => 'required|string|max:120',
            'participant_id' => 'nullable|exists:event_participants,id',
            'prospek_id'     => 'nullable|exists:prospeks,id',
            'nama'           => 'nullable|string|max:255',
            'no_whatsapp'    => ['nullable', 'string', 'max:25', new IndonesianWhatsApp(allowEmpty: true)],
            'email'          => 'nullable|email|max:255',
            'asal_instansi'  => 'nullable|string|max:255',
            'prodi_id'       => 'nullable|exists:prodis,id',
            'kelas'          => 'nullable|in:Reguler,Karyawan',
        ]);

        if (trim($validated['qr_code']) !== $event->qr_code) {
            return redirect()->back()->withErrors(['qr_code' => 'Token QR Code tidak cocok dengan event ini (' . $event->qr_code . ').']);
        }

        if (!empty($validated['participant_id'])) {
            $participant = EventParticipant::where('event_id', $event->id)->findOrFail($validated['participant_id']);
            $validated['prospek_id'] = $validated['prospek_id'] ?? $participant->prospek_id;
            $validated['nama'] = $validated['nama'] ?: $participant->nama;
            $validated['no_whatsapp'] = $validated['no_whatsapp'] ?: $participant->no_whatsapp;
            $validated['email'] = $validated['email'] ?: $participant->email;
            $validated['asal_instansi'] = $validated['asal_instansi'] ?: $participant->asal_instansi;
        }

        if (empty($validated['prospek_id']) && (empty($validated['nama']) || empty($validated['no_whatsapp']))) {
            return redirect()->back()->withErrors(['qr_code' => 'Pilih peserta/prospek atau lengkapi nama & nomor WhatsApp peserta.']);
        }

        $result = app(EventAttendanceService::class)->checkInByQr(
            $validated['qr_code'],
            $validated,
            Auth::user(),
            'qr_scan'
        );

        if ($result['already_attended'] ?? false) {
            return redirect()->back()->with('error', $result['message']);
        }

        return redirect()->back()->with('success', $result['message']);
    }

    /**
     * Export filtered Event & Kegiatan recap as .xlsx using PhpSpreadsheet.
     */
    public function export(Request $request): StreamedResponse
    {
        $filters = $this->resolveFilters($request);

        $events = $this->buildEventQuery($filters)
            ->with(['type', 'eo', 'penanggungJawab', 'spvs', 'sales', 'sekolah', 'perusahaan', 'prodi', 'participants.prospek', 'participants.prodi'])
            ->withCount([
                'participants',
                'attendedParticipants',
                'participants as linked_prospeks_count' => fn($q) => $q->whereNotNull('prospek_id'),
            ])
            ->orderByDesc('events.tanggal')
            ->orderByDesc('events.tanggal_mulai')
            ->orderByDesc('events.id')
            ->get();

        $spreadsheet = new Spreadsheet();
        $spreadsheet->getProperties()
            ->setCreator('CRM Marketing & Sales PMB UCIC')
            ->setTitle('Rekap Event & Kegiatan PMB')
            ->setSubject('Laporan Rekap Event & Kegiatan');

        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('Rekap Event & Kegiatan');

        $headers = [
            'No',
            'Nama Event / Kegiatan',
            'Jenis Kegiatan',
            'Tanggal Pelaksanaan',
            'Waktu',
            'Lokasi',
            'Penanggung Jawab',
            'Tim Pelaksana',
            'Status',
            'Jumlah Peserta',
            'Calon Mahasiswa Diperoleh',
            'Hasil & Capaian',
            'Evaluasi / Catatan',
            'Dokumentasi',
            'Hadir (Scan QR)',
            'Tidak Hadir',
            'Persentase Kehadiran (%)',
        ];

        $totalCols = count($headers);
        $lastCol = Coordinate::stringFromColumnIndex($totalCols);

        foreach ($headers as $idx => $title) {
            $colLetter = Coordinate::stringFromColumnIndex($idx + 1);
            $sheet->setCellValueExplicit($colLetter . '1', $title, DataType::TYPE_STRING);
        }

        $sheet->getStyle("A1:{$lastCol}1")->applyFromArray([
            'font' => [
                'bold'  => true,
                'color' => ['rgb' => 'FFFFFF'],
                'size'  => 11,
                'name'  => 'Calibri',
            ],
            'fill' => [
                'fillType'   => Fill::FILL_SOLID,
                'startColor' => ['rgb' => '0F172A'],
            ],
            'alignment' => [
                'vertical'   => Alignment::VERTICAL_CENTER,
                'horizontal' => Alignment::HORIZONTAL_LEFT,
            ],
            'borders' => [
                'allBorders' => [
                    'borderStyle' => Border::BORDER_THIN,
                    'color'       => ['rgb' => '334155'],
                ],
            ],
        ]);
        $sheet->getRowDimension(1)->setRowHeight(28);
        $sheet->freezePane('A2');

        $row = 2;
        $no = 1;
        $totalPeserta = 0;
        $totalHadir = 0;
        $totalTidakHadir = 0;
        $totalMaba = 0;

        foreach ($events as $event) {
            $tanggalText = $event->tanggal
                ? Carbon::parse($event->tanggal)->format('d/m/Y')
                : ($event->tanggal_mulai ? Carbon::parse($event->tanggal_mulai)->format('d/m/Y') : '-');

            $waktuMulai = $event->waktu_mulai
                ? (is_string($event->waktu_mulai) ? substr($event->waktu_mulai, 0, 5) : Carbon::parse($event->waktu_mulai)->format('H:i'))
                : ($event->tanggal_mulai ? Carbon::parse($event->tanggal_mulai)->format('H:i') : '-');
            $waktuSelesai = $event->waktu_selesai
                ? (is_string($event->waktu_selesai) ? substr($event->waktu_selesai, 0, 5) : Carbon::parse($event->waktu_selesai)->format('H:i'))
                : ($event->tanggal_selesai ? Carbon::parse($event->tanggal_selesai)->format('H:i') : '-');
            $waktuText = ($waktuMulai !== '-' && $waktuSelesai !== '-') ? "{$waktuMulai} - {$waktuSelesai}" : '-';

            $peserta = (int) $event->effective_registered_count;
            $hadir = (int) $event->attended_count;
            $tidakHadir = (int) $event->absent_count;
            $persenHadir = $event->attendance_percentage;
            $calonMaba = (int) $event->effective_calon_mahasiswa_count;
            $totalPeserta += $peserta;
            $totalHadir += $hadir;
            $totalTidakHadir += $tidakHadir;
            $totalMaba += $calonMaba;

            $values = [
                $no++,
                $event->name ?: ($event->nama ?: '-'),
                $event->type?->nama ?: 'Kegiatan Internal',
                $tanggalText,
                $waktuText,
                $event->lokasi ?: '-',
                $event->penanggung_jawab_label,
                $event->tim_pelaksana_label,
                $event->status ?: '-',
                $peserta,
                $calonMaba,
                $event->hasil_capaian ?: '-',
                $event->evaluasi_catatan ?: ($event->deskripsi ?: '-'),
                $event->dokumentasi ? basename($event->dokumentasi) : 'Tidak ada',
                $hadir,
                $tidakHadir,
                $persenHadir,
            ];

            foreach ($values as $idx => $val) {
                $colIdx = $idx + 1;
                $coord = Coordinate::stringFromColumnIndex($colIdx) . $row;
                if (in_array($colIdx, [1, 10, 11, 15, 16], true)) {
                    $sheet->setCellValueExplicit($coord, (int) $val, DataType::TYPE_NUMERIC);
                    $sheet->getStyle($coord)->getNumberFormat()->setFormatCode('#,##0');
                    $sheet->getStyle($coord)->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);
                } elseif ($colIdx === 17) {
                    $sheet->setCellValueExplicit($coord, (float) $val, DataType::TYPE_NUMERIC);
                    $sheet->getStyle($coord)->getNumberFormat()->setFormatCode('0.0"%"');
                    $sheet->getStyle($coord)->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);
                } else {
                    $sheet->setCellValueExplicit($coord, (string) $val, DataType::TYPE_STRING);
                }
            }

            if ($row % 2 === 0) {
                $sheet->getStyle("A{$row}:{$lastCol}{$row}")->applyFromArray([
                    'fill' => [
                        'fillType'   => Fill::FILL_SOLID,
                        'startColor' => ['rgb' => 'F8FAFC'],
                    ],
                ]);
            }
            $sheet->getRowDimension($row)->setRowHeight(22);
            $row++;
        }

        $lastDataRow = max($row - 1, 1);
        if ($lastDataRow >= 2) {
            $sheet->getStyle("A2:{$lastCol}{$lastDataRow}")->applyFromArray([
                'font' => ['size' => 10, 'name' => 'Calibri', 'color' => ['rgb' => '1E293B']],
                'borders' => [
                    'allBorders' => [
                        'borderStyle' => Border::BORDER_THIN,
                        'color'       => ['rgb' => 'E2E8F0'],
                    ],
                ],
                'alignment' => ['vertical' => Alignment::VERTICAL_CENTER],
            ]);
            $sheet->setAutoFilter("A1:{$lastCol}{$lastDataRow}");
        }

        // Summary row
        $summaryRow = $row + 1;
        $sheet->setCellValueExplicit("A{$summaryRow}", 'TOTAL RINGKASAN', DataType::TYPE_STRING);
        $sheet->setCellValueExplicit("B{$summaryRow}", $events->count() . ' Kegiatan', DataType::TYPE_STRING);
        $sheet->setCellValueExplicit("J{$summaryRow}", $totalPeserta, DataType::TYPE_NUMERIC);
        $sheet->getStyle("J{$summaryRow}")->getNumberFormat()->setFormatCode('#,##0');
        $sheet->setCellValueExplicit("K{$summaryRow}", $totalMaba, DataType::TYPE_NUMERIC);
        $sheet->getStyle("K{$summaryRow}")->getNumberFormat()->setFormatCode('#,##0');
        $sheet->setCellValueExplicit("O{$summaryRow}", $totalHadir, DataType::TYPE_NUMERIC);
        $sheet->getStyle("O{$summaryRow}")->getNumberFormat()->setFormatCode('#,##0');
        $sheet->setCellValueExplicit("P{$summaryRow}", $totalTidakHadir, DataType::TYPE_NUMERIC);
        $sheet->getStyle("P{$summaryRow}")->getNumberFormat()->setFormatCode('#,##0');
        $avgRate = $totalPeserta > 0 ? round(($totalHadir / $totalPeserta) * 100, 1) : 0.0;
        $sheet->setCellValueExplicit("Q{$summaryRow}", $avgRate, DataType::TYPE_NUMERIC);
        $sheet->getStyle("Q{$summaryRow}")->getNumberFormat()->setFormatCode('0.0"%"');
        $sheet->getStyle("A{$summaryRow}:{$lastCol}{$summaryRow}")->applyFromArray([
            'font' => ['bold' => true, 'size' => 10, 'name' => 'Calibri'],
            'fill' => [
                'fillType'   => Fill::FILL_SOLID,
                'startColor' => ['rgb' => 'EFF6FF'],
            ],
            'borders' => [
                'top' => ['borderStyle' => Border::BORDER_MEDIUM, 'color' => ['rgb' => '1E3A8A']],
            ],
        ]);

        for ($col = 1; $col <= $totalCols; $col++) {
            $sheet->getColumnDimension(Coordinate::stringFromColumnIndex($col))->setAutoSize(true);
        }

        // Sheet 2: Daftar Peserta & Log Absensi QR Code
        $pSheet = $spreadsheet->createSheet();
        $pSheet->setTitle('Daftar Peserta Event');
        $pHeaders = [
            'No', 'Nama Event', 'Tanggal Event', 'Nama Peserta', 'No. WhatsApp',
            'Email', 'Instansi / Sekolah', 'Prodi Minat', 'Status Kehadiran',
            'Waktu Terdaftar', 'Waktu Scan QR', 'Prospek Terhubung', 'Sumber Absensi',
        ];
        $pLastCol = Coordinate::stringFromColumnIndex(count($pHeaders));
        foreach ($pHeaders as $idx => $title) {
            $pSheet->setCellValueExplicit(Coordinate::stringFromColumnIndex($idx + 1) . '1', $title, DataType::TYPE_STRING);
        }
        $pSheet->getStyle("A1:{$pLastCol}1")->applyFromArray([
            'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF'], 'size' => 11, 'name' => 'Calibri'],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => '0F172A']],
        ]);
        $pSheet->getRowDimension(1)->setRowHeight(26);
        $pSheet->freezePane('A2');

        $pRow = 2;
        $pNo = 1;
        foreach ($events as $event) {
            $evtDate = $event->tanggal ? Carbon::parse($event->tanggal)->format('d/m/Y') : '-';
            foreach ($event->participants as $part) {
                $pValues = [
                    $pNo++,
                    $event->name ?: ($event->nama ?: '-'),
                    $evtDate,
                    $part->nama,
                    $part->no_whatsapp ?: '-',
                    $part->email ?: '-',
                    $part->asal_instansi ?: '-',
                    $part->prodi ? ($part->prodi->jenjang . ' ' . $part->prodi->nama) : '-',
                    $part->status_kehadiran === EventParticipant::STATUS_HADIR ? 'Hadir (Scan QR)' : 'Terdaftar (Belum Scan)',
                    $part->registered_at ? Carbon::parse($part->registered_at)->format('d/m/Y H:i') : '-',
                    $part->attended_at ? Carbon::parse($part->attended_at)->format('d/m/Y H:i') : '-',
                    $part->prospek ? ($part->prospek->pic ?: $part->prospek->name) . ' (#' . $part->prospek->id . ')' : '-',
                    $part->attendance_source ?: '-',
                ];
                foreach ($pValues as $idx => $val) {
                    $pCoord = Coordinate::stringFromColumnIndex($idx + 1) . $pRow;
                    if ($idx === 0) {
                        $pSheet->setCellValueExplicit($pCoord, (int) $val, DataType::TYPE_NUMERIC);
                    } else {
                        $pSheet->setCellValueExplicit($pCoord, (string) $val, DataType::TYPE_STRING);
                    }
                }
                $pRow++;
            }
        }
        for ($col = 1; $col <= count($pHeaders); $col++) {
            $pSheet->getColumnDimension(Coordinate::stringFromColumnIndex($col))->setAutoSize(true);
        }
        $spreadsheet->setActiveSheetIndex(0);

        $filename = 'UCIC_CRM_Rekap_Event_' . date('Ymd_His') . '.xlsx';

        return response()->streamDownload(function () use ($spreadsheet) {
            $writer = new Xlsx($spreadsheet);
            $writer->save('php://output');
        }, $filename, [
            'Content-Type'        => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Content-Disposition' => 'attachment; filename="' . $filename . '"',
            'Cache-Control'       => 'max-age=0, no-cache, no-store, must-revalidate',
            'Pragma'              => 'public',
        ]);
    }

    /**
     * Resolve filter query parameters for Event Recap.
     */
    protected function resolveFilters(Request $request): array
    {
        return [
            'from_date'           => $request->get('from_date') ?: $request->get('start_date'),
            'to_date'             => $request->get('to_date') ?: $request->get('end_date'),
            'type_id'             => $request->get('type_id'),
            'penanggung_jawab_id' => $request->get('penanggung_jawab_id'),
            'status'              => $request->get('status'),
            'search'              => $request->get('search'),
        ];
    }

    /**
     * Build filtered query on events table (focusing on structured PMB events).
     */
    public function buildEventQuery(array $filters): Builder
    {
        $query = Event::query()->whereNotNull('events.type_id');

        if (!empty($filters['from_date'])) {
            $from = $filters['from_date'];
            $query->where(function ($q) use ($from) {
                $q->whereDate('events.tanggal', '>=', $from)
                  ->orWhere(function ($sub) use ($from) {
                      $sub->whereNull('events.tanggal')
                          ->whereDate('events.tanggal_mulai', '>=', $from);
                  });
            });
        }

        if (!empty($filters['to_date'])) {
            $to = $filters['to_date'];
            $query->where(function ($q) use ($to) {
                $q->whereDate('events.tanggal', '<=', $to)
                  ->orWhere(function ($sub) use ($to) {
                      $sub->whereNull('events.tanggal')
                          ->whereDate('events.tanggal_mulai', '<=', $to);
                  });
            });
        }

        if (!empty($filters['type_id']) && $filters['type_id'] !== 'all') {
            $query->where('events.type_id', $filters['type_id']);
        }

        if (!empty($filters['penanggung_jawab_id']) && $filters['penanggung_jawab_id'] !== 'all') {
            $picId = $filters['penanggung_jawab_id'];
            $query->where(function ($q) use ($picId) {
                $q->where('events.penanggung_jawab_id', $picId)
                  ->orWhere('events.eo_id', $picId)
                  ->orWhereHas('spvs', fn($sq) => $sq->where('users.id', $picId))
                  ->orWhereHas('sales', fn($sq) => $sq->where('users.id', $picId));
            });
        }

        if (!empty($filters['status']) && $filters['status'] !== 'all') {
            $query->where('events.status', $filters['status']);
        }

        if (!empty($filters['search'])) {
            $s = '%' . trim($filters['search']) . '%';
            $query->where(function ($q) use ($s) {
                $q->where('events.name', 'like', $s)
                  ->orWhere('events.nama', 'like', $s)
                  ->orWhere('events.lokasi', 'like', $s)
                  ->orWhere('events.hasil_capaian', 'like', $s)
                  ->orWhere('events.evaluasi_catatan', 'like', $s);
            });
        }

        return $query;
    }
}
