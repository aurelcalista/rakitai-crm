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
        Schema::table('prospeks', function (Blueprint $table) {
            $columnsToDrop = [];
            if (Schema::hasColumn('prospeks', 'minat_kuliah')) {
                $columnsToDrop[] = 'minat_kuliah';
            }
            if (Schema::hasColumn('prospeks', 'minat_miniclass')) {
                $columnsToDrop[] = 'minat_miniclass';
            }
            if (!empty($columnsToDrop)) {
                $table->dropColumn($columnsToDrop);
            }
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('prospeks', function (Blueprint $table) {
            if (!Schema::hasColumn('prospeks', 'minat_kuliah')) {
                $table->string('minat_kuliah', 10)->default('ya')->nullable()->after('tanggal_ujian');
            }
            if (!Schema::hasColumn('prospeks', 'minat_miniclass')) {
                $table->string('minat_miniclass', 10)->default('tidak')->nullable()->after('minat_kuliah');
            }
        });
    }
};
