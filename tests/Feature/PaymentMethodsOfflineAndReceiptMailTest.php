<?php

namespace Tests\Feature;

use App\Mail\PaymentReceiptMail;
use App\Models\BankAccount;
use App\Models\PaymentEmailLog;
use App\Models\PaymentMethod;
use App\Models\Prodi;
use App\Models\Prospek;
use App\Models\TahunAkademik;
use App\Models\Transaksi;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class PaymentMethodsOfflineAndReceiptMailTest extends TestCase
{
    use RefreshDatabase;

    protected User $admin;
    protected User $hm;
    protected User $cs;
    protected User $sales;
    protected User $analyst;
    protected Prodi $prodi;
    protected BankAccount $bankMandiri;
    protected string $serverKey = 'SB-Mid-server-TESTKEY123';

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
        Storage::fake('public');

        TahunAkademik::create(['nama' => '2026/2027', 'status' => 'Aktif', 'is_active' => true]);

        $this->admin   = User::factory()->create(['role' => 'Admin', 'status' => 'Aktif']);
        $this->hm      = User::factory()->create(['role' => 'HM', 'status' => 'Aktif', 'name' => 'HM Kampus']);
        $this->cs      = User::factory()->create(['role' => 'CS', 'status' => 'Aktif', 'name' => 'CS Verifikator']);
        $this->sales   = User::factory()->create(['role' => 'Sales', 'status' => 'Aktif']);
        $this->analyst = User::factory()->create(['role' => 'Data Analyst', 'status' => 'Aktif']);

        $this->prodi = Prodi::create([
            'kode'               => 'SI-PAY',
            'nama'               => 'Sistem Informasi',
            'jenjang'            => 'S1',
            'fakultas'           => 'FTI',
            'kuota'              => 100,
            'status'             => 'Aktif',
            'biaya_pendaftaran'  => 300000,
            'biaya_perlengkapan' => 600000,
            'biaya_dpp'          => 5000000,
            'biaya_uang_gedung'  => 0,
        ]);

        $this->bankMandiri = BankAccount::create([
            'method_type'      => 'bank_transfer',
            'bank_name'        => 'Bank Mandiri',
            'account_number'   => '1380010015599',
            'account_name'     => 'Universitas Catur Insan Cendekia',
            'institution_name' => 'Yayasan Catur Insan Cendekia',
            'is_active'        => true,
        ]);

        config([
            'services.midtrans.server_key'    => $this->serverKey,
            'services.midtrans.client_key'    => 'SB-Mid-client-TESTKEY123',
            'services.midtrans.is_production' => false,
        ]);
    }

    private function createCamaba(string $email = 'camaba@ucic.ac.id', string $name = 'Rina Camaba'): array
    {
        $user = User::factory()->create([
            'name'   => $name,
            'email'  => $email,
            'role'   => 'Camaba',
            'status' => 'Aktif',
        ]);

        $prospek = Prospek::create([
            'user_id'         => $user->id,
            'name'            => $name,
            'pic'             => $name,
            'email'           => $email,
            'whatsapp'        => '+6281299001122',
            'no_registrasi'   => 'PMB-2026-0001',
            'prodi_id'        => $this->prodi->id,
            'status_formulir' => 'Sudah Isi',
            'status'          => 'FORMULIR',
        ]);

        return [$user, $prospek];
    }

    public function test_online_payment_ui_hides_technical_midtrans_terms_and_respects_method_toggles(): void
    {
        [$camaba, $prospek] = $this->createCamaba();

        // 0. Admin bank-accounts page lists exactly the 3 core payment methods (no duplicate VA/QRIS/E-Wallet cards)
        $adminPage = $this->actingAs($this->admin)->get(route('admin.bank-accounts.index'));
        $adminPage->assertStatus(200);
        $this->assertSame(['online', 'bank_transfer', 'offline_cash'], PaymentMethod::orderBy('sort_order')->pluck('code')->all());
        $adminPage->assertSee('Pembayaran Online');
        $adminPage->assertSee('Transfer Bank (Manual)');
        $adminPage->assertSee('Pembayaran Offline (Kasir Kampus)');
        $adminPage->assertDontSee('ONLINE • VIRTUAL_ACCOUNT');
        $adminPage->assertDontSee('ONLINE • QRIS');
        $adminPage->assertDontSee('ONLINE • EWALLET');

        // 1. Default active: online payment shown as "Pembayaran Online" without "Midtrans Snap"
        $portalRes = $this->actingAs($camaba)->get(route('pmb.akun.bayar'));
        $portalRes->assertStatus(200);
        $portalRes->assertSee('Pembayaran Online');
        $portalRes->assertSee('Pembayaran Offline (Kasir Kampus)');
        $portalRes->assertDontSee('Midtrans Snap');

        // 2. Standalone payment page uses clean "Pembayaran Online" labels
        $trx = Transaksi::create([
            'order_id'          => 'PMB-PAY-' . $prospek->id . '-1001',
            'prospek_id'        => $prospek->id,
            'user_id'           => $camaba->id,
            'nominal'           => 300000,
            'jenis'             => 'Beli Formulir',
            'kategori'          => Transaksi::KATEGORI_PENDAFTARAN,
            'metode_pembayaran' => 'MIDTRANS',
            'payment_status'    => Transaksi::STATUS_PENDING,
            'snap_token'        => 'snap-token-clean-ui',
            'tanggal'           => now(),
        ]);

        $payPage = $this->actingAs($camaba)->get(route('pmb.bayar', $trx->order_id));
        $payPage->assertStatus(200);
        $payPage->assertSee('Pembayaran Online');
        $payPage->assertDontSee('Midtrans Snap');

        // 3. Admin toggles Online payment method inactive -> hidden & blocked at checkout
        $onlineMethod = PaymentMethod::where('code', PaymentMethod::CODE_ONLINE)->firstOrFail();
        $this->actingAs($this->admin)
            ->post(route('admin.bank-accounts.methods.toggle', $onlineMethod->id))
            ->assertRedirect(route('admin.bank-accounts.index'));

        $this->assertFalse((bool) $onlineMethod->fresh()->is_active);

        $portalAfterDisable = $this->actingAs($camaba)->get(route('pmb.akun.bayar'));
        $portalAfterDisable->assertStatus(200);
        $portalAfterDisable->assertDontSee('Pembayaran Online (Otomatis)');

        $checkoutBlocked = $this->actingAs($camaba)->postJson(route('pmb.checkout', $prospek->id), [
            'category'       => Transaksi::KATEGORI_PENDAFTARAN,
            'items'          => ['pendaftaran'],
            'payment_method' => 'online',
        ]);
        $checkoutBlocked->assertStatus(422);
    }

    public function test_offline_payment_without_upload_snapshots_bank_and_can_be_verified_or_rejected_by_cs_and_hm(): void
    {
        Mail::fake();
        [$camaba, $prospek] = $this->createCamaba('offline@ucic.ac.id', 'Dedi Offline');
        [$otherCamaba] = $this->createCamaba('other@ucic.ac.id', 'Orang Lain');
        [$camabaKasir, $prospekKasir] = $this->createCamaba('kasir@ucic.ac.id', 'Siti Kasir');

        // 1a. Bank transfer WITHOUT proof file is rejected by validation
        $missingProof = $this->actingAs($camaba)->post(route('pmb.akun.pembayaran.offline'), [
            'payment_method_code' => PaymentMethod::CODE_BANK_TRANSFER,
            'bank_account_id'     => $this->bankMandiri->id,
            'items'               => ['pendaftaran'],
        ]);
        $missingProof->assertSessionHasErrors('bukti_pembayaran');

        // 1b. Bank transfer WITH proof file saves privately on local disk and snapshots bank details
        $proofFile = UploadedFile::fake()->image('bukti-transfer.jpg', 400, 400);
        $res = $this->actingAs($camaba)->post(route('pmb.akun.pembayaran.offline'), [
            'payment_method_code' => PaymentMethod::CODE_BANK_TRANSFER,
            'bank_account_id'     => $this->bankMandiri->id,
            'items'               => ['pendaftaran'],
            'nominal'             => 1, // server must calculate 300,000
            'bukti_pembayaran'    => $proofFile,
            'catatan_pembayar'    => 'Transfer dari rekening Mandiri a/n Dedi',
        ]);
        $res->assertRedirect(route('pmb.akun.bayar'));

        $trx = Transaksi::where('prospek_id', $prospek->id)->firstOrFail();
        $this->assertEquals(300000, (int) $trx->nominal);
        $this->assertEquals(Transaksi::STATUS_WAITING_VERIFICATION, $trx->payment_status);
        $this->assertNotNull($trx->payment_proof_path);
        Storage::disk('local')->assertExists($trx->payment_proof_path);
        Storage::disk('public')->assertMissing($trx->payment_proof_path);
        $this->assertEquals('Bank Mandiri', $trx->snapshot_bank_name);
        $this->assertEquals('1380010015599', $trx->snapshot_account_number);
        $this->assertEquals('Yayasan Catur Insan Cendekia', $trx->snapshot_institution_name);

        // Proof authorization checks: owning Camaba / CS / HM / Admin = 200; other Camaba / Sales / Analyst = 403
        $this->actingAs($camaba)->get(route('pmb.pembayaran.proof', $trx->id))->assertStatus(200);
        $this->actingAs($this->cs)->get(route('pmb.pembayaran.proof', $trx->id))->assertStatus(200);
        $this->actingAs($this->hm)->get(route('pmb.pembayaran.proof', $trx->id))->assertStatus(200);
        $this->actingAs($otherCamaba)->get(route('pmb.pembayaran.proof', $trx->id))->assertStatus(403);
        $this->actingAs($this->sales)->get(route('pmb.pembayaran.proof', $trx->id))->assertStatus(403);
        $this->actingAs($this->analyst)->get(route('pmb.pembayaran.proof', $trx->id))->assertStatus(403);

        // Create an online pending & offline kasir transaction so CS verification page shows ALL payment types
        $onlinePending = Transaksi::create([
            'order_id'          => 'PMB-ONL-CS-01',
            'prospek_id'        => $prospekKasir->id,
            'user_id'           => $camabaKasir->id,
            'nominal'           => 300000,
            'jenis'             => 'Beli Formulir',
            'kategori'          => Transaksi::KATEGORI_PENDAFTARAN,
            'metode_pembayaran' => 'MIDTRANS',
            'payment_status'    => Transaksi::STATUS_PENDING,
            'tanggal'           => now(),
        ]);

        // All payment types appear in CS verification index & bank transfer shows "Lihat Bukti Transfer"
        $csIndex = $this->actingAs($this->cs)->get(route('cs.verifikasi.index'));
        $csIndex->assertOk();
        $csIndex->assertSee('Dedi Offline');
        $csIndex->assertSee('Siti Kasir');
        $csIndex->assertSee('Lihat Bukti Transfer');

        // While 'pendaftaran' is waiting verification, Camaba CANNOT submit duplicate offline OR online checkout for 'pendaftaran'
        $camabaPortalWaiting = $this->actingAs($camaba)->get(route('pmb.akun.bayar'));
        $camabaPortalWaiting->assertOk();
        $camabaPortalWaiting->assertSee('Sedang Menunggu Verifikasi CS/HM');

        $dupOffline = $this->actingAs($camaba)->post(route('pmb.akun.pembayaran.offline'), [
            'payment_method_code' => PaymentMethod::CODE_BANK_TRANSFER,
            'bank_account_id'     => $this->bankMandiri->id,
            'items'               => ['pendaftaran'],
            'bukti_pembayaran'    => UploadedFile::fake()->image('dup.jpg', 200, 200),
        ]);
        $dupOffline->assertRedirect();
        $dupOffline->assertSessionHas('error');

        $dupOnline = $this->actingAs($camaba)->postJson(route('pmb.checkout', $prospek->id), [
            'category'       => Transaksi::KATEGORI_PENDAFTARAN,
            'items'          => ['pendaftaran'],
            'payment_method' => 'online',
        ]);
        $dupOnline->assertStatus(422);

        // Superseded pending MIDTRANS transaction for 'pendaftaran' is closed automatically once offline 'pendaftaran' is verified
        $supersededPending = Transaksi::create([
            'order_id'          => 'PMB-SUP-01',
            'prospek_id'        => $prospek->id,
            'user_id'           => $camaba->id,
            'nominal'           => 300000,
            'jenis'             => 'Beli Formulir',
            'kategori'          => Transaksi::KATEGORI_PENDAFTARAN,
            'selected_items'    => ['pendaftaran'],
            'metode_pembayaran' => 'MIDTRANS',
            'payment_status'    => Transaksi::STATUS_PENDING,
            'tanggal'           => now(),
        ]);

        // Pending MIDTRANS cannot be force-accepted manually when gateway hasn't confirmed
        $this->actingAs($this->cs)->post(route('cs.verifikasi.verify', $onlinePending->id))->assertRedirect();
        $this->assertEquals(Transaksi::STATUS_PENDING, $onlinePending->fresh()->payment_status);

        // Sales cannot verify
        $this->actingAs($this->sales)->post(route('cs.verifikasi.verify', $trx->id))->assertStatus(403);

        // CS verifies offline transaction -> status verified + log + receipt email ONCE
        $this->actingAs($this->cs)->post(route('cs.verifikasi.verify', $trx->id))->assertRedirect();
        $trx->refresh();
        $this->assertEquals(Transaksi::STATUS_VERIFIED, $trx->payment_status);
        $this->assertEquals($this->cs->id, $trx->verified_by);
        $this->assertEquals(Transaksi::STATUS_REJECTED, $supersededPending->fresh()->payment_status);
        $this->assertStringContainsString('Biaya Pendaftaran PMB UCIC', (string) $trx->detail_pembayaran);
        $this->assertEquals('Pendaftaran', $trx->display_badge_label);
        $this->actingAs($camaba)->get(route('pmb.akun.bayar'))
            ->assertDontSee('PMB-SUP-01')
            ->assertSee('Pendaftaran');
        $this->assertDatabaseHas('transaksi_status_logs', [
            'transaksi_id' => $trx->id,
            'from_status'  => Transaksi::STATUS_WAITING_VERIFICATION,
            'to_status'    => Transaksi::STATUS_VERIFIED,
            'changed_by'   => $this->cs->id,
        ]);

        Mail::assertSent(PaymentReceiptMail::class, 1);
        Mail::assertSent(PaymentReceiptMail::class, function (PaymentReceiptMail $mail) use ($trx) {
            return $mail->hasTo('offline@ucic.ac.id') && $mail->transaksi->id === $trx->id;
        });

        // Cannot be accepted twice (idempotent, no duplicate email)
        $this->actingAs($this->hm)->post(route('cs.verifikasi.verify', $trx->id))->assertRedirect();
        Mail::assertSent(PaymentReceiptMail::class, 1);
        $this->assertDatabaseHas('payment_email_logs', [
            'transaksi_id'    => $trx->id,
            'email_type'      => PaymentEmailLog::TYPE_RECEIPT,
            'recipient_email' => 'offline@ucic.ac.id',
            'status'          => PaymentEmailLog::STATUS_SENT,
        ]);

        // 2. Offline kasir submitted without upload -> verified by HM -> sends receipt email ONCE
        $this->actingAs($camabaKasir)->post(route('pmb.akun.pembayaran.offline'), [
            'payment_method_code' => PaymentMethod::CODE_OFFLINE_CASH,
            'items'               => ['pendaftaran'],
            'catatan_pembayar'    => 'Bayar tunai di kasir kampus',
        ])->assertRedirect(route('pmb.akun.bayar'));

        $kasirVerifyTrx = Transaksi::where('prospek_id', $prospekKasir->id)
            ->where('metode_pembayaran', 'OFFLINE')
            ->firstOrFail();
        $this->assertNull($kasirVerifyTrx->payment_proof_path);

        $this->actingAs($this->hm)->post(route('cs.verifikasi.verify', $kasirVerifyTrx->id))->assertRedirect();
        $this->assertEquals(Transaksi::STATUS_VERIFIED, $kasirVerifyTrx->fresh()->payment_status);
        $this->assertEquals($this->hm->id, $kasirVerifyTrx->fresh()->verified_by);
        Mail::assertSent(PaymentReceiptMail::class, 2);

        // 3. Rejected transaction cannot be accepted directly
        $kasirTrx = Transaksi::create([
            'order_id'            => 'PMB-OFF-KASIR-01',
            'prospek_id'          => $prospek->id,
            'user_id'             => $camaba->id,
            'nominal'             => 600000,
            'jenis'               => 'Perlengkapan',
            'kategori'            => Transaksi::KATEGORI_PENDAFTARAN,
            'metode_pembayaran'   => 'OFFLINE',
            'payment_channel'     => 'offline',
            'snapshot_method_name'=> 'Pembayaran Offline (Kasir Kampus)',
            'payment_status'      => Transaksi::STATUS_WAITING_VERIFICATION,
            'tanggal'             => now(),
        ]);

        $this->actingAs($this->hm)->post(route('cs.verifikasi.reject', $kasirTrx->id), [
            'rejection_reason' => 'Nominal belum masuk ke rekening kasir.',
        ])->assertRedirect();

        $kasirTrx->refresh();
        $this->assertEquals(Transaksi::STATUS_REJECTED, $kasirTrx->payment_status);
        $this->actingAs($this->cs)->post(route('cs.verifikasi.verify', $kasirTrx->id))->assertRedirect();
        $this->assertEquals(Transaksi::STATUS_REJECTED, $kasirTrx->fresh()->payment_status);
        $this->assertDatabaseHas('transaksi_status_logs', [
            'transaksi_id' => $kasirTrx->id,
            'to_status'    => Transaksi::STATUS_REJECTED,
            'reason'       => 'Nominal belum masuk ke rekening kasir.',
        ]);
    }

    public function test_online_webhook_sends_single_receipt_email_and_handles_missing_email_failure_gracefully(): void
    {
        Mail::fake();
        [, $prospek] = $this->createCamaba('bukan-email', 'Camaba Tanpa Email');
        $prospek->update(['email' => null]);

        $trx = Transaksi::create([
            'order_id'          => 'PMB-MID-' . $prospek->id . '-999',
            'prospek_id'        => $prospek->id,
            'user_id'           => $prospek->user_id,
            'nominal'           => 300000,
            'jenis'             => 'Beli Formulir',
            'kategori'          => Transaksi::KATEGORI_PENDAFTARAN,
            'metode_pembayaran' => 'MIDTRANS',
            'payment_status'    => Transaksi::STATUS_PENDING,
            'tanggal'           => now(),
        ]);

        $payload = [
            'order_id'           => $trx->order_id,
            'status_code'        => '200',
            'gross_amount'       => '300000.00',
            'transaction_status' => 'settlement',
            'fraud_status'       => 'accept',
            'payment_type'       => 'qris',
            'transaction_time'   => now()->toDateTimeString(),
            'signature_key'      => hash('sha512', $trx->order_id . '200' . '300000.00' . $this->serverKey),
        ];

        $this->postJson(route('pmb.midtrans.notification'), $payload)->assertOk();

        // Payment MUST stay verified even though recipient email failed
        $trx->refresh();
        $this->assertEquals(Transaksi::STATUS_VERIFIED, $trx->payment_status);
        Mail::assertNothingSent();
        $this->assertDatabaseHas('payment_email_logs', [
            'transaksi_id' => $trx->id,
            'status'       => PaymentEmailLog::STATUS_FAILED,
        ]);

        // Late pending webhook must NOT downgrade verified status
        $latePending = array_merge($payload, [
            'transaction_status' => 'pending',
            'status_code'        => '201',
            'signature_key'      => hash('sha512', $trx->order_id . '201' . '300000.00' . $this->serverKey),
        ]);
        $this->postJson(route('pmb.midtrans.notification'), $latePending)->assertOk();
        $this->assertEquals(Transaksi::STATUS_VERIFIED, $trx->fresh()->payment_status);

        // Fix email and manually resend receipt as CS -> succeeds and increments attempt_count
        $prospek->update(['email' => 'camaba.valid@ucic.ac.id']);
        $this->actingAs($this->sales)->post(route('pmb.pembayaran.send-receipt', $trx->id))->assertStatus(403);
        $this->actingAs($this->cs)->post(route('pmb.pembayaran.send-receipt', $trx->id))->assertRedirect();

        Mail::assertSent(PaymentReceiptMail::class, 1);
        $this->assertDatabaseHas('payment_email_logs', [
            'transaksi_id'    => $trx->id,
            'recipient_email' => 'camaba.valid@ucic.ac.id',
            'status'          => PaymentEmailLog::STATUS_SENT,
            'attempt_count'   => 2,
        ]);
    }
}
