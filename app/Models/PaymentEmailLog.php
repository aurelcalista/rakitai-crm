<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PaymentEmailLog extends Model
{
    public const TYPE_RECEIPT = 'payment_receipt';

    public const STATUS_PENDING = 'pending';
    public const STATUS_SENT    = 'sent';
    public const STATUS_FAILED  = 'failed';
    public const STATUS_SKIPPED = 'skipped';

    protected $fillable = [
        'transaksi_id',
        'email_type',
        'recipient_email',
        'status',
        'error_message',
        'attempt_count',
        'triggered_by',
        'sent_at',
    ];

    protected $casts = [
        'attempt_count' => 'integer',
        'sent_at'       => 'datetime',
    ];

    public function transaksi(): BelongsTo
    {
        return $this->belongsTo(Transaksi::class, 'transaksi_id');
    }

    public function triggeredBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'triggered_by');
    }
}
