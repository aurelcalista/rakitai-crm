<?php

namespace App\Http\Controllers\Analyst;

use App\Http\Controllers\Controller;
use App\Models\FollowUp;
use App\Models\Kunjungan;
use App\Models\MasterData;
use App\Models\Perusahaan;
use App\Models\Prodi;
use App\Models\Prospek;
use App\Models\Sekolah;
use App\Models\TahunAkademik;
use App\Models\Target;
use App\Models\Transaksi;
use App\Models\User;
use App\Models\Wilayah;
use App\Services\AnalystExportService;
use App\Services\TargetAchievementService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class DataAnalystController extends Controller
{
    protected AnalystExportService $exportService;
    protected TargetAchievementService $targetService;

    public function __construct(AnalystExportService $exportService, TargetAchievementService $targetService)
    {
        $this->exportService = $exportService;
        $this->targetService = $targetService;
    }

    /**
     * Dashboard Analitik PMB khusus Role Data Analyst.
     * Mendukung render view HTML awal dan respons JSON realtime via AJAX/Fetch.
     */
    public function index(Request $request): View|\Illuminate\Http\JsonResponse
    {
        $filters = $this->resolveFilters($request);

        // Active Academic Year
        $activeTa = TahunAkademik::getAktif()?->nama ?? '2026/2027';
        $selectedTa = $filters['ta'] ?? $activeTa;

        // Base Query with Filters
        $baseQuery = $this->exportService->buildProspekQuery($filters);

        // ──────────────────────────────────────────────────────────────
        // 1. RINGKASAN METRIK UTAMA (SUMMARY CARDS)
        // ──────────────────────────────────────────────────────────────
        $totalProspekUnik = (clone $baseQuery)->count();

        // Kontak Baru (Dibuat dalam periode filter)
        $kontakBaruQuery = clone $baseQuery;
        if (!empty($filters['from_date']) && !empty($filters['to_date'])) {
            $kontakBaruCount = $kontakBaruQuery->whereBetween('prospeks.created_at', [$filters['from_date'] . ' 00:00:00', $filters['to_date'] . ' 23:59:59'])->count();
        } else {
            $kontakBaruCount = (clone $baseQuery)->whereIn('prospeks.status', ['BARU', 'KONTAK'])->count();
        }

        // Formulir & Lunas
        $formulirCount = (clone $baseQuery)->whereIn('prospeks.status', ['FORMULIR', 'BERKAS', 'CLOSING', 'LUNAS'])->count();
        $berkasCount = (clone $baseQuery)->whereIn('prospeks.status', ['BERKAS', 'CLOSING', 'LUNAS'])->count();
        $lunasCount = (clone $baseQuery)->where('prospeks.status', 'LUNAS')->count();
        $lostCount = (clone $baseQuery)->whereIn('prospeks.status', ['DINGIN', 'NO RESPON', 'CANCEL'])->count();

        // Follow-Up & Responsiveness Metrics (Dihitung dari Awal)
        $belumFollowUpCount = (clone $baseQuery)
            ->where('prospeks.follow_up_count', 0)
            ->whereNotIn('prospeks.status', ['LUNAS', 'CANCEL'])
            ->count();

        $sudahFollowUpCount = (clone $baseQuery)->where(function ($q) {
            $q->where('prospeks.follow_up_count', '>', 0)
              ->orHas('followUps');
        })->count();

        // Sudah Merespons vs Belum Merespons
        $sudahMeresponsCount = (clone $baseQuery)->where(function ($q) {
            $q->whereIn('prospeks.status', ['PROSPEK', 'HOT PROSPEK', 'FORMULIR', 'BERKAS', 'CLOSING', 'LUNAS', 'HANGAT', 'PANAS'])
              ->orWhereHas('followUps', function ($fq) {
                  $fq->where(function ($sq) {
                      $sq->whereIn('follow_ups.hasil', ['Dijawab', 'Tertarik & Minta Brosur', 'Jadwalkan Kunjungan', 'FORMULIR'])
                         ->orWhere(function ($ssq) {
                             $ssq->whereNotNull('follow_ups.hasil')
                                 ->whereNotIn('follow_ups.hasil', ['Tidak Dijawab', 'Belum Respon']);
                         });
                  });
              });
        })->count();

        $belumMeresponsCount = max(0, $totalProspekUnik - $sudahMeresponsCount);

        // Konversi Funnel 4 Tahap Utama
        $convProspekFollowup = $totalProspekUnik > 0 ? round(($sudahFollowUpCount / $totalProspekUnik) * 100, 1) : 0;
        $convFollowupFormulir = $sudahFollowUpCount > 0 ? round(($formulirCount / $sudahFollowUpCount) * 100, 1) : 0;
        $convFormulirLunas = $formulirCount > 0 ? round(($lunasCount / $formulirCount) * 100, 1) : 0;
        $convKontakFormulir = $totalProspekUnik > 0 ? round(($formulirCount / $totalProspekUnik) * 100, 1) : 0;
        $convKontakLunas = $totalProspekUnik > 0 ? round(($lunasCount / $totalProspekUnik) * 100, 1) : 0;

        // ──────────────────────────────────────────────────────────────
        // 2. FUNNEL PMB (TOTAL PROSPEK, SUDAH FOLLOW-UP, FORMULIR, LUNAS)
        // ──────────────────────────────────────────────────────────────
        $funnelData = [
            [
                'stage' => '1. Total Prospek',
                'sub' => 'Seluruh data calon mahasiswa / lead terdaftar',
                'count' => $totalProspekUnik,
                'pct_total' => 100,
                'drop_count' => max(0, $totalProspekUnik - $sudahFollowUpCount),
                'color' => 'blue',
            ],
            [
                'stage' => '2. Sudah Follow-up',
                'sub' => 'Prospek yang telah dihubungi oleh tim penanganan',
                'count' => $sudahFollowUpCount,
                'pct_total' => $totalProspekUnik > 0 ? round(($sudahFollowUpCount / $totalProspekUnik) * 100) : 0,
                'drop_count' => max(0, $sudahFollowUpCount - $formulirCount),
                'color' => 'indigo',
            ],
            [
                'stage' => '3. Pengisian Formulir',
                'sub' => 'Calon mahasiswa membeli / mengisi formulir PMB',
                'count' => $formulirCount,
                'pct_total' => $totalProspekUnik > 0 ? round(($formulirCount / $totalProspekUnik) * 100) : 0,
                'drop_count' => max(0, $formulirCount - $lunasCount),
                'color' => 'purple',
            ],
            [
                'stage' => '4. Pembayaran Lunas',
                'sub' => 'Mahasiswa baru resmi (Registrasi & Termin 1 Lunas)',
                'count' => $lunasCount,
                'pct_total' => $totalProspekUnik > 0 ? round(($lunasCount / $totalProspekUnik) * 100) : 0,
                'drop_count' => 0,
                'color' => 'emerald',
            ],
        ];

        // ──────────────────────────────────────────────────────────────
        // 3. PENDAFTAR & PEMBAYARAN TRANSAKSI VALID (100% DINAMIS)
        // ──────────────────────────────────────────────────────────────
        // Transaksi disaring berdasarkan prospek yang lolos baseQuery filter
        $transaksiQuery = Transaksi::where(function ($q) {
            $q->where('transaksis.payment_status', Transaksi::STATUS_VERIFIED)
              ->orWhereNull('transaksis.payment_status');
        })->whereIn('transaksis.prospek_id', (clone $baseQuery)->select('prospeks.id'));

        if (!empty($filters['from_date'])) {
            $transaksiQuery->whereDate('transaksis.tanggal', '>=', $filters['from_date']);
        }
        if (!empty($filters['to_date'])) {
            $transaksiQuery->whereDate('transaksis.tanggal', '<=', $filters['to_date']);
        }

        $transaksiFormulirCount = (clone $transaksiQuery)->where('transaksis.jenis', 'Beli Formulir')->count();
        $transaksiFormulirNominal = (clone $transaksiQuery)->where('transaksis.jenis', 'Beli Formulir')->sum('transaksis.nominal');

        $transaksiTermin1Count = (clone $transaksiQuery)->where('transaksis.jenis', 'Pembayaran Termin 1')->count();
        $transaksiTermin1Nominal = (clone $transaksiQuery)->where('transaksis.jenis', 'Pembayaran Termin 1')->sum('transaksis.nominal');

        $totalRevenueValid = $transaksiFormulirNominal + $transaksiTermin1Nominal;

        // Pembayaran per Prodi
        $pembayaranPerProdi = (clone $transaksiQuery)
            ->join('prospeks', 'transaksis.prospek_id', '=', 'prospeks.id')
            ->leftJoin('prodis', 'prospeks.prodi_id', '=', 'prodis.id')
            ->selectRaw("COALESCE(prodis.nama, 'Prodi Lainnya') as nama_prodi, SUM(transaksis.nominal) as total_nominal, COUNT(transaksis.id) as total_transaksi")
            ->groupBy('nama_prodi')
            ->orderByDesc('total_nominal')
            ->take(6)
            ->get();

        // Rincian Transaksi Pendaftar & Pembayaran Terverifikasi (Monitoring & Evaluasi Data Analyst)
        $transaksiList = (clone $transaksiQuery)
            ->with(['prospek.prodi', 'prospek.sales', 'verifier'])
            ->orderByDesc('transaksis.tanggal')
            ->orderByDesc('transaksis.id')
            ->take(20)
            ->get()
            ->map(function ($t) {
                return [
                    'id'                => $t->id,
                    'prospek_id'        => $t->prospek_id,
                    'nama_prospek'      => $t->prospek?->camaba_name ?: ($t->prospek?->name ?? 'Calon Mahasiswa'),
                    'no_registrasi'     => $t->prospek?->no_registrasi ?: '-',
                    'jenis'             => $t->jenis,
                    'nominal'           => (float) $t->nominal,
                    'metode'            => $t->metode_label,
                    'status'            => $t->payment_status ?: 'verified',
                    'verifier_name'     => $t->verifier?->name ?: 'CS / Kasir',
                    'sales_name'        => $t->prospek?->sales?->name ?: '-',
                    'prodi_nama'        => $t->prospek?->prodi?->nama ?: ($t->prospek?->prodi_lainnya ?: '-'),
                    'tanggal'           => $t->tanggal ? Carbon::parse($t->tanggal)->format('d M Y') : '-',
                ];
            })
            ->values();

        // ──────────────────────────────────────────────────────────────
        // 4. PERFORMA SALES & TIM (100% DINAMIS TERFILTER)
        // ──────────────────────────────────────────────────────────────
        $salesQuery = User::where('users.role', 'Sales')
            ->where('users.status', 'Aktif')
            ->with(['supervisor', 'wilayah']);

        if (!empty($filters['wilayah_id']) && $filters['wilayah_id'] !== 'all') {
            $salesQuery->where('users.wilayah_id', $filters['wilayah_id']);
        }
        if (!empty($filters['sales_id']) && $filters['sales_id'] !== 'all') {
            $salesQuery->where('users.id', $filters['sales_id']);
        }

        $isSqlite = DB::connection()->getDriverName() === 'sqlite';
        $firstDiffRaw = $isSqlite
            ? 'AVG((julianday(ffu.first_fu_at) - julianday(prospeks.created_at)) * 24) as avg_hours'
            : 'AVG(TIMESTAMPDIFF(HOUR, prospeks.created_at, ffu.first_fu_at)) as avg_hours';

        $salesList = $salesQuery->get()
            ->map(function ($s) use ($baseQuery, $firstDiffRaw) {
                $prospeks = (clone $baseQuery)->where('prospeks.sales_id', $s->id);

                $totalKontak = (clone $prospeks)->count();
                $formulir = (clone $prospeks)->whereIn('prospeks.status', ['FORMULIR', 'BERKAS', 'CLOSING', 'LUNAS'])->count();
                $lunas = (clone $prospeks)->where('prospeks.status', 'LUNAS')->count();

                // Filter follow_ups.user_id dipertahankan agar aktivitas & kecepatan respon
                // mencerminkan kinerja aktual Sales ybs (bukan follow-up yang dilakukan SPV/CS).
                $followUpCount = FollowUp::where('follow_ups.user_id', $s->id)
                    ->whereIn('follow_ups.prospek_id', (clone $prospeks)->select('prospeks.id'))
                    ->count();

                // Kecepatan respon pertama: ambil timestamp follow-up pertama (MIN) per prospek oleh Sales ini
                $firstSub = FollowUp::where('follow_ups.user_id', $s->id)
                    ->whereIn('follow_ups.prospek_id', (clone $prospeks)->select('prospeks.id'))
                    ->selectRaw('follow_ups.prospek_id, MIN(follow_ups.created_at) as first_fu_at')
                    ->groupBy('follow_ups.prospek_id');

                $firstFollowUps = DB::query()
                    ->fromSub($firstSub, 'ffu')
                    ->join('prospeks', 'ffu.prospek_id', '=', 'prospeks.id')
                    ->selectRaw($firstDiffRaw)
                    ->value('avg_hours');

                $avgResponseHours = $firstFollowUps !== null ? round((float) $firstFollowUps, 1) : null;
                $konversi = $totalKontak > 0 ? round(($lunas / $totalKontak) * 100, 1) : 0;

                return [
                    'id'                 => $s->id,
                    'kode'               => $s->kode ?: '-',
                    'name'               => $s->name,
                    'spv'                => $s->supervisor?->name ?: 'Belum Ada',
                    'wilayah'            => $s->wilayah?->nama ?: 'Lintas Wilayah',
                    'total_kontak'       => $totalKontak,
                    'follow_up_count'    => $followUpCount,
                    'avg_response_hours' => $avgResponseHours,
                    'formulir_count'     => $formulir,
                    'lunas_count'        => $lunas,
                    'konversi'           => $konversi,
                ];
            })
            ->sortByDesc('lunas_count')
            ->values();

        // ──────────────────────────────────────────────────────────────
        // 4b. PERFORMA SELURUH TIM CS (CUSTOMER SERVICE)
        // ──────────────────────────────────────────────────────────────
        $csQuery = User::where('users.role', 'CS')
            ->where('users.status', 'Aktif')
            ->with(['wilayah']);

        if (!empty($filters['wilayah_id']) && $filters['wilayah_id'] !== 'all') {
            $wId = $filters['wilayah_id'];
            $csQuery->where(function ($q) use ($wId) {
                $q->where('users.wilayah_id', $wId)
                  ->orWhereHas('activeWilayahes', fn($wq) => $wq->where('wilayahs.id', $wId));
            });
        }

        $csList = $csQuery->get()
            ->map(function ($cs) use ($baseQuery, $firstDiffRaw) {
                // Prospek yang dialihkan/ditangani oleh CS ini
                $csProspeks = (clone $baseQuery)->where('prospeks.cs_id', $cs->id);

                $totalKontak = (clone $csProspeks)->count();
                $formulir = (clone $csProspeks)->whereIn('prospeks.status', ['FORMULIR', 'BERKAS', 'CLOSING', 'LUNAS'])->count();
                $lunas = (clone $csProspeks)->where('prospeks.status', 'LUNAS')->count();

                // Follow up yang dilakukan oleh CS ini
                $followUpCount = FollowUp::where('follow_ups.user_id', $cs->id)
                    ->whereIn('follow_ups.prospek_id', (clone $baseQuery)->select('prospeks.id'))
                    ->count();

                // Kecepatan respon pertama CS
                $firstCsSub = FollowUp::where('follow_ups.user_id', $cs->id)
                    ->whereIn('follow_ups.prospek_id', (clone $csProspeks)->select('prospeks.id'))
                    ->selectRaw('follow_ups.prospek_id, MIN(follow_ups.created_at) as first_fu_at')
                    ->groupBy('follow_ups.prospek_id');

                $firstCsFollowUps = DB::query()
                    ->fromSub($firstCsSub, 'ffu')
                    ->join('prospeks', 'ffu.prospek_id', '=', 'prospeks.id')
                    ->selectRaw($firstDiffRaw)
                    ->value('avg_hours');

                $avgResponseHours = $firstCsFollowUps !== null ? round((float) $firstCsFollowUps, 1) : null;
                $konversi = $totalKontak > 0 ? round(($lunas / $totalKontak) * 100, 1) : 0;

                // Verifikasi Pembayaran Transaksi oleh CS ini
                $verifikasiCount = Transaksi::where('transaksis.verified_by', $cs->id)
                    ->whereIn('transaksis.prospek_id', (clone $baseQuery)->select('prospeks.id'))
                    ->count();
                $verifikasiNominal = Transaksi::where('transaksis.verified_by', $cs->id)
                    ->whereIn('transaksis.prospek_id', (clone $baseQuery)->select('prospeks.id'))
                    ->sum('transaksis.nominal');

                return [
                    'id'                 => $cs->id,
                    'name'               => $cs->name,
                    'email'              => $cs->email,
                    'wilayah'            => $cs->wilayah?->nama ?: 'Centralized Inbound',
                    'total_kontak'       => $totalKontak,
                    'follow_up_count'    => $followUpCount,
                    'avg_response_hours' => $avgResponseHours,
                    'formulir_count'     => $formulir,
                    'lunas_count'        => $lunas,
                    'verifikasi_count'          => $verifikasiCount,
                    'verifikasi_nominal'        => (float) $verifikasiNominal,
                    'total_verifikasi_nominal'  => (float) $verifikasiNominal,
                    'konversi'                  => $konversi,
                ];
            })
            ->sortByDesc('verifikasi_count')
            ->values();

        // ──────────────────────────────────────────────────────────────
        // 5. SUMBER & KANAL MARKETING
        // ──────────────────────────────────────────────────────────────
        $sumberAnalysis = collect(Prospek::SOURCES)
            ->map(function ($src) use ($baseQuery) {
                $q = (clone $baseQuery)->where('prospeks.source', $src);
                $kontak = (clone $q)->count();
                $formulir = (clone $q)->whereIn('prospeks.status', ['FORMULIR', 'BERKAS', 'CLOSING', 'LUNAS'])->count();
                $lunas = (clone $q)->where('prospeks.status', 'LUNAS')->count();
                $konversi = $kontak > 0 ? round(($lunas / $kontak) * 100, 1) : 0;

                return [
                    'nama' => $src,
                    'kontak' => $kontak,
                    'formulir' => $formulir,
                    'lunas' => $lunas,
                    'konversi' => $konversi,
                ];
            })
            ->filter(fn($item) => $item['kontak'] > 0 || in_array($item['nama'], ['Sekolah', 'Website CIC', 'Sosial Media (Facebook, Instagram, X)']))
            ->sortByDesc('kontak')
            ->values();

        $topChannel = $sumberAnalysis->sortByDesc('lunas')->first();
        $lowestChannel = $sumberAnalysis->filter(fn($s) => $s['kontak'] > 0)->sortBy('konversi')->first();

        // ──────────────────────────────────────────────────────────────
        // 6. SEKOLAH & PERUSAHAAN MITRA (DINAMIS WILAYAH)
        // ──────────────────────────────────────────────────────────────
        $sekolahQuery = Sekolah::query();
        if (!empty($filters['wilayah_id']) && $filters['wilayah_id'] !== 'all') {
            $sekolahQuery->where('sekolahs.wilayah_id', $filters['wilayah_id']);
        }
        $totalSekolah = (clone $sekolahQuery)->count();
        $totalPerusahaan = Perusahaan::count();

        // Sekolah yang sudah dihubungi (punya kunjungan atau punya prospek terdaftar)
        $sekolahDihubungiCount = (clone $sekolahQuery)->where(function ($q) {
            $q->has('kunjungans')->orHas('prospeks');
        })->count();

        $sekolahBelumDihubungiCount = max(0, $totalSekolah - $sekolahDihubungiCount);

        // Top 5 Sekolah Penyumbang Calon Mahasiswa Terbanyak (berdasarkan prospek terfilter)
        $topSekolah = (clone $sekolahQuery)->withCount([
            'prospeks as total_prospek' => function ($q) use ($baseQuery) {
                $q->whereIn('prospeks.id', (clone $baseQuery)->select('prospeks.id'));
            },
            'prospeks as total_lunas' => function ($q) use ($baseQuery) {
                $q->whereIn('prospeks.id', (clone $baseQuery)->select('prospeks.id'))->where('prospeks.status', 'LUNAS');
            }
        ])
            ->orderByDesc('total_prospek')
            ->take(5)
            ->get();

        // ──────────────────────────────────────────────────────────────
        // 6b. REKAP DATA KUNJUNGAN SEKOLAH & PERUSAHAAN (SEMUA ROLE)
        // ──────────────────────────────────────────────────────────────
        $kunjunganBaseQuery = Kunjungan::with(['sales', 'user', 'sekolah', 'perusahaan']);

        if (!empty($filters['from_date'])) {
            $kunjunganBaseQuery->whereDate('kunjungans.tanggal', '>=', $filters['from_date']);
        }
        if (!empty($filters['to_date'])) {
            $kunjunganBaseQuery->whereDate('kunjungans.tanggal', '<=', $filters['to_date']);
        }
        if (!empty($filters['sales_id']) && $filters['sales_id'] !== 'all') {
            $sId = $filters['sales_id'];
            $kunjunganBaseQuery->where(function ($sq) use ($sId) {
                $sq->where('kunjungans.sales_id', $sId)->orWhere('kunjungans.user_id', $sId);
            });
        }
        if (!empty($filters['wilayah_id']) && $filters['wilayah_id'] !== 'all') {
            $wId = $filters['wilayah_id'];
            $kunjunganBaseQuery->where(function ($wq) use ($wId) {
                $wq->whereHas('sekolah', fn($sq) => $sq->where('sekolahs.wilayah_id', $wId))
                   ->orWhereHas('perusahaan', fn($pq) => $pq->where('perusahaans.wilayah_id', $wId))
                   ->orWhereHas('sales', fn($uq) => $uq->where('users.wilayah_id', $wId))
                   ->orWhereHas('user', fn($uq) => $uq->where('users.wilayah_id', $wId));
            });
        }

        $totalKunjungan = (clone $kunjunganBaseQuery)->count();
        $totalKunjunganSekolah = (clone $kunjunganBaseQuery)->where('kunjungans.jenis', 'Sekolah')->count();
        $totalKunjunganPerusahaan = (clone $kunjunganBaseQuery)->whereIn('kunjungans.jenis', ['Perusahaan', 'Corporate'])->count();
        $totalKunjunganSelesai = (clone $kunjunganBaseQuery)->where(function ($sq) {
            $sq->whereIn('kunjungans.status', ['Selesai', 'Terverifikasi'])
               ->orWhere('kunjungans.status_verifikasi', 'Terverifikasi');
        })->count();

        // Rekap Kunjungan per Role Petugas (diambil dari data semua role yang melakukan kunjungan)
        $kunjunganPerRole = (clone $kunjunganBaseQuery)
            ->join('users', DB::raw('COALESCE(kunjungans.user_id, kunjungans.sales_id)'), '=', 'users.id')
            ->selectRaw("
                users.role,
                COUNT(kunjungans.id) as total_kunjungan,
                SUM(CASE WHEN kunjungans.jenis = 'Sekolah' THEN 1 ELSE 0 END) as total_sekolah,
                SUM(CASE WHEN kunjungans.jenis IN ('Perusahaan', 'Corporate') THEN 1 ELSE 0 END) as total_perusahaan,
                SUM(CASE WHEN kunjungans.status IN ('Selesai', 'Terverifikasi') OR kunjungans.status_verifikasi = 'Terverifikasi' THEN 1 ELSE 0 END) as total_selesai
            ")
            ->groupBy('users.role')
            ->orderByDesc('total_kunjungan')
            ->get()
            ->map(function ($r) {
                return [
                    'role'             => $r->role ?: 'Staff',
                    'total_kunjungan'  => (int) $r->total_kunjungan,
                    'total_sekolah'    => (int) $r->total_sekolah,
                    'total_perusahaan' => (int) $r->total_perusahaan,
                    'total_selesai'    => (int) $r->total_selesai,
                ];
            })
            ->values();

        // Riwayat data kunjungan riil untuk tabel eksplorasi rekap
        $rekapKunjunganList = (clone $kunjunganBaseQuery)
            ->orderByDesc('kunjungans.tanggal')
            ->orderByDesc('kunjungans.id')
            ->take(50)
            ->get()
            ->map(function ($k) {
                $instName = $k->nama_institusi
                    ?: ($k->jenis === 'Sekolah' ? $k->sekolah?->nama : $k->perusahaan?->nama)
                    ?: 'Institusi';
                $officer = $k->petugas_user;

                return [
                    'id'             => $k->id,
                    'nomor'          => $k->nomor,
                    'tanggal'        => $k->tanggal ? Carbon::parse($k->tanggal)->format('d M Y') : '-',
                    'raw_date'       => $k->tanggal ? Carbon::parse($k->tanggal)->toDateString() : null,
                    'waktu'          => $k->waktu ? substr($k->waktu, 0, 5) : '-',
                    'jenis'          => in_array($k->jenis, ['Perusahaan', 'Corporate']) ? 'Perusahaan' : 'Sekolah',
                    'nama_institusi' => $instName,
                    'petugas_name'   => $officer?->name ?? 'Petugas Kunjungan',
                    'petugas_role'   => $officer?->role ?? 'Sales',
                    'tujuan'         => $k->tujuan_kunjungan ?: '-',
                    'hasil'          => $k->hasil ?: '-',
                    'status'         => $k->status_verifikasi === 'Terverifikasi' ? 'Terverifikasi' : ($k->status ?: 'Menunggu'),
                    'potensi'        => $k->jenis === 'Sekolah'
                        ? ($k->potensi_mahasiswa ? $k->potensi_mahasiswa . ' Siswa' : '-')
                        : ($k->potensi_s1 || $k->potensi_s2 ? ('S1: ' . ($k->potensi_s1 ?: 0) . ' / S2: ' . ($k->potensi_s2 ?: 0)) : '-'),
                ];
            })
            ->values();

        $rekapKunjungan = [
            'total_kunjungan'   => $totalKunjungan,
            'total_sekolah'     => $totalKunjunganSekolah,
            'total_perusahaan'  => $totalKunjunganPerusahaan,
            'total_selesai'     => $totalKunjunganSelesai,
            'per_role'          => $kunjunganPerRole,
            'list'              => $rekapKunjunganList,
        ];

        // ──────────────────────────────────────────────────────────────
        // 7. AKTIVITAS & KUALITAS DATA OPERASIONAL
        // ──────────────────────────────────────────────────────────────
        // Duplikat nomor WhatsApp dalam hasil filter (hitung jumlah nomor WA unik yang muncul > 1 kali)
        $duplicateWaSub = (clone $baseQuery)
            ->whereNotNull('prospeks.whatsapp')
            ->where('prospeks.whatsapp', '!=', '')
            ->select('prospeks.whatsapp')
            ->groupBy('prospeks.whatsapp')
            ->havingRaw('COUNT(*) > 1');
        $duplicateWaCount = DB::query()->fromSub($duplicateWaSub, 'dup_wa')->count();

        // Data prospek yang belum lengkap
        $incompleteDataCount = (clone $baseQuery)->where(function ($q) {
            $q
                ->whereNull('prospeks.whatsapp')
                ->orWhere('prospeks.whatsapp', '')
                ->orWhereNull('prospeks.prodi_id')
                ->orWhereNull('prospeks.source')
                ->orWhere(function ($sq) {
                    $sq->whereNull('prospeks.sekolah_id')->whereNull('prospeks.perusahaan_id');
                });
        })->count();

        // Riwayat follow-up terbaru (Read-only feed)
        $recentFollowUps = FollowUp::whereIn('follow_ups.prospek_id', (clone $baseQuery)->select('prospeks.id'))
            ->with(['prospek', 'user'])
            ->latest('follow_ups.created_at')
            ->take(5)
            ->get();

        // ──────────────────────────────────────────────────────────────
        // 8. TARGET DAN PENCAPAIAN (REUSE TARGET ACHIEVEMENT SERVICE)
        // ──────────────────────────────────────────────────────────────
        $targetAchievementData = $this->targetService->getDashboardTargetData(
            auth()->user(),
            $filters['periode_target'] ?? 'bulanan',
            !empty($filters['wilayah_id']) && $filters['wilayah_id'] !== 'all' ? (int) $filters['wilayah_id'] : null,
            $selectedTa
        );

        // ──────────────────────────────────────────────────────────────
        // 9. PERBANDINGAN PERIODE (100% DINAMIS DENGAN SCOPE FILTER)
        // ──────────────────────────────────────────────────────────────
        $periodComparison = $this->calculatePeriodComparison($filters);

        // ──────────────────────────────────────────────────────────────
        // 10. SEGMENTASI PENDAFTAR (TERMASUK GELOMBANG & KATEGORI CRM)
        // ──────────────────────────────────────────────────────────────
        // Summary Status Prospek (8 Pipeline Utama Resmi CRM + Arsip/Batal)
        $statusMasterList = ['BARU', 'KONTAK', 'PROSPEK', 'HOT PROSPEK', 'FORMULIR', 'BERKAS', 'LUNAS', 'NO RESPON', 'DINGIN', 'CANCEL'];
        $statusSummary = [];
        foreach ($statusMasterList as $st) {
            $countSt = (clone $baseQuery)->where('prospeks.status', $st)->count();
            if ($countSt > 0 || in_array($st, ['BARU', 'KONTAK', 'PROSPEK', 'HOT PROSPEK', 'FORMULIR', 'BERKAS', 'LUNAS', 'NO RESPON'])) {
                $statusSummary[] = [
                    'status' => $st,
                    'count'  => $countSt,
                    'pct'    => $totalProspekUnik > 0 ? round(($countSt / $totalProspekUnik) * 100, 1) : 0,
                ];
            }
        }

        // Summary Kategori Prospek (Kategori yang ada di CRM)
        $categorySummary = (clone $baseQuery)
            ->whereNotNull('prospeks.category')
            ->where('prospeks.category', '!=', '')
            ->selectRaw('prospeks.category, COUNT(prospeks.id) as total')
            ->groupBy('prospeks.category')
            ->orderByDesc('total')
            ->get()
            ->map(function ($row) use ($totalProspekUnik) {
                return [
                    'nama'  => $row->category,
                    'count' => (int) $row->total,
                    'pct'   => $totalProspekUnik > 0 ? round(($row->total / $totalProspekUnik) * 100, 1) : 0,
                ];
            })
            ->values();

        // Summary Tipe Prospek (Individu, Sekolah, Corporate)
        $typeSummary = (clone $baseQuery)
            ->whereNotNull('prospeks.type')
            ->where('prospeks.type', '!=', '')
            ->selectRaw('prospeks.type, COUNT(prospeks.id) as total')
            ->groupBy('prospeks.type')
            ->orderByDesc('total')
            ->get()
            ->map(function ($row) use ($totalProspekUnik) {
                return [
                    'nama'  => $row->type,
                    'count' => (int) $row->total,
                    'pct'   => $totalProspekUnik > 0 ? round(($row->total / $totalProspekUnik) * 100, 1) : 0,
                ];
            })
            ->values();

        // Segmentasi Prodi
        $segmentasiProdi = (clone $baseQuery)
            ->leftJoin('prodis', 'prospeks.prodi_id', '=', 'prodis.id')
            ->selectRaw("COALESCE(prodis.nama, 'Belum Memilih Prodi') as nama_prodi, COUNT(prospeks.id) as total")
            ->groupBy('nama_prodi')
            ->orderByDesc('total')
            ->take(6)
            ->get();

        // Segmentasi Kelas (Reguler vs Karyawan)
        $segmentasiKelas = [
            'Reguler' => (clone $baseQuery)->where('prospeks.kelas', 'Reguler')->count(),
            'Karyawan' => (clone $baseQuery)->where('prospeks.kelas', 'Karyawan')->count(),
        ];

        // Segmentasi Jalur (Melalui Sales vs Tanpa Sales/Direct)
        $segmentasiJalur = [
            'sales' => (clone $baseQuery)->whereNotNull('prospeks.sales_id')->count(),
            'direct' => (clone $baseQuery)->whereNull('prospeks.sales_id')->count(),
        ];

        // Segmentasi Wilayah Domisili (Kota/Kabupaten)
        $segmentasiWilayah = (clone $baseQuery)
            ->leftJoin('wilayahs', 'prospeks.wilayah_id', '=', 'wilayahs.id')
            ->selectRaw("COALESCE(wilayahs.nama, 'Luar Wilayah Terdaftar') as nama_wilayah, COUNT(prospeks.id) as total")
            ->groupBy('nama_wilayah')
            ->orderByDesc('total')
            ->take(6)
            ->get();

        // Segmentasi Gelombang Pendaftaran
        $segmentasiGelombang = (clone $baseQuery)
            ->whereNotNull('prospeks.gelombang')
            ->where('prospeks.gelombang', '!=', '')
            ->selectRaw('prospeks.gelombang, COUNT(prospeks.id) as total')
            ->groupBy('prospeks.gelombang')
            ->orderByDesc('total')
            ->get();

        // ──────────────────────────────────────────────────────────────
        // DATASET VISUALISASI GRAFIK INTERAKTIF (CHART.JS)
        // ──────────────────────────────────────────────────────────────
        $chartsData = $this->buildChartsData($baseQuery, $filters, $funnelData, $salesList);

        // ──────────────────────────────────────────────────────────────
        // 13. REKAP EVENT & ABSENSI QR TERHUBUNG PROSPEK (v2.2.0)
        // ──────────────────────────────────────────────────────────────
        $eventQuery = \App\Models\Event::query()
            ->with(['type', 'penanggungJawab', 'eo'])
            ->withCount([
                'participants',
                'attendedParticipants',
                'participants as linked_prospeks_count' => fn($q) => $q->whereNotNull('prospek_id'),
                'sourceProspeks',
            ]);
        if (!empty($filters['ta']) && $filters['ta'] !== 'all') {
            $taVal = $filters['ta'];
            $taId = is_numeric($taVal)
                ? (int) $taVal
                : \App\Models\TahunAkademik::where('nama', $taVal)->value('id');
            if ($taId) {
                $eventQuery->where(function ($q) use ($taId) {
                    $q->where('events.academic_year_id', $taId)->orWhereNull('events.academic_year_id');
                });
            }
        }
        if (!empty($filters['from_date'])) {
            $from = $filters['from_date'];
            $eventQuery->where(function ($q) use ($from) {
                $q->whereDate('events.tanggal', '>=', $from)
                  ->orWhere(fn($sub) => $sub->whereNull('events.tanggal')->whereDate('events.tanggal_mulai', '>=', $from));
            });
        }
        if (!empty($filters['to_date'])) {
            $to = $filters['to_date'];
            $eventQuery->where(function ($q) use ($to) {
                $q->whereDate('events.tanggal', '<=', $to)
                  ->orWhere(fn($sub) => $sub->whereNull('events.tanggal')->whereDate('events.tanggal_mulai', '<=', $to));
            });
        }

        $eventModels = (clone $eventQuery)
            ->orderByDesc('events.tanggal')
            ->orderByDesc('events.id')
            ->get();

        $prospekDariEventCount = (clone $baseQuery)->whereNotNull('prospeks.source_event_id')->count();

        $rekapEvent = [
            'total_event'          => $eventModels->count(),
            'total_terdaftar'      => (int) $eventModels->sum(fn($e) => $e->effective_registered_count),
            'total_hadir'          => (int) $eventModels->sum(fn($e) => $e->attended_count),
            'total_tidak_hadir'    => (int) $eventModels->sum(fn($e) => $e->absent_count),
            'prospek_dari_event'   => $prospekDariEventCount,
            'list'                 => $eventModels->take(10)->map(function ($e) {
                return [
                    'id'              => $e->id,
                    'name'            => $e->name ?: ($e->nama ?: '-'),
                    'jenis'           => $e->type?->nama ?? 'Kegiatan PMB',
                    'tanggal'         => $e->tanggal ? Carbon::parse($e->tanggal)->format('d M Y') : ($e->tanggal_mulai ? Carbon::parse($e->tanggal_mulai)->format('d M Y') : '-'),
                    'lokasi'          => $e->lokasi ?: '-',
                    'pj'              => $e->penanggung_jawab_label,
                    'terdaftar'       => $e->effective_registered_count,
                    'hadir'           => $e->attended_count,
                    'tidak_hadir'     => $e->absent_count,
                    'persentase'      => $e->attendance_percentage,
                    'prospek_linked'  => (int) ($e->linked_prospeks_count ?? 0),
                    'qr_code'         => $e->qr_code,
                    'detail_url'      => route('events.rekap.show', $e->id),
                ];
            })->values()->toArray(),
        ];

        // ──────────────────────────────────────────────────────────────
        // DROPDOWN FILTER OPTIONS
        // ──────────────────────────────────────────────────────────────
        $wilayahOptions = Wilayah::where('level', 'Kota/Kabupaten')->where('status', 'Aktif')->orderBy('nama')->get();
        $prodiOptions = Prodi::where('status', 'Aktif')->orderBy('nama')->get();
        $taOptions = TahunAkademik::orderByDesc('nama')->get();
        $salesOptions = User::where('role', 'Sales')->where('status', 'Aktif')->orderBy('name')->get();
        $gelombangOptions = MasterData::where('type', 'gelombang')->where('status', 'Aktif')->orderBy('nama')->get();

        // Jika request via AJAX / Fetch realtime, kirim payload JSON
        if ($request->ajax() || $request->wantsJson() || $request->has('ajax')) {
            return response()->json([
                'success' => true,
                'filters' => $filters,
                'metrics' => [
                    'totalProspekUnik'        => $totalProspekUnik,
                    'kontakBaruCount'         => $kontakBaruCount,
                    'formulirCount'           => $formulirCount,
                    'lunasCount'              => $lunasCount,
                    'lostCount'               => $lostCount,
                    'convKontakFormulir'      => $convKontakFormulir,
                    'convKontakLunas'         => $convKontakLunas,
                    'convFormulirLunas'       => $convFormulirLunas,
                    'convProspekFollowup'     => $convProspekFollowup,
                    'convFollowupFormulir'    => $convFollowupFormulir,
                    'totalRevenueValid'       => $totalRevenueValid,
                    'transaksiFormulirNominal'=> $transaksiFormulirNominal,
                    'transaksiFormulirCount'  => $transaksiFormulirCount,
                    'transaksiTermin1Nominal' => $transaksiTermin1Nominal,
                    'transaksiTermin1Count'   => $transaksiTermin1Count,
                    'belumFollowUpCount'      => $belumFollowUpCount,
                    'sudahFollowUpCount'      => $sudahFollowUpCount,
                    'sudahMeresponsCount'     => $sudahMeresponsCount,
                    'belumMeresponsCount'     => $belumMeresponsCount,
                    'duplicateWaCount'        => $duplicateWaCount,
                    'incompleteDataCount'     => $incompleteDataCount,
                ],
                'funnelData'            => $funnelData,
                'chartsData'            => $chartsData,
                'periodComparison'      => $periodComparison,
                'pembayaranPerProdi'    => $pembayaranPerProdi,
                'transaksiList'         => $transaksiList,
                'salesList'             => $salesList,
                'csList'                => $csList,
                'statusSummary'         => $statusSummary,
                'categorySummary'       => $categorySummary,
                'typeSummary'           => $typeSummary,
                'sumberAnalysis'        => $sumberAnalysis,
                'topChannel'            => $topChannel,
                'totalSekolah'          => $totalSekolah,
                'totalPerusahaan'       => $totalPerusahaan,
                'sekolahDihubungiCount' => $sekolahDihubungiCount,
                'topSekolah'            => $topSekolah,
                'rekapKunjungan'        => $rekapKunjungan,
                'rekapEvent'            => $rekapEvent,
                'segmentasiProdi'       => $segmentasiProdi,
                'segmentasiKelas'       => $segmentasiKelas,
                'segmentasiJalur'       => $segmentasiJalur,
                'segmentasiWilayah'     => $segmentasiWilayah,
                'segmentasiGelombang'   => $segmentasiGelombang,
            ]);
        }

        return view('analyst.dashboard', compact(
            'filters',
            'activeTa',
            'totalProspekUnik',
            'kontakBaruCount',
            'formulirCount',
            'lunasCount',
            'lostCount',
            'convKontakFormulir',
            'convKontakLunas',
            'convFormulirLunas',
            'convProspekFollowup',
            'convFollowupFormulir',
            'funnelData',
            'transaksiFormulirCount',
            'transaksiFormulirNominal',
            'transaksiTermin1Count',
            'transaksiTermin1Nominal',
            'totalRevenueValid',
            'pembayaranPerProdi',
            'transaksiList',
            'salesList',
            'csList',
            'statusSummary',
            'categorySummary',
            'typeSummary',
            'sumberAnalysis',
            'topChannel',
            'lowestChannel',
            'totalSekolah',
            'totalPerusahaan',
            'sekolahDihubungiCount',
            'sekolahBelumDihubungiCount',
            'topSekolah',
            'rekapKunjungan',
            'rekapEvent',
            'belumFollowUpCount',
            'sudahFollowUpCount',
            'sudahMeresponsCount',
            'belumMeresponsCount',
            'duplicateWaCount',
            'incompleteDataCount',
            'recentFollowUps',
            'targetAchievementData',
            'periodComparison',
            'segmentasiProdi',
            'segmentasiKelas',
            'segmentasiJalur',
            'segmentasiWilayah',
            'segmentasiGelombang',
            'chartsData',
            'wilayahOptions',
            'prodiOptions',
            'taOptions',
            'salesOptions',
            'gelombangOptions'
        ));
    }

    /**
     * Halaman Eksplorasi Data Prospek Read-Only untuk Data Analyst.
     */
    public function prospek(Request $request): View
    {
        $filters = $this->resolveFilters($request);

        $query = $this->exportService->buildProspekQuery($filters);

        // Search text (nama, whatsapp, pic, no_registrasi, gelombang)
        if ($request->filled('search')) {
            $search = '%' . trim($request->search) . '%';
            $query->where(function ($q) use ($search) {
                $q
                    ->where('prospeks.name', 'like', $search)
                    ->orWhere('prospeks.whatsapp', 'like', $search)
                    ->orWhere('prospeks.pic', 'like', $search)
                    ->orWhere('prospeks.no_registrasi', 'like', $search)
                    ->orWhere('prospeks.gelombang', 'like', $search);
            });
        }

        $prospeks = $query->orderByDesc('prospeks.created_at')->paginate(20)->withQueryString();

        $wilayahOptions = Wilayah::where('level', 'Kota/Kabupaten')->where('status', 'Aktif')->orderBy('nama')->get();
        $prodiOptions = Prodi::where('status', 'Aktif')->orderBy('nama')->get();
        $taOptions = TahunAkademik::orderByDesc('nama')->get();
        $salesOptions = User::where('role', 'Sales')->where('status', 'Aktif')->orderBy('name')->get();
        $gelombangOptions = MasterData::where('type', 'gelombang')->where('status', 'Aktif')->orderBy('nama')->get();
        $sourceOptions = Prospek::SOURCES;
        $categoryOptions = Prospek::whereNotNull('category')->where('category', '!=', '')->distinct()->orderBy('category')->pluck('category')->toArray();

        return view('analyst.prospek', compact(
            'prospeks',
            'filters',
            'wilayahOptions',
            'prodiOptions',
            'taOptions',
            'salesOptions',
            'gelombangOptions',
            'sourceOptions',
            'categoryOptions'
        ));
    }

    /**
     * Endpoint Ekspor Excel / CSV.
     */
    public function exportExcel(Request $request): StreamedResponse
    {
        $type = $request->get('type', 'prospek');
        $filters = $this->resolveFilters($request);

        return $this->exportService->export($type, $filters);
    }

    /**
     * Resolve and normalize filter parameters from Request.
     */
    protected function resolveFilters(Request $request): array
    {
        $periode = $request->get('periode', 'semua');
        $now = Carbon::now();
        $fromDate = $request->get('from_date') ?: $request->get('start_date');
        $toDate = $request->get('to_date') ?: $request->get('end_date');

        if (empty($fromDate) && empty($toDate)) {
            switch ($periode) {
                case 'hari_ini':
                case 'harian':
                    $fromDate = $now->toDateString();
                    $toDate = $now->toDateString();
                    break;
                case 'kemarin':
                    $fromDate = $now->copy()->subDay()->toDateString();
                    $toDate = $now->copy()->subDay()->toDateString();
                    break;
                case 'minggu_ini':
                case 'mingguan':
                    $fromDate = $now->copy()->startOfWeek()->toDateString();
                    $toDate = $now->copy()->endOfWeek()->toDateString();
                    break;
                case 'bulan_ini':
                case 'bulanan':
                    $fromDate = $now->copy()->startOfMonth()->toDateString();
                    $toDate = $now->copy()->endOfMonth()->toDateString();
                    break;
                case 'tahunan':
                    $fromDate = $now->copy()->startOfYear()->toDateString();
                    $toDate = $now->copy()->endOfYear()->toDateString();
                    break;
            }
        }

        return [
            'periode'        => $periode,
            'from_date'      => $fromDate,
            'to_date'        => $toDate,
            'ta'             => $request->get('ta', TahunAkademik::getAktif()?->nama),
            'wilayah_id'     => $request->get('wilayah_id'),
            'prodi_id'       => $request->get('prodi_id'),
            'kelas'          => $request->get('kelas'),
            'gelombang'      => $request->get('gelombang'),
            'no_registrasi'  => $request->get('no_registrasi'),
            'source'         => $request->get('source'),
            'status'         => $request->get('status'),
            'category'       => $request->get('category'),
            'sales_id'       => $request->get('sales_id'),
            'scope'          => $request->get('scope'),
            'search'         => $request->get('search'),
            'periode_target' => $request->get('periode_target', $request->get('periode', 'bulanan')),
        ];
    }

    /**
     * Calculate period-over-period comparisons (Today vs Yesterday, This Week vs Last Week, This Month vs Last Month)
     * strictly adhering to the filtered prospect scope.
     */
    protected function calculatePeriodComparison(array $filters = []): array
    {
        $scopedQuery = $this->exportService->buildProspekQuery(array_merge($filters, [
            'from_date' => null,
            'to_date'   => null,
            'periode'   => null,
        ]));

        $todayStart = Carbon::today()->startOfDay();
        $todayEnd = Carbon::today()->endOfDay();

        $yesterdayStart = Carbon::yesterday()->startOfDay();
        $yesterdayEnd = Carbon::yesterday()->endOfDay();

        $thisWeekStart = Carbon::now()->startOfWeek();
        $thisWeekEnd = Carbon::now()->endOfWeek();

        $lastWeekStart = Carbon::now()->subWeek()->startOfWeek();
        $lastWeekEnd = Carbon::now()->subWeek()->endOfWeek();

        $thisMonthStart = Carbon::now()->startOfMonth();
        $thisMonthEnd = Carbon::now()->endOfMonth();

        $lastMonthStart = Carbon::now()->subMonth()->startOfMonth();
        $lastMonthEnd = Carbon::now()->subMonth()->endOfMonth();

        // 1. Hari Ini vs Kemarin
        $kontakToday     = (clone $scopedQuery)->whereBetween('prospeks.created_at', [$todayStart, $todayEnd])->count();
        $kontakYesterday = (clone $scopedQuery)->whereBetween('prospeks.created_at', [$yesterdayStart, $yesterdayEnd])->count();

        $lunasToday     = (clone $scopedQuery)->where('prospeks.status', 'LUNAS')->whereBetween('prospeks.updated_at', [$todayStart, $todayEnd])->count();
        $lunasYesterday = (clone $scopedQuery)->where('prospeks.status', 'LUNAS')->whereBetween('prospeks.updated_at', [$yesterdayStart, $yesterdayEnd])->count();

        // 2. Minggu Ini vs Minggu Kemarin
        $kontakThisWeek = (clone $scopedQuery)->whereBetween('prospeks.created_at', [$thisWeekStart, $thisWeekEnd])->count();
        $kontakLastWeek = (clone $scopedQuery)->whereBetween('prospeks.created_at', [$lastWeekStart, $lastWeekEnd])->count();

        $lunasThisWeek = (clone $scopedQuery)->where('prospeks.status', 'LUNAS')->whereBetween('prospeks.updated_at', [$thisWeekStart, $thisWeekEnd])->count();
        $lunasLastWeek = (clone $scopedQuery)->where('prospeks.status', 'LUNAS')->whereBetween('prospeks.updated_at', [$lastWeekStart, $lastWeekEnd])->count();

        // 3. Bulan Ini vs Bulan Kemarin
        $kontakThisMonth = (clone $scopedQuery)->whereBetween('prospeks.created_at', [$thisMonthStart, $thisMonthEnd])->count();
        $kontakLastMonth = (clone $scopedQuery)->whereBetween('prospeks.created_at', [$lastMonthStart, $lastMonthEnd])->count();

        $lunasThisMonth = (clone $scopedQuery)->where('prospeks.status', 'LUNAS')->whereBetween('prospeks.updated_at', [$thisMonthStart, $thisMonthEnd])->count();
        $lunasLastMonth = (clone $scopedQuery)->where('prospeks.status', 'LUNAS')->whereBetween('prospeks.updated_at', [$lastMonthStart, $lastMonthEnd])->count();

        return [
            'today' => [
                'kontak'      => $kontakToday,
                'kontak_prev' => $kontakYesterday,
                'kontak_diff' => $kontakToday - $kontakYesterday,
                'lunas'       => $lunasToday,
                'lunas_prev'  => $lunasYesterday,
                'lunas_diff'  => $lunasToday - $lunasYesterday,
            ],
            'week' => [
                'kontak'      => $kontakThisWeek,
                'kontak_prev' => $kontakLastWeek,
                'kontak_diff' => $kontakThisWeek - $kontakLastWeek,
                'lunas'       => $lunasThisWeek,
                'lunas_prev'  => $lunasLastWeek,
                'lunas_diff'  => $lunasThisWeek - $lunasLastWeek,
            ],
            'month' => [
                'kontak'      => $kontakThisMonth,
                'kontak_prev' => $kontakLastMonth,
                'kontak_diff' => $kontakThisMonth - $kontakLastMonth,
                'lunas'       => $lunasThisMonth,
                'lunas_prev'  => $lunasLastMonth,
                'lunas_diff'  => $lunasThisMonth - $lunasLastMonth,
            ],
        ];
    }

    /**
     * Build Chart.js formatted data points for interactive visualizations.
     */
    protected function buildChartsData($baseQuery, array $filters, array $funnelData, $salesList): array
    {
        $endDate = !empty($filters['to_date']) ? Carbon::parse($filters['to_date']) : Carbon::today();
        $startDate = !empty($filters['from_date']) ? Carbon::parse($filters['from_date']) : $endDate->copy()->subDays(13);

        if ($startDate->gt($endDate)) {
            $startDate = $endDate->copy()->subDays(13);
        }

        $diffDays = $startDate->diffInDays($endDate);
        $step = max(1, (int) ceil(($diffDays + 1) / 14));

        $trendLabels = [];
        $trendKontak = [];
        $trendFormulir = [];
        $trendLunas = [];

        $current = $startDate->copy();
        for ($i = 0; $i < 14 && $current <= $endDate; $i++) {
            $dayStr = $current->toDateString();
            $trendLabels[] = $current->isoFormat('D MMM');

            $kontakDay  = (clone $baseQuery)->whereDate('prospeks.created_at', $dayStr)->count();
            $formulirDay = (clone $baseQuery)->whereIn('prospeks.status', ['FORMULIR', 'BERKAS', 'CLOSING', 'LUNAS'])
                ->whereDate('prospeks.updated_at', $dayStr)->count();
            $lunasDay = (clone $baseQuery)->where('prospeks.status', 'LUNAS')
                ->whereDate('prospeks.updated_at', $dayStr)->count();

            $trendKontak[] = $kontakDay;
            $trendFormulir[] = $formulirDay;
            $trendLunas[] = $lunasDay;

            $current->addDays($step);
        }

        // Funnel chart
        $funnelLabels = array_column($funnelData, 'stage');
        $funnelCounts = array_column($funnelData, 'count');

        // Top 5 Sales chart
        $topSales = collect($salesList)->take(5);
        $salesNames = $topSales->pluck('name')->toArray();
        $salesKontak = $topSales->pluck('total_kontak')->toArray();
        $salesFormulir = $topSales->pluck('formulir_count')->toArray();
        $salesLunas = $topSales->pluck('lunas_count')->toArray();

        return [
            'trend' => [
                'labels'   => $trendLabels,
                'kontak'   => $trendKontak,
                'formulir' => $trendFormulir,
                'lunas'    => $trendLunas,
            ],
            'funnel' => [
                'labels' => $funnelLabels,
                'counts' => $funnelCounts,
            ],
            'sales' => [
                'labels'   => $salesNames,
                'kontak'   => $salesKontak,
                'formulir' => $salesFormulir,
                'lunas'    => $salesLunas,
            ],
        ];
    }
}
