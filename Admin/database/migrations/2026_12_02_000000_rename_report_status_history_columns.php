<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('laporan_riwayat_status', function (Blueprint $table): void {
            $table->renameColumn('pesan', 'pesan_status');
            $table->renameColumn('pada', 'waktu_perubahan');
            $table->renameColumn('oleh', 'dicatat_oleh');
        });
    }

    public function down(): void
    {
        Schema::table('laporan_riwayat_status', function (Blueprint $table): void {
            $table->renameColumn('pesan_status', 'pesan');
            $table->renameColumn('waktu_perubahan', 'pada');
            $table->renameColumn('dicatat_oleh', 'oleh');
        });
    }
};