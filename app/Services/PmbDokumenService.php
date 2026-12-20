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

        if ($existing && $existing->status === PmbDokumenPendaftar::STATUS_DITERIMA) {
            throw new HttpException(422, 'Dokumen yang sudah berstatus Diterima terkunci dan tidak dapat diganti langsung.');
        }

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
                        'status'         => PmbDokumenPendaftar::STATUS_MENUNGGU_VERIFIKASI,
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
                    'new_status'    => PmbDokumenPendaftar::STATUS_MENUNGGU_VERIFIKASI,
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
                    'notes'      => "{$actor->name} ({$actor->role}) " . ($isReplace ? 'mengganti' : 'mengunggah') . " dokumen {$def['title']} ({$dokumen->original_name}). Status: Menunggu Verifikasi.",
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
     * Verify (approve or reject) a document.
     * Reverting an already-accepted document is restricted to Admin and HM.
     */
    public function verify(
        Prospek $prospek,
        string $type,
        string $decision,
        User $actor,
        ?string $rejectionNote = null
    ): PmbDokumenPendaftar {
        $type = $this->normalizeType($type);
        $def = $this->getDefinition($type);
        if (!$def) {
            throw new HttpException(404, 'Jenis dokumen tidak valid.');
        }

        if (!in_array($decision, [PmbDokumenPendaftar::STATUS_DITERIMA, PmbDokumenPendaftar::STATUS_DITOLAK], true)) {
            throw new HttpException(422, 'Status verifikasi tidak valid.');
        }

        $dokumen = PmbDokumenPendaftar::where('prospek_id', $prospek->id)
            ->where('jenis_dokumen', $type)
            ->first();

        if (!$dokumen) {
            throw new HttpException(404, 'Dokumen belum diunggah.');
        }

        $actorRole = strtolower((string) $actor->role);
        if ($dokumen->status === PmbDokumenPendaftar::STATUS_DITERIMA && $decision === PmbDokumenPendaftar::STATUS_DITOLAK) {
            if (!in_array($actorRole, ['admin', 'hm'], true)) {
                throw new HttpException(403, 'Hanya Admin atau Head Manager yang dapat membatalkan verifikasi dokumen yang sudah diterima.');
            }
        }

        $cleanNote = $decision === PmbDokumenPendaftar::STATUS_DITOLAK ? trim((string) $rejectionNote) : null;
        if ($decision === PmbDokumenPendaftar::STATUS_DITOLAK && $cleanNote === '') {
            throw new HttpException(422, 'Alasan penolakan wajib diisi.');
        }

        return DB::transaction(function () use ($prospek, $type, $def, $dokumen, $decision, $actor, $cleanNote) {
            $oldStatus = $dokumen->status;

            $dokumen->status = $decision;
            $dokumen->rejection_note = $cleanNote;
            $dokumen->verified_by = $actor->id;
            $dokumen->verified_at = now();
            $dokumen->save();

            $action = $decision === PmbDokumenPendaftar::STATUS_DITERIMA
                ? PmbDokumenLog::ACTION_APPROVE
                : PmbDokumenLog::ACTION_REJECT;

            $noteText = $decision === PmbDokumenPendaftar::STATUS_DITERIMA
                ? "Dokumen diterima oleh {$actor->name} ({$actor->role})."
                : $cleanNote;

            PmbDokumenLog::create([
                'prospek_id'    => $prospek->id,
                'dokumen_id'    => $dokumen->id,
                'jenis_dokumen' => $type,
                'action'        => $action,
                'actor_id'      => $actor->id,
                'actor_role'    => $actor->role,
                'old_file_name' => $dokumen->original_name,
                'new_file_name' => $dokumen->original_name,
                'old_status'    => $oldStatus,
                'new_status'    => $decision,
                'note'          => $noteText,
                'created_at'    => now(),
            ]);

            $this->syncProspekBerkasSummary($prospek);

            $statusLabel = PmbDokumenPendaftar::STATUS_LABELS[$decision] ?? $decision;
            ProspekTimeline::create([
                'prospek_id' => $prospek->id,
                'user_id'    => $actor->id,
                'title'      => "Verifikasi Dokumen ({$statusLabel}): {$def['title']}",
                'notes'      => $decision === PmbDokumenPendaftar::STATUS_DITERIMA
                    ? "{$actor->name} ({$actor->role}) menerima dokumen {$def['title']}."
                    : "{$actor->name} ({$actor->role}) menolak dokumen {$def['title']}. Alasan: {$cleanNote}",
                'time'       => now(),
            ]);

            return $dokumen->fresh(['uploader', 'verifier']);
        });
    }

    /**
     * Delete a document (restricted to Admin and HM, and not allowed if already accepted).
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

        if ($dokumen->status === PmbDokumenPendaftar::STATUS_DITERIMA) {
            throw new HttpException(422, 'Dokumen yang sudah berstatus Diterima tidak dapat dihapus.');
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

        $acceptedMandatory = 0;
        $uploadedMandatory = 0;
        $waitingMandatory = 0;
        $rejectedMandatory = 0;
        $notUploadedMandatory = 0;

        foreach ($mandatoryDefs as $key => $def) {
            $doc = $docs->get($key);
            if (!$doc) {
                $notUploadedMandatory++;
                continue;
            }
            $uploadedMandatory++;
            if ($doc->status === PmbDokumenPendaftar::STATUS_DITERIMA) {
                $acceptedMandatory++;
            } elseif ($doc->status === PmbDokumenPendaftar::STATUS_DITOLAK) {
                $rejectedMandatory++;
            } else {
                $waitingMandatory++;
            }
        }

        $waitingAll = $docs->where('status', PmbDokumenPendaftar::STATUS_MENUNGGU_VERIFIKASI)->count();
        $acceptedAll = $docs->where('status', PmbDokumenPendaftar::STATUS_DITERIMA)->count();
        $rejectedAll = $docs->where('status', PmbDokumenPendaftar::STATUS_DITOLAK)->count();

        $progressPercent = $totalMandatory > 0
            ? (int) min(100, round(($acceptedMandatory / $totalMandatory) * 100))
            : 0;

        return [
            'total_mandatory'        => $totalMandatory,
            'accepted_mandatory'     => $acceptedMandatory,
            'uploaded_mandatory'     => $uploadedMandatory,
            'waiting_mandatory'      => $waitingMandatory,
            'rejected_mandatory'     => $rejectedMandatory,
            'not_uploaded_mandatory' => $notUploadedMandatory,
            'waiting_all'            => $waitingAll,
            'accepted_all'           => $acceptedAll,
            'rejected_all'           => $rejectedAll,
            'total_uploaded_all'     => $docs->count(),
            'progress_percent'       => $progressPercent,
        ];
    }
}
