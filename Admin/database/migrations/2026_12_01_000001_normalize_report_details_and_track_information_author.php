<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const LEGACY_HISTORY_FIELDS = [
        'catatan_admin',
        'catatan_petugas',
        'pesan_pelapor',
    ];

    public function up(): void
    {
        $this->assertPrerequisites();
        $this->validateLegacyReportData();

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

        DB::transaction(function (): void {
            DB::table('laporan')
                ->select(['id_laporan', 'bukti_lampiran', 'riwayat_status', 'created_at', 'updated_at'])
                ->orderBy('id_laporan')
                ->chunkById(100, function ($reports): void {
                    foreach ($reports as $report) {
                        $createdAt = $report->created_at ?? now();
                        $updatedAt = $report->updated_at ?? $createdAt;

                        foreach ($this->evidencePaths($report->bukti_lampiran, $report->id_laporan) as $path) {
                            DB::table('laporan_bukti')->insert([
                                'id_laporan' => $report->id_laporan,
                                'path' => $path,
                                'created_at' => $createdAt,
                                'updated_at' => $updatedAt,
                            ]);
                        }

                        foreach ($this->historyEntries($report->riwayat_status, $report->id_laporan) as $entry) {
                            $knownFields = ['status', 'pesan', 'pada', 'oleh'];
                            $metadata = $this->withoutLegacyHistoryFields(array_diff_key(
                                $entry,
                                array_flip($knownFields)
                            ));
                            $metadata = array_diff_key($metadata, array_flip($knownFields));

                            DB::table('laporan_riwayat_status')->insert([
                                'id_laporan' => $report->id_laporan,
                                'status' => $this->historyString($entry['status'] ?? null, 'status', 50, $report->id_laporan),
                                'pesan' => $this->historyText($entry['pesan'] ?? null, $report->id_laporan),
                                'pada' => $this->historyString($entry['pada'] ?? null, 'pada', 64, $report->id_laporan),
                                'oleh' => $this->historyString($entry['oleh'] ?? null, 'oleh', 255, $report->id_laporan),
                                'metadata' => $metadata === [] ? null : json_encode($metadata, JSON_THROW_ON_ERROR),
                                'created_at' => $createdAt,
                                'updated_at' => $updatedAt,
                            ]);
                        }
                    }
                }, 'id_laporan');
        });

        Schema::table('laporan', function (Blueprint $table): void {
            $table->dropColumn(['bukti_lampiran', 'riwayat_status']);
        });
    }

    public function down(): void
    {
        $this->assertCanRestoreLegacyColumns();

        Schema::table('laporan', function (Blueprint $table): void {
            if (! Schema::hasColumn('laporan', 'bukti_lampiran')) {
                $table->string('bukti_lampiran')->nullable();
            }
            if (! Schema::hasColumn('laporan', 'riwayat_status')) {
                $table->json('riwayat_status')->nullable();
            }
        });

        DB::transaction(function (): void {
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
                        $entries = DB::table('laporan_riwayat_status')
                            ->where('id_laporan', $report->id_laporan)
                            ->orderBy('id')
                            ->get()
                            ->map(fn ($entry): array => $this->restoreHistoryEntry($entry))
                            ->all();

                        DB::table('laporan')
                            ->where('id_laporan', $report->id_laporan)
                            ->update([
                                'bukti_lampiran' => $paths === [] ? null : implode(', ', $paths),
                                'riwayat_status' => $entries === [] ? null : json_encode($entries, JSON_THROW_ON_ERROR),
                            ]);
                    }
                }, 'id_laporan');
        });

        Schema::dropIfExists('laporan_riwayat_status');
        Schema::dropIfExists('laporan_bukti');

        Schema::table('informasis', function (Blueprint $table): void {
            $table->dropForeign('informasis_created_by_foreign');
            $table->dropColumn('created_by');
        });
    }

    private function assertPrerequisites(): void
    {
        foreach (['user', 'laporan', 'informasis'] as $table) {
            if (! Schema::hasTable($table)) {
                throw new RuntimeException("Tabel [{$table}] harus tersedia sebelum normalisasi laporan.");
            }
        }

        foreach (['id_laporan', 'bukti_lampiran', 'riwayat_status', 'created_at', 'updated_at'] as $column) {
            if (! Schema::hasColumn('laporan', $column)) {
                throw new RuntimeException("Kolom [laporan.{$column}] tidak ditemukan; data lama tidak dapat dimigrasikan.");
            }
        }

        if (Schema::hasTable('laporan_bukti') || Schema::hasTable('laporan_riwayat_status')) {
            throw new RuntimeException('Tabel normalisasi sudah ada; periksa migrasi parsial sebelum melanjutkan.');
        }

        if (Schema::hasColumn('informasis', 'created_by')) {
            throw new RuntimeException('Kolom [informasis.created_by] sudah ada; periksa skema sebelum melanjutkan.');
        }
    }

    private function validateLegacyReportData(): void
    {
        DB::table('laporan')
            ->select(['id_laporan', 'bukti_lampiran', 'riwayat_status'])
            ->orderBy('id_laporan')
            ->chunkById(100, function ($reports): void {
                foreach ($reports as $report) {
                    $this->evidencePaths($report->bukti_lampiran, $report->id_laporan);
                    foreach ($this->historyEntries($report->riwayat_status, $report->id_laporan) as $entry) {
                        $this->historyString($entry['status'] ?? null, 'status', 50, $report->id_laporan);
                        $this->historyText($entry['pesan'] ?? null, $report->id_laporan);
                        $this->historyString($entry['pada'] ?? null, 'pada', 64, $report->id_laporan);
                        $this->historyString($entry['oleh'] ?? null, 'oleh', 255, $report->id_laporan);

                        $metadata = $this->withoutLegacyHistoryFields(array_diff_key(
                            $entry,
                            array_flip(['status', 'pesan', 'pada', 'oleh'])
                        ));
                        $metadata = array_diff_key($metadata, array_flip(['status', 'pesan', 'pada', 'oleh']));
                        json_encode($metadata, JSON_THROW_ON_ERROR);
                    }
                }
            }, 'id_laporan');
    }

    private function evidencePaths(?string $value, int $reportId): array
    {
        if ($value === null || trim($value) === '') {
            return [];
        }

        $paths = array_map('trim', explode(',', $value));
        foreach ($paths as $path) {
            if ($path === '') {
                throw new RuntimeException("Bukti laporan [{$reportId}] memiliki path kosong atau pemisah yang ambigu.");
            }
            if (mb_strlen($path) > 255) {
                throw new RuntimeException("Path bukti laporan [{$reportId}] melebihi batas 255 karakter.");
            }
        }

        return $paths;
    }

    private function historyEntries(?string $value, int $reportId): array
    {
        if ($value === null || trim($value) === '') {
            return [];
        }

        try {
            $entries = json_decode($value, true, 512, JSON_THROW_ON_ERROR);
        } catch (\JsonException $exception) {
            throw new RuntimeException("Riwayat status laporan [{$reportId}] bukan JSON valid.", previous: $exception);
        }

        if (! is_array($entries) || ! array_is_list($entries)) {
            throw new RuntimeException("Riwayat status laporan [{$reportId}] harus berupa daftar JSON.");
        }

        foreach ($entries as $entry) {
            if (! is_array($entry)) {
                throw new RuntimeException("Entri riwayat status laporan [{$reportId}] tidak valid.");
            }
        }

        return array_map(
            fn (array $entry): array => $this->withoutLegacyHistoryFields($entry),
            $entries
        );
    }

    private function historyString(mixed $value, string $field, int $maxLength, int $reportId): ?string
    {
        if ($value === null) {
            return null;
        }
        if (! is_scalar($value)) {
            throw new RuntimeException("Field [{$field}] pada riwayat laporan [{$reportId}] harus berupa nilai scalar.");
        }

        $value = (string) $value;
        if (mb_strlen($value) > $maxLength) {
            throw new RuntimeException("Field [{$field}] pada riwayat laporan [{$reportId}] melebihi {$maxLength} karakter.");
        }

        return $value;
    }

    private function historyText(mixed $value, int $reportId): ?string
    {
        if ($value === null) {
            return null;
        }
        if (! is_scalar($value)) {
            throw new RuntimeException("Pesan riwayat laporan [{$reportId}] harus berupa nilai scalar.");
        }

        $value = (string) $value;
        if (strlen($value) > 65535) {
            throw new RuntimeException("Pesan riwayat laporan [{$reportId}] melebihi kapasitas kolom text.");
        }

        return $value;
    }

    private function assertCanRestoreLegacyColumns(): void
    {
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
                    if ($paths !== [] && mb_strlen(implode(', ', $paths)) > 255) {
                        throw new RuntimeException("Bukti laporan [{$report->id_laporan}] tidak muat kembali ke kolom 255 karakter.");
                    }

                    foreach (DB::table('laporan_riwayat_status')
                        ->where('id_laporan', $report->id_laporan)
                        ->get() as $entry) {
                        $this->restoreHistoryEntry($entry);
                    }
                }
            }, 'id_laporan');
    }

    private function restoreHistoryEntry(object $entry): array
    {
        $metadata = $entry->metadata === null
            ? []
            : json_decode((string) $entry->metadata, true, 512, JSON_THROW_ON_ERROR);

        if (! is_array($metadata)) {
            throw new RuntimeException("Metadata riwayat laporan [{$entry->id_laporan}] tidak valid.");
        }

        $metadata = $this->withoutLegacyHistoryFields($metadata);

        return array_merge($metadata, [
            'status' => $entry->status,
            'pesan' => $entry->pesan,
            'pada' => $entry->pada,
            'oleh' => $entry->oleh,
        ]);
    }

    private function withoutLegacyHistoryFields(array $entry): array
    {
        foreach ($entry as $key => $value) {
            if (in_array($key, self::LEGACY_HISTORY_FIELDS, true)) {
                unset($entry[$key]);
            } elseif (is_array($value)) {
                $entry[$key] = $this->withoutLegacyHistoryFields($value);
            }
        }

        return $entry;
    }
};
