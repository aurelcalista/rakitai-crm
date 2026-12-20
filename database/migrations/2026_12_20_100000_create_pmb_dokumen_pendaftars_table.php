<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('pmb_dokumen_pendaftars', function (Blueprint $table) {
            $table->id();
            $table->foreignId('prospek_id')->constrained('prospeks')->cascadeOnDelete();
            $table->string('jenis_dokumen', 50);
            $table->string('original_name');
            $table->string('stored_name');
            $table->string('file_path');
            $table->string('disk', 30)->default('local');
            $table->string('mime_type', 100)->nullable();
            $table->unsignedBigInteger('file_size')->default(0);
            $table->string('status', 30)->default('menunggu_verifikasi')->index();
            $table->text('rejection_note')->nullable();
            $table->foreignId('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('verified_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('uploaded_at')->nullable();
            $table->timestamp('verified_at')->nullable();
            $table->timestamps();

            $table->unique(['prospek_id', 'jenis_dokumen'], 'pmb_dokumen_prospek_jenis_unique');
        });

        // Backfill existing berkas_data JSON records into pmb_dokumen_pendaftars
        $prospeks = DB::table('prospeks')
            ->whereNotNull('berkas_data')
            ->select('id', 'user_id', 'berkas_data', 'created_at', 'updated_at')
            ->get();

        $allowedTypes = [
            'pas_foto', 'ktp', 'kk', 'akta',
            'ijazah', 'transkrip', 'surat_pernyataan', 'prestasi',
        ];

        foreach ($prospeks as $prospek) {
            $berkas = json_decode($prospek->berkas_data, true);
            if (!is_array($berkas)) {
                continue;
            }

            if (!isset($berkas['surat_pernyataan']) && isset($berkas['surat_keterangan'])) {
                $berkas['surat_pernyataan'] = $berkas['surat_keterangan'];
            }

            foreach ($berkas as $type => $item) {
                if (!in_array($type, $allowedTypes, true) || empty($item['file_path'])) {
                    continue;
                }

                $uploadedAt = $item['uploaded_at'] ?? $prospek->updated_at ?? now();

                DB::table('pmb_dokumen_pendaftars')->updateOrInsert(
                    [
                        'prospek_id'    => $prospek->id,
                        'jenis_dokumen' => $type,
                    ],
                    [
                        'original_name'  => $item['original_name'] ?? $item['file_name'] ?? basename($item['file_path']),
                        'stored_name'    => $item['file_name'] ?? basename($item['file_path']),
                        'file_path'      => $item['file_path'],
                        'disk'           => 'local',
                        'mime_type'      => $item['mime_type'] ?? null,
                        'file_size'      => (int) ($item['file_size'] ?? 0),
                        'status'         => 'menunggu_verifikasi',
                        'rejection_note' => $item['catatan'] ?? null,
                        'uploaded_by'    => $prospek->user_id,
                        'uploaded_at'    => $uploadedAt,
                        'created_at'     => now(),
                        'updated_at'     => now(),
                    ]
                );
            }
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('pmb_dokumen_pendaftars');
    }
};
