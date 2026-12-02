<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class LaporanRiwayatStatus extends Model
{
    protected $table = 'laporan_riwayat_status';

    protected $fillable = [
        'id_laporan',
        'status',
        'pesan_status',
        'waktu_perubahan',
        'dicatat_oleh',
        'metadata',
    ];

    protected $casts = [
        'metadata' => 'array',
    ];

    public function laporan(): BelongsTo
    {
        return $this->belongsTo(Laporan::class, 'id_laporan', 'id_laporan');
    }
}