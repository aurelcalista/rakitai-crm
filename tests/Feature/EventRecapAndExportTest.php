<?php

namespace Tests\Feature;

use App\Models\Event;
use App\Models\MasterData;
use App\Models\TahunAkademik;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Tests\TestCase;

class EventRecapAndExportTest extends TestCase
{
    use RefreshDatabase;

    protected User $admin;
    protected User $eo;
    protected User $spv;
    protected User $sales;
    protected User $analyst;
    protected MasterData $typeExpo;
    protected MasterData $typeSeminar;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');

        TahunAkademik::create(['nama' => '2026/2027', 'status' => 'Aktif', 'is_active' => true]);

        $this->admin = User::factory()->create(['role' => 'Admin', 'status' => 'Aktif']);
        $this->eo = User::factory()->create(['role' => 'EO', 'status' => 'Aktif', 'name' => 'EO Pelaksana']);
        $this->spv = User::factory()->create(['role' => 'SPV', 'status' => 'Aktif', 'name' => 'SPV Penanggung']);
        $this->sales = User::factory()->create(['role' => 'Sales', 'status' => 'Aktif']);
        $this->analyst = User::factory()->create(['role' => 'Data Analyst', 'status' => 'Aktif']);

        $this->typeExpo = MasterData::create([
            'type'   => 'jenis_event',
            'kode'   => 'EXP',
            'nama'   => 'Education Expo',
            'status' => 'Aktif',
        ]);

        $this->typeSeminar = MasterData::create([
            'type'   => 'jenis_event',
            'kode'   => 'SEM',
            'nama'   => 'Seminar Kampus',
            'status' => 'Aktif',
        ]);
    }

    public function test_eo_can_create_update_recap_and_delete_event(): void
    {
        // 1. Create event with recap fields & documentation
        $doc = UploadedFile::fake()->create('dokumentasi.pdf', 200, 'application/pdf');

        $createRes = $this->actingAs($this->eo)->post(route('eo.events.store'), [
            'name'                   => 'Edu Expo SMAN 1 Cirebon',
            'type_id'                => $this->typeExpo->id,
            'tanggal'                => '2026-11-15',
            'waktu_mulai'            => '08:00',
            'waktu_selesai'          => '13:00',
            'lokasi'                 => 'Aula SMAN 1 Cirebon',
            'penanggung_jawab_id'    => $this->spv->id,
            'jumlah_peserta'         => 120,
            'jumlah_calon_mahasiswa' => 35,
            'hasil_capaian'          => '35 siswa tertarik mendaftar',
            'evaluasi_catatan'       => 'Antusiasme siswa sangat tinggi',
            'dokumentasi'            => $doc,
            'redirect_to'            => 'rekap',
        ]);

        $createRes->assertRedirect(route('events.rekap.index'));

        $event = Event::where('name', 'Edu Expo SMAN 1 Cirebon')->first();
        $this->assertNotNull($event);
        $this->assertEquals(120, $event->jumlah_peserta);
        $this->assertEquals(35, $event->jumlah_calon_mahasiswa);
        $this->assertEquals($this->spv->id, $event->penanggung_jawab_id);
        $this->assertNotNull($event->dokumentasi);
        Storage::disk('public')->assertExists($event->dokumentasi);

        // 2. Update recap via events.rekap.update
        $updateRes = $this->actingAs($this->admin)->put(route('events.rekap.update', $event), [
            'penanggung_jawab_id'    => $this->spv->id,
            'status'                 => 'Selesai',
            'jumlah_peserta'         => 150,
            'jumlah_calon_mahasiswa' => 45,
            'hasil_capaian'          => '45 siswa mendaftar gelombang 1',
            'evaluasi_catatan'       => 'Perlu tambahan brosur prodi TI',
        ]);

        $updateRes->assertRedirect();
        $event->refresh();
        $this->assertEquals('Selesai', $event->status);
        $this->assertEquals(150, $event->jumlah_peserta);
        $this->assertEquals(45, $event->jumlah_calon_mahasiswa);

        // 3. Delete event
        $delRes = $this->actingAs($this->eo)->delete(route('eo.events.destroy', $event->id), [
            'redirect_to' => 'rekap',
        ]);
        $delRes->assertRedirect(route('events.rekap.index'));
        $this->assertDatabaseMissing('events', ['id' => $event->id]);
    }

    public function test_event_recap_filters_and_excel_export_match_active_filters(): void
    {
        Event::create([
            'name'                   => 'Expo November SMAN 1',
            'nama'                   => 'Expo November SMAN 1',
            'type_id'                => $this->typeExpo->id,
            'tanggal'                => '2026-11-10',
            'waktu_mulai'            => '08:00',
            'waktu_selesai'          => '12:00',
            'lokasi'                 => 'SMAN 1',
            'eo_id'                  => $this->eo->id,
            'penanggung_jawab_id'    => $this->spv->id,
            'status'                 => 'Selesai',
            'jumlah_peserta'         => 200,
            'jumlah_calon_mahasiswa' => 50,
            'hasil_capaian'          => '50 prospek baru',
        ]);

        Event::create([
            'name'                   => 'Seminar Desember SMK 2',
            'nama'                   => 'Seminar Desember SMK 2',
            'type_id'                => $this->typeSeminar->id,
            'tanggal'                => '2026-12-05',
            'waktu_mulai'            => '09:00',
            'waktu_selesai'          => '11:00',
            'lokasi'                 => 'SMK 2',
            'eo_id'                  => $this->eo->id,
            'penanggung_jawab_id'    => $this->eo->id,
            'status'                 => 'Scheduled',
            'jumlah_peserta'         => 80,
            'jumlah_calon_mahasiswa' => 15,
            'hasil_capaian'          => '15 prospek baru',
        ]);

        // Filter index page by typeExpo & date range
        $pageRes = $this->actingAs($this->analyst)->get(route('events.rekap.index', [
            'from_date'           => '2026-11-01',
            'to_date'             => '2026-11-30',
            'type_id'             => $this->typeExpo->id,
            'penanggung_jawab_id' => $this->spv->id,
        ]));
        $pageRes->assertStatus(200);
        $pageRes->assertSee('Expo November SMAN 1');
        $pageRes->assertDontSee('Seminar Desember SMK 2');

        // Export Excel with active filters
        $exportRes = $this->actingAs($this->analyst)->get(route('events.rekap.export', [
            'from_date'           => '2026-11-01',
            'to_date'             => '2026-11-30',
            'type_id'             => $this->typeExpo->id,
            'penanggung_jawab_id' => $this->spv->id,
        ]));
        $exportRes->assertStatus(200);

        $tmp = tempnam(sys_get_temp_dir(), 'evt_xlsx_');
        file_put_contents($tmp, $exportRes->streamedContent());

        $spreadsheet = IOFactory::load($tmp);
        $sheet = $spreadsheet->getActiveSheet();

        $this->assertEquals('Nama Event / Kegiatan', $sheet->getCell('B1')->getValue());
        $this->assertEquals('Expo November SMAN 1', $sheet->getCell('B2')->getValue());
        $this->assertEquals(200, (int) $sheet->getCell('J2')->getValue());
        $this->assertEquals(50, (int) $sheet->getCell('K2')->getValue());
        // Row 3 is blank separator, Row 4 is TOTAL RINGKASAN (so Seminar Desember must not appear)
        $this->assertNotEquals('Seminar Desember SMK 2', $sheet->getCell('B3')->getValue());
        $this->assertEquals('TOTAL RINGKASAN', $sheet->getCell('A4')->getValue());

        unlink($tmp);
    }

    public function test_data_analyst_is_read_only_on_event_recap_and_sales_cannot_edit(): void
    {
        $event = Event::create([
            'name'          => 'Event Proteksi',
            'nama'          => 'Event Proteksi',
            'type_id'       => $this->typeExpo->id,
            'tanggal'       => '2026-11-20',
            'waktu_mulai'   => '08:00',
            'waktu_selesai' => '12:00',
            'lokasi'        => 'Kampus UCIC',
            'eo_id'         => $this->eo->id,
            'status'        => 'Scheduled',
        ]);

        // Data Analyst cannot update event recap (403)
        $this->actingAs($this->analyst)
            ->put(route('events.rekap.update', $event), ['status' => 'Selesai'])
            ->assertStatus(403);

        // Sales cannot update event recap (403 from RoleMiddleware)
        $this->actingAs($this->sales)
            ->put(route('events.rekap.update', $event), ['status' => 'Selesai'])
            ->assertStatus(403);
    }

    public function test_event_qr_attendance_prevents_duplicates_links_prospek_and_updates_recap_and_analyst(): void
    {
        $event = Event::create([
            'name'          => 'Open Campus QR 2026',
            'nama'          => 'Open Campus QR 2026',
            'type_id'       => $this->typeExpo->id,
            'tanggal'       => '2026-11-25',
            'waktu_mulai'   => '08:00',
            'waktu_selesai' => '14:00',
            'lokasi'        => 'Kampus Utama UCIC',
            'eo_id'         => $this->eo->id,
            'status'        => 'Sedang Berjalan',
        ]);

        $this->assertNotEmpty($event->qr_code);

        // 1. Register two participants beforehand (1 stays absent, 1 scans QR later)
        $this->actingAs($this->eo)->post(route('events.rekap.participants.store', $event), [
            'nama'        => 'Budi Terdaftar',
            'no_whatsapp' => '81234560001',
            'asal_instansi' => 'SMAN 1 Cirebon',
        ])->assertRedirect();

        $this->actingAs($this->eo)->post(route('events.rekap.participants.store', $event), [
            'nama'        => 'Siti Belum Scan',
            'no_whatsapp' => '81234560002',
            'asal_instansi' => 'SMAN 2 Cirebon',
        ])->assertRedirect();

        // 2. Budi scans QR twice via public QR route (repeat scan must NOT duplicate attendance)
        $prodi = \App\Models\Prodi::create([
            'kode' => 'TI', 'nama' => 'Teknik Informatika', 'jenjang' => 'S1', 'fakultas' => 'FTI', 'status' => 'Aktif',
        ]);

        $this->post(route('presensi.qr.submit', $event->qr_code), [
            'jenis_instansi'  => 'Sekolah',
            'sekolah_manual'  => 'SMAN 1 Cirebon',
            'nama'            => 'Budi Terdaftar',
            'no_whatsapp'     => '81234560001',
            'prodi_id'        => (string) $prodi->id,
            'kelas'           => 'Reguler',
        ])->assertRedirect(route('kontak-cepat.terima-kasih'));

        // Repeat scan via API scan-qr endpoint with wrong token fails, right token returns already_attended
        $this->postJson('/api/v1/presensi/scan-qr', [
            'qr_code'     => 'EVT-QR-INVALID-TOKEN',
            'nama'        => 'Budi Terdaftar',
            'no_whatsapp' => '81234560001',
        ])->assertStatus(422);

        $repeatRes = $this->postJson('/api/v1/presensi/scan-qr', [
            'qr_code'     => $event->qr_code,
            'nama'        => 'Budi Terdaftar',
            'no_whatsapp' => '81234560001',
        ]);
        $repeatRes->assertStatus(200)->assertJsonPath('already_attended', true);

        // 3. Walk-in participant scans QR -> auto-creates Prospek linked via source_event_id
        $this->post(route('presensi.qr.submit', $event->qr_code), [
            'jenis_instansi'  => 'Sekolah',
            'sekolah_manual'  => 'SMK Telkom',
            'nama'            => 'Andi Walkin QR',
            'no_whatsapp'     => '81234560003',
            'prodi_id'        => (string) $prodi->id,
            'kelas'           => 'Reguler',
        ])->assertRedirect(route('kontak-cepat.terima-kasih'));

        $event->refresh()->loadCount(['participants', 'attendedParticipants']);
        $this->assertEquals(3, $event->effective_registered_count);
        $this->assertEquals(2, $event->attended_count);
        $this->assertEquals(1, $event->absent_count);
        $this->assertEquals(66.7, $event->attendance_percentage);
        $this->assertDatabaseHas('prospeks', [
            'whatsapp'        => '+6281234560003',
            'source_event_id' => $event->id,
        ]);

        // 4. Data Analyst sees Event Recap & Prospek from Event + Rekap Detail page
        $analystPage = $this->actingAs($this->analyst)->get(route('dashboard.data-analyst', [
            'from_date' => '2026-11-01',
            'to_date'   => '2026-12-31',
        ]));
        $analystPage->assertStatus(200);
        $analystPage->assertSee('Open Campus QR 2026');

        $detailPage = $this->actingAs($this->analyst)->get(route('events.rekap.show', $event));
        $detailPage->assertStatus(200);
        $detailPage->assertSee('Budi Terdaftar');
        $detailPage->assertSee('Siti Belum Scan');
        $detailPage->assertSee('Andi Walkin QR');
    }
}
