<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('riwayat_penugasan_petugas', function (Blueprint $table): void {
            $table->bigIncrements('id');
            // Migration dasar menyatakan ID laporan unsigned INT; FK tidak dibuat karena tipe runtime belum diverifikasi.
            $table->unsignedInteger('laporan_id');
            $table->unsignedBigInteger('petugas_lama_id')->nullable();
            $table->unsignedBigInteger('petugas_baru_id');
            $table->unsignedBigInteger('admin_id');
            $table->string('jenis_tindakan', 50);
            $table->timestamp('waktu_kejadian');
            $table->timestamps();

            $table->foreign('petugas_lama_id')
                ->references('id')
                ->on('user')
                ->restrictOnDelete();
            $table->foreign('petugas_baru_id')
                ->references('id')
                ->on('user')
                ->restrictOnDelete();
            $table->foreign('admin_id')
                ->references('id')
                ->on('user')
                ->restrictOnDelete();
            $table->index(
                ['laporan_id', 'waktu_kejadian'],
                'riwayat_penugasan_laporan_waktu_index'
            );
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('riwayat_penugasan_petugas');
    }
};
