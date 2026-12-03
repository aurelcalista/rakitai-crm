<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('kunjungans', function (Blueprint $table) {
            if (!Schema::hasColumn('kunjungans', 'prospek_id')) {
                $table->foreignId('prospek_id')
                    ->nullable()
                    ->after('id')
                    ->constrained('prospeks')
                    ->nullOnDelete();
                $table->index(['prospek_id', 'tanggal'], 'kunjungans_prospek_tanggal_index');
            }

            if (!Schema::hasColumn('kunjungans', 'user_id')) {
                $table->foreignId('user_id')
                    ->nullable()
                    ->after('sales_id')
                    ->constrained('users')
                    ->nullOnDelete();
                $table->index('user_id', 'kunjungans_user_id_index');
            }

            if (!Schema::hasColumn('kunjungans', 'pihak_ditemui')) {
                $table->string('pihak_ditemui')
                    ->nullable()
                    ->after('pic_name');
            }

            if (!Schema::hasColumn('kunjungans', 'status_tindak_lanjut')) {
                $table->string('status_tindak_lanjut', 50)
                    ->nullable()
                    ->default('Perlu Tindak Lanjut')
                    ->after('status');
                $table->index('status_tindak_lanjut', 'kunjungans_status_tl_index');
            }

            if (!Schema::hasColumn('kunjungans', 'lampiran_path')) {
                $table->string('lampiran_path')
                    ->nullable()
                    ->after('foto_path');
            }
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('kunjungans', function (Blueprint $table) {
            foreach (['kunjungans_prospek_tanggal_index', 'kunjungans_user_id_index', 'kunjungans_status_tl_index'] as $idx) {
                try {
                    $table->dropIndex($idx);
                } catch (\Throwable $e) {
                    // Ignore if index does not exist
                }
            }

            if (Schema::hasColumn('kunjungans', 'prospek_id')) {
                try {
                    $table->dropForeign(['prospek_id']);
                } catch (\Throwable $e) {
                    // Ignore
                }
                $table->dropColumn('prospek_id');
            }

            if (Schema::hasColumn('kunjungans', 'user_id')) {
                try {
                    $table->dropForeign(['user_id']);
                } catch (\Throwable $e) {
                    // Ignore
                }
                $table->dropColumn('user_id');
            }

            $cols = array_filter([
                Schema::hasColumn('kunjungans', 'pihak_ditemui') ? 'pihak_ditemui' : null,
                Schema::hasColumn('kunjungans', 'status_tindak_lanjut') ? 'status_tindak_lanjut' : null,
                Schema::hasColumn('kunjungans', 'lampiran_path') ? 'lampiran_path' : null,
            ]);

            if (!empty($cols)) {
                $table->dropColumn($cols);
            }
        });
    }
};
