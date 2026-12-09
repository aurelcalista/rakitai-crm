<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Support\Str;

class Event extends Model
{
    use HasFactory;

    protected $fillable = [
        'name',
        'nama',
        'type_id',
        'tanggal',
        'waktu_mulai',
        'waktu_selesai',
        'tanggal_mulai',
        'tanggal_selesai',
        'lokasi',
        'deskripsi',
        'eo_id',
        'penanggung_jawab_id',
        'status',
        'dokumentasi',
        'absen_peserta',
        'jumlah_peserta',
        'jumlah_calon_mahasiswa',
        'hasil_capaian',
        'evaluasi_catatan',
        'dosen_id',
        'dosen_pemateri',
        'prodi_id',
        'sekolah_id',
        'perusahaan_id',
        'qr_code',
        'academic_year_id',
        'jenis_institusi',
        'nama_institusi',
        'alamat',
        'pic_name',
        'pic_whatsapp',
        'takeover_by_id',
        'takeover_at',
    ];

    protected $appends = [
        'effective_registered_count',
        'attended_count',
        'absent_count',
        'attendance_percentage',
    ];

    protected static function booted()
    {
        static::saving(function ($model) {
            if (!empty($model->pic_whatsapp)) {
                $model->pic_whatsapp = \App\Support\WhatsAppHelper::formatForDatabase($model->pic_whatsapp);
            }
        });

        static::creating(function ($model) {
            if (!$model->nama && $model->name) {
                $model->nama = $model->name;
            }
            if (!$model->name && $model->nama) {
                $model->name = $model->nama;
            }
            if (!$model->tanggal_mulai && $model->tanggal) {
                $tglStr = $model->tanggal instanceof \Carbon\Carbon ? $model->tanggal->format('Y-m-d') : (string)$model->tanggal;
                $mulaiTime = $model->waktu_mulai ? (is_string($model->waktu_mulai) ? $model->waktu_mulai : '08:00') : '08:00';
                $model->tanggal_mulai = $tglStr . ' ' . (strlen($mulaiTime) === 5 ? $mulaiTime . ':00' : $mulaiTime);
            }
            if (!$model->tanggal_selesai && $model->tanggal) {
                $tglStr = $model->tanggal instanceof \Carbon\Carbon ? $model->tanggal->format('Y-m-d') : (string)$model->tanggal;
                $selesaiTime = $model->waktu_selesai ? (is_string($model->waktu_selesai) ? $model->waktu_selesai : '17:00') : '17:00';
                $model->tanggal_selesai = $tglStr . ' ' . (strlen($selesaiTime) === 5 ? $selesaiTime . ':00' : $selesaiTime);
            }
            if (empty($model->lokasi)) {
                $model->lokasi = '-';
            }
            if (!$model->qr_code) {
                $model->qr_code = self::generateUniqueQrToken($model);
            }
            if (!$model->academic_year_id) {
                $aktif = TahunAkademik::getAktif();
                if ($aktif) {
                    $model->academic_year_id = $aktif->id;
                }
            }
        });
    }

    /**
     * Generate a unique session QR token for the event attendance.
     */
    public static function generateUniqueQrToken(?Event $model = null): string
    {
        $uniquePart = Str::random(12);
        $datePart = now()->format('Ymd');
        return 'EVT-QR-' . $datePart . '-' . strtoupper($uniquePart);
    }

    protected $casts = [
        'tanggal' => 'date:Y-m-d',
        'waktu_mulai' => 'datetime:H:i',
        'waktu_selesai' => 'datetime:H:i',
        'takeover_at' => 'datetime',
        'jumlah_peserta' => 'integer',
        'jumlah_calon_mahasiswa' => 'integer',
    ];

    /**
     * Get the designated person in charge (Penanggung Jawab).
     */
    public function penanggungJawab(): BelongsTo
    {
        return $this->belongsTo(User::class, 'penanggung_jawab_id');
    }

    /**
     * Readable label for penanggung jawab.
     */
    public function getPenanggungJawabLabelAttribute(): string
    {
        if ($this->penanggungJawab) {
            return $this->penanggungJawab->name;
        }
        if ($this->relationLoaded('spvs') && $this->spvs->isNotEmpty()) {
            return $this->spvs->pluck('name')->implode(', ');
        }
        return $this->eo?->name ?? '-';
    }

    /**
     * Readable label for executing team (SPVs + Sales).
     */
    public function getTimPelaksanaLabelAttribute(): string
    {
        $names = [];
        if ($this->relationLoaded('spvs') && $this->spvs->isNotEmpty()) {
            foreach ($this->spvs as $spv) {
                $names[] = $spv->name . ' (SPV)';
            }
        }
        if ($this->relationLoaded('sales') && $this->sales->isNotEmpty()) {
            foreach ($this->sales as $s) {
                $names[] = $s->name . ' (Sales)';
            }
        }
        return !empty($names) ? implode(', ', $names) : ($this->penanggung_jawab_label ?: '-');
    }

    /**
     * Get the user who took over the event responsibility.
     */
    public function takeoverBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'takeover_by_id');
    }

    /**
     * Get the EO (Creator) of the event.
     */
    public function eo(): BelongsTo
    {
        return $this->belongsTo(User::class, 'eo_id');
    }

    /**
     * Get the Dosen Pemateri of the event.
     */
    public function dosen(): BelongsTo
    {
        return $this->belongsTo(User::class, 'dosen_id');
    }

    /**
     * Get the Prodi of the event.
     */
    public function prodi(): BelongsTo
    {
        return $this->belongsTo(Prodi::class, 'prodi_id');
    }

    /**
     * Get the Sekolah target.
     */
    public function sekolah(): BelongsTo
    {
        return $this->belongsTo(Sekolah::class, 'sekolah_id');
    }

    /**
     * Get the Perusahaan target.
     */
    public function perusahaan(): BelongsTo
    {
        return $this->belongsTo(Perusahaan::class, 'perusahaan_id');
    }

    /**
     * Get the master data type of the event.
     */
    public function type(): BelongsTo
    {
        return $this->belongsTo(MasterData::class, 'type_id');
    }

    /**
     * Get the SPVs assigned to this event.
     */
    public function spvs(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'event_spv', 'event_id', 'spv_id')->withTimestamps();
    }

    /**
     * Get the Sales assigned to this event.
     */
    public function sales(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'event_sales', 'event_id', 'sales_id')
            ->withPivot(['assigned_by_spv_id', 'google_event_id'])
            ->withTimestamps();
    }

    /**
     * Get the kunjungans associated with this event.
     */
    public function kunjungans()
    {
        return $this->hasMany(Kunjungan::class, 'event_id');
    }

    public function participants()
    {
        return $this->hasMany(EventParticipant::class, 'event_id')
            ->orderByDesc('attended_at')
            ->orderByDesc('registered_at')
            ->orderByDesc('id');
    }

    public function attendedParticipants()
    {
        return $this->hasMany(EventParticipant::class, 'event_id')
            ->where('status_kehadiran', EventParticipant::STATUS_HADIR);
    }

    public function sourceProspeks()
    {
        return $this->hasMany(Prospek::class, 'source_event_id');
    }

    public function getEffectiveRegisteredCountAttribute(): int
    {
        $participantCount = array_key_exists('participants_count', $this->attributes)
            ? (int) $this->attributes['participants_count']
            : ($this->relationLoaded('participants') ? $this->participants->count() : $this->participants()->count());

        if ($participantCount > 0) {
            return $participantCount;
        }

        // Preserve legacy manual jumlah_peserta when no participant records exist yet
        return (int) ($this->attributes['jumlah_peserta'] ?? 0);
    }

    public function getAttendedCountAttribute(): int
    {
        if (array_key_exists('attended_participants_count', $this->attributes)) {
            return (int) $this->attributes['attended_participants_count'];
        }

        if ($this->relationLoaded('attendedParticipants')) {
            return $this->attendedParticipants->count();
        }

        if ($this->relationLoaded('participants')) {
            return $this->participants->where('status_kehadiran', EventParticipant::STATUS_HADIR)->count();
        }

        return $this->attendedParticipants()->count();
    }

    public function getAbsentCountAttribute(): int
    {
        return max(0, $this->effective_registered_count - $this->attended_count);
    }

    public function getAttendancePercentageAttribute(): float
    {
        $registered = $this->effective_registered_count;
        if ($registered <= 0) {
            return 0.0;
        }

        return round(($this->attended_count / $registered) * 100, 1);
    }

    public function getEffectiveCalonMahasiswaCountAttribute(): int
    {
        $manual = (int) ($this->attributes['jumlah_calon_mahasiswa'] ?? 0);
        $linked = array_key_exists('linked_prospeks_count', $this->attributes)
            ? (int) $this->attributes['linked_prospeks_count']
            : $this->participants()->whereNotNull('prospek_id')->count();

        return max($manual, $linked);
    }
}
