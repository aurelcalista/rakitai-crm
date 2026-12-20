<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('pmb_dokumen_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('prospek_id')->constrained('prospeks')->cascadeOnDelete();
            $table->foreignId('dokumen_id')->nullable()->constrained('pmb_dokumen_pendaftars')->nullOnDelete();
            $table->string('jenis_dokumen', 50)->index();
            $table->string('action', 30)->index();
            $table->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('actor_role', 30)->nullable();
            $table->string('old_file_name')->nullable();
            $table->string('new_file_name')->nullable();
            $table->string('old_status', 30)->nullable();
            $table->string('new_status', 30)->nullable();
            $table->text('note')->nullable();
            $table->timestamp('created_at')->useCurrent();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('pmb_dokumen_logs');
    }
};
