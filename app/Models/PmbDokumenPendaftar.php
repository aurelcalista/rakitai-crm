<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PmbDokumenPendaftar extends Model
{
    use HasFactory;

    public const STATUS_BELUM_UPLOAD = 'belum_upload';
    public const STATUS_SUDAH_UPLOAD = 'sudah_upload';
    public const STATUS_MENUNGGU_VERIFIKASI = 'menunggu_verifikasi';
    public const STATUS_DITERIMA = 'diterima';
    public const STATUS_DITOLAK = 'ditolak';

    public const STATUS_LABELS = [
        self::STATUS_BELUM_UPLOAD        => 'Belum Upload',
        self::STATUS_SUDAH_UPLOAD        => 'Sudah Upload',
        self::STATUS_MENUNGGU_VERIFIKASI => 'Sudah Upload',
        self::STATUS_DITERIMA            => 'Sudah Upload',
        self::STATUS_DITOLAK             => 'Sudah Upload',
    ];

    protected $table = 'pmb_dokumen_pendaftars';

    protected $fillable = [
        'prospek_id',
        'jenis_dokumen',
        'original_name',
        'stored_name',
        'file_path',
        'disk',
        'mime_type',
        'file_size',
        'status',
        'rejection_note',
        'uploaded_by',
        'verified_by',
        'uploaded_at',
        'verified_at',
    ];

    protected $casts = [
        'file_size'   => 'integer',
        'uploaded_at' => 'datetime',
        'verified_at' => 'datetime',
    ];

    public function prospek(): BelongsTo
    {
        return $this->belongsTo(Prospek::class, 'prospek_id');
    }

    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }

    public function verifier(): BelongsTo
    {
        return $this->belongsTo(User::class, 'verified_by');
    }

    public function logs(): HasMany
    {
        return $this->hasMany(PmbDokumenLog::class, 'dokumen_id')->orderByDesc('created_at')->orderByDesc('id');
    }

    public function getStatusLabelAttribute(): string
    {
        return self::STATUS_LABELS[$this->status] ?? 'Menunggu Verifikasi';
    }

    public function isImage(): bool
    {
        $mime = strtolower((string) $this->mime_type);
        if (str_starts_with($mime, 'image/')) {
            return true;
        }
        $ext = strtolower(pathinfo((string) $this->original_name, PATHINFO_EXTENSION));
        return in_array($ext, ['jpg', 'jpeg', 'png'], true);
    }

    public function isPdf(): bool
    {
        $mime = strtolower((string) $this->mime_type);
        if ($mime === 'application/pdf') {
            return true;
        }
        $ext = strtolower(pathinfo((string) $this->original_name, PATHINFO_EXTENSION));
        return $ext === 'pdf';
    }
}
