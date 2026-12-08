<?php

namespace App\Models;

use App\Support\WhatsAppHelper;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

class EventParticipant extends Model
{
    public const STATUS_TERDAFTAR = 'terdaftar';
    public const STATUS_HADIR = 'hadir';

    protected $fillable = [
        'event_id',
        'prospek_id',
        'user_id',
        'nama',
        'email',
        'no_whatsapp',
        'participant_key',
        'asal_instansi',
        'asal_kelas',
        'prodi_id',
        'kelas',
        'status_kehadiran',
        'registered_at',
        'attended_at',
        'attendance_source',
        'qr_token_used',
        'notes',
        'created_by',
    ];

    protected $casts = [
        'registered_at' => 'datetime',
        'attended_at'   => 'datetime',
    ];

    protected static function booted(): void
    {
        static::saving(function (self $model) {
            if (!empty($model->no_whatsapp) && $model->no_whatsapp !== '-') {
                $model->no_whatsapp = WhatsAppHelper::formatForDatabase($model->no_whatsapp) ?: $model->no_whatsapp;
            }

            if (empty($model->participant_key)) {
                $model->participant_key = self::makeParticipantKey(
                    $model->no_whatsapp,
                    $model->prospek_id,
                    $model->email,
                    $model->nama
                );
            }
        });
    }

    /**
     * Build a canonical per-event participant identifier so database uniqueness
     * prevents duplicate check-ins or double registrations cleanly.
     */
    public static function makeParticipantKey(?string $whatsapp, ?int $prospekId = null, ?string $email = null, ?string $nama = null): string
    {
        $formattedWa = $whatsapp ? WhatsAppHelper::formatForDatabase($whatsapp) : null;
        if (!empty($formattedWa)) {
            return 'wa:' . preg_replace('/[^0-9+]/', '', $formattedWa);
        }

        if (!empty($email)) {
            return 'email:' . strtolower(trim($email));
        }

        if (!empty($prospekId)) {
            return 'prospek:' . $prospekId;
        }

        return 'name:' . Str::slug((string) $nama ?: Str::random(8));
    }

    public function scopeAttended($query)
    {
        return $query->where('status_kehadiran', self::STATUS_HADIR);
    }

    public function event(): BelongsTo
    {
        return $this->belongsTo(Event::class, 'event_id');
    }

    public function prospek(): BelongsTo
    {
        return $this->belongsTo(Prospek::class, 'prospek_id');
    }

    public function prodi(): BelongsTo
    {
        return $this->belongsTo(Prodi::class, 'prodi_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
