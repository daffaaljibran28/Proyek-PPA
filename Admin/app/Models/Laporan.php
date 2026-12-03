<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use JsonException;

class Laporan extends Model
{
    use HasFactory;

    private const LEGACY_HISTORY_FIELDS = [
        'catatan_admin',
        'catatan_petugas',
        'pesan_pelapor',
    ];

    protected $appends = ['bukti_lampiran', 'riwayat_status'];

    protected $hidden = ['evidenceFiles', 'statusHistoryEntries'];

    private ?array $pendingEvidencePaths = null;

    private ?array $pendingStatusHistory = null;

    // Menentukan nama tabel di database secara eksplisit
    protected $table = 'laporan';

    // Menentukan primary key tabel
    protected $primaryKey = 'id_laporan';

    // Mengizinkan semua kolom diisi secara massal
    protected $guarded = [];

    // Format tipe data kolom tanggal jika diperlukan
    protected $casts = [
        'tanggal_kejadian' => 'datetime',
    ];

    protected static function booted(): void
    {
        static::saved(function (Laporan $laporan): void {
            $laporan->syncPendingEvidencePaths();
            $laporan->syncPendingStatusHistory();
        });
    }

    public function evidenceFiles(): HasMany
    {
        return $this->hasMany(LaporanBukti::class, 'id_laporan', 'id_laporan')->orderBy('id');
    }

    public function statusHistoryEntries(): HasMany
    {
        return $this->hasMany(LaporanRiwayatStatus::class, 'id_laporan', 'id_laporan')->orderBy('id');
    }

    public function getBuktiLampiranAttribute(mixed $value = null): ?string
    {
        $paths = $this->pendingEvidencePaths ?? $this->evidenceFiles
            ->pluck('path')
            ->all();

        return $paths === [] ? null : implode(', ', $paths);
    }

    public function setBuktiLampiranAttribute(mixed $value): void
    {
        $this->pendingEvidencePaths = $this->normalizeEvidencePaths($value);
    }

    public function getRiwayatStatusAttribute(mixed $value = null): array
    {
        if ($this->pendingStatusHistory !== null) {
            return $this->pendingStatusHistory;
        }

        return $this->statusHistoryEntries
            ->map(static function (LaporanRiwayatStatus $entry): array {
                $metadata = array_diff_key(
                    $entry->metadata ?? [],
                    array_flip(array_merge(
                        self::LEGACY_HISTORY_FIELDS,
                        [
                            'status',
                            'pesan',
                            'pada',
                            'oleh',
                            'pesan_status',
                            'waktu_perubahan',
                            'dicatat_oleh',
                            'metadata',
                        ]
                    ))
                );
                $metadata = self::withoutLegacyHistoryFields($metadata);

                return array_merge([
                    'status' => $entry->status,
                    'pesan' => $entry->pesan_status,
                    'pada' => $entry->waktu_perubahan,
                    'oleh' => $entry->dicatat_oleh,
                ], $metadata);
            })
            ->all();
    }

    public function setRiwayatStatusAttribute(mixed $value): void
    {
        if (is_string($value)) {
            try {
                $value = json_decode($value, true, 512, JSON_THROW_ON_ERROR);
            } catch (JsonException $exception) {
                throw new InvalidArgumentException('Riwayat status harus berupa JSON yang valid.', previous: $exception);
            }
        }

        if ($value === null) {
            $value = [];
        }

        if (! is_array($value) || ! array_is_list($value)) {
            throw new InvalidArgumentException('Riwayat status harus berupa daftar entri.');
        }

        $this->pendingStatusHistory = array_map(function ($entry): array {
            if (! is_array($entry)) {
                throw new InvalidArgumentException('Setiap entri riwayat status harus berupa array.');
            }

            return self::withoutLegacyHistoryFields($entry);
        }, $value);
    }

    public function addEvidencePath(string $path): LaporanBukti
    {
        $evidence = $this->evidenceFiles()->create(['path' => $path]);
        $this->unsetRelation('evidenceFiles');

        return $evidence;
    }

    public function replaceEvidencePaths(array $paths): void
    {
        $paths = $this->normalizeEvidencePaths($paths);

        DB::transaction(function () use ($paths): void {
            $this->evidenceFiles()->delete();

            foreach ($paths as $path) {
                $this->evidenceFiles()->create(['path' => $path]);
            }
        });

        $this->unsetRelation('evidenceFiles');
    }

    public function appendStatusHistory(array $entry): LaporanRiwayatStatus
    {
        $entry = self::withoutLegacyHistoryFields($entry);
        $knownFields = ['status', 'pesan', 'pada', 'oleh'];
        $metadataFields = array_merge(
            self::LEGACY_HISTORY_FIELDS,
            $knownFields,
            ['pesan_status', 'waktu_perubahan', 'dicatat_oleh', 'metadata']
        );
        if (array_key_exists('metadata', $entry)
            && $entry['metadata'] !== null
            && ! is_array($entry['metadata'])) {
            throw new InvalidArgumentException('Metadata riwayat status harus berupa array.');
        }

        $historyEntry = array_intersect_key($entry, array_flip(['status']));
        foreach ([
            'pesan' => 'pesan_status',
            'pada' => 'waktu_perubahan',
            'oleh' => 'dicatat_oleh',
        ] as $inputField => $column) {
            if (array_key_exists($inputField, $entry)) {
                $historyEntry[$column] = $entry[$inputField];
            }
        }
        $historyEntry['metadata'] = array_diff_key($entry, array_flip($metadataFields)) ?: null;

        if (is_array($entry['metadata'] ?? null)) {
            $historyEntry['metadata'] = array_merge(
                $entry['metadata'],
                $historyEntry['metadata'] ?? []
            );
            $historyEntry['metadata'] = array_diff_key(
                $historyEntry['metadata'],
                array_flip($metadataFields)
            );
            $historyEntry['metadata'] = self::withoutLegacyHistoryFields($historyEntry['metadata']);
            $historyEntry['metadata'] = $historyEntry['metadata'] ?: null;
        }

        $history = $this->statusHistoryEntries()->create($historyEntry);
        $this->unsetRelation('statusHistoryEntries');

        return $history;
    }

    private function normalizeEvidencePaths(mixed $value): array
    {
        if ($value === null || (is_string($value) && trim($value) === '')) {
            return [];
        }

        $paths = is_string($value) ? explode(',', $value) : $value;
        if (! is_array($paths)) {
            throw new InvalidArgumentException('Bukti laporan harus berupa daftar path.');
        }

        $normalized = [];
        foreach ($paths as $path) {
            if (! is_string($path)) {
                throw new InvalidArgumentException('Setiap bukti laporan harus berupa path string.');
            }

            $path = trim($path);
            if ($path !== '') {
                $normalized[] = $path;
            }
        }

        return array_values($normalized);
    }

    private static function withoutLegacyHistoryFields(array $entry): array
    {
        foreach ($entry as $key => $value) {
            if (in_array($key, self::LEGACY_HISTORY_FIELDS, true)) {
                unset($entry[$key]);
            } elseif (is_array($value)) {
                $entry[$key] = self::withoutLegacyHistoryFields($value);
            }
        }

        return $entry;
    }

    private function syncPendingEvidencePaths(): void
    {
        if ($this->pendingEvidencePaths === null) {
            return;
        }

        $paths = $this->pendingEvidencePaths;
        $this->replaceEvidencePaths($paths);
        $this->pendingEvidencePaths = null;
    }

    private function syncPendingStatusHistory(): void
    {
        if ($this->pendingStatusHistory === null) {
            return;
        }

        $entries = $this->pendingStatusHistory;

        DB::transaction(function () use ($entries): void {
            $this->statusHistoryEntries()->delete();

            foreach ($entries as $entry) {
                $this->appendStatusHistory($entry);
            }
        });

        $this->pendingStatusHistory = null;
        $this->unsetRelation('statusHistoryEntries');
    }

    public function scopeUnresolved(Builder $query): Builder
    {
        return $query->whereNotIn('status_penanganan', ['Selesai', 'Ditolak']);
    }

    public function pelapor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'id_pengguna', 'id');
    }

    public function petugas(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_petugas_id');
    }
}
