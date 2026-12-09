<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('kunjungans') && !Schema::hasColumn('kunjungans', 'created_by_role')) {
            Schema::table('kunjungans', function (Blueprint $table) {
                $table->string('created_by_role', 60)->nullable()->after('user_id');
            });

            // Backfill existing records safely without overwriting visit data
            $usersById = DB::table('users')->pluck('role', 'id');
            DB::table('kunjungans')
                ->select('id', 'user_id', 'sales_id')
                ->orderBy('id')
                ->chunkById(200, function ($rows) use ($usersById) {
                    foreach ($rows as $row) {
                        $ownerId = $row->user_id ?: $row->sales_id;
                        $role = $ownerId ? ($usersById[$ownerId] ?? null) : null;
                        if ($role) {
                            DB::table('kunjungans')
                                ->where('id', $row->id)
                                ->update(['created_by_role' => $role]);
                        }
                    }
                });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('kunjungans') && Schema::hasColumn('kunjungans', 'created_by_role')) {
            Schema::table('kunjungans', function (Blueprint $table) {
                $table->dropColumn('created_by_role');
            });
        }
    }
};
