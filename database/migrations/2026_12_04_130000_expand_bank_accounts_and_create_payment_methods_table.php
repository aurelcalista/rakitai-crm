<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('bank_accounts')) {
            Schema::table('bank_accounts', function (Blueprint $table) {
                if (!Schema::hasColumn('bank_accounts', 'method_type')) {
                    $table->string('method_type', 40)->default('bank_transfer')->after('id');
                }
                if (!Schema::hasColumn('bank_accounts', 'institution_name')) {
                    $table->string('institution_name', 200)->nullable()->after('account_name');
                }
            });
        }

        if (!Schema::hasTable('payment_methods')) {
            Schema::create('payment_methods', function (Blueprint $table) {
                $table->id();
                $table->string('code', 50)->unique();
                $table->string('name', 120);
                $table->string('category', 30)->default('offline'); // online | manual | offline
                $table->string('institution_name', 200)->nullable();
                $table->text('description')->nullable();
                $table->text('instructions')->nullable();
                $table->boolean('is_active')->default(true);
                $table->boolean('requires_proof')->default(false);
                $table->integer('sort_order')->default(0);
                $table->timestamps();
            });

            $now = now();
            DB::table('payment_methods')->insertOrIgnore([
                [
                    'code'             => 'online',
                    'name'             => 'Pembayaran Online',
                    'category'         => 'online',
                    'institution_name' => 'Universitas Catur Insan Cendekia (UCIC)',
                    'description'      => 'Virtual Account, QRIS, E-Wallet, dan Kartu Kredit dengan verifikasi otomatis.',
                    'instructions'     => 'Pilih komponen biaya lalu klik Lanjutkan Pembayaran untuk menyelesaikan transaksi secara otomatis.',
                    'is_active'        => true,
                    'requires_proof'   => false,
                    'sort_order'       => 1,
                    'created_at'       => $now,
                    'updated_at'       => $now,
                ],
                [
                    'code'             => 'bank_transfer',
                    'name'             => 'Transfer Bank (Manual)',
                    'category'         => 'manual',
                    'institution_name' => 'Universitas Catur Insan Cendekia (UCIC)',
                    'description'      => 'Transfer ke rekening bank resmi UCIC dan unggah bukti transfer.',
                    'instructions'     => 'Transfer nominal sesuai tagihan ke salah satu rekening aktif lalu unggah bukti transfer untuk diverifikasi.',
                    'is_active'        => true,
                    'requires_proof'   => true,
                    'sort_order'       => 2,
                    'created_at'       => $now,
                    'updated_at'       => $now,
                ],
                [
                    'code'             => 'offline_cash',
                    'name'             => 'Pembayaran Offline (Kasir Kampus)',
                    'category'         => 'offline',
                    'institution_name' => 'Bagian Keuangan Kampus UCIC',
                    'description'      => 'Pembayaran tunai/EDC langsung di loket keuangan atau kasir kampus UCIC.',
                    'instructions'     => 'Lakukan pembayaran di Bagian Keuangan UCIC dan unggah foto kuitansi/bukti setor untuk diverifikasi.',
                    'is_active'        => true,
                    'requires_proof'   => true,
                    'sort_order'       => 3,
                    'created_at'       => $now,
                    'updated_at'       => $now,
                ],
            ]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('payment_methods');

        if (Schema::hasTable('bank_accounts')) {
            Schema::table('bank_accounts', function (Blueprint $table) {
                $cols = array_filter(['method_type', 'institution_name'], fn($c) => Schema::hasColumn('bank_accounts', $c));
                if (!empty($cols)) {
                    $table->dropColumn(array_values($cols));
                }
            });
        }
    }
};
