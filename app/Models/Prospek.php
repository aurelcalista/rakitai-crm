<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Prospek extends Model
{
    use HasFactory, SoftDeletes;

    public const SOURCE_PRESENSI_SISWA = 'Presensi Siswa';

    protected $fillable = [
        'user_id', 'name', 'email', 'no_registrasi', 'gelombang', 'type', 'category', 'pic', 'pic_phone', 'whatsapp', 'wa_ortu',
        'status', 'status_formulir', 'status_berkas', 'status_ujian', 'nilai_ujian', 'tanggal_ujian',
        'stage_number', 'notes',
        'wilayah_id', 'sales_id', 'cs_id', 'owner_id', 'source', 'source_event_id', 'agent',
        'sekolah_id', 'asal_kelas', 'perusahaan_id', 'prodi_id', 'prodi_lainnya', 'prodi_pilihan_2_id',
        'berkas_data', 'form_data',
        'lost_reason', 'lost_note',
        'follow_up_count', 'active_follow_up_count',
        'handover_at', 'academic_year_id', 'tahun_akademik', 'kelas',
        'status_takeover', 'takeover_by_id', 'takeover_at',
        'deleted_by',
    ];

    protected $casts = [
        'handover_at' => 'datetime',
        'takeover_at' => 'datetime',
        'tanggal_ujian' => 'datetime',
        'deleted_at' => 'datetime',
        'berkas_data' => 'array',
        'form_data' => 'array',
        'nilai_ujian' => 'float',
    ];

    protected static function booted()
    {
        static::saving(function ($prospek) {
            if (empty($prospek->type)) {
                $prospek->type = 'Inbound';
            }
            if (empty($prospek->pic)) {
                $prospek->pic = $prospek->name;
            }

            // Bersihkan nomor WhatsApp jika diinput dalam format link wa.me atau format belum standar
            if (!empty($prospek->wa_ortu)) {
                if (preg_match('/wa\.me\/([0-9+]+)/i', $prospek->wa_ortu, $m)) {
                    $prospek->wa_ortu = $m[1];
                }
                $prospek->wa_ortu = \App\Support\WhatsAppHelper::formatForDatabase($prospek->wa_ortu);
            }
            if (!empty($prospek->whatsapp)) {
                if (preg_match('/wa\.me\/([0-9+]+)/i', $prospek->whatsapp, $m)) {
                    $prospek->whatsapp = $m[1];
                }
                $prospek->whatsapp = \App\Support\WhatsAppHelper::formatForDatabase($prospek->whatsapp);
                if (empty($prospek->pic_phone)) {
                    $prospek->pic_phone = $prospek->whatsapp;
                }
            }

            // Keep the legacy string column in sync with the active TA when creating
            if (empty($prospek->tahun_akademik)) {
                $aktivNama = \App\Services\AkademikService::getAktifNama();
                if ($aktivNama) {
                    $prospek->tahun_akademik = $aktivNama;
                }
            }
            if (empty($prospek->academic_year_id)) {
                $aktifTa = \App\Models\TahunAkademik::getAktif();
                if ($aktifTa) {
                    $prospek->academic_year_id = $aktifTa->id;
                }
            }

            // Presensi Siswa dan PMB Online / Form Pendaftaran Online tidak boleh otomatis menugaskan Sales sekolah
            $isOnlinePmb = ($prospek->category === 'PMB Online') || ($prospek->source === 'Website PMB') || !empty($prospek->user_id);
            if ($prospek->source !== self::SOURCE_PRESENSI_SISWA && $prospek->source !== 'Presensi Siswa' && !$isOnlinePmb) {
                if (empty($prospek->sales_id) && empty($prospek->cs_id)) {
                    if ($prospek->sekolah_id) {
                        $sekolah = Sekolah::find($prospek->sekolah_id);
                        if ($sekolah && $sekolah->sales_id) {
                            $prospek->sales_id = $sekolah->sales_id;
                        }
                    } elseif ($prospek->perusahaan_id) {
                        $perusahaan = Perusahaan::find($prospek->perusahaan_id);
                        if ($perusahaan && $perusahaan->sales_id) {
                            $prospek->sales_id = $perusahaan->sales_id;
                        }
                    }
                }
            }

            // Logic Reset Follow-up: Jika prospek dipindahtangankan (sales_id / owner_id / cs_id),
            // hitungan sentuhan aktif di-reset ke 0 bagi penangan baru.
            // Riwayat follow-up lama tetap utuh di tabel follow_ups.
            if ($prospek->exists && ($prospek->isDirty('sales_id') || $prospek->isDirty('owner_id') || $prospek->isDirty('cs_id'))) {
                $prospek->active_follow_up_count = 0;
            }

            // Auto-handover to CS when CRM prospect with Sales enters handover stages
            if ($prospek->isHandoverStage() && !empty($prospek->sales_id)) {
                if (is_null($prospek->cs_id) || empty($prospek->handover_at)) {
                    $cs = self::findAvailableCs($prospek->wilayah_id);
                    if ($cs) {
                        $prospek->cs_id = $cs->id;
                        $prospek->active_follow_up_count = 0; // Reset follow-up for CS
                        $prospek->handover_at = now();
                    }
                }
            }
        });

        static::creating(function ($model) {
            if (!$model->academic_year_id) {
                $aktif = TahunAkademik::getAktif();
                if ($aktif) {
                    $model->academic_year_id = $aktif->id;
                }
            }
        });

        static::created(function ($prospek) {
            try {
                $auth = auth()->user();
                $actorName = $auth ? "{$auth->name} ({$auth->role})" : "Sistem";
                $sekolahName = $prospek->sekolah?->nama ?? $prospek->perusahaan?->nama ?? '';
                $infoText = $sekolahName ? " ({$sekolahName})" : '';

                $sales = $prospek->sales ?? ($prospek->sales_id ? \App\Models\User::find($prospek->sales_id) : null);
                $spv = $sales?->supervisor ?? ($prospek->wilayah_id ? \App\Models\User::where('role', 'SPV')->where('wilayah_id', $prospek->wilayah_id)->first() : null);

                // 1. Jika prospek di-assign ke Sales oleh user lain (SPV, Admin, HM, EO)
                if ($sales && (!$auth || $auth->id !== (int)$sales->id)) {
                    $sales->notify(new \App\Notifications\CrmActivityNotification(
                        title: "Prospek Baru Ditugaskan",
                        message: "{$actorName} menugaskan prospek baru kepada Anda: {$prospek->name}{$infoText}.",
                        type: 'info',
                        link: '/prospek',
                        icon: '',
                        senderName: $auth?->name,
                        senderRole: $auth?->role,
                        action: 'prospek_assigned'
                    ));
                }

                // 2. Jika Sales membuat prospek sendiri, SPV-nya mendapatkan notifikasi
                if ($sales && $auth && $auth->id === (int)$sales->id && $spv) {
                    $spv->notify(new \App\Notifications\CrmActivityNotification(
                        title: "Prospek Baru dari Sales",
                        message: "Sales {$sales->name} menambahkan prospek baru: {$prospek->name}{$infoText}.",
                        type: 'info',
                        link: '/spv/prospek',
                        icon: '',
                        senderName: $sales->name,
                        senderRole: 'Sales',
                        action: 'prospek_created_sales'
                    ));
                }

                // 3. Jika Admin/HM membuat prospek, beri tahu SPV tim terkait juga
                if ($spv && $auth && in_array(strtoupper((string)$auth->role), ['ADMIN', 'HM']) && $auth->id !== $spv->id) {
                    $spv->notify(new \App\Notifications\CrmActivityNotification(
                        title: "Prospek Baru Ditambahkan ({$auth->role})",
                        message: "{$actorName} menambahkan prospek {$prospek->name}{$infoText} untuk tim Anda.",
                        type: 'info',
                        link: '/spv/prospek',
                        icon: '',
                        senderName: $auth->name,
                        senderRole: $auth->role,
                        action: 'prospek_created_admin'
                    ));
                }

                // 4. Notifikasi ke CS jika prospek langsung di-assign ke CS
                if ($prospek->cs_id && (!$auth || $auth->id !== (int)$prospek->cs_id)) {
                    $cs = \App\Models\User::find($prospek->cs_id);
                    if ($cs) {
                        $cs->notify(new \App\Notifications\CrmActivityNotification(
                            title: "Prospek Baru (CS)",
                            message: "{$actorName} menugaskan prospek baru: {$prospek->name}.",
                            type: 'info',
                            link: '/prospek',
                            icon: '',
                            senderName: $auth?->name,
                            senderRole: $auth?->role,
                            action: 'prospek_assigned_cs'
                        ));
                    }
                }
            } catch (\Throwable $e) {
                \Illuminate\Support\Facades\Log::warning('Error sending prospek created notification: ' . $e->getMessage());
            }
        });

        static::updated(function ($prospek) {
            try {
                $auth = auth()->user();
                $actorName = $auth ? "{$auth->name} ({$auth->role})" : 'Sistem';

                // Log handover to Timeline if it just happened
                if ($prospek->wasChanged('cs_id') && $prospek->cs_id) {
                    $cs = \App\Models\User::find($prospek->cs_id);
                    \App\Models\ProspekTimeline::create([
                        'prospek_id' => $prospek->id,
                        'user_id' => $cs?->id,
                        'title' => 'Handover',
                        'notes' => 'Prospek dialihkan ke CS: ' . ($cs?->name ?? 'CS Staff'),
                        'time' => now(),
                    ]);

                    // 1. Notifikasi ke CS penerima pelimpahan
                    if ($cs && (!$auth || $auth->id !== $cs->id)) {
                        $cs->notify(new \App\Notifications\CrmActivityNotification(
                            title: "Pelimpahan Prospek (Handover CS)",
                            message: "Prospek '{$prospek->name}' telah dilimpahkan ke Anda untuk tahapan formulir/pendaftaran.",
                            type: 'warning',
                            link: '/prospek',
                            icon: '',
                            senderName: $auth?->name,
                            senderRole: $auth?->role,
                            action: 'cs_handover'
                        ));
                    }

                    // 2. Notifikasi ke SPV yang membawahi Sales prospek ini
                    $sales = $prospek->sales ?? \App\Models\User::find($prospek->sales_id);
                    $spv = $sales?->supervisor;
                    if ($spv && (!$auth || $auth->id !== $spv->id)) {
                        $spv->notify(new \App\Notifications\CrmActivityNotification(
                            title: "Handover Prospek ke CS",
                            message: "Prospek '{$prospek->name}' (" . ($sales?->name ?? 'Sales') . ") masuk tahap Formulir dan dilimpahkan ke CS " . ($cs?->name ?? 'Staff CS') . ".",
                            type: 'info',
                            link: '/spv/prospek',
                            icon: '',
                            senderName: $sales?->name,
                            senderRole: 'Sales',
                            action: 'cs_handover_spv'
                        ));
                    }
                }

                // Notifikasi pengalihan sales_id ke Sales baru
                if ($prospek->wasChanged('sales_id') && $prospek->sales_id) {
                    $newSales = \App\Models\User::find($prospek->sales_id);
                    if ($newSales && (!$auth || $auth->id !== $newSales->id)) {
                        $newSales->notify(new \App\Notifications\CrmActivityNotification(
                            title: "Pengalihan Prospek",
                            message: "Prospek '{$prospek->name}' telah dialihkan kepada Anda oleh {$actorName}.",
                            type: 'info',
                            link: '/prospek',
                            icon: '',
                            senderName: $auth?->name,
                            senderRole: $auth?->role,
                            action: 'prospek_reassigned'
                        ));
                    }
                }

                // Notifikasi Status Prospek Berubah
                if ($prospek->wasChanged('status')) {
                    $newStatus = strtoupper((string)$prospek->status);
                    $sales = $prospek->sales ?? \App\Models\User::find($prospek->sales_id);
                    $spv = $sales?->supervisor ?? ($prospek->wilayah_id ? \App\Models\User::where('role', 'SPV')->where('wilayah_id', $prospek->wilayah_id)->first() : null);

                    if ($newStatus === 'LUNAS') {
                        // Closing LUNAS: SPV & HM
                        if ($spv && (!$auth || $auth->id !== $spv->id)) {
                            $spv->notify(new \App\Notifications\CrmActivityNotification(
                                title: "Closing Berhasil!",
                                message: "Selamat! Prospek '{$prospek->name}' berhasil LUNAS melalui {$actorName}.",
                                type: 'success',
                                link: '/spv/pipeline',
                                icon: '',
                                senderName: $actorName,
                                senderRole: $auth?->role ?? 'Sales',
                                action: 'closing_lunas'
                            ));
                        }

                        $hms = \App\Models\User::where('role', 'HM')->where('status', 'Aktif')->get();
                        foreach ($hms as $hm) {
                            if (!$auth || $auth->id !== $hm->id) {
                                $hm->notify(new \App\Notifications\CrmActivityNotification(
                                    title: "Closing PMB Baru!",
                                    message: "{$actorName} berhasil closing calon mahasiswa '{$prospek->name}' (LUNAS).",
                                    type: 'success',
                                    link: '/hm/pipeline',
                                    icon: '',
                                    senderName: $actorName,
                                    senderRole: $auth?->role ?? 'Sales',
                                    action: 'closing_lunas_hm'
                                ));
                            }
                        }
                    } elseif ($newStatus === 'DINGIN') {
                        // Status DINGIN: SPV diberi tahu
                        if ($spv && (!$auth || $auth->id !== $spv->id)) {
                            $spv->notify(new \App\Notifications\CrmActivityNotification(
                                title: "Prospek Ditandai Dingin",
                                message: "Prospek '{$prospek->name}' ditandai DINGIN oleh {$actorName}.",
                                type: 'warning',
                                link: '/spv/prospek',
                                icon: '',
                                senderName: $actorName,
                                senderRole: $auth?->role ?? 'Staff',
                                action: 'prospek_dingin'
                            ));
                        }
                    } else {
                        // Status tahap lainnya (KONTAK, HANGAT, PANAS, BERKAS)
                        // Jika Sales/CS mengubah, beri tahu SPV
                        if ($spv && (!$auth || $auth->id !== $spv->id)) {
                            $spv->notify(new \App\Notifications\CrmActivityNotification(
                                title: "Prospek Masuk Tahap {$prospek->status}",
                                message: "{$actorName} memperbarui status '{$prospek->name}' ke tahap {$prospek->status}.",
                                type: 'info',
                                link: '/spv/pipeline',
                                icon: '',
                                senderName: $actorName,
                                senderRole: $auth?->role ?? 'Staff',
                                action: 'prospek_status_update'
                            ));
                        }

                        // Jika SPV mengubah status, beri tahu Sales yang menangani
                        if ($sales && $auth && $auth->id === (int)$spv?->id) {
                            $sales->notify(new \App\Notifications\CrmActivityNotification(
                                title: "Status Prospek Diperbarui",
                                message: "Supervisor {$actorName} memperbarui status '{$prospek->name}' ke {$prospek->status}.",
                                type: 'info',
                                link: '/pipeline',
                                icon: '',
                                senderName: $actorName,
                                senderRole: 'SPV',
                                action: 'prospek_status_update_by_spv'
                            ));
                        }
                    }
                }
            } catch (\Throwable $e) {
                \Illuminate\Support\Facades\Log::warning('Error sending prospek updated notification: ' . $e->getMessage());
            }
        });

        static::deleted(function ($prospek) {
            try {
                $auth = auth()->user();
                $actorName = $auth ? "{$auth->name}" : 'Sistem';
                $sales = $prospek->sales ?? ($prospek->sales_id ? \App\Models\User::find($prospek->sales_id) : null);
                $spv = $sales?->supervisor ?? ($prospek->wilayah_id ? \App\Models\User::where('role', 'SPV')->where('wilayah_id', $prospek->wilayah_id)->first() : null);

                if ($spv && (!$auth || $auth->id !== $spv->id)) {
                    $spv->notify(new \App\Notifications\CrmActivityNotification(
                        title: "Prospek Dihapus",
                        message: "{$actorName} telah menghapus data prospek '{$prospek->name}'.",
                        type: 'danger',
                        link: '/spv/prospek',
                        icon: '',
                        senderName: $actorName,
                        senderRole: $auth?->role ?? 'Staff',
                        action: 'prospek_deleted'
                    ));
                }

                if ($sales && $auth && $auth->id !== (int)$sales->id) {
                    $sales->notify(new \App\Notifications\CrmActivityNotification(
                        title: "Prospek Dihapus",
                        message: "{$actorName} telah menghapus data prospek '{$prospek->name}' dari penugasan Anda.",
                        type: 'warning',
                        link: '/prospek',
                        icon: '',
                        senderName: $actorName,
                        senderRole: $auth?->role ?? 'Staff',
                        action: 'prospek_deleted_sales'
                    ));
                }
            } catch (\Throwable $e) {
                \Illuminate\Support\Facades\Log::warning('Error sending prospek deleted notification: ' . $e->getMessage());
            }
        });
    }

    public const ACTIVE_STAGES = [
        'BARU',
        'KONTAK',
        'PROSPEK',
        'HOT PROSPEK',
        'FORMULIR',
        'BERKAS',
        'CLOSING',
        'LUNAS',
        'NO RESPON',
        'HANGAT',
        'PANAS',
        'DINGIN',
        'CANCEL',
    ];

    public const PIPELINE_8_STAGES = [
        'BARU',
        'KONTAK',
        'PROSPEK',
        'HOT PROSPEK',
        'FORMULIR',
        'BERKAS',
        'LUNAS',
        'NO RESPON',
    ];

    /**
     * Get active prospect statuses dynamically from Data Master (MasterData type = 'status_prospek').
     * Fallbacks gracefully to ACTIVE_STAGES if MasterData is not available.
     *
     * @return string[]
     */
    public static function getActiveStages(): array
    {
        try {
            $stages = \App\Models\MasterData::where('type', 'status_prospek')
                ->where('status', 'Aktif')
                ->orderBy('id', 'asc')
                ->pluck('nama')
                ->toArray();

            if (!empty($stages)) {
                return $stages;
            }
        } catch (\Throwable $e) {
            // Fallback on database error or migration
        }

        return self::ACTIVE_STAGES;
    }

    /**
     * Get pipeline stages dynamically from Data Master.
     * If role is 'sales', optionally filters out LUNAS if handled exclusively by CS.
     *
     * @param string|null $role
     * @return string[]
     */
    public static function getPipelineStages(?string $role = null): array
    {
        return self::getActiveStages();
    }

    /**
     * Get a dynamic mapping of stage names to numeric order (1-indexed).
     *
     * @return array<string, int>
     */
    public static function getDynamicStagesMap(): array
    {
        $stages = self::getActiveStages();
        $map = [];
        $index = 1;
        foreach ($stages as $stage) {
            $map[$stage] = $index;
            $map[strtoupper($stage)] = $index;
            $index++;
        }

        // Merge with legacy stages map for backward compatibility
        return array_merge(self::STAGES, $map);
    }


    /**
     * 10 Opsi Baku Dropdown Sumber Informasi Resmi PRD Bab 8.1.1
     */
    public const SOURCES = [
        'Teman/Keluarga/Saudara',
        'Sekolah',
        'Sosial Media (Facebook, Instagram, X)',
        'Website CIC',
        'Brosur/Poster',
        'Sekretariat Kampus (Walk-in)',
        'Pameran/Expo/University Day',
        'Acara Kampus',
        'MGBK/Miniclass',
        'Spanduk/Baliho',
        'Presensi Siswa',
        'Lainnya',
    ];

    /**
     * 8 Status Pipeline Standar PMB & Backward-Compatibility Map
     */
    public const STAGES = [
        // 8 Pipeline Wajib Resmi PMB TA 2027/2028 + CLOSING & CANCEL
        'BARU'                => 1,
        'KONTAK'              => 2,
        'PROSPEK'             => 3,
        'HOT PROSPEK'         => 4,
        'FORMULIR'            => 5,
        'BERKAS'              => 6,
        'CLOSING'             => 7,
        'LUNAS'               => 8,
        'NO RESPON'           => 9,
        'CANCEL'              => 10,

        // Legacy / Backward Compatibility
        'HANGAT'              => 3,
        'PANAS'               => 4,
        'DINGIN'              => 9,
        'Hot Prospek'         => 4,
        'Prospek'             => 3,
        'No Respon'           => 9,
        'Baru'                => 1,
        'Lead In'             => 1,
        'Cold Lead'           => 1,
        'Interested'          => 2,
        'Follow Up 1'         => 2,
        'Follow Up'           => 3,
        'Warm Lead'           => 3,
        'Hot Lead'            => 4,
        'Negosiasi'           => 4,
        'Beli Formulir'       => 5,
        'Mendaftar'           => 5,
        'Lulus Tes'           => 6,
        'Pembayaran Termin 1' => 7,
        'Closing (Lunas)'     => 7,
        'Closing'             => 7,
        'Lost'                => 8,
        'Ditolak/Batal'       => 8,
        'Ditolak / Batal'     => 8,
    ];

    /**
     * Syarat Maba Lunas: Pembayaran Formulir + Pembayaran Termin 1 (Status 07 LUNAS)
     * Beli formulir saja TIDAK dihitung lunas.
     */
    public function isMabaLunas(): bool
    {
        $transaksis = $this->relationLoaded('transaksis')
            ? $this->transaksis
            : ($this->exists ? $this->transaksis()->get() : collect());

        $hasFormulir = $transaksis->contains('jenis', 'Beli Formulir');
        $hasTermin1  = $transaksis->contains('jenis', 'Pembayaran Termin 1');

        // Syarat mutlak: Formulir + Termin 1
        if ($hasFormulir && $hasTermin1) {
            return true;
        }

        // Jika status LUNAS dan sudah ada bukti pembayaran Termin 1
        if (strtoupper($this->status) === 'LUNAS' && $hasTermin1) {
            return true;
        }

        return false;
    }

    public const LOST_REASONS = [
        'Tidak tertarik',
        'Tidak dapat dihubungi',
        'Membatalkan',
        'Memilih kampus lain',
        'Lainnya',
    ];

    /**
     * Dapatkan nama calon mahasiswa / prospek aktual (individu/siswa/pic).
     * Jika tipe Sekolah dan PIC terisi, nama prospek aktual adalah PIC (nama siswa).
     */
    public function getCamabaNameAttribute(): string
    {
        if ($this->type === 'Sekolah' && !empty($this->pic) && $this->pic !== '-') {
            return $this->pic;
        }

        if ($this->type === 'Corporate' && !empty($this->pic) && $this->pic !== '-') {
            return $this->pic;
        }

        return $this->name ?? $this->pic ?? 'Calon Mahasiswa';
    }

    /**
     * Dapatkan nama sekolah atau institusi asal.
     */
    public function getSekolahNamaAttribute(): string
    {
        return $this->sekolah?->nama 
            ?? ($this->type === 'Sekolah' && !empty($this->name) && $this->name !== $this->pic ? $this->name : ($this->perusahaan?->nama ?? '-'));
    }

    /**
     * Check if the given user is the active Sales handler of this prospect.
     */
    public function isHandledBySales(\App\Models\User $user): bool
    {
        return $this->sales_id === $user->id;
    }

    /**
     * Check if the given user is the active CS handler of this prospect.
     */
    public function isHandledByCs(\App\Models\User $user): bool
    {
        return $this->cs_id === $user->id;
    }

    /**
     * Determine the current active handler role label.
     */
    public function activeHandlerLabel(): string
    {
        // If taken over via Presensi Siswa / takeover action
        if ($this->takeover_by_id && $this->takeoverBy) {
            return $this->takeoverBy->role . ' — ' . $this->takeoverBy->name;
        }
        // If handed over to CS, CS is the active handler
        if ($this->cs_id && $this->cs) {
            return 'CS — ' . $this->cs->name;
        }
        if ($this->sales_id && $this->sales) {
            return 'Sales — ' . $this->sales->name;
        }
        return 'Belum Ada';
    }

    /**
     * Check if the user is the currently active handler.
     */
    public function isActiveHandler(\App\Models\User $user): bool
    {
        if ($this->takeover_by_id) {
            return $this->takeover_by_id === $user->id;
        }
        if ($this->cs_id) {
            return $this->isHandledByCs($user);
        }
        return $this->isHandledBySales($user);
    }

    /**
     * Find available active CS user, prioritized by Wilayah or balanced workload.
     */
    public static function findAvailableCs(?int $wilayahId = null): ?User
    {
        $cs = null;
        if ($wilayahId) {
            $wilayah = Wilayah::find($wilayahId);
            $parentWilayahId = $wilayah?->parent_id ?: $wilayahId;
            $cs = User::where('role', 'CS')
                ->where('status', 'Aktif')
                ->where(function ($q) use ($wilayahId, $parentWilayahId) {
                    $q->where('wilayah_id', $wilayahId)
                      ->orWhere('wilayah_id', $parentWilayahId)
                      ->orWhereHas('activeWilayahes', function ($wq) use ($wilayahId, $parentWilayahId) {
                          $wq->whereIn('wilayah_id', array_filter([$wilayahId, $parentWilayahId]));
                      });
                })
                ->first();
        }

        if (!$cs) {
            $cs = User::where('role', 'CS')
                ->where('status', 'Aktif')
                ->withCount(['csProspeks' => function ($q) {
                    $q->whereNotIn('status', ['LUNAS', 'DINGIN', 'CANCEL']);
                }])
                ->orderBy('cs_prospeks_count', 'asc')
                ->orderBy('id', 'asc')
                ->first();
        }

        if (!$cs) {
            $cs = User::where('role', 'CS')->where('status', 'Aktif')->first();
        }

        return $cs;
    }

    /**
     * Check if the prospect originated from the student visit attendance form.
     */
    public function isPresensiSiswa(): bool
    {
        return $this->source === self::SOURCE_PRESENSI_SISWA 
            || $this->source === 'Presensi Siswa'
            || str_contains(strtolower($this->source ?? ''), 'presensi');
    }

    /**
     * Check if the prospect has entered the handover stage (Tahap 05 FORMULIR s.d 08 LUNAS).
     */
    public function isHandoverStage(): bool
    {
        $status = strtoupper(trim($this->status ?? ''));
        $cleanStatus = trim(preg_replace('/^\d+[\s\-_.]*/', '', $status));

        $nonHandoverStatuses = [
            'BARU', 'KONTAK', 'PROSPEK', 'HOT PROSPEK', 'HANGAT', 'PANAS', 'DINGIN', 'NO RESPON', 'CANCEL',
            'PRESENTATION', 'LEAD IN', 'COLD LEAD', 'INTERESTED', 'FOLLOW UP 1', 'FOLLOW UP', 'WARM LEAD', 'HOT LEAD',
            'NEGOSIASI', 'LOST', 'DITOLAK/BATAL', 'DITOLAK / BATAL'
        ];

        if (in_array($status, $nonHandoverStatuses) || in_array($cleanStatus, $nonHandoverStatuses)) {
            return false;
        }

        $handoverStatuses = [
            'FORMULIR',
            'BERKAS',
            'CLOSING',
            'LUNAS',
            'BELI FORMULIR',
            'MENDAFTAR',
            'LULUS TES',
            'PEMBAYARAN TERMIN 1',
            'CLOSING (LUNAS)',
        ];

        if (in_array($cleanStatus, $handoverStatuses) || in_array($status, $handoverStatuses)) {
            return true;
        }

        $stageNumber = (int) $this->stage_number;
        return $stageNumber >= 5 && $stageNumber <= 8;
    }

    public function academicYear()
    {
        return $this->belongsTo(TahunAkademik::class, 'academic_year_id');
    }

    public function wilayah()
    {
        return $this->belongsTo(Wilayah::class);
    }

    public function sekolah()
    {
        return $this->belongsTo(Sekolah::class);
    }

    public function prodi()
    {
        return $this->belongsTo(Prodi::class, 'prodi_id');
    }

    public function perusahaan()
    {
        return $this->belongsTo(Perusahaan::class);
    }

    public function prodiPilihan2()
    {
        return $this->belongsTo(Prodi::class, 'prodi_pilihan_2_id');
    }

    public function user()
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function sales()
    {
        return $this->belongsTo(User::class, 'sales_id');
    }

    public function cs()
    {
        return $this->belongsTo(User::class, 'cs_id');
    }

    public function owner()
    {
        return $this->belongsTo(User::class, 'owner_id');
    }

    public function takeoverBy()
    {
        return $this->belongsTo(User::class, 'takeover_by_id');
    }

    public function followUps()
    {
        return $this->hasMany(FollowUp::class)->orderBy('tanggal', 'desc')->orderBy('id', 'desc');
    }

    public function latestFollowUp()
    {
        return $this->hasOne(FollowUp::class)->ofMany([
            'tanggal' => 'max',
            'id' => 'max',
        ]);
    }

    public function timelines()
    {
        return $this->hasMany(ProspekTimeline::class)->orderBy('time', 'desc')->orderBy('id', 'desc');
    }

    public function transaksis()
    {
        return $this->hasMany(Transaksi::class);
    }

    public function kunjungans()
    {
        return $this->hasMany(Kunjungan::class, 'prospek_id')
            ->orderBy('tanggal', 'desc')
            ->orderBy('waktu', 'desc')
            ->orderBy('id', 'desc');
    }

    public function latestKunjungan()
    {
        return $this->hasOne(Kunjungan::class, 'prospek_id')->ofMany([
            'tanggal' => 'max',
            'id' => 'max',
        ]);
    }

    public function deletedBy()
    {
        return $this->belongsTo(User::class, 'deleted_by');
    }

    public function voucherUsages()
    {
        return $this->hasMany(VoucherUsage::class)->orderByDesc('id');
    }

    public function activeDppVoucherUsage()
    {
        return $this->hasOne(VoucherUsage::class)
            ->whereIn('status', [VoucherUsage::STATUS_USED, VoucherUsage::STATUS_APPLIED])
            ->latestOfMany();
    }

    public function sourceEvent()
    {
        return $this->belongsTo(Event::class, 'source_event_id');
    }

    public function eventParticipations()
    {
        return $this->hasMany(EventParticipant::class, 'prospek_id');
    }

    public function dokumenPersyaratan()
    {
        return $this->hasMany(PmbDokumenPendaftar::class, 'prospek_id');
    }

    public function dokumenLogs()
    {
        return $this->hasMany(PmbDokumenLog::class, 'prospek_id')
            ->orderByDesc('created_at')
            ->orderByDesc('id');
    }

    /**
     * Get SLA status for CS Handover.
     */
    public function getSlaStatusAttribute()
    {
        if (!$this->cs_id || !$this->handover_at) {
            return 'N/A';
        }

        // Cek follow-up pertama dari CS
        $firstCsFollowUp = $this->followUps()
            ->where('user_id', $this->cs_id)
            ->orderBy('created_at', 'asc')
            ->first();

        if ($firstCsFollowUp) {
            // Cek apakah waktu follow-up <= 2 jam (120 menit) dari handover
            $diffMinutes = $this->handover_at->diffInMinutes($firstCsFollowUp->created_at);
            return $diffMinutes <= 120 ? 'Sesuai SLA' : 'Terlambat';
        }

        // Belum difollow-up, cek apakah sudah lewat 2 jam
        $diffMinutes = $this->handover_at->diffInMinutes(now());
        return $diffMinutes <= 120 ? 'Dalam SLA' : 'Terlambat';
    }

    /**
     * Scope to filter prospects belonging to a specific sales user.
     */
    public function scopeForSales($query, int $salesId)
    {
        return $query->where('sales_id', $salesId);
    }

    /**
     * Scope to filter prospects belonging to any sales under a supervisor.
     */
    public function scopeForSupervisor($query, int $supervisorId)
    {
        $subordinateIds = User::where('supervisor_id', $supervisorId)
            ->where('role', 'Sales')
            ->pluck('id');

        return $query->whereIn('sales_id', $subordinateIds);
    }

    /**
     * Generate a guaranteed unique PMB registration number (including soft-deleted rows).
     */
    public static function generateUniqueNoRegistrasi(?int $year = null): string
    {
        $year = $year ?: (int) date('Y');
        $prefix = "PMB-{$year}-";

        $existingNumbers = self::withTrashed()
            ->where('no_registrasi', 'like', $prefix . '%')
            ->pluck('no_registrasi');

        $maxSeq = 0;
        foreach ($existingNumbers as $code) {
            if (preg_match('/^PMB-\d{4}-(\d+)$/', (string) $code, $m)) {
                $maxSeq = max($maxSeq, (int) $m[1]);
            }
        }

        $nextSeq = max($maxSeq + 1, self::withTrashed()->whereYear('created_at', $year)->count() + 1);
        do {
            $candidate = $prefix . str_pad((string) $nextSeq, 4, '0', STR_PAD_LEFT);
            $nextSeq++;
        } while (self::withTrashed()->where('no_registrasi', $candidate)->exists());

        return $candidate;
    }

    /**
     * Scope: active prospects (not Lost, Lunas, or Cancel).
     */
    public function scopeActive($query)
    {
        return $query->whereNotIn('status', ['DINGIN', 'LUNAS', 'CANCEL']);
    }
}
