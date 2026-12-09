<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('event_participants')) {
            Schema::create('event_participants', function (Blueprint $table) {
                $table->id();
                $table->foreignId('event_id')->constrained('events')->cascadeOnDelete();
                $table->foreignId('prospek_id')->nullable()->constrained('prospeks')->nullOnDelete();
                $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
                $table->string('nama');
                $table->string('email')->nullable();
                $table->string('no_whatsapp', 30);
                $table->string('participant_key', 120);
                $table->string('asal_instansi')->nullable();
                $table->string('asal_kelas', 100)->nullable();
                $table->foreignId('prodi_id')->nullable()->constrained('prodis')->nullOnDelete();
                $table->string('kelas', 50)->nullable();
                $table->string('status_kehadiran', 30)->default('terdaftar'); // terdaftar | hadir
                $table->timestamp('registered_at')->nullable();
                $table->timestamp('attended_at')->nullable();
                $table->string('attendance_source', 40)->nullable(); // qr_scan | presensi_link | manual
                $table->string('qr_token_used', 120)->nullable();
                $table->text('notes')->nullable();
                $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();

                $table->unique(['event_id', 'participant_key'], 'event_participants_event_key_unique');
                $table->index(['event_id', 'status_kehadiran'], 'event_participants_status_idx');
                $table->index('prospek_id', 'event_participants_prospek_idx');
            });
        }

        if (Schema::hasTable('prospeks') && !Schema::hasColumn('prospeks', 'source_event_id')) {
            Schema::table('prospeks', function (Blueprint $table) {
                $table->foreignId('source_event_id')
                    ->nullable()
                    ->after('source')
                    ->constrained('events')
                    ->nullOnDelete();
                $table->index('source_event_id', 'prospeks_source_event_idx');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('prospeks') && Schema::hasColumn('prospeks', 'source_event_id')) {
            Schema::table('prospeks', function (Blueprint $table) {
                $table->dropForeign(['source_event_id']);
                $table->dropIndex('prospeks_source_event_idx');
                $table->dropColumn('source_event_id');
            });
        }

        Schema::dropIfExists('event_participants');
    }
};
