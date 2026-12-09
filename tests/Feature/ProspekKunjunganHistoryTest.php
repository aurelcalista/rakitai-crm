<?php

namespace Tests\Feature;

use App\Models\FollowUp;
use App\Models\Kunjungan;
use App\Models\Prospek;
use App\Models\Sekolah;
use App\Models\TahunAkademik;
use App\Models\User;
use App\Models\Wilayah;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ProspekKunjunganHistoryTest extends TestCase
{
    use RefreshDatabase;

    protected User $admin;
    protected User $hm;
    protected User $spv;
    protected User $sales1;
    protected User $sales2;
    protected User $cs;
    protected User $eo;
    protected User $analyst;
    protected Wilayah $wilayah;
    protected Sekolah $sekolah;
    protected Prospek $prospek;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');

        TahunAkademik::create(['nama' => '2026/2027', 'status' => 'Aktif', 'is_active' => true]);
        $this->wilayah = Wilayah::create(['kode' => 'CRB', 'nama' => 'Cirebon', 'level' => 'Kota/Kabupaten', 'status' => 'Aktif']);

        $this->admin = User::factory()->create(['role' => 'Admin', 'status' => 'Aktif']);
        $this->hm = User::factory()->create(['role' => 'HM', 'status' => 'Aktif', 'wilayah_id' => $this->wilayah->id]);
        $this->spv = User::factory()->create(['role' => 'SPV', 'status' => 'Aktif', 'wilayah_id' => $this->wilayah->id]);
        $this->sales1 = User::factory()->create(['role' => 'Sales', 'status' => 'Aktif', 'supervisor_id' => $this->spv->id, 'wilayah_id' => $this->wilayah->id]);
        $this->sales2 = User::factory()->create(['role' => 'Sales', 'status' => 'Aktif', 'wilayah_id' => $this->wilayah->id]);
        $this->cs = User::factory()->create(['role' => 'CS', 'status' => 'Aktif', 'wilayah_id' => $this->wilayah->id]);
        $this->eo = User::factory()->create(['role' => 'EO', 'status' => 'Aktif']);
        $this->analyst = User::factory()->create(['role' => 'Data Analyst', 'status' => 'Aktif']);

        $this->sekolah = Sekolah::create([
            'kode'       => 'SKL-A',
            'nama'       => 'SMK Sekolah A',
            'wilayah_id' => $this->wilayah->id,
            'status'     => 'Aktif',
        ]);

        $this->prospek = Prospek::create([
            'name'       => 'SMK Sekolah A',
            'type'       => 'Sekolah',
            'sekolah_id' => $this->sekolah->id,
            'pic'        => 'Ibu Waka Humas',
            'whatsapp'   => '081234567890',
            'status'     => 'BARU',
            'sales_id'   => $this->sales1->id,
            'owner_id'   => $this->sales1->id,
            'wilayah_id' => $this->wilayah->id,
        ]);
    }

    public function test_multiple_visits_on_same_prospect_are_preserved_without_overwriting(): void
    {
        $initialSekolahCount = Sekolah::count();
        $initialProspekCount = Prospek::count();

        // Kunjungan 1 oleh Sales 1 (even if request tries to spoof user_id/sales_id, server assigns auth user)
        $res1 = $this->actingAs($this->sales1)->post(route('prospek.kunjungan.store', $this->prospek->id), [
            'tanggal'              => '2026-11-01',
            'waktu'                => '09:00',
            'tujuan_kunjungan'     => 'Pengenalan program PMB',
            'pihak_ditemui'        => 'Ibu Waka Humas',
            'hasil'                => 'Sekolah menyambut baik',
            'status_tindak_lanjut' => 'Perlu Tindak Lanjut',
            'catatan'              => 'Kirim draft MoU minggu depan',
            'user_id'              => $this->sales2->id, // spoofing attempt
            'sales_id'             => $this->sales2->id, // spoofing attempt
        ]);
        $res1->assertRedirect();

        // Kunjungan 2 oleh SPV
        $res2 = $this->actingAs($this->spv)->post(route('prospek.kunjungan.store', $this->prospek->id), [
            'tanggal'              => '2026-11-10',
            'waktu'                => '10:30',
            'tujuan_kunjungan'     => 'Pembahasan peluang kerja sama',
            'pihak_ditemui'        => 'Kepala Sekolah',
            'hasil'                => 'Draft kerja sama direview',
            'status_tindak_lanjut' => 'Dalam Proses',
            'catatan'              => 'Menunggu jadwal tanda tangan',
            'lampiran'             => UploadedFile::fake()->create('proposal.pdf', 150, 'application/pdf'),
        ]);
        $res2->assertRedirect();

        // Kunjungan 3 oleh CS
        $res3 = $this->actingAs($this->cs)->post(route('prospek.kunjungan.store', $this->prospek->id), [
            'tanggal'              => '2026-11-20',
            'waktu'                => '13:00',
            'tujuan_kunjungan'     => 'Tindak lanjut proposal kerja sama',
            'pihak_ditemui'        => 'Kepala Sekolah',
            'hasil'                => 'Proposal disetujui',
            'status_tindak_lanjut' => 'Kerja Sama Disepakati',
            'catatan'              => 'Siap eksekusi presentasi kelas XII',
        ]);
        $res3->assertRedirect();

        // Tidak membuat sekolah atau prospek baru
        $this->assertEquals($initialSekolahCount, Sekolah::count());
        $this->assertEquals($initialProspekCount, Prospek::count());

        // Seluruh 3 kunjungan tersimpan pada prospek yang sama
        $visits = $this->prospek->kunjungans()->get();
        $this->assertCount(3, $visits);

        // Visit 1 belongs to sales1 (spoofing rejected)
        $visit1 = Kunjungan::where('tujuan_kunjungan', 'Pengenalan program PMB')->first();
        $this->assertNotNull($visit1);
        $this->assertEquals($this->sales1->id, $visit1->user_id);
        $this->assertEquals($this->sales1->id, $visit1->sales_id);

        // Detail page renders all 3 visits & monitoring summary
        $showRes = $this->actingAs($this->sales1)->get(route('sales.prospek.show', $this->prospek->id));
        $showRes->assertStatus(200);
        $showRes->assertSee('3 Kunjungan');
        $showRes->assertSee('Pengenalan program PMB');
        $showRes->assertSee('Pembahasan peluang kerja sama');
        $showRes->assertSee('Tindak lanjut proposal kerja sama');
        $showRes->assertSee('Kerja Sama Disepakati');
    }

    public function test_kunjungan_permissions_across_roles(): void
    {
        // Data Analyst can view prospek & visit list, but CANNOT create/update/delete visits (403)
        $this->actingAs($this->analyst)->get(route('kunjungan.index'))->assertStatus(200);
        $this->actingAs($this->analyst)->get(route('kunjungan.create'))->assertStatus(403);

        $analystCreate = $this->actingAs($this->analyst)->post(route('prospek.kunjungan.store', $this->prospek->id), [
            'tanggal'              => '2026-11-25',
            'tujuan_kunjungan'     => 'Uji Akses Analyst',
            'pihak_ditemui'        => 'PIC',
            'hasil'                => 'Hasil',
            'status_tindak_lanjut' => 'Selesai',
        ]);
        $analystCreate->assertStatus(403);

        // EO & HM can create visits on prospect
        $this->actingAs($this->eo)->post(route('prospek.kunjungan.store', $this->prospek->id), [
            'tanggal'              => '2026-11-22',
            'tujuan_kunjungan'     => 'Survey Lokasi Expo',
            'pihak_ditemui'        => 'Wakasek Sarpras',
            'hasil'                => 'Aula tersedia',
            'status_tindak_lanjut' => 'Selesai',
        ])->assertRedirect();

        $eoVisit = Kunjungan::where('tujuan_kunjungan', 'Survey Lokasi Expo')->firstOrFail();
        $this->assertEquals($this->eo->id, $eoVisit->user_id);

        // Sales1 creates own visit
        $this->actingAs($this->sales1)->post(route('prospek.kunjungan.store', $this->prospek->id), [
            'tanggal'              => '2026-11-23',
            'tujuan_kunjungan'     => 'Kunjungan Sales 1',
            'pihak_ditemui'        => 'BK',
            'hasil'                => 'Data siswa diterima',
            'status_tindak_lanjut' => 'Dalam Proses',
        ])->assertRedirect();

        $sales1Visit = Kunjungan::where('tujuan_kunjungan', 'Kunjungan Sales 1')->firstOrFail();

        // Sales2 CANNOT update or delete Sales1's visit (403)
        $this->actingAs($this->sales2)->put(route('prospek.kunjungan.update', $sales1Visit->id), [
            'tanggal'              => '2026-11-23',
            'tujuan_kunjungan'     => 'Diubah Paksa',
            'pihak_ditemui'        => 'BK',
            'hasil'                => 'Diubah',
            'status_tindak_lanjut' => 'Selesai',
        ])->assertStatus(403);

        $this->actingAs($this->sales2)->delete(route('prospek.kunjungan.destroy', $sales1Visit->id))
            ->assertStatus(403);

        // Data Analyst CANNOT update or delete visit (403)
        $this->actingAs($this->analyst)->put(route('prospek.kunjungan.update', $sales1Visit->id), [
            'tanggal'              => '2026-11-23',
            'tujuan_kunjungan'     => 'Diubah Analyst',
            'pihak_ditemui'        => 'BK',
            'hasil'                => 'Diubah',
            'status_tindak_lanjut' => 'Selesai',
        ])->assertStatus(403);

        // Sales1 CAN update their own visit
        $this->actingAs($this->sales1)->put(route('prospek.kunjungan.update', $sales1Visit->id), [
            'tanggal'              => '2026-11-23',
            'tujuan_kunjungan'     => 'Kunjungan Sales 1 Revisi',
            'pihak_ditemui'        => 'Guru BK',
            'hasil'                => 'Data siswa terverifikasi',
            'status_tindak_lanjut' => 'Selesai',
        ])->assertRedirect();
        $this->assertEquals('Kunjungan Sales 1 Revisi', $sales1Visit->fresh()->tujuan_kunjungan);

        // SPV CAN update subordinate Sales1's visit, and Admin CAN delete EO's visit
        $this->actingAs($this->spv)->put(route('prospek.kunjungan.update', $sales1Visit->id), [
            'tanggal'              => '2026-11-23',
            'tujuan_kunjungan'     => 'Disetujui SPV',
            'pihak_ditemui'        => 'Guru BK',
            'hasil'                => 'Selesai',
            'status_tindak_lanjut' => 'Selesai',
        ])->assertRedirect();
        $this->assertEquals('Disetujui SPV', $sales1Visit->fresh()->tujuan_kunjungan);

        $this->actingAs($this->admin)->delete(route('prospek.kunjungan.destroy', $eoVisit->id))
            ->assertRedirect();
        $this->assertDatabaseMissing('kunjungans', ['id' => $eoVisit->id]);
    }

    public function test_data_analyst_dashboard_handles_follow_ups_with_joined_prospeks_without_ambiguity(): void
    {
        $prospekCs = Prospek::create([
            'name'       => 'Prospek CS',
            'type'       => 'Individu',
            'pic'        => 'Calon Maba',
            'whatsapp'   => '081999888777',
            'status'     => 'FORMULIR',
            'sales_id'   => $this->sales1->id,
            'cs_id'      => $this->cs->id,
            'wilayah_id' => $this->wilayah->id,
        ]);

        FollowUp::create([
            'prospek_id' => $this->prospek->id,
            'user_id'    => $this->sales1->id,
            'metode'     => 'WhatsApp',
            'tanggal'    => now(),
            'hasil'      => 'Dijawab',
            'catatan'    => 'Follow up sales',
        ]);

        FollowUp::create([
            'prospek_id' => $prospekCs->id,
            'user_id'    => $this->cs->id,
            'metode'     => 'Telepon',
            'tanggal'    => now(),
            'hasil'      => 'Dijawab',
            'catatan'    => 'Follow up cs',
        ]);

        $res = $this->actingAs($this->analyst)->getJson(route('dashboard.data-analyst', ['ajax' => '1']));
        $res->assertStatus(200);
        $res->assertJsonPath('success', true);
    }

    public function test_same_place_kunjungan_stacks_and_renders_across_all_roles(): void
    {
        $visit1 = Kunjungan::create([
            'nomor'                => 'KNJ-TEST-001',
            'tanggal'              => '2026-11-05',
            'waktu'                => '09:00:00',
            'sales_id'             => $this->sales1->id,
            'user_id'              => $this->sales1->id,
            'jenis'                => 'Sekolah',
            'tujuan_id'            => $this->sekolah->id,
            'nama_institusi'       => $this->sekolah->nama,
            'tujuan_kunjungan'     => 'Kunjungan Awal Sekolah A',
            'pic_name'             => 'Pak Kepala Sekolah',
            'pihak_ditemui'        => 'Pak Kepala Sekolah',
            'pic_whatsapp'         => '081234567890',
            'hasil'                => 'Perkenalan program PMB',
            'status'               => 'Selesai',
            'status_tindak_lanjut' => 'Perlu Tindak Lanjut',
        ]);

        // Tambah kunjungan lanjutan langsung dari Kunjungan #1 (tanpa prospek_id)
        $this->actingAs($this->sales1)
            ->post(route('kunjungan.lanjutan.store', $visit1->id), [
                'tanggal'              => '2026-11-12',
                'waktu'                => '11:00',
                'tujuan_kunjungan'     => 'Follow-up MoU Sekolah A',
                'pihak_ditemui'        => 'Ibu Waka Humas',
                'hasil'                => 'Draft MoU diserahkan',
                'status_tindak_lanjut' => 'Dalam Proses',
                'catatan'              => 'Menunggu persetujuan yayasan',
            ])
            ->assertRedirect();

        $samePlace = Kunjungan::where('jenis', 'Sekolah')->where('tujuan_id', $this->sekolah->id)->get();
        $this->assertCount(2, $samePlace);

        $visit2 = Kunjungan::where('tujuan_kunjungan', 'Follow-up MoU Sekolah A')->firstOrFail();
        $this->assertEquals($this->sales1->id, $visit2->user_id);

        // Detail pages across roles show both stacked visits
        $salesDetail = $this->actingAs($this->sales1)->get(route('sales.kunjungan.show', $visit2->id));
        $salesDetail->assertStatus(200);
        $salesDetail->assertSee('Riwayat Kunjungan di Tempat Ini');
        $salesDetail->assertSee('2 Kunjungan');
        $salesDetail->assertSee('Kunjungan Awal Sekolah A');
        $salesDetail->assertSee('Follow-up MoU Sekolah A');

        $spvDetail = $this->actingAs($this->spv)->get(route('spv.kunjungan.show', $visit2->id));
        $spvDetail->assertStatus(200);
        $spvDetail->assertSee('2 Kunjungan');
        $spvDetail->assertSee('Kunjungan Awal Sekolah A');
        $spvDetail->assertSee('Follow-up MoU Sekolah A');

        // Index pages for Sales, SPV, Admin, CS, HM, EO, Data Analyst
        $this->actingAs($this->sales1)->get(route('sales.kunjungan.index'))->assertStatus(200)->assertSee('Kunjungan Awal Sekolah A');
        $this->actingAs($this->spv)->get(route('spv.kunjungan.index'))->assertStatus(200)->assertSee('Kunjungan Awal Sekolah A');
        $this->actingAs($this->admin)->get(route('admin.kunjungan.index'))->assertStatus(200)->assertSee('Follow-up MoU Sekolah A');
        $this->actingAs($this->cs)->get(route('kunjungan.index'))->assertStatus(200);
        $this->actingAs($this->hm)->get(route('kunjungan.index'))->assertStatus(200)->assertSee('Kunjungan Awal Sekolah A');
        $this->actingAs($this->eo)->get(route('kunjungan.index'))->assertStatus(200)->assertSee('Kunjungan');
        $this->actingAs($this->analyst)->get(route('kunjungan.index'))->assertStatus(200)->assertSee('Kunjungan Awal Sekolah A');

        // Data Analyst prospek table links to prospek.show and stays read-only on lanjutan POST
        $this->actingAs($this->analyst)->get(route('analyst.prospek.index'))
            ->assertStatus(200)
            ->assertSee(route('prospek.show', $this->prospek->id));

        $this->actingAs($this->analyst)
            ->post(route('kunjungan.lanjutan.store', $visit1->id), [
                'tanggal'              => '2026-11-15',
                'tujuan_kunjungan'     => 'Ditolak Analyst',
                'pihak_ditemui'        => 'PIC',
                'hasil'                => 'Hasil',
                'status_tindak_lanjut' => 'Selesai',
            ])
            ->assertStatus(403);

        // Data Analyst can view any kunjungan detail (even standalone Sales visit), but stays read-only
        $this->actingAs($this->analyst)->get(route('kunjungan.show', $visit1->id))
            ->assertStatus(200)
            ->assertSee('Kunjungan Awal Sekolah A');

        // 403 page for Data Analyst must show Data Analyst read-only explanation & smart back button, not CS prospek text
        $analystDenied = $this->actingAs($this->analyst)->get(route('kunjungan.create'));
        $analystDenied->assertStatus(403);
        $analystDenied->assertSee('Data Analyst');
        $analystDenied->assertSee('handleBackNavigation()');
        $analystDenied->assertDontSee('Customer Service (CS)');

        // Cross-role/cross-officer: Sales2 CAN view Sales1's standalone visit for follow-up, but CANNOT update or delete it
        $this->actingAs($this->sales2)->get(route('kunjungan.show', $visit1->id))->assertStatus(200);
        $this->actingAs($this->sales2)
            ->put(route('kunjungan.update', $visit1->id), [
                'tujuan_kunjungan' => 'Ubah Paksa Sales2',
                'hasil'            => 'Diubah',
            ])
            ->assertStatus(403);
        $this->actingAs($this->sales2)
            ->delete(route('kunjungan.destroy', $visit1->id))
            ->assertStatus(403);
    }

    public function test_kunjungan_exports_include_urutan_kunjungan_column_from_original_history_across_roles(): void
    {
        $v1 = Kunjungan::create([
            'prospek_id'           => $this->prospek->id,
            'nomor'                => 'KNJ-EXP-001',
            'tanggal'              => '2026-11-01',
            'waktu'                => '09:00:00',
            'sales_id'             => $this->sales1->id,
            'user_id'              => $this->sales1->id,
            'jenis'                => 'Sekolah',
            'tujuan_id'            => $this->sekolah->id,
            'nama_institusi'       => $this->sekolah->nama,
            'tujuan_kunjungan'     => 'Kunjungan Pertama',
            'pic_name'             => 'Ibu Waka',
            'pihak_ditemui'        => 'Ibu Waka',
            'pic_whatsapp'         => '081234567890',
            'hasil'                => 'Perkenalan',
            'status'               => 'Selesai',
            'status_tindak_lanjut' => 'Perlu Tindak Lanjut',
        ]);

        $v2 = Kunjungan::create([
            'prospek_id'           => $this->prospek->id,
            'nomor'                => 'KNJ-EXP-002',
            'tanggal'              => '2026-11-10',
            'waktu'                => '10:00:00',
            'sales_id'             => $this->spv->id,
            'user_id'              => $this->spv->id,
            'jenis'                => 'Sekolah',
            'tujuan_id'            => $this->sekolah->id,
            'nama_institusi'       => $this->sekolah->nama,
            'tujuan_kunjungan'     => 'Kunjungan Kedua',
            'pic_name'             => 'Kepala Sekolah',
            'pihak_ditemui'        => 'Kepala Sekolah',
            'pic_whatsapp'         => '081234567890',
            'hasil'                => 'Pembahasan MoU',
            'status'               => 'Selesai',
            'status_tindak_lanjut' => 'Dalam Proses',
        ]);

        $v3 = Kunjungan::create([
            'prospek_id'           => $this->prospek->id,
            'nomor'                => 'KNJ-EXP-003',
            'tanggal'              => '2026-11-20',
            'waktu'                => '13:00:00',
            'sales_id'             => $this->sales1->id,
            'user_id'              => $this->sales1->id,
            'jenis'                => 'Sekolah',
            'tujuan_id'            => $this->sekolah->id,
            'nama_institusi'       => $this->sekolah->nama,
            'tujuan_kunjungan'     => 'Kunjungan Ketiga',
            'pic_name'             => 'Kepala Sekolah',
            'pihak_ditemui'        => 'Kepala Sekolah',
            'pic_whatsapp'         => '081234567890',
            'hasil'                => 'Sepakat MoU',
            'status'               => 'Selesai',
            'status_tindak_lanjut' => 'Kerja Sama Disepakati',
        ]);

        // Helper to read streamed xlsx into rows
        $readXlsxRows = function ($response): array {
            ob_start();
            $response->sendContent();
            $binary = ob_get_clean();
            $tmpFile = tempnam(sys_get_temp_dir(), 'knj_exp_') . '.xlsx';
            file_put_contents($tmpFile, $binary);
            $spreadsheet = \PhpOffice\PhpSpreadsheet\IOFactory::load($tmpFile);
            $rows = $spreadsheet->getActiveSheet()->toArray();
            @unlink($tmpFile);
            return $rows;
        };

        $extractUrutanMap = function (array $rows, string $roleLabel): array {
            $headers = $rows[0] ?? [];
            $urutanColIdx = array_search('Urutan Kunjungan', $headers, true);
            $nomorColIdx = array_search('Nomor Kunjungan', $headers, true);
            $this->assertNotFalse($urutanColIdx, 'Header Urutan Kunjungan harus ada untuk role ' . $roleLabel);
            $this->assertNotFalse($nomorColIdx);

            $map = [];
            foreach (array_slice($rows, 1) as $r) {
                if (!empty($r[$nomorColIdx])) {
                    $map[$r[$nomorColIdx]] = $r[$urutanColIdx];
                }
            }
            return $map;
        };

        // 1. ExportController::exportKunjungan across full-scope & prospek-scope roles
        foreach ([$this->admin, $this->spv, $this->hm, $this->cs, $this->eo, $this->analyst] as $actor) {
            $res = $this->actingAs($actor)->get(route('export.kunjungan'));
            $res->assertStatus(200);
            $map = $extractUrutanMap($readXlsxRows($res), $actor->role);

            $this->assertEquals('Kunjungan ke-1', $map[$v1->nomor] ?? null);
            $this->assertEquals('Kunjungan ke-2', $map[$v2->nomor] ?? null);
            $this->assertEquals('Kunjungan ke-3', $map[$v3->nomor] ?? null);
        }

        // Sales1 only exports their own visits (v1 & v3), yet v3 still preserves original order 'Kunjungan ke-3'
        $salesRes = $this->actingAs($this->sales1)->get(route('export.kunjungan'));
        $salesRes->assertStatus(200);
        $salesMap = $extractUrutanMap($readXlsxRows($salesRes), 'Sales');
        $this->assertEquals('Kunjungan ke-1', $salesMap[$v1->nomor] ?? null);
        $this->assertArrayNotHasKey($v2->nomor, $salesMap);
        $this->assertEquals('Kunjungan ke-3', $salesMap[$v3->nomor] ?? null);

        // 2. Filtered export preserves original history order (Kunjungan ke-3 even when earlier dates filtered out)
        $filteredRes = $this->actingAs($this->admin)->get(route('export.kunjungan', ['start_date' => '2026-11-15']));
        $filteredRes->assertStatus(200);
        $filteredRows = $readXlsxRows($filteredRes);
        $fHeaders = $filteredRows[0] ?? [];
        $fUrutanIdx = array_search('Urutan Kunjungan', $fHeaders, true);
        $fNomorIdx = array_search('Nomor Kunjungan', $fHeaders, true);
        $this->assertCount(2, $filteredRows); // header + 1 row (v3)
        $this->assertEquals($v3->nomor, $filteredRows[1][$fNomorIdx]);
        $this->assertEquals('Kunjungan ke-3', $filteredRows[1][$fUrutanIdx]);

        // 3. AnalystExportService::exportKunjungan via analyst.export
        $analystRes = $this->actingAs($this->analyst)->get(route('analyst.export', ['type' => 'kunjungan']));
        $analystRes->assertStatus(200);
        $aMap = $extractUrutanMap($readXlsxRows($analystRes), 'Data Analyst Export');
        $this->assertEquals('Kunjungan ke-1', $aMap[$v1->nomor] ?? null);
        $this->assertEquals('Kunjungan ke-2', $aMap[$v2->nomor] ?? null);
        $this->assertEquals('Kunjungan ke-3', $aMap[$v3->nomor] ?? null);
    }

    public function test_sales_and_cs_can_view_and_follow_up_each_others_visits_preserving_creator_identity(): void
    {
        // Sales1 creates a standalone visit (no prospek_id)
        $salesVisit = Kunjungan::create([
            'nomor'                => 'KNJ-CROSS-001',
            'tanggal'              => '2026-12-01',
            'waktu'                => '09:00:00',
            'sales_id'             => $this->sales1->id,
            'user_id'              => $this->sales1->id,
            'created_by_role'      => $this->sales1->role,
            'jenis'                => 'Sekolah',
            'tujuan_id'            => $this->sekolah->id,
            'nama_institusi'       => $this->sekolah->nama,
            'tujuan_kunjungan'     => 'Kunjungan Awal Sales',
            'pic_name'             => 'Pak Kepsek',
            'pihak_ditemui'        => 'Pak Kepsek',
            'pic_whatsapp'         => '081234567890',
            'hasil'                => 'Minat presentasi',
            'catatan'              => 'Jadwalkan minggu depan',
            'status'               => 'Selesai',
            'status_tindak_lanjut' => 'Perlu Tindak Lanjut',
        ]);

        // CS can view Sales1's visit & add a follow-up visit on it
        $this->actingAs($this->cs)->get(route('kunjungan.show', $salesVisit->id))->assertOk();
        $this->actingAs($this->cs)->post(route('kunjungan.lanjutan.store', $salesVisit->id), [
            'tanggal'              => '2026-12-05',
            'tujuan_kunjungan'     => 'Tindak Lanjut CS',
            'pihak_ditemui'        => 'Ibu BK',
            'hasil'                => 'Siap MoU',
            'status_tindak_lanjut' => 'Dalam Proses',
            'catatan'              => 'CS mengonfirmasi jadwal MoU',
        ])->assertRedirect();

        $csFollowUp = Kunjungan::where('tujuan_kunjungan', 'Tindak Lanjut CS')->firstOrFail();
        $this->assertEquals($this->cs->id, $csFollowUp->user_id);
        $this->assertEquals('CS', $csFollowUp->created_by_role);

        // Sales2 (different Sales user) can view CS's visit & add follow-up visit on CS's visit
        $this->actingAs($this->sales2)->get(route('kunjungan.show', $csFollowUp->id))->assertOk();
        $this->actingAs($this->sales2)->post(route('kunjungan.lanjutan.store', $csFollowUp->id), [
            'tanggal'              => '2026-12-08',
            'tujuan_kunjungan'     => 'Penandatanganan MoU oleh Sales2',
            'pihak_ditemui'        => 'Kepala Sekolah',
            'hasil'                => 'MoU ditandatangani',
            'status_tindak_lanjut' => 'Kerja Sama Disepakati',
            'catatan'              => 'Lanjutan dari catatan CS',
        ])->assertRedirect();

        // All 3 visits remain intact with each creator's user_id & role preserved
        $this->assertCount(3, Kunjungan::where('tujuan_id', $this->sekolah->id)->get());
        $sales2Visit = Kunjungan::where('tujuan_kunjungan', 'Penandatanganan MoU oleh Sales2')->firstOrFail();
        $this->assertEquals($this->sales2->id, $sales2Visit->user_id);
        $this->assertEquals('Sales', $sales2Visit->created_by_role);
        $this->assertEquals('Kunjungan Awal Sales', $salesVisit->fresh()->tujuan_kunjungan);
        $this->assertEquals('Sales', $salesVisit->fresh()->created_by_role);

        // Even if CS creates a brand-new standalone visit for the same Sekolah (without prospek_id) while Sales had prospek_id,
        // both visits group together at the same place with explicit continuation note
        $pVisit1 = Kunjungan::create([
            'prospek_id'           => $this->prospek->id,
            'nomor'                => 'KNJ-SAME-001',
            'tanggal'              => '2026-12-02',
            'waktu'                => '08:00:00',
            'sales_id'             => $this->sales1->id,
            'user_id'              => $this->sales1->id,
            'created_by_role'      => 'Sales',
            'jenis'                => 'Sekolah',
            'tujuan_id'            => $this->sekolah->id,
            'nama_institusi'       => $this->sekolah->nama,
            'tujuan_kunjungan'     => 'Kunjungan Prospek Sales',
            'pic_name'             => 'Pak Kepsek',
            'pihak_ditemui'        => 'Pak Kepsek',
            'pic_whatsapp'         => '081234567890',
            'hasil'                => 'Hasil 1',
            'status'               => 'Selesai',
            'status_tindak_lanjut' => 'Perlu Tindak Lanjut',
        ]);
        $pVisit2 = Kunjungan::create([
            'prospek_id'           => null,
            'nomor'                => 'KNJ-SAME-002',
            'tanggal'              => '2026-12-04',
            'waktu'                => '10:00:00',
            'sales_id'             => $this->cs->id,
            'user_id'              => $this->cs->id,
            'created_by_role'      => 'CS',
            'jenis'                => 'Sekolah',
            'tujuan_id'            => $this->sekolah->id,
            'nama_institusi'       => $this->sekolah->nama,
            'tujuan_kunjungan'     => 'Kunjungan Ulang CS',
            'pic_name'             => 'Ibu BK',
            'pihak_ditemui'        => 'Ibu BK',
            'pic_whatsapp'         => '081234567890',
            'hasil'                => 'Hasil 2',
            'status'               => 'Selesai',
            'status_tindak_lanjut' => 'Dalam Proses',
        ]);

        $history = Kunjungan::getSamePlaceHistoryForVisit($pVisit2, $this->cs);
        $this->assertTrue($history['is_different_officer']);
        $this->assertStringContainsString('Dilanjutkan oleh', (string) $history['continuation_note']);
        $this->assertStringContainsString('CS', (string) $history['continuation_note']);
        $this->assertStringContainsString('Sales', (string) $history['continuation_note']);
        $this->assertGreaterThanOrEqual(2, $history['visit_total_at_place']);
    }
}
