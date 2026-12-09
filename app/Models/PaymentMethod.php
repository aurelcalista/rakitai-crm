<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class PaymentMethod extends Model
{
    use HasFactory;

    public const CODE_ONLINE        = 'online';
    public const CODE_BANK_TRANSFER = 'bank_transfer';
    public const CODE_OFFLINE_CASH  = 'offline_cash';

    protected $fillable = [
        'code',
        'name',
        'category',
        'institution_name',
        'description',
        'instructions',
        'is_active',
        'requires_proof',
        'sort_order',
    ];

    protected $casts = [
        'is_active'      => 'boolean',
        'requires_proof' => 'boolean',
        'sort_order'     => 'integer',
    ];

    public function scopeActive($query)
    {
        return $query->where('is_active', true)->orderBy('sort_order')->orderBy('id');
    }

    public function scopeManualOrOffline($query)
    {
        return $query->whereIn('category', ['manual', 'offline']);
    }

    /**
     * Check if a payment method code is currently active.
     * Falls back safely to true when table hasn't been seeded yet.
     */
    public static function isMethodActive(string $code): bool
    {
        try {
            $method = static::where('code', $code)->first();
            if ($method) {
                return (bool) $method->is_active;
            }
        } catch (\Throwable $e) {
            return true;
        }

        return true;
    }
}
