<?php

namespace Tests\Feature;

use App\Models\PmbDokumenLog;
use App\Models\PmbDokumenPendaftar;
use App\Models\Prospek;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class PmbDokumenManagementTest extends TestCase
{
    use RefreshDatabase;

    protected function makeUser(string $role): User
    {
        return User::factory()->create([
            'role'   => $role,
            'status' => 'Aktif',
        ]);
    }

    protected function makePendaftar(): Prospek
    {
        return Prospek::create([
            'name'            => 'Budi Santoso',
            'email'           => 'budi@example.com',
            'whatsapp'        => '081234567890',
            'type'            => 'Individu',
            'status'          => 'FORMULIR',
            'status_formulir' => 'Sudah Isi',
            'status_berkas'   => 'Belum Upload',
        ]);
    }

    public function test_admin_cs_hm_can_upload_preview_and_download_dokumen(): void
    {
        Storage::fake('local');

        $cs = $this->makeUser('CS');
        $pendaftar = $this->makePendaftar();
        $file = UploadedFile::fake()->create('ktp_budi.pdf', 500, 'application/pdf');

        $response = $this->actingAs($cs)
            ->postJson(route('pmb.pendaftar.dokumen.upload', [$pendaftar->id, 'ktp']), [
                'dokumen_file' => $file,
            ]);

        $response->assertOk()->assertJson(['success' => true]);

        $doc = PmbDokumenPendaftar::where('prospek_id', $pendaftar->id)
            ->where('jenis_dokumen', 'ktp')
            ->first();

        $this->assertNotNull($doc);
        $this->assertSame('menunggu_verifikasi', $doc->status);
        $this->assertSame('ktp_budi.pdf', $doc->original_name);
        $this->assertSame($cs->id, $doc->uploaded_by);
        Storage::disk('local')->assertExists($doc->file_path);

        $this->assertDatabaseHas('pmb_dokumen_logs', [
            'prospek_id'    => $pendaftar->id,
            'jenis_dokumen' => 'ktp',
            'action'        => 'upload',
            'actor_id'      => $cs->id,
        ]);

        // Preview & Download
        $this->actingAs($cs)
            ->get(route('pmb.pendaftar.dokumen.preview', [$pendaftar->id, 'ktp']))
            ->assertOk();

        $this->actingAs($cs)
            ->get(route('pmb.pendaftar.dokumen.download', [$pendaftar->id, 'ktp']))
            ->assertOk()
            ->assertHeader('content-disposition', 'attachment; filename=ktp_budi.pdf');
    }

    public function test_upload_validates_file_size_and_format(): void
    {
        Storage::fake('local');

        $admin = $this->makeUser('Admin');
        $pendaftar = $this->makePendaftar();

        // Empty file upload rejected
        $this->actingAs($admin)
            ->postJson(route('pmb.pendaftar.dokumen.upload', [$pendaftar->id, 'ktp']), [])
            ->assertStatus(422)
            ->assertJson(['success' => false]);

        // > 2MB rejected
        $tooBig = UploadedFile::fake()->create('big.pdf', 2500, 'application/pdf');
        $this->actingAs($admin)
            ->postJson(route('pmb.pendaftar.dokumen.upload', [$pendaftar->id, 'ktp']), [
                'dokumen_file' => $tooBig,
            ])
            ->assertStatus(422)
            ->assertJson(['success' => false]);

        // PDF for pas_foto rejected
        $pdfFoto = UploadedFile::fake()->create('foto.pdf', 200, 'application/pdf');
        $this->actingAs($admin)
            ->postJson(route('pmb.pendaftar.dokumen.upload', [$pendaftar->id, 'pas_foto']), [
                'dokumen_file' => $pdfFoto,
            ])
            ->assertStatus(422)
            ->assertJson(['success' => false]);

        // JPG, PNG, PDF valid uploads return clean JSON without stray text
        $jpgRes = $this->actingAs($admin)
            ->postJson(route('pmb.pendaftar.dokumen.upload', [$pendaftar->id, 'pas_foto']), [
                'dokumen_file' => UploadedFile::fake()->image('pasfoto.jpg')->size(200),
            ]);
        $jpgRes->assertOk()->assertJson(['success' => true]);
        $this->assertStringStartsWith('{', ltrim((string) $jpgRes->getContent()));

        $pngRes = $this->actingAs($admin)
            ->postJson(route('pmb.pendaftar.dokumen.upload', [$pendaftar->id, 'ktp']), [
                'dokumen_file' => UploadedFile::fake()->image('ktp.png')->size(200),
            ]);
        $pngRes->assertOk()->assertJson(['success' => true]);
        $this->assertStringStartsWith('{', ltrim((string) $pngRes->getContent()));

        $pdfRes = $this->actingAs($admin)
            ->postJson(route('pmb.pendaftar.dokumen.upload', [$pendaftar->id, 'kk']), [
                'dokumen_file' => UploadedFile::fake()->create('kk.pdf', 200, 'application/pdf'),
            ]);
        $pdfRes->assertOk()->assertJson(['success' => true]);
        $this->assertStringStartsWith('{', ltrim((string) $pdfRes->getContent()));
    }

    public function test_replace_deletes_old_file_and_preserves_audit_log(): void
    {
        Storage::fake('local');

        $cs = $this->makeUser('CS');
        $pendaftar = $this->makePendaftar();

        $file1 = UploadedFile::fake()->image('foto1.jpg')->size(200);
        $this->actingAs($cs)->postJson(route('pmb.pendaftar.dokumen.upload', [$pendaftar->id, 'pas_foto']), [
            'dokumen_file' => $file1,
        ])->assertOk();

        $oldPath = PmbDokumenPendaftar::where('prospek_id', $pendaftar->id)->value('file_path');

        $file2 = UploadedFile::fake()->image('foto2.png')->size(300);
        $this->actingAs($cs)->postJson(route('pmb.pendaftar.dokumen.upload', [$pendaftar->id, 'pas_foto']), [
            'dokumen_file' => $file2,
        ])->assertOk();

        $doc = PmbDokumenPendaftar::where('prospek_id', $pendaftar->id)->first();
        $this->assertSame('foto2.png', $doc->original_name);
        Storage::disk('local')->assertMissing($oldPath);
        Storage::disk('local')->assertExists($doc->file_path);

        $this->assertSame(2, PmbDokumenLog::where('prospek_id', $pendaftar->id)->count());
        $this->assertDatabaseHas('pmb_dokumen_logs', [
            'prospek_id'    => $pendaftar->id,
            'action'        => 'replace',
            'old_file_name' => 'foto1.jpg',
            'new_file_name' => 'foto2.png',
        ]);
    }

    public function test_verification_approve_locks_document_and_reject_requires_reason(): void
    {
        Storage::fake('local');

        $cs = $this->makeUser('CS');
        $hm = $this->makeUser('HM');
        $pendaftar = $this->makePendaftar();

        $this->actingAs($cs)->postJson(route('pmb.pendaftar.dokumen.upload', [$pendaftar->id, 'kk']), [
            'dokumen_file' => UploadedFile::fake()->create('kk.pdf', 300, 'application/pdf'),
        ])->assertOk();

        // Reject without reason fails
        $this->actingAs($cs)->postJson(route('pmb.pendaftar.dokumen.verify', [$pendaftar->id, 'kk']), [
            'status'         => 'ditolak',
            'rejection_note' => '',
        ])->assertStatus(422);

        // Approve succeeds
        $this->actingAs($cs)->postJson(route('pmb.pendaftar.dokumen.verify', [$pendaftar->id, 'kk']), [
            'status' => 'diterima',
        ])->assertOk();

        $doc = PmbDokumenPendaftar::where('prospek_id', $pendaftar->id)->where('jenis_dokumen', 'kk')->first();
        $this->assertSame('diterima', $doc->status);
        $this->assertSame($cs->id, $doc->verified_by);

        // Locked: cannot replace directly
        $this->actingAs($cs)->postJson(route('pmb.pendaftar.dokumen.upload', [$pendaftar->id, 'kk']), [
            'dokumen_file' => UploadedFile::fake()->create('kk_baru.pdf', 300, 'application/pdf'),
        ])->assertStatus(422);

        // CS cannot revert accepted document
        $this->actingAs($cs)->postJson(route('pmb.pendaftar.dokumen.verify', [$pendaftar->id, 'kk']), [
            'status'         => 'ditolak',
            'rejection_note' => 'Blur',
        ])->assertStatus(403);

        // HM can revert accepted document with reason
        $this->actingAs($hm)->postJson(route('pmb.pendaftar.dokumen.verify', [$pendaftar->id, 'kk']), [
            'status'         => 'ditolak',
            'rejection_note' => 'Scan KK terpotong',
        ])->assertOk();

        $this->assertSame('ditolak', $doc->fresh()->status);
        $this->assertSame('Scan KK terpotong', $doc->fresh()->rejection_note);
    }

    public function test_delete_permission_and_optional_document_progress_calculation(): void
    {
        Storage::fake('local');

        $admin = $this->makeUser('Admin');
        $cs = $this->makeUser('CS');
        $sales = $this->makeUser('Sales');
        $pendaftar = $this->makePendaftar();

        // Sales cannot access document endpoints
        $this->actingAs($sales)
            ->postJson(route('pmb.pendaftar.dokumen.upload', [$pendaftar->id, 'prestasi']), [
                'dokumen_file' => UploadedFile::fake()->create('piagam.pdf', 200, 'application/pdf'),
            ])
            ->assertStatus(403);

        // Upload optional document & approve it -> mandatory progress must remain 0%
        $this->actingAs($cs)->postJson(route('pmb.pendaftar.dokumen.upload', [$pendaftar->id, 'prestasi']), [
            'dokumen_file' => UploadedFile::fake()->create('piagam.pdf', 200, 'application/pdf'),
        ])->assertOk();

        $this->actingAs($admin)->postJson(route('pmb.pendaftar.dokumen.verify', [$pendaftar->id, 'prestasi']), [
            'status' => 'diterima',
        ])->assertOk();

        $summary = app(\App\Services\PmbDokumenService::class)->getSummaryForProspek($pendaftar->fresh());
        $this->assertSame(0, $summary['accepted_mandatory']);
        $this->assertSame(0, $summary['progress_percent']);

        // Upload & delete Akta: CS forbidden, Admin allowed
        $this->actingAs($cs)->postJson(route('pmb.pendaftar.dokumen.upload', [$pendaftar->id, 'akta']), [
            'dokumen_file' => UploadedFile::fake()->create('akta.pdf', 200, 'application/pdf'),
        ])->assertOk();

        $this->actingAs($cs)
            ->deleteJson(route('pmb.pendaftar.dokumen.destroy', [$pendaftar->id, 'akta']))
            ->assertStatus(403);

        $this->actingAs($admin)
            ->deleteJson(route('pmb.pendaftar.dokumen.destroy', [$pendaftar->id, 'akta']))
            ->assertOk();

        $this->assertDatabaseMissing('pmb_dokumen_pendaftars', [
            'prospek_id'    => $pendaftar->id,
            'jenis_dokumen' => 'akta',
        ]);
        $this->assertDatabaseHas('pmb_dokumen_logs', [
            'prospek_id'    => $pendaftar->id,
            'jenis_dokumen' => 'akta',
            'action'        => 'delete',
            'actor_id'      => $admin->id,
        ]);
    }
}
