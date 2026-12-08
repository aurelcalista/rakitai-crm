<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('transaksis')) {
            Schema::table('transaksis', function (Blueprint $table) {
                if (!Schema::hasColumn('transaksis', 'payment_channel')) {
                    $table->string('payment_channel', 30)->nullable()->after('metode_pembayaran');
                }
                if (!Schema::hasColumn('transaksis', 'payment_method_id')) {
                    $table->foreignId('payment_method_id')->nullable()->after('payment_channel')->constrained('payment_methods')->nullOnDelete();
                }
                if (!Schema::hasColumn('transaksis', 'bank_account_id')) {
                    $table->foreignId('bank_account_id')->nullable()->after('payment_method_id')->constrained('bank_accounts')->nullOnDelete();
                }
                if (!Schema::hasColumn('transaksis', 'snapshot_method_name')) {
                    $table->string('snapshot_method_name', 120)->nullable()->after('bank_account_id');
                }
                if (!Schema::hasColumn('transaksis', 'snapshot_bank_name')) {
                    $table->string('snapshot_bank_name', 120)->nullable()->after('snapshot_method_name');
                }
                if (!Schema::hasColumn('transaksis', 'snapshot_account_number')) {
                    $table->string('snapshot_account_number', 60)->nullable()->after('snapshot_bank_name');
                }
                if (!Schema::hasColumn('transaksis', 'snapshot_account_name')) {
                    $table->string('snapshot_account_name', 200)->nullable()->after('snapshot_account_number');
                }
                if (!Schema::hasColumn('transaksis', 'snapshot_institution_name')) {
                    $table->string('snapshot_institution_name', 200)->nullable()->after('snapshot_account_name');
                }
                if (!Schema::hasColumn('transaksis', 'payment_proof_path')) {
                    $table->string('payment_proof_path', 500)->nullable()->after('snapshot_institution_name');
                }
                if (!Schema::hasColumn('transaksis', 'payment_proof_original_name')) {
                    $table->string('payment_proof_original_name', 255)->nullable()->after('payment_proof_path');
                }
                if (!Schema::hasColumn('transaksis', 'payment_proof_uploaded_at')) {
                    $table->timestamp('payment_proof_uploaded_at')->nullable()->after('payment_proof_original_name');
                }
                if (!Schema::hasColumn('transaksis', 'submitted_at')) {
                    $table->timestamp('submitted_at')->nullable()->after('payment_proof_uploaded_at');
                }
                if (!Schema::hasColumn('transaksis', 'catatan_pembayar')) {
                    $table->text('catatan_pembayar')->nullable()->after('submitted_at');
                }
            });
        }

        if (!Schema::hasTable('transaksi_status_logs')) {
            Schema::create('transaksi_status_logs', function (Blueprint $table) {
                $table->id();
                $table->foreignId('transaksi_id')->constrained('transaksis')->cascadeOnDelete();
                $table->foreignId('changed_by')->nullable()->constrained('users')->nullOnDelete();
                $table->string('actor_role', 60)->nullable();
                $table->string('from_status', 50)->nullable();
                $table->string('to_status', 50);
                $table->text('reason')->nullable();
                $table->json('metadata')->nullable();
                $table->timestamp('created_at')->useCurrent();

                $table->index(['transaksi_id', 'created_at'], 'trx_status_logs_trx_created_idx');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('transaksi_status_logs');

        if (Schema::hasTable('transaksis')) {
            Schema::table('transaksis', function (Blueprint $table) {
                foreach (['payment_method_id', 'bank_account_id'] as $fk) {
                    if (Schema::hasColumn('transaksis', $fk)) {
                        $table->dropForeign([$fk]);
                    }
                }
                $cols = array_filter([
                    'payment_channel',
                    'payment_method_id',
                    'bank_account_id',
                    'snapshot_method_name',
                    'snapshot_bank_name',
                    'snapshot_account_number',
                    'snapshot_account_name',
                    'snapshot_institution_name',
                    'payment_proof_path',
                    'payment_proof_original_name',
                    'payment_proof_uploaded_at',
                    'submitted_at',
                    'catatan_pembayar',
                ], fn($c) => Schema::hasColumn('transaksis', $c));
                if (!empty($cols)) {
                    $table->dropColumn(array_values($cols));
                }
            });
        }
    }
};
