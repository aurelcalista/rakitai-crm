<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class Kunjungan extends Model
{
    use HasFactory;

    public const STATUS_TINDAK_LANJUT_OPTIONS = [
        'Perlu Tindak Lanjut',
        'Dalam Proses',
        'Menunggu Respon',
        'Kerja Sama Disepakati',
        'Selesai',
        'Tidak Berlanjut',
    ];

    protected $fillable = [
        'prospek_id', 'nomor', 'tanggal', 'tahun_akademik', 'waktu', 'sales_id', 'user_id', 'created_by_role', 'prodi_id', 'prodi_ids', 'jenis',
        'tujuan_id', 'tujuan_kunjungan', 'hasil', 'catatan', 'status', 'status_tindak_lanjut', 'event_id', 'kehadiran',
        // Detail fields added for Sales visit reports
        'nama_institusi', 'tier', 'budget_maksimum', 'alamat', 'lokasi_penugasan', 'pic_name', 'pihak_ditemui', 'pic_whatsapp', 'foto_path', 'lampiran_path',
        'is_outside_radius', 'status_verifikasi', 'status_lokasi', 'jarak_meter', 'qr_code',
        // School-specific
        'potensi_mahasiswa', 'detail_potensi_mahasiswa', 'kesediaan_training_ai',
        // Corporate-specific
        'bidang_usaha', 'potensi_s1', 'potensi_s2', 'potensi_csr',
        // Lecturer for Training
        'dosen_id', 'dosen_pemateri',
        'lat', 'lng', 'is_verified', 'academic_year_id'
    ];

    protected static function booted()
    {
        static::saving(function ($model) {
            if (!empty($model->pic_whatsapp) && $model->pic_whatsapp !== '-') {
                $model->pic_whatsapp = \App\Support\WhatsAppHelper::formatForDatabase($model->pic_whatsapp);
            }
        });

        static::creating(function ($model) {
            if (!$model->academic_year_id) {
                $aktif = TahunAkademik::getAktif();
                if ($aktif) {
                    $model->academic_year_id = $aktif->id;
                }
            }

            if (!$model->qr_code) {
                $model->qr_code = self::generateUniqueQrToken($model);
            }

            if (!$model->waktu) {
                $model->waktu = now()->format('H:i:s');
            }

            if (empty($model->user_id) && !empty($model->sales_id)) {
                $model->user_id = $model->sales_id;
            } elseif (empty($model->sales_id) && !empty($model->user_id)) {
                $model->sales_id = $model->user_id;
            }

            if (empty($model->created_by_role)) {
                $ownerId = $model->user_id ?: $model->sales_id;
                if ($ownerId) {
                    $model->created_by_role = auth()->id() === (int) $ownerId
                        ? auth()->user()?->role
                        : User::where('id', $ownerId)->value('role');
                }
            }

            if (empty($model->pihak_ditemui) && !empty($model->pic_name) && $model->pic_name !== '-') {
                $model->pihak_ditemui = $model->pic_name;
            }

            if (empty($model->status_tindak_lanjut)) {
                $model->status_tindak_lanjut = 'Perlu Tindak Lanjut';
            }
        });

        static::created(function ($kunjungan) {
            try {
                $sales = $kunjungan->sales ?? \App\Models\User::find($kunjungan->sales_id);
                $spv = $sales?->supervisor;
                $instName = $kunjungan->nama_institusi ?? $kunjungan->sekolah?->nama ?? $kunjungan->perusahaan?->nama ?? 'Institusi';

                if ($spv && (!auth()->check() || auth()->id() !== $spv->id)) {
                    $spv->notify(new \App\Notifications\CrmActivityNotification(
                        title: "Laporan Kunjungan Baru",
                        message: "Sales " . ($sales?->name ?? 'Sales') . " telah melaporkan kunjungan ke {$instName}.",
                        type: 'success',
                        link: '/spv/kunjungan',
                        icon: '',
                        senderName: $sales?->name,
                        senderRole: 'Sales',
                        action: 'kunjungan_created'
                    ));
                }
            } catch (\Throwable $e) {
                \Illuminate\Support\Facades\Log::warning('Error sending kunjungan notification: ' . $e->getMessage());
            }
        });

        static::updated(function ($kunjungan) {
            try {
                $auth = auth()->user();
                $actorName = $auth ? "{$auth->name}" : 'Sistem';
                $sales = $kunjungan->sales ?? \App\Models\User::find($kunjungan->sales_id);
                $spv = $sales?->supervisor;
                $instName = $kunjungan->nama_institusi ?? $kunjungan->sekolah?->nama ?? $kunjungan->perusahaan?->nama ?? 'Institusi';

                // Jika diupdate oleh Sales, SPV diberitahu
                if ($spv && (!$auth || $auth->id !== $spv->id)) {
                    $spv->notify(new \App\Notifications\CrmActivityNotification(
                        title: "Laporan Kunjungan Diperbarui",
                        message: "{$actorName} telah memperbarui data kunjungan ke {$instName}.",
                        type: 'info',
                        link: '/spv/kunjungan',
                        icon: '',
                        senderName: $actorName,
                        senderRole: $auth?->role ?? 'Sales',
                        action: 'kunjungan_updated'
                    ));
                }

                // Jika diupdate oleh SPV/Admin, Sales diberitahu
                if ($sales && $auth && $auth->id !== (int)$sales->id) {
                    $sales->notify(new \App\Notifications\CrmActivityNotification(
                        title: "Kunjungan Diperbarui",
                        message: "{$actorName} telah memperbarui data kunjungan Anda ke {$instName}.",
                        type: 'info',
                        link: '/kunjungan',
                        icon: '',
                        senderName: $actorName,
                        senderRole: $auth?->role ?? 'Staff',
                        action: 'kunjungan_updated_by_other'
                    ));
                }
            } catch (\Throwable $e) {
                \Illuminate\Support\Facades\Log::warning('Error sending kunjungan updated notification: ' . $e->getMessage());
            }
        });

        static::deleted(function ($kunjungan) {
            try {
                $auth = auth()->user();
                $actorName = $auth ? "{$auth->name}" : 'Sistem';
                $sales = $kunjungan->sales ?? \App\Models\User::find($kunjungan->sales_id);
                $spv = $sales?->supervisor;
                $instName = $kunjungan->nama_institusi ?? $kunjungan->sekolah?->nama ?? $kunjungan->perusahaan?->nama ?? 'Institusi';

                if ($spv && (!$auth || $auth->id !== $spv->id)) {
                    $spv->notify(new \App\Notifications\CrmActivityNotification(
                        title: "Laporan Kunjungan Dihapus",
                        message: "{$actorName} telah menghapus laporan kunjungan ke {$instName}.",
                        type: 'danger',
                        link: '/spv/kunjungan',
                        icon: '',
                        senderName: $actorName,
                        senderRole: $auth?->role ?? 'Staff',
                        action: 'kunjungan_deleted'
                    ));
                }

                if ($sales && $auth && $auth->id !== (int)$sales->id) {
                    $sales->notify(new \App\Notifications\CrmActivityNotification(
                        title: "Kunjungan Dihapus",
                        message: "{$actorName} telah menghapus kunjungan Anda ke {$instName}.",
                        type: 'warning',
                        link: '/kunjungan',
                        icon: '',
                        senderName: $actorName,
                        senderRole: $auth?->role ?? 'Staff',
                        action: 'kunjungan_deleted_sales'
                    ));
                }
            } catch (\Throwable $e) {
                \Illuminate\Support\Facades\Log::warning('Error sending kunjungan deleted notification: ' . $e->getMessage());
            }
        });
    }

    /**
     * Generate unique session QR token for the visit.
     */
    public static function generateUniqueQrToken(?Kunjungan $model = null): string
    {
        $uniquePart = Str::random(12);
        $datePart = now()->format('Ymd');
        return 'KNJ-QR-' . $datePart . '-' . strtoupper($uniquePart);
    }

    protected $casts = [
        'tanggal' => 'date',
        'prodi_ids' => 'array',
        'kesediaan_training_ai' => 'boolean',
        'is_verified' => 'boolean',
        'is_outside_radius' => 'boolean',
        'lat' => 'decimal:8',
        'lng' => 'decimal:8',
        'jarak_meter' => 'float',
        'budget_maksimum' => 'decimal:2',
    ];

    /**
     * Get array/collection of selected Prodis
     */
    public function getProdisListAttribute()
    {
        if (!empty($this->prodi_ids) && is_array($this->prodi_ids)) {
            return Prodi::whereIn('id', $this->prodi_ids)->get();
        }
        if ($this->prodi_id && $this->prodi) {
            return collect([$this->prodi]);
        }
        return collect([]);
    }

    /**
     * Get comma separated names of selected Prodis
     */
    public function getProdiNamesAttribute(): string
    {
        $list = $this->prodis_list;
        if ($list->isEmpty()) {
            return $this->prodi?->nama ?? '-';
        }
        return $list->pluck('nama')->implode(', ');
    }

    /**
     * Standard terminology: Potensi Mahasiswa (bukan Potensi Beasiswa)
     */
    public function getPotensiMahasiswaAttribute()
    {
        return $this->attributes['potensi_mahasiswa'] ?? $this->attributes['potensi_beasiswa'] ?? null;
    }

    public function sales()
    {
        return $this->belongsTo(User::class, 'sales_id');
    }

    public function user()
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function getPetugasUserAttribute(): ?User
    {
        return $this->user ?? $this->sales;
    }

    public function creator()
    {
        return $this->belongsTo(User::class, 'sales_id');
    }

    public function participants()
    {
        return $this->belongsToMany(User::class, 'kunjungan_users', 'kunjungan_id', 'user_id')->withTimestamps();
    }

    public function hasParticipant(int $userId): bool
    {
        return $this->participants->contains('id', $userId);
    }

    public function prodi()
    {
        return $this->belongsTo(Prodi::class, 'prodi_id');
    }

    public function dosen()
    {
        return $this->belongsTo(User::class, 'dosen_id');
    }

    public function sekolah()
    {
        return $this->belongsTo(Sekolah::class, 'tujuan_id');
    }

    public function perusahaan()
    {
        return $this->belongsTo(Perusahaan::class, 'tujuan_id');
    }

    public function tujuan()
    {
        if ($this->jenis === 'Sekolah') {
            return $this->belongsTo(Sekolah::class, 'tujuan_id');
        }
        return $this->belongsTo(Perusahaan::class, 'tujuan_id');
    }

    public function prospek()
    {
        return $this->belongsTo(Prospek::class, 'prospek_id');
    }

    public function event()
    {
        return $this->belongsTo(Event::class, 'event_id');
    }

    /**
     * Format eager-loaded visit history and monitoring summary for a Prospek detail view.
     */
    public static function formatProspekVisitHistory(Prospek $prospek, ?User $viewer = null): array
    {
        $visits = $prospek->relationLoaded('kunjungans')
            ? $prospek->kunjungans
            : $prospek->kunjungans()->with(['user', 'sales'])->get();

        $total = $visits->count();
        $orderedAsc = $visits->sortBy(fn ($k) => ($k->tanggal ? $k->tanggal->format('Y-m-d') : '') . ' ' . ($k->waktu ?? '00:00:00') . ' ' . str_pad((string) $k->id, 10, '0', STR_PAD_LEFT))->values();
        $orderMap = [];
        foreach ($orderedAsc as $idx => $item) {
            $orderMap[$item->id] = $idx + 1;
        }

        $items = $visits->map(function (Kunjungan $k) use ($viewer, $orderMap, $orderedAsc) {
            $officer = $k->petugas_user;
            $officerId = $k->user_id ?? $k->sales_id;
            $officerName = $officer?->name ?? 'Petugas';
            $officerRole = $k->created_by_role ?: ($officer?->role ?? '-');
            $attachment = $k->lampiran_path ?: $k->foto_path;
            $urutan = $orderMap[$k->id] ?? 1;

            $prevItem = $urutan > 1 ? $orderedAsc->get($urutan - 2) : null;
            $prevOfficer = $prevItem?->petugas_user;
            $prevOfficerId = $prevItem ? ($prevItem->user_id ?? $prevItem->sales_id) : null;
            $prevOfficerName = $prevOfficer?->name ?? 'Petugas';
            $prevOfficerRole = $prevItem ? ($prevItem->created_by_role ?: ($prevOfficer?->role ?? '-')) : null;
            $isDifferentOfficer = $prevItem !== null && (int) $officerId !== (int) $prevOfficerId;
            $continuationNote = $isDifferentOfficer
                ? "Dilanjutkan oleh {$officerName} ({$officerRole}) — sebelumnya oleh {$prevOfficerName} ({$prevOfficerRole})"
                : null;

            return [
                'id'                    => $k->id,
                'nomor'                 => $k->nomor,
                'urutan'                => $urutan,
                'tanggal_raw'           => $k->tanggal ? \Carbon\Carbon::parse($k->tanggal)->format('Y-m-d') : '',
                'tanggal'               => $k->tanggal ? \Carbon\Carbon::parse($k->tanggal)->translatedFormat('d M Y') : '-',
                'waktu'                 => $k->waktu ? substr((string) $k->waktu, 0, 5) : '-',
                'petugas_id'            => $officerId,
                'petugas'               => $officerName,
                'petugas_role'          => $officerRole,
                'is_different_officer'  => $isDifferentOfficer,
                'previous_petugas'      => $prevItem ? $prevOfficerName : null,
                'previous_petugas_role' => $prevOfficerRole,
                'continuation_note'     => $continuationNote,
                'tujuan_kunjungan'      => $k->tujuan_kunjungan ?: ($k->nama_institusi ?: '-'),
                'pihak_ditemui'         => $k->pihak_ditemui ?: ($k->pic_name ?: '-'),
                'hasil'                 => $k->hasil ?: '-',
                'status_tindak_lanjut'  => $k->status_tindak_lanjut ?: 'Perlu Tindak Lanjut',
                'catatan'               => $k->catatan ?? '',
                'lampiran_url'          => $attachment ? Storage::url($attachment) : null,
                'can_update'            => $viewer ? $viewer->can('update', $k) : false,
                'can_delete'            => $viewer ? $viewer->can('delete', $k) : false,
            ];
        })->values()->toArray();

        $latest = $items[0] ?? null;
        $petugasOptions = collect($items)
            ->filter(fn ($i) => !empty($i['petugas_id']))
            ->unique('petugas_id')
            ->map(fn ($i) => ['id' => $i['petugas_id'], 'name' => $i['petugas'], 'role' => $i['petugas_role']])
            ->values()
            ->toArray();

        return [
            'items'           => $items,
            'total_kunjungan' => $total,
            'last_tanggal'    => $latest['tanggal'] ?? '-',
            'last_hasil'      => $latest['hasil'] ?? '-',
            'last_status'     => $latest['status_tindak_lanjut'] ?? '-',
            'last_petugas'    => $latest['petugas'] ?? '-',
            'petugas_options' => $petugasOptions,
        ];
    }

    /**
     * Deterministic grouping key for visits at the same Prospek or same institution.
     */
    public function placeGroupKey(): string
    {
        $jenisKey = strtolower((string) ($this->jenis ?: 'inst'));
        if ((int) $this->tujuan_id > 0) {
            return 'tujuan:' . $jenisKey . ':' . (int) $this->tujuan_id;
        }

        if (!empty($this->prospek_id)) {
            return 'prospek:' . (int) $this->prospek_id;
        }

        $rawName = $this->nama_institusi ?: ($this->tujuan_kunjungan ?: ('visit-' . $this->id));
        return 'manual:' . $jenisKey . ':' . mb_strtolower(trim((string) $rawName));
    }

    /**
     * Resolve the role-appropriate detail URL for a visit record.
     */
    public static function resolveDetailUrlForUser(Kunjungan $visit, ?User $viewer = null): string
    {
        $role = strtolower((string) ($viewer?->role ?? ''));
        if ($role === 'sales') {
            return route('sales.kunjungan.show', $visit->id);
        }
        if ($role === 'spv') {
            return route('spv.kunjungan.show', $visit->id);
        }
        return route('kunjungan.show', $visit->id);
    }

    /**
     * Batch-build same-place visit history keyed by Kunjungan ID without N+1 queries.
     *
     * @param \Illuminate\Support\Collection<int, Kunjungan> $visits
     */
    public static function buildSamePlaceHistoryMap(\Illuminate\Support\Collection $visits, ?User $viewer = null): array
    {
        if ($visits->isEmpty()) {
            return [];
        }

        $prospekIds = $visits->filter(fn (Kunjungan $k) => !empty($k->prospek_id) && (int) $k->tujuan_id === 0)
            ->pluck('prospek_id')->filter()->map('intval')->unique()->values();
        $tujuanPairs = $visits->filter(fn (Kunjungan $k) => (int) $k->tujuan_id > 0)
            ->map(fn (Kunjungan $k) => ['jenis' => (string) $k->jenis, 'tujuan_id' => (int) $k->tujuan_id])
            ->unique(fn ($p) => strtolower($p['jenis']) . ':' . $p['tujuan_id'])
            ->values();
        $manualNames = $visits->filter(fn (Kunjungan $k) => empty($k->prospek_id) && (int) $k->tujuan_id === 0)
            ->map(fn (Kunjungan $k) => mb_strtolower(trim((string) ($k->nama_institusi ?: ($k->tujuan_kunjungan ?: '')))))
            ->filter()
            ->unique()
            ->values();

        $siblings = self::with(['user', 'sales', 'prospek', 'participants'])
            ->where(function ($q) use ($prospekIds, $tujuanPairs, $manualNames) {
                $hasClause = false;
                if ($prospekIds->isNotEmpty()) {
                    $q->whereIn('prospek_id', $prospekIds);
                    $hasClause = true;
                }
                foreach ($tujuanPairs as $pair) {
                    $method = $hasClause ? 'orWhere' : 'where';
                    $q->{$method}(function ($sub) use ($pair) {
                        $sub->where('jenis', $pair['jenis'])
                            ->where('tujuan_id', $pair['tujuan_id']);
                    });
                    $hasClause = true;
                }
                if ($manualNames->isNotEmpty()) {
                    $method = $hasClause ? 'orWhere' : 'where';
                    $placeholders = implode(',', array_fill(0, $manualNames->count(), '?'));
                    $q->{$method}(function ($sub) use ($manualNames, $placeholders) {
                        $sub->whereNull('prospek_id')
                            ->where(function ($tz) {
                                $tz->whereNull('tujuan_id')->orWhere('tujuan_id', 0);
                            })
                            ->whereRaw(
                                "LOWER(TRIM(COALESCE(nama_institusi, tujuan_kunjungan, ''))) IN ({$placeholders})",
                                $manualNames->all()
                            );
                    });
                    $hasClause = true;
                }
                if (!$hasClause) {
                    $q->whereRaw('1 = 0');
                }
            })
            ->orderBy('tanggal', 'desc')
            ->orderBy('waktu', 'desc')
            ->orderBy('id', 'desc')
            ->get();

        if ($viewer) {
            $siblings = $siblings->filter(fn (Kunjungan $s) => $viewer->can('view', $s))->values();
        }

        $grouped = $siblings->groupBy(fn (Kunjungan $s) => $s->placeGroupKey());

        $groupPayloadByKey = [];
        foreach ($grouped as $key => $groupVisits) {
            $orderedAsc = $groupVisits->sortBy(
                fn (Kunjungan $k) => ($k->tanggal ? \Carbon\Carbon::parse($k->tanggal)->format('Y-m-d') : '')
                    . ' ' . ($k->waktu ?? '00:00:00')
                    . ' ' . str_pad((string) $k->id, 10, '0', STR_PAD_LEFT)
            )->values();

            $orderMap = [];
            foreach ($orderedAsc as $idx => $item) {
                $orderMap[$item->id] = $idx + 1;
            }

            $items = $groupVisits->map(function (Kunjungan $s) use ($viewer, $orderMap, $orderedAsc) {
                $officer = $s->petugas_user;
                $officerId = $s->user_id ?? $s->sales_id;
                $officerName = $officer?->name ?? 'Petugas';
                $officerRole = $s->created_by_role ?: ($officer?->role ?? '-');
                $attachment = $s->lampiran_path ?: $s->foto_path;
                $urutan = $orderMap[$s->id] ?? 1;

                $prevItem = $urutan > 1 ? $orderedAsc->get($urutan - 2) : null;
                $prevOfficer = $prevItem?->petugas_user;
                $prevOfficerId = $prevItem ? ($prevItem->user_id ?? $prevItem->sales_id) : null;
                $prevOfficerName = $prevOfficer?->name ?? 'Petugas';
                $prevOfficerRole = $prevItem ? ($prevItem->created_by_role ?: ($prevOfficer?->role ?? '-')) : null;
                $isDifferentOfficer = $prevItem !== null && (int) $officerId !== (int) $prevOfficerId;
                $continuationNote = $isDifferentOfficer
                    ? "Dilanjutkan oleh {$officerName} ({$officerRole}) — sebelumnya oleh {$prevOfficerName} ({$prevOfficerRole})"
                    : null;

                return [
                    'id'                    => $s->id,
                    'prospek_id'            => $s->prospek_id,
                    'urutan'                => $urutan,
                    'nomor'                 => $s->nomor,
                    'tanggal'               => $s->tanggal ? \Carbon\Carbon::parse($s->tanggal)->translatedFormat('d M Y') : '-',
                    'tanggal_raw'           => $s->tanggal ? \Carbon\Carbon::parse($s->tanggal)->format('Y-m-d') : '',
                    'waktu'                 => $s->waktu ? substr((string) $s->waktu, 0, 5) : '-',
                    'petugas_id'            => $officerId,
                    'petugas'               => $officerName,
                    'petugas_role'          => $officerRole,
                    'is_different_officer'  => $isDifferentOfficer,
                    'previous_petugas'      => $prevItem ? $prevOfficerName : null,
                    'previous_petugas_role' => $prevOfficerRole,
                    'continuation_note'     => $continuationNote,
                    'tujuan_kunjungan'      => $s->tujuan_kunjungan ?: ($s->nama_institusi ?: '-'),
                    'pihak_ditemui'         => $s->pihak_ditemui ?: ($s->pic_name ?: '-'),
                    'hasil'                 => $s->hasil ?: ($s->catatan ?: '-'),
                    'catatan'               => $s->catatan ?? '',
                    'status'                => $s->status ?? 'Selesai',
                    'status_tindak_lanjut'  => $s->status_tindak_lanjut ?: 'Perlu Tindak Lanjut',
                    'lampiran_url'          => $attachment ? Storage::url($attachment) : null,
                    'detail_url'            => self::resolveDetailUrlForUser($s, $viewer),
                ];
            })->values()->toArray();

            $metaByVisitId = collect($items)->keyBy('id');

            $groupPayloadByKey[$key] = [
                'order_map' => $orderMap,
                'meta_map'  => $metaByVisitId,
                'total'     => count($items),
                'items'     => $items,
            ];
        }

        $result = [];
        foreach ($visits as $k) {
            $key = $k->placeGroupKey();
            $payload = $groupPayloadByKey[$key] ?? null;
            if ($payload) {
                $meta = $payload['meta_map']->get($k->id);
                $result[$k->id] = [
                    'visit_order'          => $payload['order_map'][$k->id] ?? 1,
                    'visit_total_at_place' => $payload['total'],
                    'is_different_officer' => $meta['is_different_officer'] ?? false,
                    'continuation_note'    => $meta['continuation_note'] ?? null,
                    'same_place_visits'    => $payload['items'],
                ];
            } else {
                $result[$k->id] = [
                    'visit_order'          => 1,
                    'visit_total_at_place' => 1,
                    'is_different_officer' => false,
                    'continuation_note'    => null,
                    'same_place_visits'    => [],
                ];
            }
        }

        return $result;
    }

    /**
     * Build same-place visit history summary for a single Kunjungan record.
     */
    public static function getSamePlaceHistoryForVisit(Kunjungan $kunjungan, ?User $viewer = null): array
    {
        $map = self::buildSamePlaceHistoryMap(collect([$kunjungan]), $viewer);

        return $map[$kunjungan->id] ?? [
            'visit_order'          => 1,
            'visit_total_at_place' => 1,
            'same_place_visits'    => [],
        ];
    }
}
