<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use InvalidArgumentException;
use JsonException;

class Laporan extends Model
{
    use HasFactory;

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
        if (is_array($value)) {
            $paths = $value;
        } elseif (is_string($value) && trim($value) !== '') {
            $paths = explode(',', $value);
        } else {
            $paths = [];
        }

        $this->pendingEvidencePaths = array_values(array_filter(
            array_map(static fn ($path): string => trim((string) $path), $paths),
            static fn (string $path): bool => $path !== ''
        ));
    }

    public function getRiwayatStatusAttribute(mixed $value = null): array
    {
        if ($this->pendingStatusHistory !== null) {
            return $this->pendingStatusHistory;
        }

        return $this->statusHistoryEntries
            ->map(static function (LaporanRiwayatStatus $entry): array {
                return array_merge([
                    'status' => $entry->status,
                    'pesan' => $entry->pesan_status,
                    'pada' => $entry->waktu_perubahan,
                    'oleh' => $entry->dicatat_oleh,
                ], $entry->metadata ?? []);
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

        if ($value !== null && ! is_array($value)) {
            throw new InvalidArgumentException('Riwayat status harus berupa array.');
        }

        $this->pendingStatusHistory = array_values($value ?? []);
    }

    public function addEvidencePath(string $path): LaporanBukti
    {
        $evidence = $this->evidenceFiles()->create(['path' => $path]);
        $this->unsetRelation('evidenceFiles');

        return $evidence;
    }

    public function replaceEvidencePaths(array $paths): void
    {
        $this->evidenceFiles()->delete();

        foreach ($paths as $path) {
            $this->evidenceFiles()->create(['path' => $path]);
        }

        $this->unsetRelation('evidenceFiles');
    }

    public function appendStatusHistory(array $entry): LaporanRiwayatStatus
    {
        $knownFields = ['status', 'pesan', 'pada', 'oleh'];
        $historyEntry = [
            'status' => $entry['status'] ?? null,
            'pesan_status' => $entry['pesan'] ?? null,
            'waktu_perubahan' => $entry['pada'] ?? null,
            'dicatat_oleh' => $entry['oleh'] ?? null,
            'metadata' => array_diff_key($entry, array_flip($knownFields)) ?: null,
        ];

        $history = $this->statusHistoryEntries()->create($historyEntry);
        $this->unsetRelation('statusHistoryEntries');

        return $history;
    }

    private function syncPendingEvidencePaths(): void
    {
        if ($this->pendingEvidencePaths === null) {
            return;
        }

        $paths = $this->pendingEvidencePaths;
        $this->pendingEvidencePaths = null;
        $this->replaceEvidencePaths($paths);
    }

    private function syncPendingStatusHistory(): void
    {
        if ($this->pendingStatusHistory === null) {
            return;
        }

        $entries = $this->pendingStatusHistory;
        $this->pendingStatusHistory = null;
        $this->statusHistoryEntries()->delete();

        foreach ($entries as $entry) {
            if (! is_array($entry)) {
                throw new InvalidArgumentException('Setiap entri riwayat status harus berupa array.');
            }

            $this->appendStatusHistory($entry);
        }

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