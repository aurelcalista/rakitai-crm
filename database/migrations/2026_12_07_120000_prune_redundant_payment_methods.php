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

        $redundantCodes = ['virtual_account', 'qris', 'ewallet'];
        $redundantIds = DB::table('payment_methods')
            ->whereIn('code', $redundantCodes)
            ->pluck('id');

        if ($redundantIds->isEmpty()) {
            return;
        }

        $onlineId = DB::table('payment_methods')
            ->where('code', 'online')
            ->value('id');

        if (Schema::hasTable('transaksis') && Schema::hasColumn('transaksis', 'payment_method_id')) {
            DB::table('transaksis')
                ->whereIn('payment_method_id', $redundantIds)
                ->update(['payment_method_id' => $onlineId]);
        }

        DB::table('payment_methods')
            ->whereIn('id', $redundantIds)
            ->delete();
    }

    public function down(): void
    {
        // Intentional no-op: sub-channels (VA, QRIS, E-Wallet) are handled inside 'online' (Midtrans Snap).
    }
};
