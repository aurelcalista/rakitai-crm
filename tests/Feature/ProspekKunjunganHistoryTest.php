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

        // Out-of-scope Sales2 cannot view or add follow-up visit to Sales1's standalone visit
        $this->actingAs($this->sales2)->get(route('kunjungan.show', $visit1->id))->assertStatus(403);
        $this->actingAs($this->sales2)
            ->post(route('kunjungan.lanjutan.store', $visit1->id), [
                'tanggal'              => '2026-11-15',
                'tujuan_kunjungan'     => 'Ditolak Sales2',
                'pihak_ditemui'        => 'PIC',
                'hasil'                => 'Hasil',
                'status_tindak_lanjut' => 'Selesai',
            ])
            ->assertStatus(403);
    }
}
