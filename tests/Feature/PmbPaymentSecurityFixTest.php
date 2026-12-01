<?php

namespace Tests\Feature;

use App\Models\Prodi;
use App\Models\Prospek;
use App\Models\ProspekTimeline;
use App\Models\Transaksi;
use App\Models\User;
use App\Models\Voucher;
use App\Models\VoucherUsage;
use App\Services\MidtransService;
use App\Services\VoucherDiscountService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class PmbPaymentSecurityFixTest extends TestCase
{
    use RefreshDatabase;

    protected User $admin;
    protected User $csUser;
    protected Prodi $prodi;
    protected string $serverKey = 'SB-Mid-server-TESTKEY123';
    protected string $clientKey = 'SB-Mid-client-TESTKEY123';

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->create(['role' => 'Admin', 'status' => 'Aktif']);
        $this->csUser = User::factory()->create(['role' => 'CS', 'status' => 'Aktif']);

        $this->prodi = Prodi::create([
            'kode'               => 'TI-SEC',
            'nama'               => 'Teknik Informatika Security',
            'jenjang'            => 'S1',
            'fakultas'           => 'FTI',
            'kuota'              => 100,
            'status'             => 'Aktif',
            'biaya_pendaftaran'  => 300000,
            'biaya_perlengkapan' => 600000,
            'biaya_dpp'          => 5000000,
            'biaya_uang_gedung'  => 0,
            'ukt_options'        => [
                '6_bulan' => ['key' => '6_bulan', 'label' => 'Per 6 Bulan', 'nominal' => 4000000, 'is_active' => true],
            ],
        ]);

        config([
            'services.midtrans.server_key'            => $this->serverKey,
            'services.midtrans.client_key'            => $this->clientKey,
            'services.midtrans.is_production'         => false,
            'services.midtrans.biaya_pendaftaran'     => 300000,
            'services.midtrans.biaya_dp'              => 500000,
            'services.midtrans.total_tagihan_standar' => 5000000,
        ]);
    }

    private function createCamabaWithProspek(string $name = 'Camaba Sec'): array
    {
        static $seq = 1;
        $user = User::factory()->create([
            'name'  => $name,
            'email' => 'camaba_sec_' . $seq . '@ucic.ac.id',
            'role'  => 'Camaba',
        ]);

        $prospek = Prospek::create([
            'user_id'         => $user->id,
            'name'            => $name,
            'email'           => $user->email,
            'whatsapp'        => '0812880000' . str_pad((string) $seq++, 2, '0', STR_PAD_LEFT),
            'no_registrasi'   => 'PMB-SEC-' . $seq,
            'prodi_id'        => $this->prodi->id,
            'status_formulir' => 'Sudah Isi',
            'status'          => 'FORMULIR',
        ]);

        return [$user, $prospek];
    }

    private function generateSignature(string $orderId, string $statusCode, string $grossAmount): string
    {
        return hash('sha512', $orderId . $statusCode . $grossAmount . $this->serverKey);
    }

    /**
     * Skenario 1: Checkout ulang tidak mengganti order_id transaksi yang masih aktif
     */
    public function test_01_checkout_ulang_tidak_mengganti_order_id_transaksi_yang_masih_aktif(): void
    {
        [$user, $prospek] = $this->createCamabaWithProspek('Camaba 01');

        $res1 = $this->actingAs($user)->postJson(route('pmb.checkout', $prospek->id), [
            'category' => Transaksi::KATEGORI_PENDAFTARAN,
            'items'    => ['pendaftaran'],
        ]);
        $res1->assertOk()->assertJson(['success' => true]);
        $orderId1 = $res1->json('order_id');
        $this->assertNotEmpty($orderId1);

        // Checkout ulang dengan item yang sama tanpa fresh=true
        $res2 = $this->actingAs($user)->postJson(route('pmb.checkout', $prospek->id), [
            'category' => Transaksi::KATEGORI_PENDAFTARAN,
            'items'    => ['pendaftaran'],
        ]);
        $res2->assertOk()->assertJson(['success' => true]);
        $orderId2 = $res2->json('order_id');

        // Order ID harus tetap sama, tidak diganti / dioverwrite
        $this->assertEquals($orderId1, $orderId2);

        // Pastikan hanya ada 1 transaksi pending di database
        $this->assertEquals(1, Transaksi::where('prospek_id', $prospek->id)->count());
    }

    /**
     * Skenario 2: Webhook transaksi lama (rejected/replaced) tetap dikenali jika order_id ada di DB
     */
    public function test_02_webhook_transaksi_lama_tetap_dikenali_jika_order_id_ada_di_db(): void
    {
        [$user, $prospek] = $this->createCamabaWithProspek('Camaba 02');

        $oldOrderId = 'TRX-OLD-' . uniqid();
        $oldTx = Transaksi::create([
            'order_id'          => $oldOrderId,
            'prospek_id'        => $prospek->id,
            'user_id'           => $user->id,
            'kategori'          => Transaksi::KATEGORI_PENDAFTARAN,
            'nominal'           => 300000,
            'tanggal'           => now(),
            'payment_status'    => Transaksi::STATUS_REJECTED,
            'detail_pembayaran' => 'Biaya Pendaftaran PMB',
            'selected_items'    => ['pendaftaran'],
        ]);

        $signature = $this->generateSignature($oldOrderId, '200', '300000.00');

        $response = $this->postJson(route('pmb.midtrans.notification'), [
            'order_id'           => $oldOrderId,
            'status_code'        => '200',
            'gross_amount'       => '300000.00',
            'signature_key'      => $signature,
            'transaction_status' => 'settlement',
            'payment_type'       => 'bank_transfer',
        ]);

        $response->assertOk();
        $oldTx->refresh();
        $this->assertEquals(Transaksi::STATUS_VERIFIED, $oldTx->payment_status);
    }

    /**
     * Skenario 3: Pembayaran satu komponen tidak langsung mengubah status prospek menjadi LUNAS
     */
    public function test_03_pembayaran_satu_komponen_tidak_langsung_mengubah_status_prospek_menjadi_lunas(): void
    {
        [$user, $prospek] = $this->createCamabaWithProspek('Camaba 03');
        $this->assertEquals('FORMULIR', $prospek->status);

        $orderId = 'TRX-PARTIAL-' . uniqid();
        Transaksi::create([
            'order_id'          => $orderId,
            'prospek_id'        => $prospek->id,
            'user_id'           => $user->id,
            'kategori'          => Transaksi::KATEGORI_PENDAFTARAN,
            'nominal'           => 300000,
            'tanggal'           => now(),
            'payment_status'    => Transaksi::STATUS_PENDING,
            'detail_pembayaran' => 'Biaya Pendaftaran PMB',
            'selected_items'    => ['pendaftaran'],
        ]);

        $signature = $this->generateSignature($orderId, '200', '300000.00');

        $res = $this->postJson(route('pmb.midtrans.notification'), [
            'order_id'           => $orderId,
            'status_code'        => '200',
            'gross_amount'       => '300000.00',
            'signature_key'      => $signature,
            'transaction_status' => 'settlement',
            'payment_type'       => 'bank_transfer',
        ]);
        $res->assertOk();

        $prospek->refresh();
        // Status prospek TIDAK boleh menjadi LUNAS karena baru membayar pendaftaran saja
        $this->assertNotEquals('LUNAS', $prospek->status);
    }

    /**
     * Skenario 4: Status LUNAS hanya muncul setelah seluruh kewajiban terpenuhi
     */
    public function test_04_status_lunas_hanya_muncul_setelah_seluruh_kewajiban_terpenuhi(): void
    {
        [$user, $prospek] = $this->createCamabaWithProspek('Camaba 04');

        // Bayar 4 komponen pertama terlebih dahulu
        Transaksi::create([
            'order_id'          => 'TRX-PART1-' . uniqid(),
            'prospek_id'        => $prospek->id,
            'user_id'           => $user->id,
            'kategori'          => Transaksi::KATEGORI_PENDAFTARAN,
            'nominal'           => 5900000,
            'tanggal'           => now(),
            'payment_status'    => Transaksi::STATUS_VERIFIED,
            'detail_pembayaran' => 'Pendaftaran, Perlengkapan, DPP, Uang Gedung',
            'selected_items'    => ['pendaftaran', 'perlengkapan', 'dpp', 'uang_gedung'],
        ]);

        $prospek->refresh();
        $this->assertNotEquals('LUNAS', $prospek->status);

        // Bayar komponen terakhir: UKT
        $finalOrderId = 'TRX-FINAL-UKT-' . uniqid();
        Transaksi::create([
            'order_id'          => $finalOrderId,
            'prospek_id'        => $prospek->id,
            'user_id'           => $user->id,
            'kategori'          => Transaksi::KATEGORI_PENDAFTARAN,
            'nominal'           => 4000000,
            'tanggal'           => now(),
            'payment_status'    => Transaksi::STATUS_PENDING,
            'detail_pembayaran' => 'UKT Semester 1',
            'selected_items'    => ['ukt'],
        ]);

        $signature = $this->generateSignature($finalOrderId, '200', '4000000.00');

        $res = $this->postJson(route('pmb.midtrans.notification'), [
            'order_id'           => $finalOrderId,
            'status_code'        => '200',
            'gross_amount'       => '4000000.00',
            'signature_key'      => $signature,
            'transaction_status' => 'settlement',
            'payment_type'       => 'bank_transfer',
        ]);
        $res->assertOk();

        $prospek->refresh();
        // Sekarang seluruh kewajiban lunas, status prospek menjadi LUNAS
        $this->assertEquals('LUNAS', $prospek->status);
    }

    /**
     * Skenario 5: Pengguna tidak dapat mengakses data transaksi milik Camaba lain (IDOR test)
     */
    public function test_05_pengguna_tidak_dapat_mengakses_data_transaksi_milik_camaba_lain_idor(): void
    {
        [$userA, $prospekA] = $this->createCamabaWithProspek('Camaba 05A');
        [$userB, $prospekB] = $this->createCamabaWithProspek('Camaba 05B');

        $orderA = 'TRX-ORDER-A-' . uniqid();
        Transaksi::create([
            'order_id'          => $orderA,
            'prospek_id'        => $prospekA->id,
            'user_id'           => $userA->id,
            'kategori'          => Transaksi::KATEGORI_PENDAFTARAN,
            'nominal'           => 300000,
            'tanggal'           => now(),
            'payment_status'    => Transaksi::STATUS_PENDING,
            'detail_pembayaran' => 'Pendaftaran',
        ]);

        // 1. Guest (unauthenticated) dapat memeriksa status pembayaran tanpa membocorkan data pribadi (pendaftar_name null)
        $resGuest = $this->getJson(route('pmb.pembayaran.status', $orderA));
        $resGuest->assertOk()->assertJson(['success' => true, 'order_id' => $orderA]);
        $this->assertNull($resGuest->json('pendaftar_name'));

        // 2. Camaba B mengakses transaksi Camaba A harus ditolak 403 (IDOR dicegah)
        $resB = $this->actingAs($userB)->getJson(route('pmb.pembayaran.status', $orderA));
        $resB->assertStatus(403);

        // 3. Camaba B mencoba membuka halaman pembayaran Camaba A via web juga ditolak 403
        $resBPage = $this->actingAs($userB)->get(route('pmb.bayar', $orderA));
        $resBPage->assertStatus(403);

        // 4. Camaba A mengakses transaksinya sendiri harus sukses 200 (tetapi tanpa membocorkan pendaftar_name ke Camaba)
        $resA = $this->actingAs($userA)->getJson(route('pmb.pembayaran.status', $orderA));
        $resA->assertOk()->assertJson(['success' => true, 'order_id' => $orderA]);
        $this->assertNull($resA->json('pendaftar_name'));

        // 5. Staff (Admin) mengakses transaksi harus sukses 200 dan dapat melihat pendaftar_name
        $resAdmin = $this->actingAs($this->admin)->getJson(route('pmb.pembayaran.status', $orderA));
        $resAdmin->assertOk()->assertJson(['success' => true, 'pendaftar_name' => $prospekA->name]);
    }

    /**
     * Skenario 6: Guest checkout memerlukan mekanisme akses yang aman dan menolak request sembarangan
     */
    public function test_06_guest_checkout_memerlukan_mekanisme_akses_yang_aman_dan_menolak_request_sembarangan(): void
    {
        [$user, $prospek] = $this->createCamabaWithProspek('Camaba 06');

        // Request unauthenticated tanpa signed URL dan tanpa order_id valid
        $response = $this->postJson(route('pmb.checkout', $prospek->id), [
            'category' => Transaksi::KATEGORI_PENDAFTARAN,
            'items'    => ['pendaftaran'],
        ]);

        $response->assertStatus(403)
            ->assertJson([
                'success' => false,
                'message' => 'Sesi pembayaran tidak valid atau telah kadaluarsa.',
            ]);
    }

    /**
     * Skenario 7: Request checkout tidak dapat melewati urutan pembayaran (backend gate)
     */
    public function test_07_request_checkout_tidak_dapat_melewati_urutan_pembayaran_backend_gate(): void
    {
        [$user, $prospek] = $this->createCamabaWithProspek('Camaba 07');

        // Mencoba checkout 'dpp' langsung tanpa memilih pendaftaran & perlengkapan terlebih dahulu
        $response = $this->actingAs($user)->postJson(route('pmb.checkout', $prospek->id), [
            'category' => Transaksi::KATEGORI_PENDAFTARAN,
            'items'    => ['dpp'],
        ]);

        $response->assertStatus(422);
        $this->assertStringContainsString('terlebih dahulu', strtolower($response->json('message')));
    }

    /**
     * Skenario 8: Camaba dapat melakukan lebih dari dua transaksi (verifiedCount limit removed)
     */
    public function test_08_camaba_dapat_melakukan_lebih_dari_dua_transaksi(): void
    {
        [$user, $prospek] = $this->createCamabaWithProspek('Camaba 08');

        // Transaksi 1: Pendaftaran (Verified)
        Transaksi::create([
            'order_id'          => 'TRX-1-' . uniqid(),
            'prospek_id'        => $prospek->id,
            'user_id'           => $user->id,
            'kategori'          => Transaksi::KATEGORI_PENDAFTARAN,
            'nominal'           => 300000,
            'tanggal'           => now(),
            'payment_status'    => Transaksi::STATUS_VERIFIED,
            'detail_pembayaran' => 'Pendaftaran',
            'selected_items'    => ['pendaftaran'],
        ]);

        // Transaksi 2: Perlengkapan (Verified)
        Transaksi::create([
            'order_id'          => 'TRX-2-' . uniqid(),
            'prospek_id'        => $prospek->id,
            'user_id'           => $user->id,
            'kategori'          => Transaksi::KATEGORI_PENDAFTARAN,
            'nominal'           => 600000,
            'tanggal'           => now(),
            'payment_status'    => Transaksi::STATUS_VERIFIED,
            'detail_pembayaran' => 'Perlengkapan',
            'selected_items'    => ['perlengkapan'],
        ]);

        // Transaksi 3: DPP (Harus bisa dibuat tanpa pesan "Maksimal 2 transaksi")
        $response = $this->actingAs($user)->postJson(route('pmb.checkout', $prospek->id), [
            'category' => Transaksi::KATEGORI_PENDAFTARAN,
            'items'    => ['dpp'],
        ]);

        $response->assertOk()->assertJson(['success' => true]);
        $this->assertDatabaseHas('transaksis', [
            'prospek_id' => $prospek->id,
            'nominal'    => 5000000,
        ]);
    }

    /**
     * Skenario 9: Webhook berulang tidak menghasilkan pencatatan ganda (idempotency)
     */
    public function test_09_webhook_berulang_tidak_menghasilkan_pencatatan_ganda_idempotency(): void
    {
        [$user, $prospek] = $this->createCamabaWithProspek('Camaba 09');

        $orderId = 'TRX-IDEMP-' . uniqid();
        Transaksi::create([
            'order_id'          => $orderId,
            'prospek_id'        => $prospek->id,
            'user_id'           => $user->id,
            'kategori'          => Transaksi::KATEGORI_PENDAFTARAN,
            'nominal'           => 300000,
            'tanggal'           => now(),
            'payment_status'    => Transaksi::STATUS_PENDING,
            'detail_pembayaran' => 'Biaya Pendaftaran PMB',
            'selected_items'    => ['pendaftaran'],
        ]);

        $signature = $this->generateSignature($orderId, '200', '300000.00');
        $payload = [
            'order_id'           => $orderId,
            'status_code'        => '200',
            'gross_amount'       => '300000.00',
            'signature_key'      => $signature,
            'transaction_status' => 'settlement',
            'payment_type'       => 'bank_transfer',
        ];

        // Webhook pertama
        $res1 = $this->postJson(route('pmb.midtrans.notification'), $payload);
        $res1->assertOk();

        $timelineCount1 = ProspekTimeline::where('prospek_id', $prospek->id)->count();

        // Webhook kedua (duplikat / retry Midtrans)
        $res2 = $this->postJson(route('pmb.midtrans.notification'), $payload);
        $res2->assertOk();

        $timelineCount2 = ProspekTimeline::where('prospek_id', $prospek->id)->count();

        // Timeline tidak boleh bertambah ganda
        $this->assertEquals($timelineCount1, $timelineCount2);
    }

    /**
     * Skenario 10: Webhook dan sync API berjalan bersamaan — tidak merusak status (race condition)
     */
    public function test_10_webhook_dan_sync_api_berjalan_bersamaan_tidak_merusak_status(): void
    {
        [$user, $prospek] = $this->createCamabaWithProspek('Camaba 10');

        $orderId = 'TRX-RACE-' . uniqid();
        $tx = Transaksi::create([
            'order_id'          => $orderId,
            'prospek_id'        => $prospek->id,
            'user_id'           => $user->id,
            'kategori'          => Transaksi::KATEGORI_PENDAFTARAN,
            'nominal'           => 300000,
            'tanggal'           => now(),
            'payment_status'    => Transaksi::STATUS_PENDING,
            'detail_pembayaran' => 'Biaya Pendaftaran PMB',
            'selected_items'    => ['pendaftaran'],
        ]);

        $signature = $this->generateSignature($orderId, '200', '300000.00');

        // Eksekusi webhook
        $this->postJson(route('pmb.midtrans.notification'), [
            'order_id'           => $orderId,
            'status_code'        => '200',
            'gross_amount'       => '300000.00',
            'signature_key'      => $signature,
            'transaction_status' => 'settlement',
            'payment_type'       => 'bank_transfer',
        ])->assertOk();

        $tx->refresh();
        $this->assertEquals(Transaksi::STATUS_VERIFIED, $tx->payment_status);

        // Simulasi sync langsung dari processNotification (mode skip signature)
        $midtransService = app(MidtransService::class);
        $synced = $midtransService->processNotification([
            'order_id'           => $orderId,
            'status_code'        => '200',
            'gross_amount'       => '300000.00',
            'transaction_status' => 'settlement',
            'payment_type'       => 'bank_transfer',
        ], false);

        $this->assertEquals(Transaksi::STATUS_VERIFIED, $synced['payment_status']);
        $this->assertEquals(1, ProspekTimeline::where('prospek_id', $prospek->id)->count());
    }

    /**
     * Skenario 11: Voucher yang sudah dilepas tidak dapat digunakan pada transaksi lama
     */
    public function test_11_voucher_yang_sudah_dilepas_tidak_dapat_digunakan_pada_transaksi_lama(): void
    {
        [$user, $prospek] = $this->createCamabaWithProspek('Camaba 11');

        $voucher = Voucher::create([
            'code'                => 'VCR-DISC-50',
            'name'                => 'Diskon DPP 50%',
            'discount_percentage' => 50,
            'discount_amount'     => 2500000,
            'quota'               => 10,
            'used_quota'          => 0,
            'is_active'           => true,
            'expires_at'          => now()->addDays(10),
        ]);

        // Checkout dengan voucher untuk 5 komponen
        $allFive = ['pendaftaran', 'perlengkapan', 'dpp', 'uang_gedung', 'ukt'];
        $res = $this->actingAs($user)->postJson(route('pmb.checkout', $prospek->id), [
            'category'     => Transaksi::KATEGORI_PENDAFTARAN,
            'items'        => $allFive,
            'voucher_code' => $voucher->code,
            'ukt_period'   => '6_bulan',
        ]);
        $res->assertOk();
        $orderId = $res->json('order_id');

        $pendingTx = Transaksi::where('order_id', $orderId)->first();
        $this->assertNotNull($pendingTx);
        $this->assertEquals(Transaksi::STATUS_PENDING, $pendingTx->payment_status);

        // Lepas voucher
        VoucherDiscountService::removeVoucher($prospek);

        // Transaksi pending lama yang memiliki nominal diskon harus ditolak/dibatalkan
        $pendingTx->refresh();
        $this->assertEquals(Transaksi::STATUS_REJECTED, $pendingTx->payment_status);
        $this->assertStringContainsString('dibatalkan', strtolower($pendingTx->rejection_reason ?? ''));
    }

    /**
     * Skenario 12: Identifikasi komponen tidak bergantung pada nominal hardcoded (uses selected_items)
     */
    public function test_12_identifikasi_komponen_tidak_bergantung_pada_nominal_hardcoded(): void
    {
        [$user, $prospek] = $this->createCamabaWithProspek('Camaba 12');

        // Transaksi dengan nominal non-standar (misalnya pendaftaran 450rb) namun selected_items disimpan
        $tx = Transaksi::create([
            'order_id'          => 'TRX-CUSTOM-' . uniqid(),
            'prospek_id'        => $prospek->id,
            'user_id'           => $user->id,
            'kategori'          => Transaksi::KATEGORI_PENDAFTARAN,
            'nominal'           => 450000,
            'tanggal'           => now(),
            'payment_status'    => Transaksi::STATUS_VERIFIED,
            'detail_pembayaran' => 'Custom Payment Pendaftaran Khusus',
            'selected_items'    => ['pendaftaran'],
        ]);

        $prospek->load('transaksis');
        $paidItems = MidtransService::resolvePaidItems($prospek);

        // Harus teridentifikasi lunas berdasarkan selected_items
        $this->assertTrue($paidItems['pendaftaran']);
        $this->assertFalse($paidItems['perlengkapan']);
    }

    /**
     * Skenario 13: Sinkronisasi status API tidak bergantung pada signature_key webhook
     */
    public function test_13_sinkronisasi_status_api_tidak_bergantung_pada_signature_key_webhook(): void
    {
        [$user, $prospek] = $this->createCamabaWithProspek('Camaba 13');

        $orderId = 'TRX-SYNC-' . uniqid();
        Transaksi::create([
            'order_id'          => $orderId,
            'prospek_id'        => $prospek->id,
            'user_id'           => $user->id,
            'kategori'          => Transaksi::KATEGORI_PENDAFTARAN,
            'nominal'           => 300000,
            'tanggal'           => now(),
            'payment_status'    => Transaksi::STATUS_PENDING,
            'detail_pembayaran' => 'Biaya Pendaftaran PMB',
            'selected_items'    => ['pendaftaran'],
        ]);

        $payloadWithoutSignature = [
            'order_id'           => $orderId,
            'status_code'        => '200',
            'gross_amount'       => '300000.00',
            'transaction_status' => 'settlement',
            'payment_type'       => 'bank_transfer',
        ];

        $midtransService = app(MidtransService::class);

        // Jika requireSignature = true, harus ditolak
        $rejected = false;
        try {
            $midtransService->processNotification($payloadWithoutSignature, true);
        } catch (\Exception $e) {
            $rejected = true;
        }
        $this->assertTrue($rejected, 'Webhook harus menolak payload tanpa signature_key');

        // Jika requireSignature = false (resmi dari API Midtrans), harus diterima
        $synced = $midtransService->processNotification($payloadWithoutSignature, false);
        $this->assertNotNull($synced);
        $this->assertEquals(Transaksi::STATUS_VERIFIED, $synced['payment_status']);
    }

    /**
     * Skenario 14: Error internal tidak ditampilkan ke frontend
     */
    public function test_14_error_internal_tidak_ditampilkan_ke_frontend(): void
    {
        [$user, $prospek] = $this->createCamabaWithProspek('Camaba 14');

        // Buat mock service yang melempar exception fatal
        $mockService = $this->createMock(MidtransService::class);
        $mockService->method('createCategoryTransaksi')
            ->willThrowException(new \RuntimeException('Sensitive DB query or credential failed in line 42'));

        $this->app->instance(MidtransService::class, $mockService);

        $response = $this->actingAs($user)->postJson(route('pmb.checkout', $prospek->id), [
            'category' => Transaksi::KATEGORI_PENDAFTARAN,
            'items'    => ['pendaftaran'],
        ]);

        $response->assertStatus(500);
        $this->assertFalse($response->json('success'));
        $this->assertEquals(
            'Terjadi kesalahan saat memproses pembayaran. Silakan coba kembali atau hubungi tim kami.',
            $response->json('message')
        );
        $this->assertStringNotContainsString('Sensitive DB query', $response->getContent());
    }

    /**
     * Skenario 15: URL redirect production tidak mengarah ke localhost
     */
    public function test_15_url_redirect_production_tidak_mengarah_ke_localhost(): void
    {
        config([
            'services.midtrans.is_production' => true,
            'app.url'                         => 'https://pmb.ucic.ac.id',
        ]);

        [$user, $prospek] = $this->createCamabaWithProspek('Camaba 15');

        $tx = Transaksi::create([
            'order_id'          => 'TRX-PROD-' . uniqid(),
            'prospek_id'        => $prospek->id,
            'user_id'           => $user->id,
            'kategori'          => Transaksi::KATEGORI_PENDAFTARAN,
            'nominal'           => 300000,
            'tanggal'           => now(),
            'payment_status'    => Transaksi::STATUS_PENDING,
            'detail_pembayaran' => 'Pendaftaran',
            'selected_items'    => ['pendaftaran'],
        ]);

        $midtransService = app(MidtransService::class);
        $payload = $midtransService->buildSnapPayload($tx, $prospek);

        $callbacks = $payload['callbacks'] ?? [];
        $finishUrl = $callbacks['finish'] ?? '';

        $this->assertNotEmpty($finishUrl);
        $this->assertStringNotContainsString('localhost', $finishUrl);
        $this->assertStringNotContainsString('127.0.0.1', $finishUrl);
        $this->assertStringStartsWith('https://', $finishUrl);
    }

    /**
     * Skenario 16: Verifikasi manual berulang tidak menghasilkan efek samping ganda
     */
    public function test_16_verifikasi_manual_berulang_tidak_menghasilkan_efek_samping_ganda(): void
    {
        [$user, $prospek] = $this->createCamabaWithProspek('Camaba 16');

        $tx = Transaksi::create([
            'order_id'          => 'TRX-MANUAL-' . uniqid(),
            'prospek_id'        => $prospek->id,
            'user_id'           => $user->id,
            'kategori'          => Transaksi::KATEGORI_PENDAFTARAN,
            'nominal'           => 300000,
            'tanggal'           => now(),
            'metode_pembayaran' => 'TRANSFER_MANUAL',
            'payment_status'    => Transaksi::STATUS_PENDING,
            'detail_pembayaran' => 'Pendaftaran',
            'selected_items'    => ['pendaftaran'],
        ]);

        // Verifikasi manual pertama oleh Admin
        $res1 = $this->actingAs($this->admin)->post(route('pmb.pembayaran.verify', $tx->id));
        $res1->assertSessionHas('success');

        $tx->refresh();
        $this->assertEquals(Transaksi::STATUS_VERIFIED, $tx->payment_status);
        $timelineCount1 = ProspekTimeline::where('prospek_id', $prospek->id)->count();
        $this->assertEquals(1, $timelineCount1);

        // Verifikasi manual kedua (berulang) pada transaksi yang sudah terverifikasi
        $res2 = $this->actingAs($this->admin)->post(route('pmb.pembayaran.verify', $tx->id));
        $res2->assertSessionHas('info');

        $timelineCount2 = ProspekTimeline::where('prospek_id', $prospek->id)->count();
        $this->assertEquals(1, $timelineCount2, 'Timeline verifikasi tidak boleh diduplikasi.');
    }
}
