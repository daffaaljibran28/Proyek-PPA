<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('masa_penugasan_petugas', function (Blueprint $table): void {
            $table->timestamp('waktu_aktivitas_terakhir')->nullable();
            $table->index(
                ['petugas_id', 'waktu_aktivitas_terakhir'],
                'masa_penugasan_petugas_aktivitas_index'
            );
        });
    }

    public function down(): void
    {
        Schema::table('masa_penugasan_petugas', function (Blueprint $table): void {
            $table->dropIndex('masa_penugasan_petugas_aktivitas_index');
            $table->dropColumn('waktu_aktivitas_terakhir');
        });
    }
};
