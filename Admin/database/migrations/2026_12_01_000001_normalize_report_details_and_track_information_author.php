<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('laporan_bukti', function (Blueprint $table): void {
            $table->id();
            $table->unsignedInteger('id_laporan');
            $table->string('path');
            $table->timestamps();
            $table->foreign('id_laporan', 'laporan_bukti_id_laporan_foreign')
                ->references('id_laporan')
                ->on('laporan')
                ->cascadeOnDelete();
        });

        Schema::create('laporan_riwayat_status', function (Blueprint $table): void {
            $table->id();
            $table->unsignedInteger('id_laporan');
            $table->string('status', 50)->nullable();
            $table->text('pesan')->nullable();
            $table->string('pada', 64)->nullable();
            $table->string('oleh', 255)->nullable();
            $table->json('metadata')->nullable();
            $table->timestamps();
            $table->foreign('id_laporan', 'laporan_riwayat_status_id_laporan_foreign')
                ->references('id_laporan')
                ->on('laporan')
                ->cascadeOnDelete();
        });

        Schema::table('informasis', function (Blueprint $table): void {
            $table->unsignedBigInteger('created_by')->nullable();
            $table->foreign('created_by', 'informasis_created_by_foreign')
                ->references('id')
                ->on('user')
                ->nullOnDelete();
        });

        DB::table('laporan')
            ->select(['id_laporan', 'bukti_lampiran', 'riwayat_status', 'created_at', 'updated_at'])
            ->orderBy('id_laporan')
            ->chunkById(100, function ($reports): void {
                foreach ($reports as $report) {
                    $createdAt = $report->created_at ?? now();
                    $updatedAt = $report->updated_at ?? $createdAt;
                    $paths = array_values(array_filter(
                        array_map('trim', explode(',', (string) $report->bukti_lampiran)),
                        static fn (string $path): bool => $path !== ''
                    ));

                    foreach ($paths as $path) {
                        DB::table('laporan_bukti')->insert([
                            'id_laporan' => $report->id_laporan,
                            'path' => $path,
                            'created_at' => $createdAt,
                            'updated_at' => $updatedAt,
                        ]);
                    }

                    if ($report->riwayat_status === null || trim((string) $report->riwayat_status) === '') {
                        continue;
                    }

                    $entries = json_decode((string) $report->riwayat_status, true, 512, JSON_THROW_ON_ERROR);
                    if (! is_array($entries)) {
                        throw new RuntimeException("Riwayat status laporan [{$report->id_laporan}] harus berupa array JSON.");
                    }

                    foreach ($entries as $entry) {
                        if (! is_array($entry)) {
                            throw new RuntimeException("Entri riwayat status laporan [{$report->id_laporan}] tidak valid.");
                        }

                        $knownFields = ['status', 'pesan', 'pada', 'oleh'];
                        $metadata = array_diff_key($entry, array_flip($knownFields));
                        DB::table('laporan_riwayat_status')->insert([
                            'id_laporan' => $report->id_laporan,
                            'status' => $entry['status'] ?? null,
                            'pesan' => $entry['pesan'] ?? null,
                            'pada' => $entry['pada'] ?? null,
                            'oleh' => $entry['oleh'] ?? null,
                            'metadata' => $metadata === [] ? null : json_encode($metadata, JSON_THROW_ON_ERROR),
                            'created_at' => $createdAt,
                            'updated_at' => $updatedAt,
                        ]);
                    }
                }
            }, 'id_laporan');

        Schema::table('laporan', function (Blueprint $table): void {
            $table->dropColumn(['bukti_lampiran', 'riwayat_status']);
        });
    }

    public function down(): void
    {
        Schema::table('laporan', function (Blueprint $table): void {
            $table->string('bukti_lampiran')->nullable();
            $table->json('riwayat_status')->nullable();
        });

        DB::table('laporan')
            ->select('id_laporan')
            ->orderBy('id_laporan')
            ->chunkById(100, function ($reports): void {
                foreach ($reports as $report) {
                    $paths = DB::table('laporan_bukti')
                        ->where('id_laporan', $report->id_laporan)
                        ->orderBy('id')
                        ->pluck('path')
                        ->all();
                    $history = DB::table('laporan_riwayat_status')
                        ->where('id_laporan', $report->id_laporan)
                        ->orderBy('id')
                        ->get();
                    $entries = $history->map(function ($entry): array {
                        $metadata = $entry->metadata === null
                            ? []
                            : json_decode((string) $entry->metadata, true, 512, JSON_THROW_ON_ERROR);

                        return array_merge(is_array($metadata) ? $metadata : [], [
                            'status' => $entry->status,
                            'pesan' => $entry->pesan,
                            'pada' => $entry->pada,
                            'oleh' => $entry->oleh,
                        ]);
                    })->all();

                    DB::table('laporan')
                        ->where('id_laporan', $report->id_laporan)
                        ->update([
                            'bukti_lampiran' => $paths === [] ? null : implode(', ', $paths),
                            'riwayat_status' => $entries === [] ? null : json_encode($entries, JSON_THROW_ON_ERROR),
                        ]);
                }
            }, 'id_laporan');

        Schema::dropIfExists('laporan_riwayat_status');
        Schema::dropIfExists('laporan_bukti');

        Schema::table('informasis', function (Blueprint $table): void {
            $table->dropForeign('informasis_created_by_foreign');
            $table->dropColumn('created_by');
        });
    }
};
