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
        Schema::table('events', function (Blueprint $table) {
            if (!Schema::hasColumn('events', 'penanggung_jawab_id')) {
                $table->foreignId('penanggung_jawab_id')
                    ->nullable()
                    ->after('eo_id')
                    ->constrained('users')
                    ->nullOnDelete();
            }

            if (!Schema::hasColumn('events', 'jumlah_peserta')) {
                $table->unsignedInteger('jumlah_peserta')
                    ->default(0)
                    ->after('absen_peserta');
            }

            if (!Schema::hasColumn('events', 'jumlah_calon_mahasiswa')) {
                $table->unsignedInteger('jumlah_calon_mahasiswa')
                    ->default(0)
                    ->after('jumlah_peserta');
            }

            if (!Schema::hasColumn('events', 'hasil_capaian')) {
                $table->text('hasil_capaian')
                    ->nullable()
                    ->after('jumlah_calon_mahasiswa');
            }

            if (!Schema::hasColumn('events', 'evaluasi_catatan')) {
                $table->text('evaluasi_catatan')
                    ->nullable()
                    ->after('hasil_capaian');
            }

            if (Schema::hasColumn('events', 'tanggal')) {
                $table->index(['tanggal', 'type_id'], 'events_tanggal_type_index');
            }
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('events', function (Blueprint $table) {
            try {
                $table->dropIndex('events_tanggal_type_index');
            } catch (\Throwable $e) {
                // Ignore if index does not exist
            }

            if (Schema::hasColumn('events', 'penanggung_jawab_id')) {
                try {
                    $table->dropForeign(['penanggung_jawab_id']);
                } catch (\Throwable $e) {
                    // Ignore if FK does not exist
                }
                $table->dropColumn('penanggung_jawab_id');
            }

            $cols = array_filter([
                Schema::hasColumn('events', 'jumlah_peserta') ? 'jumlah_peserta' : null,
                Schema::hasColumn('events', 'jumlah_calon_mahasiswa') ? 'jumlah_calon_mahasiswa' : null,
                Schema::hasColumn('events', 'hasil_capaian') ? 'hasil_capaian' : null,
                Schema::hasColumn('events', 'evaluasi_catatan') ? 'evaluasi_catatan' : null,
            ]);

            if (!empty($cols)) {
                $table->dropColumn($cols);
            }
        });
    }
};
