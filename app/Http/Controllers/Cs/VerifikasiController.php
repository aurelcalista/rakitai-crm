<?php

namespace App\Http\Controllers\Cs;

use App\Http\Controllers\Controller;
use App\Models\BankAccount;
use App\Models\Prodi;
use App\Models\ProspekTimeline;
use App\Models\Transaksi;
use App\Services\PaymentReceiptService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class VerifikasiController extends Controller
{
    /**
     * Halaman daftar verifikasi & riwayat pembayaran CS.
     */
    public function index(Request $request): View
    {
        // Hanya CS, Admin, HM yang boleh mengakses
        $userRole = strtoupper(auth()->user()->role ?? '');
        abort_if(!in_array($userRole, ['CS', 'ADMIN', 'HM', 'HEAD MARKETING']), 403);

        $activeTab = $request->query('tab', 'pending');
        if (!in_array($activeTab, ['pending', 'riwayat'])) {
            $activeTab = 'pending';
        }

        $statusFilter = $request->query('status'); // all, verified, rejected
        $search = $request->query('q');
        $user = auth()->user();
        $isCs = $user && strtolower($user->role) === 'cs';

        $kategoriFilter = $request->query('kategori');
        $prodiFilter = $request->query('prodi_id');
        $kelasFilter = $request->query('kelas');
        $startDate = $request->query('start_date');
        $endDate = $request->query('end_date');

        // Helper closure untuk menerapkan filter yang konsisten (kategori, jurusan/prodi, kelas, tanggal, pencarian)
        $applyFilters = function ($q) use ($search, $kategoriFilter, $prodiFilter, $kelasFilter, $startDate, $endDate) {
            if ($kategoriFilter && $kategoriFilter !== 'all') {
                $q->where('kategori', $kategoriFilter);
            }

            if ($prodiFilter && $prodiFilter !== 'all') {
                $q->whereHas('prospek', function ($p) use ($prodiFilter) {
                    $p->where('prodi_id', $prodiFilter);
                });
            }

            if ($kelasFilter && $kelasFilter !== 'all') {
                $q->whereHas('prospek', function ($p) use ($kelasFilter) {
                    $p->where('kelas', $kelasFilter);
                });
            }

            if ($startDate) {
                $q->whereDate('tanggal', '>=', $startDate);
            }

            if ($endDate) {
                $q->whereDate('tanggal', '<=', $endDate);
            }

            if ($search) {
                $q->where(function ($sq) use ($search) {
                    $sq->whereHas('prospek', function ($p) use ($search) {
                        $p->where('name', 'like', "%{$search}%")
                          ->orWhere('pic', 'like', "%{$search}%")
                          ->orWhere('whatsapp', 'like', "%{$search}%")
                          ->orWhereHas('sekolah', fn($sk) => $sk->where('nama', 'like', "%{$search}%"))
                          ->orWhereHas('perusahaan', fn($pr) => $pr->where('nama', 'like', "%{$search}%"));
                    })
                    ->orWhereHas('user', fn($u) => $u->where('name', 'like', "%{$search}%"))
                    ->orWhere('notes', 'like', "%{$search}%")
                    ->orWhere('rejection_reason', 'like', "%{$search}%");
                });
            }
        };

        // Base Query dengan eager loading lengkap (Verifikasi pembayaran dapat diakses oleh semua CS tanpa sekat wilayah)
        $baseQuery = Transaksi::with([
            'prospek.cs',
            'prospek.transaksis',
            'prospek.sekolah',
            'prospek.perusahaan',
            'prospek.prodi',
            'prospek.sales',
            'user',
            'verifier',
            'rejecter',
            'bankAccount',
            'paymentMethod',
            'latestReceiptEmailLog',
            'statusLogs.actor',
        ]);

        // Statistik ringkasan (mencakup seluruh antrean verifikasi untuk CS & HM)
        $statsQuery = Transaksi::query();

        // Terapkan filter jurusan, kelas, kategori, dan pencarian pada statistik card
        $applyFilters($statsQuery);

        $totalPending = (clone $statsQuery)
            ->whereIn('payment_status', [Transaksi::STATUS_PENDING, Transaksi::STATUS_WAITING_VERIFICATION])
            ->distinct('prospek_id')
            ->count('prospek_id');
        $totalVerified = (clone $statsQuery)
            ->where('payment_status', Transaksi::STATUS_VERIFIED)
            ->distinct('prospek_id')
            ->count('prospek_id');
        $totalRejected = (clone $statsQuery)
            ->where('payment_status', Transaksi::STATUS_REJECTED)
            ->distinct('prospek_id')
            ->count('prospek_id');
        $totalRiwayat = (clone $statsQuery)
            ->whereIn('payment_status', [Transaksi::STATUS_VERIFIED, Transaksi::STATUS_REJECTED])
            ->distinct('prospek_id')
            ->count('prospek_id');
        $sumVerifiedAmount = (clone $statsQuery)
            ->where('payment_status', Transaksi::STATUS_VERIFIED)
            ->sum('nominal');

        if ($activeTab === 'pending') {
            $query = (clone $baseQuery)
                ->whereIn('payment_status', [Transaksi::STATUS_PENDING, Transaksi::STATUS_WAITING_VERIFICATION])
                ->latest('tanggal');
        } else {
            // Tab Riwayat: Tampilkan transaksi yang sudah verified atau rejected
            $query = (clone $baseQuery)
                ->whereIn('payment_status', [Transaksi::STATUS_VERIFIED, Transaksi::STATUS_REJECTED])
                ->latest('updated_at');

            if ($statusFilter && in_array($statusFilter, [Transaksi::STATUS_VERIFIED, Transaksi::STATUS_REJECTED])) {
                $query->where('payment_status', $statusFilter);
            }
        }

        // Terapkan filter yang sama pada query tabel transaksi
        $applyFilters($query);

        $totalCount = (clone $query)
            ->distinct('prospek_id')
            ->count('prospek_id');

        $transaksis = $query->paginate(20)->withQueryString();
        $prodis = Prodi::orderBy('nama')->get();

        return view('cs.verifikasi.index', compact(
            'transaksis',
            'prodis',
            'prodiFilter',
            'kelasFilter',
            'totalPending',
            'totalVerified',
            'totalRejected',
            'totalRiwayat',
            'sumVerifiedAmount',
            'activeTab',
            'statusFilter',
            'kategoriFilter',
            'search',
            'totalCount',
            'startDate',
            'endDate'
        ));
    }

    /**
     * CS memverifikasi/menyetujui pembayaran.
     * Idempotent: jika sudah verified, tidak melakukan apapun lagi.
     */
    public function verify(Request $request, Transaksi $transaksi): RedirectResponse
    {
        $userRole = strtoupper(auth()->user()->role ?? '');
        abort_if(!in_array($userRole, ['CS', 'ADMIN', 'HM', 'HEAD MARKETING'], true), 403);

        // Pembayaran online otomatis (MIDTRANS) tidak boleh diverifikasi manual oleh CS
        if ($userRole === 'CS' && strtoupper((string) $transaksi->metode_pembayaran) === 'MIDTRANS') {
            abort(403, 'Pembayaran Online diverifikasi otomatis oleh sistem pembayaran.');
        }

        // Hanya bisa verifikasi transaksi yang menunggu verifikasi / pending
        if (!$transaksi->needsVerification()) {
            return back()->with('info', 'Transaksi ini sudah diproses sebelumnya.');
        }

        $user = auth()->user();

        // Wrap dalam DB transaction + lockForUpdate agar idempotent & aman dari double-verify
        DB::transaction(function () use ($transaksi, $user) {
            $locked = Transaksi::lockForUpdate()->findOrFail($transaksi->id);

            // Cek ulang setelah lock
            if (!$locked->needsVerification()) {
                return;
            }

            $oldStatus = $locked->payment_status;
            $locked->update([
                'payment_status'   => Transaksi::STATUS_VERIFIED,
                'verified_by'      => $user->id,
                'verified_at'      => now(),
                'rejected_by'      => null,
                'rejected_at'      => null,
                'rejection_reason' => null,
            ]);

            $locked->recordStatusChange(
                $user,
                $oldStatus,
                Transaksi::STATUS_VERIFIED,
                "Pembayaran diverifikasi oleh {$user->name} ({$user->role})."
            );

            // Update status prospek jika sekarang sudah memenuhi syarat Closing
            $prospek = $locked->prospek?->fresh('transaksis');
            $nominalText = 'Rp ' . number_format((float)$locked->nominal, 0, ',', '.');
            $verifierName = $user->name;

            // Resolve Sales penanggung jawab atau penginput transaksi
            $sales = $prospek?->sales
                ?? ($prospek?->sales_id ? \App\Models\User::find($prospek->sales_id) : null)
                ?? ($locked->user_id ? \App\Models\User::find($locked->user_id) : null)
                ?? ($prospek?->owner_id ? \App\Models\User::find($prospek->owner_id) : null);

            $isClosing = $prospek && (\App\Services\ProspekService::isClosingValid($prospek)
                || \App\Http\Controllers\Pmb\PmbPembayaranController::calculateRekap($prospek)['is_lunas']);

            if ($isClosing) {
                $oldProspekStatus = $prospek->status;
                $prospek->status = 'LUNAS';
                $prospek->stage_number = 7;
                $prospek->save();

                ProspekTimeline::create([
                    'prospek_id'    => $prospek->id,
                    'user_id'       => $user->id,
                    'title'         => 'Closing Terverifikasi',
                    'notes'         => "{$user->role} {$verifierName} memverifikasi pembayaran. Transaksi {$locked->jenis} dinyatakan sah. Prospek dinyatakan LUNAS.",
                    'status_before' => $oldProspekStatus,
                    'status_after'  => 'LUNAS',
                    'time'          => now(),
                ]);
            } else {
                if ($prospek) {
                    ProspekTimeline::create([
                        'prospek_id'    => $prospek->id,
                        'user_id'       => $user->id,
                        'title'         => 'Pembayaran Diverifikasi',
                        'notes'         => "{$user->role} {$verifierName} memverifikasi transaksi {$locked->jenis} sebesar {$nominalText}.",
                        'status_before' => $prospek->status,
                        'status_after'  => $prospek->status,
                        'time'          => now(),
                    ]);
                }
            }

            if ($sales) {
                $message = $isClosing
                    ? "Pembayaran {$nominalText} ({$locked->jenis}) untuk '{$prospek?->name}' telah diverifikasi oleh {$verifierName}. Prospek dinyatakan LUNAS (Closing)."
                    : "Pembayaran {$nominalText} ({$locked->jenis}) untuk '{$prospek?->name}' telah disetujui & diverifikasi oleh {$verifierName}.";

                $sales->notify(new \App\Notifications\CrmActivityNotification(
                    title: 'Pembayaran Diverifikasi!',
                    message: $message,
                    type: 'success',
                    link: '/prospek',
                    icon: '',
                    senderName: $verifierName,
                    senderRole: $user->role,
                    action: 'pembayaran_diverifikasi'
                ));

                if ($isClosing) {
                    try {
                        $targetService = app(\App\Services\TargetAchievementService::class);
                        $targetService->checkAndNotifyTargetStatus($sales);
                    } catch (\Throwable $e) {
                        \Illuminate\Support\Facades\Log::warning("Gagal evaluasi target setelah verifikasi: " . $e->getMessage());
                    }

                    $spv = $sales->supervisor ?? ($prospek?->wilayah_id ? \App\Models\User::where('role', 'SPV')->where('wilayah_id', $prospek->wilayah_id)->first() : null);
                    if ($spv && $spv->id !== $user->id) {
                        $spv->notify(new \App\Notifications\CrmActivityNotification(
                            title: 'Closing Mahasiswa Baru!',
                            message: "Pembayaran {$nominalText} untuk '{$prospek?->name}' telah diverifikasi oleh {$verifierName}. Prospek dari Sales {$sales->name} sah Closing (LUNAS).",
                            type: 'success',
                            link: '/spv/pipeline',
                            icon: '',
                            senderName: $verifierName,
                            senderRole: $user->role,
                            action: 'closing_verified_spv'
                        ));
                    }
                }
            }

            PaymentReceiptService::dispatchAfterCommit($locked, $user);
        });

        return back()->with('success', 'Pembayaran berhasil diverifikasi.');
    }

    /**
     * CS / HM / Admin menolak/mereject pembayaran offline dengan alasan.
     */
    public function reject(Request $request, Transaksi $transaksi): RedirectResponse
    {
        $userRole = strtoupper(auth()->user()->role ?? '');
        abort_if(!in_array($userRole, ['CS', 'ADMIN', 'HM', 'HEAD MARKETING'], true), 403);

        if ($userRole === 'CS' && strtoupper((string) $transaksi->metode_pembayaran) === 'MIDTRANS') {
            abort(403, 'Pembayaran Online tidak dapat ditolak manual oleh CS.');
        }

        // Gedung (FREE) tidak boleh ditolak
        if ($transaksi->jenis === 'Gedung' && (float)$transaksi->nominal == 0) {
            return back()->withErrors(['error' => 'Transaksi komponen Gedung bersifat FREE (Rp 0) dan tidak dapat ditolak.']);
        }

        if (!$transaksi->needsVerification()) {
            return back()->with('info', 'Transaksi ini sudah diproses sebelumnya.');
        }

        $validated = $request->validate([
            'rejection_reason' => 'required|string|max:500',
        ]);

        $user = auth()->user();

        DB::transaction(function () use ($transaksi, $user, $validated) {
            $locked = Transaksi::lockForUpdate()->findOrFail($transaksi->id);
            if (!$locked->needsVerification()) {
                return;
            }

            $oldStatus = $locked->payment_status;
            $locked->update([
                'payment_status'   => Transaksi::STATUS_REJECTED,
                'rejected_by'      => $user->id,
                'rejected_at'      => now(),
                'rejection_reason' => $validated['rejection_reason'],
            ]);

            $locked->recordStatusChange(
                $user,
                $oldStatus,
                Transaksi::STATUS_REJECTED,
                $validated['rejection_reason']
            );

            $prospek = $locked->prospek;
            if ($prospek) {
                ProspekTimeline::create([
                    'prospek_id'    => $prospek->id,
                    'user_id'       => $user->id,
                    'title'         => 'Pembayaran Ditolak',
                    'notes'         => $user->role . ' ' . $user->name . ' menolak pembayaran ' . $locked->jenis
                        . ' | Alasan: ' . $validated['rejection_reason'],
                    'status_before' => $prospek->status,
                    'status_after'  => $prospek->status,
                    'time'          => now(),
                ]);

                $sales = $prospek->sales ?? ($prospek->sales_id ? \App\Models\User::find($prospek->sales_id) : null);
                if ($sales) {
                    $nominalText = 'Rp ' . number_format((float)$locked->nominal, 0, ',', '.');
                    $sales->notify(new \App\Notifications\CrmActivityNotification(
                        title: 'Pembayaran Ditolak',
                        message: "Pembayaran {$nominalText} untuk '{$prospek->name}' ditolak. Alasan: {$validated['rejection_reason']}",
                        type: 'error',
                        link: '/prospek',
                        icon: '',
                        senderName: $user->name,
                        senderRole: $user->role,
                        action: 'pembayaran_ditolak'
                    ));
                }
            }
        });

        return back()->with('success', 'Pembayaran berhasil ditolak.');
    }
}
