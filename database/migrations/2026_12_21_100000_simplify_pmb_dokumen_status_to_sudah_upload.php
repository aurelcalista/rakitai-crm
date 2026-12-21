<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        DB::table('pmb_dokumen_pendaftars')
            ->whereIn('status', ['menunggu_verifikasi', 'diterima', 'ditolak'])
            ->update([
                'status'         => 'sudah_upload',
                'rejection_note' => null,
                'verified_by'    => null,
                'verified_at'    => null,
                'updated_at'     => now(),
            ]);
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        // No destructive rollback needed
    }
};
