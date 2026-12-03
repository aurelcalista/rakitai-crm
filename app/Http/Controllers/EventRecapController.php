<?php

namespace App\Http\Controllers;

use App\Models\Event;
use App\Models\MasterData;
use App\Models\Prodi;
use App\Models\Perusahaan;
use App\Models\Sekolah;
use App\Models\User;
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

        $totalKegiatan = (clone $baseQuery)->count();
        $kegiatanSelesai = (clone $baseQuery)
            ->whereIn('events.status', ['Selesai', 'Completed'])
            ->count();
        $kegiatanTerjadwal = (clone $baseQuery)
            ->whereIn('events.status', ['Scheduled', 'Rencana', 'Sedang Berjalan'])
            ->count();
        $totalPeserta = (int) (clone $baseQuery)->sum('events.jumlah_peserta');
        $totalCalonMahasiswa = (int) (clone $baseQuery)->sum('events.jumlah_calon_mahasiswa');

        $events = (clone $baseQuery)
            ->with(['type', 'eo', 'penanggungJawab', 'spvs.wilayah', 'sales', 'dosen', 'prodi', 'sekolah', 'perusahaan'])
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
     * Export filtered Event & Kegiatan recap as .xlsx using PhpSpreadsheet.
     */
    public function export(Request $request): StreamedResponse
    {
        $filters = $this->resolveFilters($request);

        $events = $this->buildEventQuery($filters)
            ->with(['type', 'eo', 'penanggungJawab', 'spvs', 'sales', 'sekolah', 'perusahaan', 'prodi'])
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

            $peserta = (int) ($event->jumlah_peserta ?? 0);
            $calonMaba = (int) ($event->jumlah_calon_mahasiswa ?? 0);
            $totalPeserta += $peserta;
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
            ];

            foreach ($values as $idx => $val) {
                $colIdx = $idx + 1;
                $coord = Coordinate::stringFromColumnIndex($colIdx) . $row;
                if (in_array($colIdx, [1, 10, 11], true)) {
                    $sheet->setCellValueExplicit($coord, (int) $val, DataType::TYPE_NUMERIC);
                    $sheet->getStyle($coord)->getNumberFormat()->setFormatCode('#,##0');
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
