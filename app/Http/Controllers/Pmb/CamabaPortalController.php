<?php

namespace App\Http\Controllers\Pmb;

use App\Http\Controllers\Controller;
use App\Models\BankAccount;
use App\Models\PaymentMethod;
use App\Models\Prodi;
use App\Models\Prospek;
use App\Models\ProspekTimeline;
use App\Models\Sekolah;
use App\Models\TahunAkademik;
use App\Models\Transaksi;
use App\Models\User;
use App\Services\MidtransService;
use App\Services\VoucherDiscountService;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class CamabaPortalController extends Controller
{
    /**
     * Dapatkan record Prospek terkait akun CAMABA yang sedang login.
     * Menjamin isolasi penuh antar calon mahasiswa (setiap akun memiliki Prospek mandiri).
     */
    protected function getCamabaProspek(): ?Prospek
    {
        $user = Auth::user();
        if (!$user) {
            return null;
        }

        $userEmail = strtolower(trim((string) $user->email));

        // 1. Cari via relasi user_id yang email-nya cocok dengan akun user ini (prioritaskan yang sudah isi formulir)
        $prospek = Prospek::where('user_id', $user->id)
            ->where(function ($q) use ($userEmail) {
                if (!empty($userEmail)) {
                    $q->where('email', $userEmail)
                      ->orWhereNull('email')
                      ->orWhere('email', '');
                }
            })
            ->orderByRaw("CASE WHEN status_formulir = 'Sudah Isi' THEN 0 ELSE 1 END")
            ->orderBy('id')
            ->first();

        // 2. Self-healing: jika ada prospek dengan email yang sama dan belum memiliki user_id, hubungkan HANYA jika belum memiliki transaksi
        if (!$prospek && !empty($userEmail)) {
            $existing = Prospek::where('email', $userEmail)
                ->whereNull('user_id')
                ->first();
            if ($existing && !$existing->transaksis()->exists()) {
                $existing->user_id = $user->id;
                $existing->save();
                $prospek = $existing;
            }
        }

        // 3. Self-healing: jika prospek dengan email user ini salah terhubung ke user_id lain yang berbeda email dan belum memiliki transaksi
        if (!$prospek && !empty($userEmail)) {
            $wronglyLinked = Prospek::where('email', $userEmail)->first();
            if ($wronglyLinked && $wronglyLinked->user_id !== $user->id && !$wronglyLinked->transaksis()->exists()) {
                $otherUser = $wronglyLinked->user_id ? User::find($wronglyLinked->user_id) : null;
                if (!$otherUser || strtolower(trim((string) $otherUser->email)) !== $userEmail) {
                    $wronglyLinked->user_id = $user->id;
                    $wronglyLinked->save();
                    $prospek = $wronglyLinked;
                }
            }
        }

        // 4. Jangan buat prospek duplikat apabila prospek milik akun ini memang sedang diarsipkan di Trash
        if (!$prospek && Prospek::onlyTrashed()->where('user_id', $user->id)->exists()) {
            return null;
        }

        // 5. Fallback: jika user role Camaba belum memiliki prospek sendiri yang sesuai, buatkan prospek baru yang fresh
        if (!$prospek && strtolower((string) $user->role) === 'camaba') {
            $noRegistrasi = Prospek::generateUniqueNoRegistrasi();
            $activeTa = \App\Models\TahunAkademik::getAktif();
            $gelombangName = $activeTa ? 'Gelombang 1 - ' . $activeTa->nama : 'Gelombang 1';

            $prospek = Prospek::create([
                'user_id'          => $user->id,
                'academic_year_id' => $activeTa?->id,
                'name'             => $user->name,
                'email'            => $userEmail,
                'whatsapp'         => $user->phone ?? '',
                'pic_phone'        => $user->phone ?? '',
                'pic'              => $user->name,
                'type'             => 'Individu',
                'category'         => 'PMB Online',
                'source'           => 'Website PMB',
                'status'           => 'BARU',
                'status_formulir'  => 'Belum Isi',
                'status_berkas'    => 'Belum Upload',
                'status_ujian'     => 'Belum Mengerjakan',
                'stage_number'     => 1,
                'gelombang'        => $gelombangName,
                'no_registrasi'    => $noRegistrasi,
                'notes'            => 'Pendaftaran mandiri akun Camaba.',
            ]);
        }

        return $prospek;
    }

    /**
     * Halaman Publik Utama Portal PMB (Landing Page).
     */
    public function landing(): View
    {
        $prodis = Prodi::where('status', 'Aktif')
            ->orWhereNull('status')
            ->orderBy('fakultas')
            ->orderBy('nama')
            ->get();

        return view('pmb.portal.landing', compact('prodis'));
    }

    /**
     * Dashboard Akun CAMABA.
     */
    public function dashboard(): View
    {
        $user = Auth::user();
        $prospek = $this->getCamabaProspek();

        $transaksiAktif = null;
        $riwayatTransaksi = collect();

        if ($prospek) {
            // Auto sync pending transaction with Midtrans if any
            $pendingTrx = $prospek->transaksis()
                ->where('payment_status', \App\Models\Transaksi::STATUS_PENDING)
                ->whereNotNull('order_id')
                ->latest('id')
                ->first();

            if ($pendingTrx && !app()->runningUnitTests()) {
                try {
                    app(MidtransService::class)->syncStatusFromMidtransApi($pendingTrx->order_id);
                } catch (\Throwable $e) {}
            }

            $riwayatTransaksi = $prospek->transaksis()
                ->orderBy('created_at', 'desc')
                ->get();

            $transaksiAktif = $prospek->transaksis()
                ->where('kategori', \App\Models\Transaksi::KATEGORI_DP_DAFTAR)
                ->orderBy('created_at', 'desc')
                ->first();
        }

        // Tahun Akademik & Periode Gelombang Dinamis
        $tahunAkademik = TahunAkademik::getAktif();
        $currentYear = (int) date('Y');

        // Jika ada Tahun Akademik aktif, gunakan tahunnya (contoh: "2027/2028" -> 2027)
        if ($tahunAkademik && preg_match('/^(\d{4})/', $tahunAkademik->nama, $matches)) {
            $baseYear = (int) $matches[1];
        } else {
            $baseYear = $currentYear;
        }

        $startDate = Carbon::create($baseYear, 1, 1)->startOfDay();
        $endDate = Carbon::create($baseYear, 10, 31)->endOfDay();
        if (now()->gt($endDate) && $baseYear === $currentYear) {
            $endDate = Carbon::create($baseYear + 1, 10, 31)->endOfDay();
        }

        $isPmbBuka = now()->lte($endDate);
        $daysRemaining = max(0, (int) ceil(now()->floatDiffInDays($endDate, false)));
        $sisaHariText = $daysRemaining > 0 
            ? $daysRemaining . ' hari tersisa' 
            : ($daysRemaining === 0 ? 'Hari terakhir pendaftaran' : 'Pendaftaran ditutup');
        $periodeText = $startDate->isoFormat('D MMM Y') . ' - ' . $endDate->isoFormat('D MMM Y');

        return view('pmb.portal.dashboard', compact(
            'user', 
            'prospek', 
            'transaksiAktif', 
            'riwayatTransaksi',
            'tahunAkademik',
            'isPmbBuka',
            'sisaHariText',
            'periodeText'
        ));
    }

    /**
     * Halaman Katalog Program Studi CAMABA.
     */
    public function katalog(Request $request): View
    {
        $user = Auth::user();
        $prospek = $this->getCamabaProspek();

        // Ambil seluruh prodi aktif dari database
        $prodis = Prodi::where('status', 'Aktif')
            ->orWhereNull('status')
            ->orderBy('fakultas')
            ->orderBy('nama')
            ->get();

        // Data deskripsi & metadata prodi resmi UCIC
        $prodiDetails = [
            'TI' => [
                'deskripsi' => 'Menjadi ahli teknologi informasi dan rekayasa perangkat lunak siap kerja di era digital dengan fokus Artificial Intelligence (AI), Web, Cloud, dan Mobile Development.',
                'akreditasi' => 'Baik Sekali',
                'gelar' => 'S.Kom',
                'masa_studi' => '8 Semester (4 Tahun)',
                'karir' => ['Software Engineer', 'AI/ML Specialist', 'Full-stack Developer', 'Cloud Architect'],
                'keunggulan' => 'Kurikulum berbasis AI & Industry 4.0, sertifikasi internasional, dan inkubator startup teknologi.',
            ],
            'SI' => [
                'deskripsi' => 'Fokus pada analisis kebutuhan bisnis, perancangan arsitektur sistem informasi enterprise, manajemen basis data, dan tata kelola TI modern.',
                'akreditasi' => 'Baik Sekali',
                'gelar' => 'S.Kom',
                'masa_studi' => '8 Semester (4 Tahun)',
                'karir' => ['System Analyst', 'Database Administrator', 'IT Business Consultant', 'Data Analyst'],
                'keunggulan' => 'Integrasi keahlian teknologi dan strategi bisnis industri terkemuka.',
            ],
            'DKV' => [
                'deskripsi' => 'Mengembangkan talenta seni grafis, ilustrasi, UI/UX design, animasi digital, dan multimedia kreatif untuk industri media dan periklanan global.',
                'akreditasi' => 'Baik Sekali',
                'gelar' => 'S.Ds',
                'masa_studi' => '8 Semester (4 Tahun)',
                'karir' => ['UI/UX Designer', 'Creative Director', 'Motion Graphic Animator', 'Brand Strategist'],
                'keunggulan' => 'Studio multimedia modern, portofolio nyata, dan jaringan agensi kreatif nasional.',
            ],
            'BD' => [
                'deskripsi' => 'Mempersiapkan entrepreneur digital, analis pertumbuhan bisnis, dan ahli strategi e-commerce di era disrupsi teknologi.',
                'akreditasi' => 'Baik Sekali',
                'gelar' => 'S.Bns',
                'masa_studi' => '8 Semester (4 Tahun)',
                'karir' => ['Digital Business Specialist', 'E-Commerce Growth Manager', 'Growth Hacker', 'Tech Entrepreneur'],
                'keunggulan' => 'Praktik langsung mendirikan dan mengelola startup digital dengan pendanaan inkubator.',
            ],
            'MNJ' => [
                'deskripsi' => 'Mempersiapkan pemimpin bisnis dan profesional manajemen berwawasan global dengan kurikulum manajemen stratejik, keuangan, dan kewirausahaan.',
                'akreditasi' => 'Baik Sekali',
                'gelar' => 'S.M',
                'masa_studi' => '8 Semester (4 Tahun)',
                'karir' => ['Operations Manager', 'Business Development', 'Financial Analyst', 'HR Consultant'],
                'keunggulan' => 'Program leadership intensif, magang industri BUMN/Multinasional, dan studi kasus riil.',
            ],
            'AKT' => [
                'deskripsi' => 'Mencetak akuntan profesional berintegritas tinggi dengan keahlian audit digital, akuntansi forensik, perpajakan, dan analisis laporan keuangan.',
                'akreditasi' => 'Baik Sekali',
                'gelar' => 'S.Ak',
                'masa_studi' => '8 Semester (4 Tahun)',
                'karir' => ['Auditor KAP / BPK', 'Tax Consultant', 'Corporate Accountant', 'Financial Controller'],
                'keunggulan' => 'Laboratorium pasar modal & audit software, persiapan sertifikasi profesi akuntan.',
            ],
            'PKOR' => [
                'deskripsi' => 'Mencetak sarjana pendidikan dan pelatih olahraga profesional berbasis sains keolahragaan modern, biomekanika, dan manajemen keatletan unggul.',
                'akreditasi' => 'Baik Sekali',
                'gelar' => 'S.Pd',
                'masa_studi' => '8 Semester (4 Tahun)',
                'karir' => ['Pelatih Olahraga Profesional', 'Guru PJOK', 'Sport Scientist', 'Instruktur Kebugaran'],
                'keunggulan' => 'Fasilitas sport science mutakhir, kerjasama KONI & klub olahraga profesional.',
            ],
            'PMAT' => [
                'deskripsi' => 'Mencetak pendidik matematika yang cerdas, inovatif, dan adaptif terhadap perkembangan teknologi pendidikan dan komputasi matematis.',
                'akreditasi' => 'Baik Sekali',
                'gelar' => 'S.Pd',
                'masa_studi' => '8 Semester (4 Tahun)',
                'karir' => ['Guru Matematika Unggulan', 'Pengembang Kurikulum STEM', 'Peneliti Pendidikan', 'Edupreneur'],
                'keunggulan' => 'Microteaching modern, integrasi software matematika (GeoGebra, MATLAB, Python).',
            ],
            'MB-D3' => [
                'deskripsi' => 'Program vokasi terapan yang mencetak tenaga ahli madya siap kerja di bidang operasional bisnis ritel, perbankan, dan pemasaran modern.',
                'akreditasi' => 'Baik Sekali',
                'gelar' => 'A.Md.M',
                'masa_studi' => '6 Semester (3 Tahun)',
                'karir' => ['Supervisor Operasional', 'Account Officer', 'Retail Branch Supervisor', 'Wirausahawan'],
                'keunggulan' => '70% porsi praktik lapangan dan magang bersertifikat industri.',
            ],
            'S2-MNJ' => [
                'deskripsi' => 'Program Magister Manajemen eksekutif berbasis pemecahan masalah industri nyata (tanpa kewajiban tesis konvensional) untuk para pemimpin dan manajer.',
                'akreditasi' => 'Baik Sekali',
                'gelar' => 'M.M',
                'masa_studi' => '4 Semester (2 Tahun)',
                'karir' => ['C-Level Executive', 'Senior Management Consultant', 'Direktur Perusahaan', 'Dosen Praktisi'],
                'keunggulan' => 'Jadwal fleksibel untuk eksekutif, networking luas, dan kurikulum strategic leadership.',
            ],
        ];

        // Enrich setiap prodi
        $prodis->transform(function ($prodi) use ($prodiDetails) {
            $code = strtoupper(trim($prodi->kode));
            $detail = $prodiDetails[$code] ?? null;

            $prodi->deskripsi = $detail['deskripsi'] ?? 'Program studi unggulan berakreditasi di Universitas Catur Insan Cendekia dengan kurikulum berbasis industri dan teknologi.';
            $prodi->akreditasi = $detail['akreditasi'] ?? 'Baik Sekali';
            $prodi->gelar = $detail['gelar'] ?? ($prodi->jenjang === 'S1' ? 'Sarjana' : ($prodi->jenjang === 'S2' ? 'Magister' : 'Ahli Madya'));
            $prodi->masa_studi = $detail['masa_studi'] ?? ($prodi->jenjang === 'S1' ? '8 Semester (4 Tahun)' : ($prodi->jenjang === 'S2' ? '4 Semester (2 Tahun)' : '6 Semester (3 Tahun)'));
            $prodi->karir = $detail['karir'] ?? ['Profesional Bidang Keahlian', 'Konsultan', 'Wirausahawan'];
            $prodi->keunggulan = $detail['keunggulan'] ?? 'Kurikulum terapan berbasis teknologi terkini dan kemitraan industri.';
            return $prodi;
        });

        // Daftar fakultas dan jenjang unik untuk filter
        $fakultasList = $prodis->pluck('fakultas')->unique()->filter()->values()->all();
        $jenjangList = $prodis->pluck('jenjang')->unique()->filter()->values()->all();

        return view('pmb.portal.katalog', compact(
            'user',
            'prospek',
            'prodis',
            'fakultasList',
            'jenjangList'
        ));
    }

    /**
     * Halaman Status Pendaftaran CAMABA.
     */
    public function status(): View
    {
        $user = Auth::user();
        $prospek = $this->getCamabaProspek();

        $transaksiDaftar = null;
        if ($prospek) {
            $transaksiDaftar = $prospek->transaksis()
                ->where('kategori', \App\Models\Transaksi::KATEGORI_DP_DAFTAR)
                ->orderBy('created_at', 'desc')
                ->first();
        }

        $prodisAll = \App\Models\Prodi::where('status', 'Aktif')
            ->orWhereNull('status')
            ->orderBy('jenjang')
            ->orderBy('nama')
            ->get();

        return view('pmb.portal.status', compact('user', 'prospek', 'transaksiDaftar', 'prodisAll'));
    }

    /**
     * Halaman Profil Akun CAMABA (Informasi Akun, Kontak & Keamanan).
     */
    public function profile(Request $request): View
    {
        $user = Auth::user();
        $prospek = $this->getCamabaProspek();

        return view('pmb.portal.profile', compact('user', 'prospek'));
    }

    /**
     * Update Informasi Profil Akun CAMABA (Nama, WhatsApp, Avatar).
     */
    public function updateProfile(Request $request): RedirectResponse
    {
        $user = Auth::user();
        $prospek = $this->getCamabaProspek();

        if ($request->has('whatsapp') && $request->filled('whatsapp')) {
            $request->merge([
                'whatsapp' => \App\Support\WhatsAppHelper::prepareForValidation($request->input('whatsapp'))
            ]);
        }

        $validated = $request->validate([
            'name'     => 'required|string|min:2|max:255',
            'whatsapp' => ['required', 'string', 'regex:/^\+628[0-9]{8,12}$/'],
            'avatar'   => 'nullable|image|mimes:jpg,jpeg,png|max:2048',
        ], [
            'name.required'     => 'Nama lengkap wajib diisi.',
            'whatsapp.required' => 'Nomor WhatsApp wajib diisi.',
            'whatsapp.regex'    => 'Nomor WhatsApp wajib menggunakan format Indonesia (+62) yang valid (contoh: +6281234567890).',
            'avatar.image'      => 'File foto profil harus berupa file gambar.',
            'avatar.mimes'      => 'Format foto profil harus JPG, JPEG, atau PNG.',
            'avatar.max'        => 'Ukuran foto profil maksimal 2MB.',
        ]);

        $formattedPhone = \App\Support\WhatsAppHelper::formatForDatabase($validated['whatsapp']);
        $digits = \App\Support\WhatsAppHelper::normalizeForDisplay($validated['whatsapp']);
        $possiblePhones = array_unique(array_filter([
            $formattedPhone,
            $validated['whatsapp'],
            '0' . $digits,
            '62' . $digits,
            '+62' . $digits,
            $digits,
        ]));

        $existingPhoneUser = User::whereIn('phone', $possiblePhones)
            ->where('id', '!=', $user->id)
            ->first();
        if ($existingPhoneUser) {
            return back()->withErrors([
                'whatsapp' => 'Nomor WhatsApp / HP ini sudah digunakan oleh akun lain.',
            ])->withInput();
        }

        DB::transaction(function () use ($user, $prospek, $validated, $formattedPhone, $request) {
            $user->name = trim($validated['name']);
            $user->phone = $formattedPhone;

            if ($request->hasFile('avatar')) {
                $path = $request->file('avatar')->store('avatars', 'public');
                $user->avatar = $path;
            }

            $user->save();

            if ($prospek) {
                $prospek->name = trim($validated['name']);
                $prospek->whatsapp = $formattedPhone;
                $prospek->pic_phone = $formattedPhone;
                $prospek->pic = trim($validated['name']);
                $prospek->save();
            }
        });

        return back()->with('success', 'Profil akun Anda berhasil diperbarui.');
    }

    /**
     * Update Password Akun CAMABA.
     */
    public function updatePassword(Request $request): RedirectResponse
    {
        $user = Auth::user();

        $validated = $request->validate([
            'current_password' => ['required', 'current_password'],
            'password'         => ['required', 'string', 'min:8', 'confirmed'],
        ], [
            'current_password.required'         => 'Password saat ini wajib diisi.',
            'current_password.current_password' => 'Password saat ini yang Anda masukkan salah.',
            'password.required'                 => 'Password baru wajib diisi.',
            'password.min'                      => 'Password baru minimal 8 karakter.',
            'password.confirmed'                => 'Konfirmasi password baru tidak cocok.',
        ]);

        $user->password = Hash::make($validated['password']);
        $user->save();

        return back()->with('success', 'Password akun Anda berhasil diperbarui.');
    }

    /**
     * Halaman Formulir Pendaftaran Online PMB UCIC (Pilihan Prodi & Biodata Lengkap).
     */
    public function formPendaftaran(Request $request): View
    {
        $user = Auth::user();
        $prospek = $this->getCamabaProspek();
        $prodis = Prodi::where('status', 'Aktif')->orWhereNull('status')->orderBy('nama')->get();
        $tahunAkademiks = \App\Services\AkademikService::getAktifList();

        $requestedProdiId = $request->query('prodi_id');
        $preselectedProdiId = null;
        if (!empty($requestedProdiId) && $prodis->contains('id', (int) $requestedProdiId)) {
            $preselectedProdiId = (int) $requestedProdiId;
        }

        return view('pmb.portal.form-pendaftaran', compact('user', 'prospek', 'prodis', 'preselectedProdiId', 'tahunAkademiks'));
    }

    /**
     * Update Formulir Pendaftaran Online CAMABA.
     * Tidak mengizinkan perubahan status, verifikasi pembayaran, nilai ujian, atau role.
     */
    public function updateFormPendaftaran(Request $request)
    {
        $user = Auth::user();
        $prospek = $this->getCamabaProspek();

        if ($request->has('whatsapp') && $request->filled('whatsapp')) {
            $request->merge([
                'whatsapp' => \App\Support\WhatsAppHelper::prepareForValidation($request->input('whatsapp'))
            ]);
        }
        if ($request->has('wa_ortu') && $request->filled('wa_ortu')) {
            $request->merge([
                'wa_ortu' => \App\Support\WhatsAppHelper::prepareForValidation($request->input('wa_ortu'))
            ]);
        }

        $validated = $request->validate([
            'name'                  => 'required|string|min:2|max:255',
            'whatsapp'              => ['required', 'string', 'regex:/^\+628[0-9]{8,12}$/'],
            'academic_year_id'      => ['nullable', 'integer', Rule::exists('tahun_akademiks', 'id')->where('status', 'Aktif')],
            'asal_sekolah'          => 'nullable|string|max:255',
            'nama_sekolah'          => 'nullable|string|max:255',
            'prodi_id'              => 'required|exists:prodis,id',
            'prodi_pilihan_2_id'    => 'nullable|different:prodi_id|exists:prodis,id',
            'tempat_lahir'          => 'nullable|string|max:100',
            'tanggal_lahir'         => 'nullable|string|max:50',
            'nik'                   => 'nullable|string|max:30',
            'jenis_kelamin'         => 'nullable|string|max:30',
            'agama'                 => 'nullable|string|max:50',
            'status_tempat_tinggal' => 'nullable|string|max:100',
            'status_bekerja'        => 'nullable|string|max:100',
            'alamat'                => 'nullable|string|max:1000',
            'kelurahan_kecamatan'   => 'nullable|string|max:255',
            'kota_provinsi'         => 'nullable|string|max:255',
            'kode_pos'              => 'nullable|string|max:20',
            'telp_rumah'            => 'nullable|string|max:30',
            'jenis_sekolah'         => 'nullable|string|max:50',
            'jurusan_sekolah'       => 'nullable|string|max:100',
            'keterangan_kejuruan'   => 'nullable|string|max:255',
            'nisn'                  => 'nullable|string|max:50',
            'tahun_lulus'           => 'nullable|string|max:10',
            'nama_ibu_kandung'      => 'nullable|string|max:255',
            'alamat_orang_tua'      => 'nullable|string|max:1000',
            'pekerjaan_orang_tua'   => 'nullable|string|max:100',
            'wa_ortu'               => 'nullable|string|max:30',
            'tipe_kelas'            => 'nullable|string|max:50',
            'informasi_pendaftaran' => 'nullable|string|max:100',
            'status_tempat_tinggal_lainnya' => 'nullable|string|max:100',
            'jenis_sekolah_lainnya'         => 'nullable|string|max:100',
            'pekerjaan_orang_tua_lainnya'   => 'nullable|string|max:100',
            'informasi_pendaftaran_lainnya' => 'nullable|string|max:100',
            'kode_referal'                  => 'nullable|string|max:50',
        ], [
            'name.required'                 => 'Nama lengkap wajib diisi.',
            'whatsapp.required'             => 'Nomor WhatsApp wajib diisi.',
            'whatsapp.regex'                => 'Nomor WhatsApp wajib menggunakan format Indonesia (+62) yang valid (contoh: +6281234567890).',
            'prodi_id.required'             => 'Pilihan Program Studi Utama wajib dipilih.',
            'prodi_pilihan_2_id.different' => 'Pilihan program studi kedua tidak boleh sama dengan pilihan pertama.',
        ]);

        $formattedPhone = \App\Support\WhatsAppHelper::formatForDatabase($validated['whatsapp']);
        $digits = \App\Support\WhatsAppHelper::normalizeForDisplay($validated['whatsapp']);
        $possiblePhones = array_unique(array_filter([
            $formattedPhone,
            $validated['whatsapp'],
            '0' . $digits,
            '62' . $digits,
            '+62' . $digits,
            $digits,
        ]));

        // Cek apakah nomor WhatsApp sudah digunakan oleh akun User lain
        $existingPhoneUser = User::whereIn('phone', $possiblePhones)
            ->where('id', '!=', $user->id)
            ->first();
        if ($existingPhoneUser) {
            return back()->withErrors([
                'whatsapp' => 'Nomor WhatsApp / HP ini sudah digunakan oleh akun lain.',
            ])->withInput();
        }

        // Cek juga pada prospek lain yang terikat ke akun user berbeda
        $existingPhoneProspek = Prospek::where(function ($q) use ($possiblePhones) {
            $q->whereIn('whatsapp', $possiblePhones)
              ->orWhereIn('pic_phone', $possiblePhones);
        })
        ->whereNotNull('user_id')
        ->where('user_id', '!=', $user->id)
        ->first();

        if ($existingPhoneProspek) {
            return back()->withErrors([
                'whatsapp' => 'Nomor WhatsApp / HP ini sudah digunakan oleh akun calon mahasiswa lain.',
            ])->withInput();
        }

        $schoolName = trim($validated['nama_sekolah'] ?? $validated['asal_sekolah'] ?? '');

        // Kumpulkan data tambahan untuk disimpan ke kolom json form_data
        $formDataFields = [
            'tempat_lahir', 'tanggal_lahir', 'nik', 'jenis_kelamin', 'agama',
            'status_tempat_tinggal', 'status_bekerja',
            'alamat', 'kelurahan_kecamatan', 'kota_provinsi', 'kode_pos', 'telp_rumah',
            'nama_sekolah', 'jenis_sekolah', 'jurusan_sekolah', 'keterangan_kejuruan', 'nisn', 'tahun_lulus',
            'nama_ibu_kandung', 'alamat_orang_tua', 'pekerjaan_orang_tua', 'wa_ortu',
            'tipe_kelas', 'informasi_pendaftaran', 'kode_referal',
        ];

        $formData = is_array($prospek?->form_data) ? $prospek->form_data : [];
        foreach ($formDataFields as $key) {
            if ($request->has($key)) {
                $formData[$key] = $request->input($key);
            }
        }

        foreach (['informasi_pendaftaran', 'status_tempat_tinggal', 'jenis_sekolah', 'pekerjaan_orang_tua'] as $otherField) {
            if (($formData[$otherField] ?? null) === 'Lainnya') {
                $customValue = trim((string) ($validated[$otherField . '_lainnya'] ?? ''));
                if ($customValue !== '') {
                    $formData[$otherField] = $customValue;
                }
            }
        }

        DB::transaction(function () use ($user, $prospek, $validated, $formattedPhone, $schoolName, $formData) {
            // Update User record
            $user->name = trim($validated['name']);
            $user->phone = $formattedPhone;
            $user->save();

            // Update Prospek record
            if ($prospek) {
                $prospek->name = trim($validated['name']);
                $prospek->whatsapp = $formattedPhone;
                $prospek->pic_phone = $formattedPhone;
                $prospek->pic = trim($validated['name']);

                if (!empty($schoolName)) {
                    $sekolah = Sekolah::where('nama', 'like', $schoolName)->first();
                    if ($sekolah) {
                        $prospek->sekolah_id = $sekolah->id;
                        if (!$prospek->wilayah_id && $sekolah->wilayah_id) {
                            $prospek->wilayah_id = $sekolah->wilayah_id;
                        }
                    }
                    $notes = $prospek->notes ?? '';
                    if (!str_contains($notes, $schoolName)) {
                        $prospek->notes = trim($notes . ' | Asal sekolah: ' . $schoolName);
                    }
                }

                if (!empty($validated['academic_year_id'])) {
                    $newTa = TahunAkademik::find($validated['academic_year_id']);
                    if ($newTa && $prospek->academic_year_id != $newTa->id) {
                        $oldTaNama = $prospek->tahun_akademik ?: ($prospek->academicYear?->nama ?? '-');
                        $prospek->academic_year_id = $newTa->id;
                        $prospek->tahun_akademik   = $newTa->nama;
                        $prospek->gelombang        = 'Gelombang 1 - ' . $newTa->nama;

                        ProspekTimeline::create([
                            'prospek_id'    => $prospek->id,
                            'user_id'       => $user->id,
                            'title'         => 'Perubahan Tahun Akademik',
                            'notes'         => "Calon mahasiswa mengubah periode akademik dari {$oldTaNama} ke {$newTa->nama}.",
                            'status_before' => $prospek->status,
                            'status_after'  => $prospek->status,
                            'time'          => now(),
                        ]);
                    }
                }

                if (isset($validated['prodi_id'])) {
                    $prospek->prodi_id = $validated['prodi_id'];
                }
                if (isset($validated['prodi_pilihan_2_id'])) {
                    $prospek->prodi_pilihan_2_id = $validated['prodi_pilihan_2_id'];
                }
                if (!empty($validated['wa_ortu'])) {
                    $prospek->wa_ortu = \App\Support\WhatsAppHelper::formatForDatabase($validated['wa_ortu']);
                }
                if (!empty($validated['tipe_kelas'])) {
                    $prospek->kelas = $validated['tipe_kelas'];
                }
                if (!empty($formData['informasi_pendaftaran'])) {
                    $prospek->source = $formData['informasi_pendaftaran'];
                }

                $prospek->form_data = $formData;
                $prospek->status_formulir = 'Sudah Isi';

                // Otomatis perbarui status prospek menjadi FORMULIR jika belum berada di tahap BERKAS atau LUNAS
                if ($prospek->status !== 'LUNAS' && $prospek->status !== 'BERKAS') {
                    $oldStatus = $prospek->status;
                    $prospek->status = 'FORMULIR';
                    $prospek->stage_number = 5;

                    if ($oldStatus !== 'FORMULIR') {
                        ProspekTimeline::create([
                            'prospek_id'    => $prospek->id,
                            'user_id'       => $user->id,
                            'title'         => 'Formulir Pendaftaran Selesai Diisi',
                            'notes'         => 'Calon mahasiswa melengkapi formulir pendaftaran PMB. Status prospek otomatis diperbarui menjadi FORMULIR.',
                            'status_before' => $oldStatus,
                            'status_after'  => 'FORMULIR',
                            'time'          => now(),
                        ]);
                    }
                }

                if (empty($prospek->handover_at) && !empty($prospek->cs_id)) {
                    $prospek->handover_at = now();
                }
                $prospek->active_follow_up_count = 0;

                $prospek->save();

                // Timeline & Notifikasi ke Petugas CS (hanya jika prospek memiliki penanggung jawab CS)
                if ($prospek->cs_id) {
                    $csUser = User::find($prospek->cs_id);
                    if ($csUser) {
                        ProspekTimeline::create([
                            'prospek_id' => $prospek->id,
                            'user_id'    => $csUser->id,
                            'title'      => 'Form Pendaftaran Online Disubmit',
                            'notes'      => 'Calon mahasiswa mengisi Form Pendaftaran Online UCIC. Data pendaftaran masuk ke antrean tugas CS (' . $csUser->name . ').',
                        ]);

                        $csUser->notify(new \App\Notifications\CrmActivityNotification(
                            title: 'Form Pendaftaran Online Baru',
                            message: "Pendaftar {$prospek->name} telah mengisi Form Pendaftaran Online UCIC dan masuk ke antrean tugas CS Anda.",
                            type: 'info',
                            link: '/prospek',
                            senderName: $prospek->name,
                            senderRole: 'Camaba',
                            action: 'form_pendaftaran_submitted'
                        ));
                    }
                }
            }
        });

        return redirect()->route('pmb.akun.bayar')
            ->with('success', 'Formulir pendaftaran dan pilihan Program Studi berhasil disimpan! Silakan lanjutkan ke pembayaran.');
    }

    /**
     * Halaman Ujian Online CBT / Tes Potensi Akademik (Sudah Ditiadakan).
     */
    public function ujian(): RedirectResponse
    {
        return redirect()->route('pmb.akun.dashboard');
    }

    /**
     * Halaman Pembayaran CAMABA (Integrasi Midtrans Snap).
     */
    public function bayar(Request $request, MidtransService $midtransService)
    {
        $user = Auth::user();
        $prospek = $this->getCamabaProspek();

        if (!$prospek) {
            return redirect()->route('pmb.akun.dashboard')
                ->with('error', 'Data pendaftaran Anda belum terhubung. Silakan hubungi admin PMB.');
        }

        $prospek->load('prodi');

        // WAJIB: Calon mahasiswa harus melengkapi Form Pendaftaran dan memilih Program Studi terlebih dahulu!
        $isFormFilled = !empty($prospek->prodi_id) && ($prospek->status_formulir ?? '') === 'Sudah Isi';
        if (!$isFormFilled) {
            return redirect()->route('pmb.akun.profil')
                ->with('warning', 'Silakan lengkapi formulir pendaftaran dan pilih Program Studi terlebih dahulu sebelum melanjutkan ke pembayaran.');
        }

        // Sinkronkan & tutup tagihan pending lama yang komponennya sudah lunas di transaksi terverifikasi lain
        MidtransService::reconcileSupersededPendingForProspek($prospek);
        $prospek->refresh();

        // Ambil status untuk 3 kategori pembayaran: DP, Biaya Pendaftaran, Pelunasan
        $categoriesStatus = MidtransService::getAllCategoriesStatus($prospek);
        $totalTagihan = MidtransService::getTotalTagihan($prospek);
        $sisaPelunasan = MidtransService::calculateRemainingPelunasan($prospek);

        // Ambil rekening bank & metode pembayaran aktif dari database
        $bankAccounts = BankAccount::active()->orderBy('bank_name')->get();
        $paymentMethods = PaymentMethod::active()->get();
        $offlinePaymentMethods = $paymentMethods->whereIn('category', ['manual', 'offline'])->values();
        $isOnlineMethodActive = PaymentMethod::isMethodActive(PaymentMethod::CODE_ONLINE);

        // Tentukan transaksi aktif untuk ditampilkan di form/Snap
        $forceNew = $request->boolean('fresh') || $request->boolean('new_order');
        $requestedOrderId = $request->query('order_id');
        $requestedCategory = $request->query('category', $request->query('kategori'));
        $transaksi = null;

        if ($requestedOrderId && !$forceNew) {
            $transaksi = $prospek->transaksis()->where('order_id', $requestedOrderId)->first();
        }

        if (!$transaksi && $requestedCategory) {
            $catStatus = MidtransService::getCategoryPaymentStatus($prospek, $requestedCategory);
            if (!empty($catStatus['transaksi'])) {
                $transaksi = $catStatus['transaksi'];
            }
        }

        // Fallback: cari transaksi pending terbaru milik prospek ini (HANYA JIKA ADA)
        if (!$transaksi) {
            $transaksi = $prospek->transaksis()
                ->where('payment_status', \App\Models\Transaksi::STATUS_PENDING)
                ->latest('id')
                ->first();
        }

        // Catatan: Jangan buat transaksi otomatis saat camaba baru membuka halaman.
        // Transaksi baru hanya dibuat saat camaba menekan tombol "Lanjutkan Pembayaran".

        // Jika transaksi online belum verified dan ada order_id, lakukan sinkronisasi status langsung dari backend Midtrans API
        if ($transaksi && $transaksi->payment_status !== \App\Models\Transaksi::STATUS_VERIFIED && $transaksi->metode_pembayaran === 'MIDTRANS') {
            $synced = $midtransService->syncStatusFromMidtransApi($transaksi->order_id);
            if ($synced) {
                $transaksi = $synced;
            }
        }

        // Jika token Snap belum ada atau diminta fresh pada transaksi Midtrans belum verified, buat token
        if ($transaksi && $transaksi->payment_status !== \App\Models\Transaksi::STATUS_VERIFIED && $transaksi->metode_pembayaran === 'MIDTRANS') {
            $needFresh = $request->boolean('fresh') || empty($transaksi->snap_token);
            try {
                $midtransService->createSnapToken($transaksi, $needFresh);
                $transaksi->refresh();
            } catch (\Throwable $e) {}
        }

        $riwayatTransaksi = $prospek->transaksis()
            ->with(['bankAccount', 'paymentMethod', 'latestReceiptEmailLog', 'verifier'])
            ->where(function ($q) {
                $q->whereNull('rejection_reason')
                  ->orWhere('rejection_reason', 'not like', 'Otomatis ditutup karena komponen biaya%');
            })
            ->orderBy('created_at', 'desc')
            ->get();

        $activeUktOptions = MidtransService::getActiveUktCatalogOptions($prospek);
        $initialUktPeriod = null;
        if ($transaksi && $transaksi->payment_status === \App\Models\Transaksi::STATUS_PENDING) {
            $initialUktPeriod = MidtransService::extractUktPeriodFromDetail($prospek, (string) $transaksi->detail_pembayaran);
        }
        $catalog = MidtransService::getBiayaCatalog($prospek, $initialUktPeriod);
        if (!$initialUktPeriod) {
            $initialUktPeriod = $catalog['ukt']['period'] ?? (array_key_first($activeUktOptions) ?: null);
        }
        $paidItems = MidtransService::resolvePaidItems($prospek);
        $paymentGate = MidtransService::getSequentialGateState($prospek, $initialUktPeriod);
        $dppSummary = VoucherDiscountService::getDppSummary($prospek);
        $appliedVoucher = VoucherDiscountService::formatUsageForDisplay($dppSummary['active_usage'] ?? null);

        if ($transaksi && $transaksi->payment_status === \App\Models\Transaksi::STATUS_PENDING) {
            $initialItems = MidtransService::resolveInitialItems($transaksi);
        } else {
            $initialItems = [
                'pendaftaran'  => false,
                'perlengkapan' => false,
                'dpp'          => false,
                'uang_gedung'  => false,
                'ukt'          => false,
            ];
        }

        // Pastikan item yang sudah pernah lunas atau masih terkunci tidak tercentang di initialItems
        foreach (['pendaftaran', 'perlengkapan', 'dpp', 'uang_gedung', 'ukt'] as $itemKey) {
            if (!empty($paidItems[$itemKey]) || empty($paymentGate['unlocked'][$itemKey])) {
                $initialItems[$itemKey] = false;
            }
        }

        // Hitung total awal dari item yang masih dicentang dan belum lunas sesuai harga prodi
        $initialTotal = 0;
        foreach (['pendaftaran', 'perlengkapan', 'dpp', 'uang_gedung', 'ukt'] as $itemKey) {
            $price = (int) ($catalog[$itemKey]['price'] ?? 0);
            if (!empty($initialItems[$itemKey]) && empty($paidItems[$itemKey]) && !empty($paymentGate['unlocked'][$itemKey]) && $price > 0) {
                $initialTotal += $price;
            }
        }

        return view('pmb.portal.pembayaran', compact(
            'user',
            'prospek',
            'catalog',
            'activeUktOptions',
            'initialUktPeriod',
            'paymentGate',
            'dppSummary',
            'appliedVoucher',
            'transaksi',
            'riwayatTransaksi',
            'initialItems',
            'initialTotal',
            'paidItems',
            'categoriesStatus',
            'totalTagihan',
            'sisaPelunasan',
            'bankAccounts',
            'paymentMethods',
            'offlinePaymentMethods',
            'isOnlineMethodActive'
        ));
    }

    /**
     * Camaba mengajukan pembayaran offline / transfer manual disertai bukti pembayaran (private disk).
     */
    public function submitOfflinePayment(Request $request): RedirectResponse
    {
        $user = Auth::user();
        $prospek = $this->getCamabaProspek();
        if (!$prospek) {
            return redirect()->route('pmb.akun.bayar')->with('error', 'Data pendaftaran tidak ditemukan.');
        }

        if (empty($prospek->prodi_id) || ($prospek->status_formulir ?? '') !== 'Sudah Isi') {
            return redirect()->route('pmb.akun.profil')->with('warning', 'Lengkapi formulir pendaftaran dan Program Studi terlebih dahulu.');
        }

        $validated = $request->validate([
            'payment_method_code' => 'required|string|exists:payment_methods,code',
            'bank_account_id'     => 'nullable|exists:bank_accounts,id',
            'items'               => 'required|array|min:1',
            'items.*'             => 'string|in:pendaftaran,perlengkapan,dpp,uang_gedung,ukt',
            'ukt_period'          => 'nullable|string|max:40',
            'catatan_pembayar'    => 'nullable|string|max:500',
        ]);

        $method = PaymentMethod::where('code', $validated['payment_method_code'])
            ->whereIn('category', ['manual', 'offline'])
            ->first();

        if (!$method || !$method->is_active) {
            return redirect()->back()->withInput()->with('error', 'Metode pembayaran yang dipilih tidak aktif atau tidak tersedia.');
        }

        $requiresProof = (bool) $method->requires_proof || $method->code === PaymentMethod::CODE_BANK_TRANSFER;
        if ($requiresProof) {
            $request->validate([
                'bukti_pembayaran' => 'required|file|mimes:jpg,jpeg,png,pdf|max:5120',
            ]);
        }

        $bankAccount = null;
        if ($method->code === PaymentMethod::CODE_BANK_TRANSFER) {
            if (empty($validated['bank_account_id'])) {
                return redirect()->back()->withInput()->withErrors(['bank_account_id' => 'Pilih rekening bank tujuan transfer.']);
            }
            $bankAccount = BankAccount::active()->find($validated['bank_account_id']);
            if (!$bankAccount) {
                return redirect()->back()->withInput()->withErrors(['bank_account_id' => 'Rekening bank tujuan tidak aktif atau tidak ditemukan.']);
            }
        }

        $uktPeriod = $validated['ukt_period'] ?? null;
        $gate = MidtransService::getSequentialGateState($prospek, $uktPeriod);
        $paidItems = $gate['paid'] ?? [];
        $waitingItems = $gate['waiting_verification'] ?? [];
        $unlocked = $gate['unlocked'] ?? [];
        $selectedItems = array_values(array_unique($validated['items']));

        foreach ($selectedItems as $key) {
            if (!empty($paidItems[$key])) {
                return redirect()->back()->with('error', 'Salah satu komponen yang dipilih sudah lunas.');
            }
            if (!empty($waitingItems[$key])) {
                return redirect()->back()->with('error', 'Salah satu komponen yang dipilih sedang menunggu verifikasi dan tidak dapat diajukan ulang.');
            }
            if (empty($unlocked[$key])) {
                return redirect()->back()->with('error', 'Pembayaran harus mengikuti urutan komponen biaya yang tersedia.');
            }
        }

        $calculated = MidtransService::calculateItems($selectedItems, $prospek, $uktPeriod);
        if (($calculated['total'] ?? 0) <= 0 || empty($calculated['item_keys'])) {
            return redirect()->back()->with('error', 'Nominal pembayaran harus lebih besar dari Rp 0.');
        }

        $proofPath = null;
        $proofName = null;
        $proofUploadedAt = null;
        if ($requiresProof && $request->hasFile('bukti_pembayaran')) {
            $file = $request->file('bukti_pembayaran');
            $proofPath = $file->store('offline-proofs/' . $prospek->id, 'local');
            $proofName = $file->getClientOriginalName();
            $proofUploadedAt = now();
        }

        $dbMetode = $method->code === PaymentMethod::CODE_OFFLINE_CASH ? 'OFFLINE' : 'TRANSFER_MANUAL';
        $activeTa = TahunAkademik::getAktif();

        $transaksi = DB::transaction(function () use ($prospek, $user, $method, $bankAccount, $calculated, $proofPath, $proofName, $proofUploadedAt, $requiresProof, $validated, $dbMetode, $activeTa) {
            $orderId = 'PMB-OFF-' . $prospek->id . '-' . now()->format('YmdHis') . '-' . strtoupper(Str::random(4));
            $detail = trim((string) ($calculated['summary'] ?? '')) ?: 'Pembayaran PMB Offline';

            $trx = Transaksi::create([
                'order_id'                    => $orderId,
                'prospek_id'                  => $prospek->id,
                'user_id'                     => $user->id,
                'kategori'                    => Transaksi::KATEGORI_PENDAFTARAN,
                'jenis'                       => 'Beli Formulir',
                'nominal'                     => $calculated['total'],
                'detail_pembayaran'           => $detail,
                'selected_items'              => $calculated['item_keys'],
                'tanggal'                     => now(),
                'academic_year_id'            => $prospek->academic_year_id ?: $activeTa?->id,
                'metode_pembayaran'           => $dbMetode,
                'payment_channel'             => $method->category,
                'payment_method_id'           => $method->id,
                'bank_account_id'             => $bankAccount?->id,
                'snapshot_method_name'        => $method->name,
                'snapshot_bank_name'          => $bankAccount?->bank_name,
                'snapshot_account_number'     => $bankAccount?->account_number,
                'snapshot_account_name'       => $bankAccount?->account_name,
                'snapshot_institution_name'   => $bankAccount?->institution_name ?: $method->institution_name,
                'payment_proof_path'          => $proofPath,
                'payment_proof_original_name' => $proofName,
                'payment_proof_uploaded_at'   => $proofUploadedAt,
                'submitted_at'                => now(),
                'catatan_pembayar'            => $validated['catatan_pembayar'] ?? null,
                'payment_status'              => Transaksi::STATUS_WAITING_VERIFICATION,
                'notes'                       => $validated['catatan_pembayar'] ?? ('Pengajuan pembayaran ' . $method->name),
            ]);

            $trx->recordStatusChange(
                $user,
                null,
                Transaksi::STATUS_WAITING_VERIFICATION,
                $requiresProof
                    ? 'Calon mahasiswa mengunggah bukti transfer rekening (' . $method->name . ')'
                    : 'Calon mahasiswa mengajukan verifikasi pembayaran offline (' . $method->name . ')'
            );

            MidtransService::reconcileSupersededPendingForProspek($prospek, $trx->id);

            ProspekTimeline::create([
                'prospek_id'   => $prospek->id,
                'user_id'      => $user->id,
                'title'        => $requiresProof ? 'Bukti Transfer Rekening Diunggah' : 'Pengajuan Pembayaran Offline',
                'notes'        => "Order ID {$trx->order_id} ({$method->name}) sebesar Rp " . number_format((float) $trx->nominal, 0, ',', '.') . " menunggu verifikasi CS/HM.",
                'status_after' => $prospek->status,
                'time'         => now(),
            ]);

            return $trx;
        });

        $msg = $requiresProof
            ? "Bukti transfer untuk Order ID {$transaksi->order_id} berhasil dikirim dan menunggu review CS/HM."
            : "Pengajuan pembayaran untuk Order ID {$transaksi->order_id} berhasil dikirim dan sedang menunggu verifikasi CS/HM.";

        return redirect()->route('pmb.akun.bayar')->with('success', $msg);
    }

    /**
     * Upload / re-upload bukti transfer rekening untuk transaksi transfer manual yang belum terverifikasi.
     */
    public function uploadOfflineProof(Request $request, Transaksi $transaksi): RedirectResponse
    {
        $user = Auth::user();
        $prospek = $this->getCamabaProspek();
        abort_if(!$prospek || (int) $transaksi->prospek_id !== (int) $prospek->id, 403);

        if ($transaksi->payment_status === Transaksi::STATUS_VERIFIED) {
            return redirect()->back()->with('error', 'Transaksi sudah terverifikasi dan tidak dapat diubah.');
        }

        if (strtoupper((string) $transaksi->metode_pembayaran) === 'OFFLINE') {
            return redirect()->back()->with('error', 'Pembayaran offline kasir tidak memerlukan unggah bukti pembayaran.');
        }

        $validated = $request->validate([
            'bukti_pembayaran' => 'required|file|mimes:jpg,jpeg,png,pdf|max:5120',
            'bank_account_id'  => 'nullable|exists:bank_accounts,id',
            'catatan_pembayar' => 'nullable|string|max:500',
        ]);

        $bankAccount = null;
        if (!empty($validated['bank_account_id'])) {
            $bankAccount = BankAccount::active()->find($validated['bank_account_id']);
            if (!$bankAccount) {
                return redirect()->back()->withErrors(['bank_account_id' => 'Rekening bank tujuan tidak aktif.']);
            }
        }

        $file = $request->file('bukti_pembayaran');
        $newPath = $file->store('offline-proofs/' . $prospek->id, 'local');

        if ($transaksi->payment_proof_path && Storage::disk('local')->exists($transaksi->payment_proof_path)) {
            Storage::disk('local')->delete($transaksi->payment_proof_path);
        }

        DB::transaction(function () use ($transaksi, $user, $newPath, $file, $bankAccount, $validated) {
            $oldStatus = $transaksi->payment_status;
            $updates = [
                'payment_proof_path'          => $newPath,
                'payment_proof_original_name' => $file->getClientOriginalName(),
                'payment_proof_uploaded_at'   => now(),
                'submitted_at'                => now(),
                'payment_status'              => Transaksi::STATUS_WAITING_VERIFICATION,
                'catatan_pembayar'            => $validated['catatan_pembayar'] ?? $transaksi->catatan_pembayar,
            ];
            if ($bankAccount) {
                $updates['bank_account_id'] = $bankAccount->id;
                $updates['snapshot_bank_name'] = $bankAccount->bank_name;
                $updates['snapshot_account_number'] = $bankAccount->account_number;
                $updates['snapshot_account_name'] = $bankAccount->account_name;
                $updates['snapshot_institution_name'] = $bankAccount->institution_name;
            }
            $transaksi->update($updates);
            $transaksi->recordStatusChange($user, $oldStatus, Transaksi::STATUS_WAITING_VERIFICATION, 'Bukti transfer rekening diunggah ulang oleh Camaba.');
        });

        return redirect()->route('pmb.akun.bayar')->with('success', "Bukti transfer untuk {$transaksi->order_id} berhasil diunggah dan menunggu review CS/HM.");
    }

    /**
     * Validasi dan terapkan kode voucher diskon DPP dari halaman pembayaran CAMABA.
     */
    public function applyVoucher(Request $request): JsonResponse
    {
        $prospek = $this->getCamabaProspek();
        if (!$prospek) {
            return response()->json([
                'success' => false,
                'message' => 'Data pendaftaran tidak ditemukan.',
            ], 404);
        }

        $prospek->load('prodi');
        if (empty($prospek->prodi_id) || ($prospek->status_formulir ?? '') !== 'Sudah Isi') {
            return response()->json([
                'success' => false,
                'message' => 'Silakan lengkapi formulir pendaftaran dan pilih Program Studi terlebih dahulu.',
            ], 422);
        }

        $validated = $request->validate([
            'code'       => 'required|string|max:50',
            'items'      => 'nullable|array',
            'ukt_period' => 'nullable|string',
        ], [
            'code.required' => 'Harap masukkan kode voucher terlebih dahulu.',
        ]);

        try {
            $selectedItems = $request->input('items');
            $uktPeriod = $request->input('ukt_period');
            $usage = VoucherDiscountService::applyVoucher($prospek, $validated['code'], $selectedItems, $uktPeriod);
            $prospek->load(['prodi', 'transaksis']);
            $dppSummary = VoucherDiscountService::getDppSummary($prospek, $uktPeriod);
            $formattedVoucher = VoucherDiscountService::formatUsageForDisplay($usage);
            $discountFormatted = 'Rp ' . number_format($usage->discount_amount, 0, ',', '.');

            return response()->json([
                'success'            => true,
                'message'            => "Voucher '{$usage->voucher_code}' berhasil diterapkan! Potongan {$discountFormatted}.",
                'voucher'            => $formattedVoucher,
                'discount_amount'    => (int) $usage->discount_amount,
                'discount_formatted' => $discountFormatted,
                'dpp_summary' => [
                    'base_price'                => (int) $dppSummary['base_price'],
                    'eligible_total'            => (int) ($dppSummary['eligible_total'] ?? 0),
                    'paid_partial'              => (int) $dppSummary['paid_partial'],
                    'remaining_before_discount' => (int) $dppSummary['remaining_before_discount'],
                    'discount_amount'           => (int) $dppSummary['discount_amount'],
                    'remaining_payable'         => (int) $dppSummary['remaining_payable'],
                    'is_paid'                   => (bool) $dppSummary['is_paid'],
                ],
            ]);
        } catch (\InvalidArgumentException $e) {
            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
            ], 422);
        }
    }

    /**
     * Batalkan voucher yang baru diterapkan (belum dibayar) pada tagihan DPP CAMABA.
     */
    public function removeVoucher(Request $request): JsonResponse
    {
        $prospek = $this->getCamabaProspek();
        if (!$prospek) {
            return response()->json([
                'success' => false,
                'message' => 'Data pendaftaran tidak ditemukan.',
            ], 404);
        }

        $prospek->load(['prodi', 'transaksis']);

        try {
            VoucherDiscountService::removeVoucher($prospek);
            $dppSummary = VoucherDiscountService::getDppSummary($prospek->fresh(['prodi', 'transaksis']));

            return response()->json([
                'success'     => true,
                'message'     => 'Voucher diskon DPP telah dibatalkan dari tagihan Anda.',
                'voucher'     => null,
                'dpp_summary' => [
                    'base_price'                => (int) $dppSummary['base_price'],
                    'paid_partial'              => (int) $dppSummary['paid_partial'],
                    'remaining_before_discount' => (int) $dppSummary['remaining_before_discount'],
                    'discount_amount'           => (int) $dppSummary['discount_amount'],
                    'remaining_payable'         => (int) $dppSummary['remaining_payable'],
                    'is_paid'                   => (bool) $dppSummary['is_paid'],
                ],
            ]);
        } catch (\InvalidArgumentException $e) {
            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
            ], 422);
        }
    }

    /**
     * Halaman Bantuan dan Kontak PMB UCIC.
     */
    public function bantuan(): View
    {
        return view('pmb.portal.bantuan');
    }

    /**
     * 7 Dokumen Persyaratan Resmi PMB UCIC.
     */
    public const DOKUMEN_PERSYARATAN = [
        'pas_foto' => [
            'id'               => 'pas_foto',
            'title'            => 'Pas Foto Formal',
            'subtitle'         => 'Background merah, baju bebas sopan',
            'icon'             => 'user',
            'mimes'            => 'jpg,jpeg,png',
            'mimes_label'      => 'JPG atau PNG',
            'max_size_kb'      => 2048,
            'max_label'        => '2MB',
            'button_text'      => 'Pilih Pas Foto',
            'requirements'     => [
                'Format: JPG atau PNG',
                'Ukuran maksimal: 2MB',
                'Background merah',
                'Format nama: Foto_Nama',
            ],
            'file_name_prefix' => 'Foto',
        ],
        'ktp' => [
            'id'               => 'ktp',
            'title'            => 'Kartu Tanda Penduduk (KTP)',
            'subtitle'         => 'KTP elektronik yang masih berlaku',
            'icon'             => 'id-card',
            'mimes'            => 'jpg,jpeg,png,pdf',
            'mimes_label'      => 'JPG, JPEG, atau PDF',
            'max_size_kb'      => 2048,
            'max_label'        => '2MB',
            'button_text'      => 'Pilih File KTP',
            'requirements'     => [
                'Format: JPG, JPEG, atau PDF',
                'Ukuran maksimal: 2MB',
                'Scan dengan jelas',
                'Format nama: KTP_Nama',
            ],
            'file_name_prefix' => 'KTP',
        ],
        'kk' => [
            'id'               => 'kk',
            'title'            => 'Kartu Keluarga (KK)',
            'subtitle'         => 'Kartu keluarga terbaru',
            'icon'             => 'users',
            'mimes'            => 'jpg,jpeg,png,pdf',
            'mimes_label'      => 'JPG, JPEG, atau PDF',
            'max_size_kb'      => 2048,
            'max_label'        => '2MB',
            'button_text'      => 'Pilih File KK',
            'requirements'     => [
                'Format: JPG, JPEG, atau PDF',
                'Ukuran maksimal: 2MB',
                'Scan dengan jelas',
                'Format nama: KK_Nama',
            ],
            'file_name_prefix' => 'KK',
        ],
        'akta' => [
            'id'               => 'akta',
            'title'            => 'Akta Kelahiran',
            'subtitle'         => 'Akta kelahiran asli',
            'icon'             => 'document',
            'mimes'            => 'jpg,jpeg,png,pdf',
            'mimes_label'      => 'JPG, JPEG, atau PDF',
            'max_size_kb'      => 2048,
            'max_label'        => '2MB',
            'button_text'      => 'Pilih File Akta',
            'requirements'     => [
                'Format: JPG, JPEG, atau PDF',
                'Ukuran maksimal: 2MB',
                'Scan dengan jelas',
                'Format nama: Akta_Nama',
            ],
            'file_name_prefix' => 'Akta',
        ],
        'ijazah' => [
            'id'               => 'ijazah',
            'title'            => 'Ijazah / Surat Keterangan Lulus (SKL)',
            'subtitle'         => 'Ijazah SMA/SMK/MA atau SKL bagi lulusan baru',
            'icon'             => 'academic',
            'mimes'            => 'jpg,jpeg,png,pdf',
            'mimes_label'      => 'JPG, JPEG, atau PDF',
            'max_size_kb'      => 2048,
            'max_label'        => '2MB',
            'button_text'      => 'Pilih File Ijazah/SKL',
            'requirements'     => [
                'Format: JPG, JPEG, atau PDF',
                'Ukuran maksimal: 2MB',
                'Scan halaman depan & nilai/belakang',
                'Jika dokumen lebih dari 2 lembar, wajib jadikan 1 file PDF',
                'Format nama: Ijazah_Nama',
            ],
            'file_name_prefix' => 'Ijazah',
        ],
        'transkrip' => [
            'id'               => 'transkrip',
            'title'            => 'Transkrip Nilai / Rapor',
            'subtitle'         => 'Transkrip nilai rapor semester 1 - 5 atau nilai ujian sekolah',
            'icon'             => 'clipboard-list',
            'mimes'            => 'jpg,jpeg,png,pdf',
            'mimes_label'      => 'PDF (Disarankan) / JPG / JPEG',
            'max_size_kb'      => 2048,
            'max_label'        => '2MB',
            'button_text'      => 'Pilih File Transkrip',
            'requirements'     => [
                'Format: PDF (Disarankan), JPG, atau JPEG',
                'Ukuran maksimal: 2MB',
                'Rapor semester 1 - 5 (wajib digabung jadi 1 file PDF jika > 2 lembar)',
                'Scan dengan jelas dan terbaca',
                'Format nama: Transkrip_Nama',
            ],
            'file_name_prefix' => 'Transkrip',
        ],
        'surat_pernyataan' => [
            'id'               => 'surat_pernyataan',
            'title'            => 'Surat Pernyataan',
            'subtitle'         => 'Surat pernyataan orang tua/wali mahasiswa bermaterai Rp 10.000',
            'icon'             => 'document',
            'mimes'            => 'jpg,jpeg,png,pdf',
            'mimes_label'      => 'JPG, JPEG, atau PDF',
            'max_size_kb'      => 2048,
            'max_label'        => '2MB',
            'has_template'     => true,
            'button_text'      => 'Pilih File Surat Pernyataan',
            'requirements'     => [
                'Format: JPG, JPEG, atau PDF',
                'Ukuran maksimal: 2MB',
                'Ditandatangani orang tua/wali di atas materai Rp10.000',
                'Gunakan template resmi yang telah disediakan',
                'Format nama: SuratPernyataan_Nama',
            ],
            'file_name_prefix' => 'SuratPernyataan',
        ],
        'prestasi' => [
            'id'               => 'prestasi',
            'title'            => 'Bukti Prestasi (Opsional)',
            'subtitle'         => 'Sertifikat kejuaraan atau piagam penghargaan akademik / non-akademik',
            'icon'             => 'trophy',
            'mimes'            => 'jpg,jpeg,png,pdf',
            'mimes_label'      => 'JPG, JPEG, PNG, atau PDF',
            'max_size_kb'      => 2048,
            'max_label'        => '2MB',
            'is_optional'      => true,
            'button_text'      => 'Pilih Bukti Prestasi',
            'requirements'     => [
                'Format: JPG, JPEG, PNG, atau PDF',
                'Ukuran maksimal: 2MB',
                'Sertifikat atau piagam kejuaraan',
                'Jika sertifikat lebih dari 2 lembar, wajib jadikan 1 file PDF',
                'Format nama: Prestasi_Nama',
            ],
            'file_name_prefix' => 'Prestasi',
        ],
    ];

    /**
     * Halaman Upload Dokumen Persyaratan CAMABA.
     */
    public function uploadDokumen(Request $request): View
    {
        $user = Auth::user();
        $prospek = $this->getCamabaProspek();

        $dokumenList = self::DOKUMEN_PERSYARATAN;
        $berkasData = is_array($prospek?->berkas_data) ? $prospek->berkas_data : [];

        // Kompatibilitas data legacy: surat_keterangan -> surat_pernyataan
        if (!isset($berkasData['surat_pernyataan']) && isset($berkasData['surat_keterangan'])) {
            $berkasData['surat_pernyataan'] = $berkasData['surat_keterangan'];
        }

        // Hitung progres kelengkapan dokumen wajib (dokumen wajib menentukan 100%)
        $mandatoryDocs = array_filter($dokumenList, fn($d) => empty($d['is_optional']));
        $totalDokumen = count($mandatoryDocs);
        $uploadedCount = 0;
        foreach ($mandatoryDocs as $key => $doc) {
            if (!empty($berkasData[$key]['file_path'])) {
                $uploadedCount++;
            }
        }

        $progressPercentage = $totalDokumen > 0 ? (int) min(100, round(($uploadedCount / $totalDokumen) * 100)) : 0;

        return view('pmb.portal.upload-dokumen', compact(
            'user',
            'prospek',
            'dokumenList',
            'berkasData',
            'totalDokumen',
            'uploadedCount',
            'progressPercentage'
        ));
    }

    /**
     * Simpan file dokumen persyaratan yang diunggah oleh CAMABA.
     */
    public function storeDokumen(Request $request): RedirectResponse
    {
        $user = Auth::user();
        $prospek = $this->getCamabaProspek();

        if (!$prospek) {
            return redirect()->route('pmb.akun.dashboard')
                ->with('error', 'Data calon mahasiswa Anda belum terhubung. Silakan hubungi admin PMB.');
        }

        $rawType = (string) $request->input('dokumen_type');
        if ($rawType === 'surat_keterangan') {
            $request->merge(['dokumen_type' => 'surat_pernyataan']);
        }

        $allowedKeys = array_unique(array_merge(array_keys(self::DOKUMEN_PERSYARATAN), ['surat_keterangan']));

        $validated = $request->validate([
            'dokumen_type' => ['required', 'string', 'in:' . implode(',', $allowedKeys)],
            'dokumen_file' => [
                'required',
                'file',
                $request->input('dokumen_type') === 'pas_foto' ? 'mimes:jpg,jpeg,png' : 'mimes:jpg,jpeg,png,pdf',
                'max:2048', // 2MB
            ],
        ], [
            'dokumen_type.required' => 'Jenis dokumen wajib dipilih.',
            'dokumen_type.in'       => 'Jenis dokumen tidak valid.',
            'dokumen_file.required' => 'File dokumen wajib dipilih.',
            'dokumen_file.file'     => 'File yang diunggah tidak valid.',
            'dokumen_file.mimes'    => $request->input('dokumen_type') === 'pas_foto'
                ? 'Format file Pas Foto harus berupa JPG atau PNG.'
                : 'Format file dokumen harus berupa JPG, JPEG, PNG, atau PDF.',
            'dokumen_file.max'      => 'Ukuran file dokumen maksimal 2MB.',
        ]);

        $type = $validated['dokumen_type'] === 'surat_keterangan' ? 'surat_pernyataan' : $validated['dokumen_type'];
        $docDef = self::DOKUMEN_PERSYARATAN[$type];

        $existingDoc = \App\Models\PmbDokumenPendaftar::where('prospek_id', $prospek->id)
            ->where('jenis_dokumen', $type)
            ->first();
        if ($existingDoc && $existingDoc->status === \App\Models\PmbDokumenPendaftar::STATUS_DITERIMA) {
            return redirect()->route('pmb.akun.upload-dokumen')
                ->with('error', "Dokumen {$docDef['title']} sudah berstatus Diterima dan tidak dapat diganti.");
        }

        $file = $request->file('dokumen_file');

        $currentBerkas = is_array($prospek->berkas_data) ? $prospek->berkas_data : [];

        // Hapus file fisik lama jika sebelumnya sudah ada
        if (!empty($currentBerkas[$type]['file_path']) && Storage::disk('local')->exists($currentBerkas[$type]['file_path'])) {
            Storage::disk('local')->delete($currentBerkas[$type]['file_path']);
        }

        // Generate nama file aman dan simpan di disk local terproteksi
        $extension = $file->getClientOriginalExtension() ?: ($type === 'pas_foto' ? 'jpg' : 'pdf');
        $prospekNameClean = preg_replace('/[^a-zA-Z0-9]/', '_', $prospek->name ?: 'Camaba');
        $safeFileName = "{$docDef['file_name_prefix']}_{$prospekNameClean}_{$prospek->id}_" . time() . '.' . $extension;

        $path = $file->storeAs("dokumen_pmb/{$prospek->id}", $safeFileName, 'local');

        $currentBerkas[$type] = [
            'file_path'     => $path,
            'file_name'     => $safeFileName,
            'original_name' => $file->getClientOriginalName(),
            'file_size'     => $file->getSize(),
            'mime_type'     => $file->getMimeType(),
            'uploaded_at'   => now()->format('Y-m-d H:i:s'),
            'status'        => 'Sudah Upload',
            'catatan'       => null,
        ];

        // Hitung total dokumen wajib terunggah & perbarui status_berkas pendaftar
        $mandatoryDocs = array_filter(self::DOKUMEN_PERSYARATAN, fn($d) => empty($d['is_optional']));
        $totalMandatory = count($mandatoryDocs);
        $uploadedMandatoryCount = 0;
        foreach ($mandatoryDocs as $key => $d) {
            if (!empty($currentBerkas[$key]['file_path'])) {
                $uploadedMandatoryCount++;
            }
        }

        $totalUploadedAll = 0;
        foreach (self::DOKUMEN_PERSYARATAN as $key => $d) {
            if (!empty($currentBerkas[$key]['file_path'])) {
                $totalUploadedAll++;
            }
        }

        $uploadedCount = $uploadedMandatoryCount;
        $totalDokumen = $totalMandatory;

        if ($uploadedMandatoryCount >= $totalMandatory) {
            $prospek->status_berkas = 'Sudah Upload';
        } elseif ($totalUploadedAll > 0) {
            $prospek->status_berkas = 'Pending';
        } else {
            $prospek->status_berkas = 'Belum Upload';
        }

        $prospek->berkas_data = $currentBerkas;

        // Otomatis perbarui status prospek menjadi BERKAS jika dokumen diunggah dan belum LUNAS
        if ($prospek->status !== 'LUNAS' && $uploadedCount > 0) {
            $oldStatus = $prospek->status;
            if ($oldStatus !== 'BERKAS') {
                $prospek->status = 'BERKAS';
                $prospek->stage_number = 6;

                ProspekTimeline::create([
                    'prospek_id'    => $prospek->id,
                    'user_id'       => $user->id,
                    'title'         => 'Kelengkapan Dokumen Diunggah',
                    'notes'         => "Calon mahasiswa mengunggah dokumen persyaratan PMB ({$docDef['title']}). Status prospek otomatis diperbarui menjadi BERKAS.",
                    'status_before' => $oldStatus,
                    'status_after'  => 'BERKAS',
                    'time'          => now(),
                ]);
            }
        }

        $prospek->save();

        // Sinkronisasi ke tabel relasional pmb_dokumen_pendaftars & log dokumen
        $dokumenRecord = \App\Models\PmbDokumenPendaftar::updateOrCreate(
            ['prospek_id' => $prospek->id, 'jenis_dokumen' => $type],
            [
                'original_name'  => $file->getClientOriginalName(),
                'stored_name'    => $safeFileName,
                'file_path'      => $path,
                'disk'           => 'local',
                'mime_type'      => $file->getMimeType(),
                'file_size'      => (int) $file->getSize(),
                'status'         => \App\Models\PmbDokumenPendaftar::STATUS_MENUNGGU_VERIFIKASI,
                'rejection_note' => null,
                'uploaded_by'    => $user->id,
                'verified_by'    => null,
                'uploaded_at'    => now(),
                'verified_at'    => null,
            ]
        );
        \App\Models\PmbDokumenLog::create([
            'prospek_id'    => $prospek->id,
            'dokumen_id'    => $dokumenRecord->id,
            'jenis_dokumen' => $type,
            'action'        => $existingDoc ? \App\Models\PmbDokumenLog::ACTION_REPLACE : \App\Models\PmbDokumenLog::ACTION_UPLOAD,
            'actor_id'      => $user->id,
            'actor_role'    => $user->role,
            'old_file_name' => $existingDoc?->original_name,
            'new_file_name' => $dokumenRecord->original_name,
            'old_status'    => $existingDoc?->status ?? \App\Models\PmbDokumenPendaftar::STATUS_BELUM_UPLOAD,
            'new_status'    => \App\Models\PmbDokumenPendaftar::STATUS_MENUNGGU_VERIFIKASI,
            'note'          => "Diunggah melalui Portal CAMABA oleh {$user->name}.",
            'created_at'    => now(),
        ]);

        // Rekam jejak di timeline pendaftar
        ProspekTimeline::create([
            'prospek_id' => $prospek->id,
            'user_id'    => $user->id,
            'title'      => "Upload Dokumen: {$docDef['title']}",
            'notes'      => "Calon mahasiswa berhasil mengunggah berkas {$docDef['title']} ({$file->getClientOriginalName()}). Progres: {$uploadedCount}/{$totalDokumen} dokumen.",
            'action'     => 'upload_berkas',
        ]);

        return redirect()->route('pmb.akun.upload-dokumen')
            ->with('success', "Dokumen {$docDef['title']} berhasil diunggah!");
    }

    /**
     * Simpan banyak file dokumen persyaratan sekaligus (Batch / Bulk Upload) oleh CAMABA.
     */
    public function storeDokumenBatch(Request $request): RedirectResponse
    {
        $user = Auth::user();
        $prospek = $this->getCamabaProspek();

        if (!$prospek) {
            return redirect()->route('pmb.akun.dashboard')
                ->with('error', 'Data calon mahasiswa Anda belum terhubung. Silakan hubungi admin PMB.');
        }

        $files = $request->file('dokumen_files');
        if (!is_array($files) || empty(array_filter($files))) {
            return redirect()->route('pmb.akun.upload-dokumen')
                ->with('error', 'Tidak ada file dokumen yang dipilih untuk diunggah.');
        }

        $allowedKeys = array_unique(array_merge(array_keys(self::DOKUMEN_PERSYARATAN), ['surat_keterangan']));
        $validationRules = [];
        $validationMessages = [];

        foreach ($files as $type => $file) {
            if (!$file) {
                continue;
            }
            if (!in_array($type, $allowedKeys, true)) {
                return redirect()->route('pmb.akun.upload-dokumen')
                    ->with('error', "Jenis dokumen '{$type}' tidak valid.");
            }

            $isPasFoto = ($type === 'pas_foto');
            $validationRules["dokumen_files.{$type}"] = [
                'file',
                $isPasFoto ? 'mimes:jpg,jpeg,png' : 'mimes:jpg,jpeg,png,pdf',
                'max:2048', // 2MB
            ];
            $docTitle = self::DOKUMEN_PERSYARATAN[$type]['title'] ?? $type;
            $validationMessages["dokumen_files.{$type}.mimes"] = $isPasFoto
                ? "Format file {$docTitle} harus berupa JPG atau PNG."
                : "Format file {$docTitle} harus berupa JPG, JPEG, PNG, atau PDF.";
            $validationMessages["dokumen_files.{$type}.max"] = "Ukuran file {$docTitle} maksimal 2MB.";
        }

        if (!empty($validationRules)) {
            $request->validate($validationRules, $validationMessages);
        }

        $currentBerkas = is_array($prospek->berkas_data) ? $prospek->berkas_data : [];
        $uploadedTitles = [];

        foreach ($files as $rawType => $file) {
            if (!$file) {
                continue;
            }
            $type = ($rawType === 'surat_keterangan') ? 'surat_pernyataan' : $rawType;
            $docDef = self::DOKUMEN_PERSYARATAN[$type] ?? null;
            if (!$docDef) {
                continue;
            }

            // Hapus file lama jika ada
            if (!empty($currentBerkas[$type]['file_path']) && Storage::disk('local')->exists($currentBerkas[$type]['file_path'])) {
                Storage::disk('local')->delete($currentBerkas[$type]['file_path']);
            }

            $extension = $file->getClientOriginalExtension() ?: ($type === 'pas_foto' ? 'jpg' : 'pdf');
            $prospekNameClean = preg_replace('/[^a-zA-Z0-9]/', '_', $prospek->name ?: 'Camaba');
            $safeFileName = "{$docDef['file_name_prefix']}_{$prospekNameClean}_{$prospek->id}_" . time() . '_' . bin2hex(random_bytes(4)) . '.' . $extension;

            $path = $file->storeAs("dokumen_pmb/{$prospek->id}", $safeFileName, 'local');

            $currentBerkas[$type] = [
                'file_path'     => $path,
                'file_name'     => $safeFileName,
                'original_name' => $file->getClientOriginalName(),
                'file_size'     => $file->getSize(),
                'mime_type'     => $file->getMimeType(),
                'uploaded_at'   => now()->format('Y-m-d H:i:s'),
                'status'        => 'Sudah Upload',
                'catatan'       => null,
            ];

            $uploadedTitles[] = $docDef['title'];
        }

        if (empty($uploadedTitles)) {
            return redirect()->route('pmb.akun.upload-dokumen')
                ->with('error', 'Tidak ada file dokumen valid yang berhasil diunggah.');
        }

        // Hitung total dokumen wajib terunggah & perbarui status_berkas pendaftar
        $mandatoryDocs = array_filter(self::DOKUMEN_PERSYARATAN, fn($d) => empty($d['is_optional']));
        $totalMandatory = count($mandatoryDocs);
        $uploadedMandatoryCount = 0;
        foreach ($mandatoryDocs as $key => $d) {
            if (!empty($currentBerkas[$key]['file_path'])) {
                $uploadedMandatoryCount++;
            }
        }

        $totalUploadedAll = 0;
        foreach (self::DOKUMEN_PERSYARATAN as $key => $d) {
            if (!empty($currentBerkas[$key]['file_path'])) {
                $totalUploadedAll++;
            }
        }

        $uploadedCount = $uploadedMandatoryCount;
        $totalDokumen = $totalMandatory;

        if ($uploadedMandatoryCount >= $totalMandatory) {
            $prospek->status_berkas = 'Sudah Upload';
        } elseif ($totalUploadedAll > 0) {
            $prospek->status_berkas = 'Pending';
        } else {
            $prospek->status_berkas = 'Belum Upload';
        }

        $prospek->berkas_data = $currentBerkas;

        // Otomatis perbarui status prospek menjadi BERKAS jika dokumen diunggah dan belum LUNAS
        if ($prospek->status !== 'LUNAS' && $uploadedCount > 0) {
            $oldStatus = $prospek->status;
            if ($oldStatus !== 'BERKAS') {
                $prospek->status = 'BERKAS';
                $prospek->stage_number = 6;

                ProspekTimeline::create([
                    'prospek_id'    => $prospek->id,
                    'user_id'       => $user->id,
                    'title'         => 'Kelengkapan Dokumen Diunggah',
                    'notes'         => 'Calon mahasiswa mengunggah dokumen persyaratan PMB secara bersamaan (' . implode(', ', $uploadedTitles) . '). Status prospek otomatis diperbarui menjadi BERKAS.',
                    'status_before' => $oldStatus,
                    'status_after'  => 'BERKAS',
                    'time'          => now(),
                ]);
            }
        }

        $prospek->save();

        // Rekam jejak di timeline pendaftar
        $count = count($uploadedTitles);
        ProspekTimeline::create([
            'prospek_id' => $prospek->id,
            'user_id'    => $user->id,
            'title'      => "Upload Dokumen Sekaligus ({$count} Dokumen)",
            'notes'      => "Calon mahasiswa berhasil mengunggah {$count} berkas sekaligus: " . implode(', ', $uploadedTitles) . ". Progres: {$uploadedCount}/{$totalDokumen} dokumen wajib.",
            'action'     => 'upload_berkas',
        ]);

        return redirect()->route('pmb.akun.upload-dokumen')
            ->with('success', "Berhasil mengunggah {$count} dokumen persyaratan secara bersamaan!");
    }

    /**
     * Tampilkan atau unduh dokumen persyaratan secara aman.
     * Mencegah akses langsung publik atau lintas calon mahasiswa.
     */
    public function viewDokumen(Request $request, string $type)
    {
        $user = Auth::user();
        if (!$user) {
            abort(401, 'Silakan login terlebih dahulu.');
        }

        if ($type === 'surat_keterangan') {
            $type = 'surat_pernyataan';
        }

        $allowedKeys = array_unique(array_merge(array_keys(self::DOKUMEN_PERSYARATAN), ['surat_keterangan']));
        if (!in_array($type, $allowedKeys)) {
            abort(404, 'Jenis dokumen tidak dikenali.');
        }

        $prospek = $this->getCamabaProspek();

        // Otorisasi: Staff CRM atau CAMABA pemilik data
        $userRole = strtolower($user->role ?? '');
        $allowedStaff = ['admin', 'hm', 'cs', 'sales', 'spv'];
        $isStaff = in_array($userRole, $allowedStaff);

        if (!$prospek && !$isStaff) {
            abort(403, 'Akses dokumen ditolak.');
        }

        // Jika staff mengakses dokumen pendaftar tertentu via parameter prospek_id
        if ($isStaff && $request->has('prospek_id')) {
            $prospek = Prospek::findOrFail($request->query('prospek_id'));
        }

        $berkasData = is_array($prospek?->berkas_data) ? $prospek->berkas_data : [];
        if (empty($berkasData[$type]['file_path']) && $type === 'surat_pernyataan' && !empty($berkasData['surat_keterangan']['file_path'])) {
            $type = 'surat_keterangan';
        }

        if (empty($berkasData[$type]['file_path'])) {
            abort(404, 'Dokumen belum diunggah.');
        }

        $filePath = $berkasData[$type]['file_path'];
        if (!Storage::disk('local')->exists($filePath)) {
            abort(404, 'File dokumen tidak ditemukan pada penyimpanan server.');
        }

        if ($request->boolean('download')) {
            $downloadName = $berkasData[$type]['original_name'] ?? $berkasData[$type]['file_name'];
            return Storage::disk('local')->download($filePath, $downloadName);
        }

        return Storage::disk('local')->response($filePath);
    }

    /**
     * Hapus dokumen persyaratan yang telah diunggah.
     */
    public function deleteDokumen(Request $request, string $type): RedirectResponse
    {
        $user = Auth::user();
        $prospek = $this->getCamabaProspek();

        if (!$prospek) {
            return redirect()->route('pmb.akun.upload-dokumen')
                ->with('error', 'Data calon mahasiswa tidak ditemukan.');
        }

        if ($type === 'surat_keterangan') {
            $type = 'surat_pernyataan';
        }

        $allowedKeys = array_unique(array_merge(array_keys(self::DOKUMEN_PERSYARATAN), ['surat_keterangan']));
        if (!in_array($type, $allowedKeys)) {
            return redirect()->route('pmb.akun.upload-dokumen')
                ->with('error', 'Jenis dokumen tidak valid.');
        }

        $currentBerkas = is_array($prospek->berkas_data) ? $prospek->berkas_data : [];
        $targetKey = $type;
        if (empty($currentBerkas[$targetKey]) && $type === 'surat_pernyataan' && !empty($currentBerkas['surat_keterangan'])) {
            $targetKey = 'surat_keterangan';
        }

        if (empty($currentBerkas[$targetKey])) {
            return redirect()->route('pmb.akun.upload-dokumen')
                ->with('error', 'Dokumen belum diunggah.');
        }

        // Cegah penghapusan jika dokumen sudah Disetujui / Diterima
        $existingDoc = \App\Models\PmbDokumenPendaftar::where('prospek_id', $prospek->id)
            ->where('jenis_dokumen', $type)
            ->first();
        if (($currentBerkas[$targetKey]['status'] ?? '') === 'Disetujui'
            || ($existingDoc && $existingDoc->status === \App\Models\PmbDokumenPendaftar::STATUS_DITERIMA)) {
            return redirect()->route('pmb.akun.upload-dokumen')
                ->with('error', 'Dokumen yang sudah diterima tidak dapat dihapus.');
        }

        if (!empty($currentBerkas[$targetKey]['file_path']) && Storage::disk('local')->exists($currentBerkas[$targetKey]['file_path'])) {
            Storage::disk('local')->delete($currentBerkas[$targetKey]['file_path']);
        }

        $docTitle = self::DOKUMEN_PERSYARATAN[$type]['title'] ?? (self::DOKUMEN_PERSYARATAN[$targetKey]['title'] ?? $type);
        unset($currentBerkas[$targetKey]);
        if ($targetKey === 'surat_pernyataan') {
            unset($currentBerkas['surat_keterangan']);
        }

        $uploadedCount = 0;
        foreach (self::DOKUMEN_PERSYARATAN as $key => $d) {
            if (!empty($currentBerkas[$key]['file_path'])) {
                $uploadedCount++;
            }
        }

        if ($uploadedCount >= count(self::DOKUMEN_PERSYARATAN)) {
            $prospek->status_berkas = 'Sudah Upload';
        } elseif ($uploadedCount > 0) {
            $prospek->status_berkas = 'Pending';
        } else {
            $prospek->status_berkas = 'Belum Upload';
        }

        $prospek->berkas_data = $currentBerkas;

        $prospek->save();

        if ($existingDoc) {
            $oldName = $existingDoc->original_name;
            $oldStatus = $existingDoc->status;
            $existingDoc->delete();
            \App\Models\PmbDokumenLog::create([
                'prospek_id'    => $prospek->id,
                'dokumen_id'    => null,
                'jenis_dokumen' => $type,
                'action'        => \App\Models\PmbDokumenLog::ACTION_DELETE,
                'actor_id'      => $user->id,
                'actor_role'    => $user->role,
                'old_file_name' => $oldName,
                'old_status'    => $oldStatus,
                'new_status'    => \App\Models\PmbDokumenPendaftar::STATUS_BELUM_UPLOAD,
                'note'          => "Dihapus melalui Portal CAMABA oleh {$user->name}.",
                'created_at'    => now(),
            ]);
        }

        return redirect()->route('pmb.akun.upload-dokumen')
            ->with('success', "Dokumen {$docTitle} berhasil dihapus.");
    }

    /**
     * Unduh atau cetak template resmi dokumen persyaratan PMB (Surat Pernyataan).
     */
    public function downloadTemplateDokumen(Request $request, string $type = 'surat_pernyataan')
    {
        if ($type === 'surat_keterangan') {
            $type = 'surat_pernyataan';
        }

        if ($type !== 'surat_pernyataan') {
            abort(404, 'Template dokumen tidak ditemukan.');
        }

        $user = Auth::user();
        $prospek = $this->getCamabaProspek();

        $format = strtolower((string) $request->query('format', 'doc'));

        $data = [
            'prospek'     => $prospek,
            'user'        => $user,
            'namaCalon'   => $prospek?->name ?? ($user?->name ?? '........................................................................'),
            'ttl'         => (!empty($prospek?->tempat_lahir) ? $prospek->tempat_lahir . ', ' : '') .
                             (!empty($prospek?->tanggal_lahir) ? \Carbon\Carbon::parse($prospek->tanggal_lahir)->translatedFormat('d F Y') : '........................................................................'),
            'telepon'     => $prospek?->whatsapp ?? ($user?->phone ?? '........................................................................'),
            'prodi'       => $prospek?->prodi?->nama ?? '........................................................................',
            'noDaftar'    => $prospek?->no_registrasi ?? ($prospek?->no_pendaftaran ?? '........................................................................'),
            'tahun'       => '2025',
        ];

        if ($format === 'txt') {
            $txt = $this->getSuratPernyataanPlainText($data);
            return response($txt, 200, [
                'Content-Type'        => 'text/plain; charset=UTF-8',
                'Content-Disposition' => 'attachment; filename="Template-Surat-Pernyataan-PMB-UCIC.txt"',
            ]);
        }

        if ($format === 'print' || $format === 'html') {
            return view('pmb.portal.template-surat-pernyataan-print', $data);
        }

        // Default: Unduh file Word (.doc) yang kompatibel dengan MS Word, Google Docs, & LibreOffice
        $html = view('pmb.portal.template-surat-pernyataan-word', $data)->render();
        return response($html, 200, [
            'Content-Type'        => 'application/msword; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="Template-Surat-Pernyataan-PMB-UCIC.doc"',
        ]);
    }

    /**
     * Teks plain template surat pernyataan untuk ekspor atau salin clipboard.
     */
    public function getSuratPernyataanPlainText(array $data = []): string
    {
        $nama = $data['namaCalon'] ?? '';
        $ttl = $data['ttl'] ?? '';
        $telp = $data['telepon'] ?? '';
        $prodi = $data['prodi'] ?? '';
        $noDaftar = $data['noDaftar'] ?? '';

        return <<<TEXT
SURAT PERNYATAAN

Yang bertanda tangan di bawah ini:
Nama Orangtua/Wali\t\t: 
Nomor Telepon/WA\t\t: 
Alamat\t\t\t\t: 

Yang merupakan orangtua/wali dari calon mahasiswa Universitas Catur Insan Cendekia (UCIC), atas nama:
Nama Calon Mahasiswa\t: {$nama}
Tempat,Tanggal Lahir\t\t: {$ttl}
Nomor Telepon/WA\t\t: {$telp}
Program Studi\t\t\t: {$prodi}
Nomor Pendaftaran\t\t: {$noDaftar}

Dengan ini saya menyatakan bahwa saya bersedia untuk:
1. Melunasi biaya kuliah sesuai dengan ketentuan yang berlaku di Universitas Catur Insan Cendekia (UCIC).
2. Melakukan pembayaran secara penuh paling lambat pada tanggal …… bulan ….. tahun …..
3. Mematuhi segala ketentuan dan peraturan terkait administrasi keuangan yang berlaku di UCIC:
   - Biaya yang sudah masuk tidak dapat dikembalikan apabila mengundurkan diri, pindah ke kampus lainnya, bekerja, dll.
   - Biaya dapat dikembalikan 100% apabila calon mahasiswa diterima di Perguruan Tinggi Negeri (PTN) seluruh Indonesia (bukan kelas Internasional/kelas karyawan), melalui jalur SNBP dan SNBT gelombang 1 (Biaya yang dikembalikan adalah biaya tahapan, tidak termasuk biaya pendaftaran, biaya perlengekapan, biaya gedung, dan biaya DPP). Dengan syarat mengisi surat penyataan mengikuti seleksi PTN yang disediakan oleh tim PMB UCIC.
4. Apabila saya tidak memenuhi kewajiban ini sesuai dengan pernyataan di atas, saya akan mengikuti skema pembayaran sesuai dengan gelombang yang berjalan di UCIC. 

Demikian surat pernyataan ini saya buat dengan sebenar-benarnya tanpa ada paksaan dari pihak manapun.

                                        Cirebon, ……………………… 2025
                                        Yang Membuat Pernyataan
                                        Orang Tua/Wali,

                                        [ Materai Rp 10.000 ]

                                        ( ……………………………………………… )
TEXT;
    }
}
