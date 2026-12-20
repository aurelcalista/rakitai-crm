<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PmbDokumenLog extends Model
{
    use HasFactory;

    public const ACTION_UPLOAD = 'upload';
    public const ACTION_REPLACE = 'replace';
    public const ACTION_DELETE = 'delete';
    public const ACTION_APPROVE = 'approve';
    public const ACTION_REJECT = 'reject';

    public const ACTION_LABELS = [
        self::ACTION_UPLOAD  => 'Upload Dokumen',
        self::ACTION_REPLACE => 'Ganti Dokumen',
        self::ACTION_DELETE  => 'Hapus Dokumen',
        self::ACTION_APPROVE => 'Dokumen Diterima',
        self::ACTION_REJECT  => 'Dokumen Ditolak',
    ];

    public $timestamps = false;

    protected $table = 'pmb_dokumen_logs';

    protected $fillable = [
        'prospek_id',
        'dokumen_id',
        'jenis_dokumen',
        'action',
        'actor_id',
        'actor_role',
        'old_file_name',
        'new_file_name',
        'old_status',
        'new_status',
        'note',
        'created_at',
    ];

    protected $casts = [
        'created_at' => 'datetime',
    ];

    public function prospek(): BelongsTo
    {
        return $this->belongsTo(Prospek::class, 'prospek_id');
    }

    public function dokumen(): BelongsTo
    {
        return $this->belongsTo(PmbDokumenPendaftar::class, 'dokumen_id');
    }

    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_id');
    }

    public function getActionLabelAttribute(): string
    {
        return self::ACTION_LABELS[$this->action] ?? ucfirst((string) $this->action);
    }
}
