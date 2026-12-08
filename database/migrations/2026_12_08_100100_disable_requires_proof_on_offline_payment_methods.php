<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('payment_methods')) {
            return;
        }

        DB::table('payment_methods')
            ->where('code', 'bank_transfer')
            ->update([
                'requires_proof' => false,
                'description'    => 'Transfer ke rekening bank resmi UCIC untuk diverifikasi oleh tim CS / HM.',
                'instructions'   => 'Transfer nominal sesuai tagihan ke salah satu rekening aktif lalu ajukan konfirmasi verifikasi.',
                'updated_at'     => now(),
            ]);

        DB::table('payment_methods')
            ->where('code', 'offline_cash')
            ->update([
                'requires_proof' => false,
                'instructions'   => 'Lakukan pembayaran di Bagian Keuangan UCIC lalu.',
                'updated_at'     => now(),
            ]);
    }

    public function down(): void
    {
        // Intentional no-op
    }
};
