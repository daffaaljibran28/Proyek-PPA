<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('masa_penugasan_petugas', function (Blueprint $table): void {
            $table->bigIncrements('id');
            $table->unsignedInteger('laporan_id');
            $table->unsignedBigInteger('petugas_id');
            $table->timestamp('waktu_mulai_penugasan');
            $table->timestamp('waktu_akhir_penugasan')->nullable();
            $table->timestamp('waktu_mulai_penanganan')->nullable();
            $table->string('sumber_pencatatan', 32);
            $table->timestamps();

            $table->foreign('petugas_id')
                ->references('id')
                ->on('user')
                ->restrictOnDelete();
            $table->index(
                ['laporan_id', 'waktu_akhir_penugasan'],
                'masa_penugasan_laporan_akhir_index'
            );
            $table->index(
                ['petugas_id', 'waktu_mulai_penanganan'],
                'masa_penugasan_petugas_mulai_index'
            );
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('masa_penugasan_petugas');
    }
};
