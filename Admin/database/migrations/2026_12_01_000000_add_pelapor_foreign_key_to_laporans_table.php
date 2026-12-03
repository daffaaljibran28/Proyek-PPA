<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('user') || ! Schema::hasTable('laporan')) {
            throw new RuntimeException('Tabel [user] dan [laporan] harus tersedia sebelum relasi pelapor ditambahkan.');
        }

        if (! Schema::hasColumn('laporan', 'id_pengguna')) {
            throw new RuntimeException('Kolom [laporan.id_pengguna] tidak ditemukan.');
        }

        $orphanExists = DB::table('laporan as reports')
            ->leftJoin('user', 'user.id', '=', 'reports.id_pengguna')
            ->whereNotNull('reports.id_pengguna')
            ->whereNull('user.id')
            ->exists();

        if ($orphanExists) {
            throw new RuntimeException('Laporan dengan id_pengguna yang tidak memiliki akun user ditemukan; foreign key tidak ditambahkan.');
        }

        foreach (Schema::getForeignKeys('laporan') as $foreignKey) {
            if (in_array('id_pengguna', $foreignKey['columns'], true)) {
                throw new RuntimeException('Foreign key [laporan.id_pengguna] sudah ada; periksa definisinya sebelum migration dijalankan.');
            }
        }

        Schema::table('laporan', function (Blueprint $table): void {
            $table->unsignedBigInteger('id_pengguna')->nullable()->default(null)->change();
            $table->foreign('id_pengguna', 'laporan_id_pengguna_foreign')
                ->references('id')
                ->on('user')
                ->nullOnDelete();
        });
    }

    public function down(): void
    {
        if (! Schema::hasColumn('laporan', 'id_pengguna')) {
            return;
        }

        foreach (Schema::getForeignKeys('laporan') as $foreignKey) {
            if (($foreignKey['name'] ?? null) === 'laporan_id_pengguna_foreign') {
                Schema::table('laporan', function (Blueprint $table): void {
                    $table->dropForeign('laporan_id_pengguna_foreign');
                });
                break;
            }
        }

        Schema::table('laporan', function (Blueprint $table): void {
            $table->unsignedBigInteger('id_pengguna')->nullable()->default(1)->change();
        });
    }
};
