<?php

namespace App\Services;

use App\Http\Controllers\Pmb\CamabaPortalController;
use App\Models\PmbDokumenLog;
use App\Models\PmbDokumenPendaftar;
use App\Models\Prospek;
use App\Models\ProspekTimeline;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpKernel\Exception\HttpException;

class PmbDokumenService
{
    public const MAX_FILE_SIZE_KB = 2048; // 2 MB

    public function normalizeType(string $type): string
    {
        return $type === 'surat_keterangan' ? 'surat_pernyataan' : $type;
    }

    public function getDefinitions(): array
    {
        return CamabaPortalController::DOKUMEN_PERSYARATAN;
    }

    public function getDefinition(string $type): ?array
    {
        $normalized = $this->normalizeType($type);
        return CamabaPortalController::DOKUMEN_PERSYARATAN[$normalized] ?? null;
    }

    public function isAllowedType(string $type): bool
    {
        return $this->getDefinition($type) !== null;
    }

    /**
     * Upload new document or replace an existing one safely.
     * Old file is only deleted after the new file and DB transaction succeed.
     */
    public function uploadOrReplace(Prospek $prospek, string $type, UploadedFile $file, User $actor): PmbDokumenPendaftar
    {
        $type = $this->normalizeType($type);
        $def = $this->getDefinition($type);
        if (!$def) {
            throw new HttpException(404, 'Jenis dokumen tidak valid.');
        }

        $existing = PmbDokumenPendaftar::where('prospek_id', $prospek->id)
            ->where('jenis_dokumen', $type)
            ->first();

        $disk = 'local';
        $extension = strtolower($file->getClientOriginalExtension() ?: ($type === 'pas_foto' ? 'jpg' : 'pdf'));
        $prefix = $def['file_name_prefix'] ?? Str::studly($type);
        $safeStoredName = sprintf(
            '%s_%d_%s_%s.%s',
            $prefix,
            $prospek->id,
            now()->format('YmdHis'),
            Str::lower(Str::random(8)),
            $extension
        );

        $newPath = $file->storeAs("dokumen_pmb/{$prospek->id}", $safeStoredName, $disk);
        if (!$newPath) {
            throw new HttpException(500, 'Gagal menyimpan file dokumen ke penyimpanan.');
        }

        $oldPath = $existing?->file_path;
        $oldDisk = $existing?->disk ?: 'local';
        $oldFileName = $existing?->original_name;
        $oldStatus = $existing?->status;
        $isReplace = $existing !== null;

        try {
            $dokumen = DB::transaction(function () use (
                $prospek,
                $type,
                $def,
                $file,
                $actor,
                $disk,
                $safeStoredName,
                $newPath,
                $existing,
                $isReplace,
                $oldFileName,
                $oldStatus
            ) {
                $dokumen = PmbDokumenPendaftar::updateOrCreate(
                    [
                        'prospek_id'    => $prospek->id,
                        'jenis_dokumen' => $type,
                    ],
                    [
                        'original_name'  => $file->getClientOriginalName(),
                        'stored_name'    => $safeStoredName,
                        'file_path'      => $newPath,
                        'disk'           => $disk,
                        'mime_type'      => $file->getMimeType() ?: $file->getClientMimeType(),
                        'file_size'      => (int) $file->getSize(),
                        'status'         => PmbDokumenPendaftar::STATUS_SUDAH_UPLOAD,
                        'rejection_note' => null,
                        'uploaded_by'    => $actor->id,
                        'verified_by'    => null,
                        'uploaded_at'    => now(),
                        'verified_at'    => null,
                    ]
                );

                $action = $isReplace ? PmbDokumenLog::ACTION_REPLACE : PmbDokumenLog::ACTION_UPLOAD;

                PmbDokumenLog::create([
                    'prospek_id'    => $prospek->id,
                    'dokumen_id'    => $dokumen->id,
                    'jenis_dokumen' => $type,
                    'action'        => $action,
                    'actor_id'      => $actor->id,
                    'actor_role'    => $actor->role,
                    'old_file_name' => $oldFileName,
                    'new_file_name' => $dokumen->original_name,
                    'old_status'    => $oldStatus ?? PmbDokumenPendaftar::STATUS_BELUM_UPLOAD,
                    'new_status'    => PmbDokumenPendaftar::STATUS_SUDAH_UPLOAD,
                    'note'          => $isReplace
                        ? "Dokumen diganti oleh {$actor->name} ({$actor->role})."
                        : "Dokumen diunggah oleh {$actor->name} ({$actor->role}).",
                    'created_at'    => now(),
                ]);

                $this->syncProspekBerkasSummary($prospek);

                ProspekTimeline::create([
                    'prospek_id' => $prospek->id,
                    'user_id'    => $actor->id,
                    'title'      => ($isReplace ? 'Ganti Dokumen: ' : 'Upload Dokumen: ') . $def['title'],
                    'notes'      => "{$actor->name} ({$actor->role}) " . ($isReplace ? 'mengganti' : 'mengunggah') . " dokumen {$def['title']} ({$dokumen->original_name}). Status: Sudah Upload.",
                    'time'       => now(),
                ]);

                return $dokumen;
            });
        } catch (\Throwable $e) {
            if (Storage::disk($disk)->exists($newPath)) {
                Storage::disk($disk)->delete($newPath);
            }
            throw $e;
        }

        // Delete old file only after transaction committed successfully
        if ($isReplace && $oldPath && $oldPath !== $newPath && Storage::disk($oldDisk)->exists($oldPath)) {
            Storage::disk($oldDisk)->delete($oldPath);
        }

        return $dokumen->fresh(['uploader', 'verifier']);
    }

    /**
     * Delete a document (restricted to Admin and HM).
     */
    public function delete(Prospek $prospek, string $type, User $actor): void
    {
        $actorRole = strtolower((string) $actor->role);
        if (!in_array($actorRole, ['admin', 'hm'], true)) {
            throw new HttpException(403, 'Hanya Admin atau Head Manager yang memiliki izin menghapus dokumen.');
        }

        $type = $this->normalizeType($type);
        $def = $this->getDefinition($type);
        if (!$def) {
            throw new HttpException(404, 'Jenis dokumen tidak valid.');
        }

        $dokumen = PmbDokumenPendaftar::where('prospek_id', $prospek->id)
            ->where('jenis_dokumen', $type)
            ->first();

        if (!$dokumen) {
            throw new HttpException(404, 'Dokumen tidak ditemukan.');
        }

        $oldPath = $dokumen->file_path;
        $oldDisk = $dokumen->disk ?: 'local';
        $oldName = $dokumen->original_name;
        $oldStatus = $dokumen->status;

        DB::transaction(function () use ($prospek, $type, $def, $dokumen, $actor, $oldName, $oldStatus) {
            $dokumen->delete();

            PmbDokumenLog::create([
                'prospek_id'    => $prospek->id,
                'dokumen_id'    => null,
                'jenis_dokumen' => $type,
                'action'        => PmbDokumenLog::ACTION_DELETE,
                'actor_id'      => $actor->id,
                'actor_role'    => $actor->role,
                'old_file_name' => $oldName,
                'new_file_name' => null,
                'old_status'    => $oldStatus,
                'new_status'    => PmbDokumenPendaftar::STATUS_BELUM_UPLOAD,
                'note'          => "Dokumen dihapus oleh {$actor->name} ({$actor->role}).",
                'created_at'    => now(),
            ]);

            $this->syncProspekBerkasSummary($prospek);

            ProspekTimeline::create([
                'prospek_id' => $prospek->id,
                'user_id'    => $actor->id,
                'title'      => "Hapus Dokumen: {$def['title']}",
                'notes'      => "{$actor->name} ({$actor->role}) menghapus dokumen {$def['title']} ({$oldName}).",
                'time'       => now(),
            ]);
        });

        if ($oldPath && Storage::disk($oldDisk)->exists($oldPath)) {
            Storage::disk($oldDisk)->delete($oldPath);
        }
    }

    /**
     * Keep legacy prospeks.berkas_data and prospeks.status_berkas synchronized
     * so existing PMB Dashboard, Data Pendaftar filters, and Portal CAMABA keep working.
     */
    public function syncProspekBerkasSummary(Prospek $prospek): void
    {
        $docs = PmbDokumenPendaftar::where('prospek_id', $prospek->id)->get()->keyBy('jenis_dokumen');
        $definitions = $this->getDefinitions();

        $berkasData = [];
        foreach ($docs as $key => $doc) {
            $berkasData[$key] = [
                'file_path'     => $doc->file_path,
                'file_name'     => $doc->stored_name,
                'original_name' => $doc->original_name,
                'file_size'     => $doc->file_size,
                'mime_type'     => $doc->mime_type,
                'uploaded_at'   => $doc->uploaded_at?->format('Y-m-d H:i:s'),
                'status'        => $doc->status_label,
                'status_code'   => $doc->status,
                'catatan'       => $doc->rejection_note,
            ];
        }

        $mandatoryDefs = array_filter($definitions, fn($d) => empty($d['is_optional']));
        $uploadedMandatory = 0;
        foreach ($mandatoryDefs as $key => $def) {
            if ($docs->has($key)) {
                $uploadedMandatory++;
            }
        }

        $totalUploaded = $docs->count();
        if ($uploadedMandatory >= count($mandatoryDefs)) {
            $prospek->status_berkas = 'Sudah Upload';
        } elseif ($totalUploaded > 0) {
            $prospek->status_berkas = 'Pending';
        } else {
            $prospek->status_berkas = 'Belum Upload';
        }

        $prospek->berkas_data = $berkasData;
        $prospek->saveQuietly();
    }

    /**
     * Compute completeness and status breakdown for a pendaftar.
     * Optional documents do not affect mandatory percentage.
     */
    public function getSummaryForProspek(Prospek $prospek): array
    {
        $definitions = $this->getDefinitions();
        $docs = $prospek->relationLoaded('dokumenPersyaratan')
            ? $prospek->dokumenPersyaratan->keyBy('jenis_dokumen')
            : $prospek->dokumenPersyaratan()->get()->keyBy('jenis_dokumen');

        $mandatoryDefs = array_filter($definitions, fn($d) => empty($d['is_optional']));
        $totalMandatory = count($mandatoryDefs);

        $uploadedMandatory = 0;
        $notUploadedMandatory = 0;

        foreach ($mandatoryDefs as $key => $def) {
            if ($docs->has($key)) {
                $uploadedMandatory++;
            } else {
                $notUploadedMandatory++;
            }
        }

        $progressPercent = $totalMandatory > 0
            ? (int) min(100, round(($uploadedMandatory / $totalMandatory) * 100))
            : 0;

        return [
            'total_mandatory'        => $totalMandatory,
            'uploaded_mandatory'     => $uploadedMandatory,
            'not_uploaded_mandatory' => $notUploadedMandatory,
            'total_uploaded_all'     => $docs->count(),
            'progress_percent'       => $progressPercent,
        ];
    }
}
