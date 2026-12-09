<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('payment_email_logs')) {
            Schema::create('payment_email_logs', function (Blueprint $table) {
                $table->id();
                $table->foreignId('transaksi_id')->constrained('transaksis')->cascadeOnDelete();
                $table->string('email_type', 50)->default('payment_receipt');
                $table->string('recipient_email')->nullable();
                $table->string('status', 30)->default('pending'); // pending | sent | failed | skipped
                $table->text('error_message')->nullable();
                $table->unsignedInteger('attempt_count')->default(1);
                $table->foreignId('triggered_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamp('sent_at')->nullable();
                $table->timestamps();

                $table->unique(['transaksi_id', 'email_type'], 'payment_email_logs_trx_type_unique');
                $table->index(['status', 'email_type'], 'payment_email_logs_status_idx');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('payment_email_logs');
    }
};
