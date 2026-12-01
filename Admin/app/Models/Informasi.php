<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Informasi extends Model
{
    use HasFactory;

    // Menentukan nama tabel secara eksplisit jika diperlukan
    protected $table = 'informasis';

    // Kolom yang diizinkan untuk diisi
    protected $fillable = [
        'judul',
        'konten',
        'status',
        'tanggal_publish',
        'gambar',
        'video_url',
        'video_path',
        'created_by',
    ];

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by', 'id');
    }
}