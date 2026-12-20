<?php

namespace App\Http\Controllers\Pmb;

use App\Http\Controllers\Controller;
use App\Models\PmbDokumenPendaftar;
use App\Models\Prospek;
use App\Services\PmbDokumenService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

class PmbDokumenController extends Controller
{
    public function __construct(protected PmbDokumenService $dokumenService)
    {
    }

    /**
     * Upload or replace a requirement document for an applicant.
     */
    public function store(Request $request, int $id, string $type): JsonResponse|RedirectResponse
    {
        $pendaftar = Prospek::findOrFail($id);
        $normalizedType = $this->dokumenService->normalizeType($type);

        if (!$this->dokumenService->isAllowedType($normalizedType)) {
            return $this->errorResponse($request, 'Jenis dokumen tidak valid.', 404);
        }

        $allowedMimes = $normalizedType === 'pas_foto' ? 'jpg,jpeg,png' : 'jpg,jpeg,png,pdf';
        $mimeMessage = $normalizedType === 'pas_foto'
            ? 'Format file Pas Foto harus berupa JPG, JPEG, atau PNG.'
            : 'Format file dokumen harus berupa PDF, JPG, JPEG, atau PNG.';

        try {
            $request->validate([
                'dokumen_file' => [
                    'required',
                    'file',
                    "mimes:{$allowedMimes}",
                    'max:' . PmbDokumenService::MAX_FILE_SIZE_KB,
                ],
            ], [
                'dokumen_file.required' => 'File dokumen wajib dipilih.',
                'dokumen_file.file'     => 'File yang diunggah tidak valid.',
                'dokumen_file.mimes'    => $mimeMessage,
                'dokumen_file.max'      => 'Ukuran file dokumen maksimal 2 MB.',
            ]);

            $dokumen = $this->dokumenService->uploadOrReplace(
                $pendaftar,
                $normalizedType,
                $request->file('dokumen_file'),
                $request->user()
            );

            $def = $this->dokumenService->getDefinition($normalizedType);
            $message = "Dokumen {$def['title']} berhasil diunggah dan menunggu verifikasi.";

            if ($request->expectsJson()) {
                return response()->json([
                    'success' => true,
                    'message' => $message,
                    'dokumen' => $dokumen,
                ]);
            }

            return redirect()->back()->with('success', $message);
        } catch (ValidationException $e) {
            if ($request->expectsJson()) {
                return response()->json([
                    'success' => false,
                    'message' => collect($e->errors())->flatten()->first() ?? 'Validasi gagal.',
                    'errors'  => $e->errors(),
                ], 422);
            }
            throw $e;
        } catch (HttpExceptionInterface $e) {
            return $this->errorResponse($request, $e->getMessage(), $e->getStatusCode());
        } catch (\Throwable $e) {
            report($e);
            return $this->errorResponse($request, 'Terjadi kesalahan saat menyimpan dokumen.', 500);
        }
    }

    /**
     * Preview document inline (PDF or image) with access control.
     */
    public function preview(Request $request, int $id, string $type)
    {
        return $this->serveFile($id, $type, false);
    }

    /**
     * Download document with original filename.
     */
    public function download(Request $request, int $id, string $type)
    {
        return $this->serveFile($id, $type, true);
    }

    /**
     * Verify (approve or reject) an uploaded document.
     */
    public function verify(Request $request, int $id, string $type): JsonResponse|RedirectResponse
    {
        $pendaftar = Prospek::findOrFail($id);
        $normalizedType = $this->dokumenService->normalizeType($type);

        if (!$this->dokumenService->isAllowedType($normalizedType)) {
            return $this->errorResponse($request, 'Jenis dokumen tidak valid.', 404);
        }

        try {
            $validated = $request->validate([
                'status'         => ['required', 'string', 'in:diterima,ditolak'],
                'rejection_note' => ['required_if:status,ditolak', 'nullable', 'string', 'max:1000'],
            ], [
                'status.required'            => 'Keputusan verifikasi wajib dipilih.',
                'status.in'                  => 'Keputusan verifikasi tidak valid.',
                'rejection_note.required_if' => 'Alasan penolakan wajib diisi jika dokumen ditolak.',
                'rejection_note.max'         => 'Alasan penolakan maksimal 1000 karakter.',
            ]);

            $dokumen = $this->dokumenService->verify(
                $pendaftar,
                $normalizedType,
                $validated['status'],
                $request->user(),
                $validated['rejection_note'] ?? null
            );

            $def = $this->dokumenService->getDefinition($normalizedType);
            $message = $validated['status'] === PmbDokumenPendaftar::STATUS_DITERIMA
                ? "Dokumen {$def['title']} berhasil diterima."
                : "Dokumen {$def['title']} ditolak dengan catatan.";

            if ($request->expectsJson()) {
                return response()->json([
                    'success' => true,
                    'message' => $message,
                    'dokumen' => $dokumen,
                ]);
            }

            return redirect()->back()->with('success', $message);
        } catch (ValidationException $e) {
            if ($request->expectsJson()) {
                return response()->json([
                    'success' => false,
                    'message' => collect($e->errors())->flatten()->first() ?? 'Validasi gagal.',
                    'errors'  => $e->errors(),
                ], 422);
            }
            throw $e;
        } catch (HttpExceptionInterface $e) {
            return $this->errorResponse($request, $e->getMessage(), $e->getStatusCode());
        } catch (\Throwable $e) {
            report($e);
            return $this->errorResponse($request, 'Terjadi kesalahan saat memverifikasi dokumen.', 500);
        }
    }

    /**
     * Delete an applicant's document (Admin & HM only).
     */
    public function destroy(Request $request, int $id, string $type): JsonResponse|RedirectResponse
    {
        $pendaftar = Prospek::findOrFail($id);
        $normalizedType = $this->dokumenService->normalizeType($type);

        if (!$this->dokumenService->isAllowedType($normalizedType)) {
            return $this->errorResponse($request, 'Jenis dokumen tidak valid.', 404);
        }

        try {
            $this->dokumenService->delete($pendaftar, $normalizedType, $request->user());
            $def = $this->dokumenService->getDefinition($normalizedType);
            $message = "Dokumen {$def['title']} berhasil dihapus.";

            if ($request->expectsJson()) {
                return response()->json([
                    'success' => true,
                    'message' => $message,
                ]);
            }

            return redirect()->back()->with('success', $message);
        } catch (HttpExceptionInterface $e) {
            return $this->errorResponse($request, $e->getMessage(), $e->getStatusCode());
        } catch (\Throwable $e) {
            report($e);
            return $this->errorResponse($request, 'Terjadi kesalahan saat menghapus dokumen.', 500);
        }
    }

    protected function serveFile(int $id, string $type, bool $download)
    {
        $normalizedType = $this->dokumenService->normalizeType($type);
        if (!$this->dokumenService->isAllowedType($normalizedType)) {
            abort(404, 'Jenis dokumen tidak valid.');
        }

        $pendaftar = Prospek::findOrFail($id);

        $dokumen = PmbDokumenPendaftar::where('prospek_id', $pendaftar->id)
            ->where('jenis_dokumen', $normalizedType)
            ->first();

        $disk = $dokumen?->disk ?: 'local';
        $filePath = $dokumen?->file_path;
        $downloadName = $dokumen?->original_name;
        $mimeType = $dokumen?->mime_type;

        // Fallback to legacy berkas_data JSON if not yet in pmb_dokumen_pendaftars
        if (empty($filePath)) {
            $berkasData = is_array($pendaftar->berkas_data) ? $pendaftar->berkas_data : [];
            $legacyKey = $normalizedType;
            if (empty($berkasData[$legacyKey]['file_path']) && $normalizedType === 'surat_pernyataan' && !empty($berkasData['surat_keterangan']['file_path'])) {
                $legacyKey = 'surat_keterangan';
            }

            if (!empty($berkasData[$legacyKey]['file_path'])) {
                $filePath = $berkasData[$legacyKey]['file_path'];
                $downloadName = $berkasData[$legacyKey]['original_name'] ?? $berkasData[$legacyKey]['file_name'] ?? basename($filePath);
                $mimeType = $berkasData[$legacyKey]['mime_type'] ?? null;
            }
        }

        if (empty($filePath)) {
            abort(404, 'Dokumen belum diunggah oleh calon mahasiswa.');
        }

        if (!Storage::disk($disk)->exists($filePath)) {
            abort(404, 'File dokumen tidak ditemukan pada penyimpanan server.');
        }

        $downloadName = $downloadName ?: basename($filePath);

        if ($download) {
            return Storage::disk($disk)->download($filePath, $downloadName);
        }

        $headers = [
            'Content-Disposition' => 'inline; filename="' . str_replace('"', '', $downloadName) . '"',
        ];
        if (!empty($mimeType)) {
            $headers['Content-Type'] = $mimeType;
        }

        return Storage::disk($disk)->response($filePath, $downloadName, $headers);
    }

    protected function errorResponse(Request $request, string $message, int $status = 422): JsonResponse|RedirectResponse
    {
        if ($request->expectsJson()) {
            return response()->json([
                'success' => false,
                'message' => $message,
            ], $status);
        }

        return redirect()->back()->with('error', $message);
    }
}
