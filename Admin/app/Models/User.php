<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, Notifiable;

    protected $table = 'user'; // <-- TAMBAHKAN BARIS INI

    protected $attributes = [
        'is_active' => true,
    ];

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'nik',
        'tanggal_lahir',
        'alamat',
        'no_id_card',
        'email',
        'no_hp',
        'role',
        'password',
        'is_active',
        'email_verified_at',
    ];

    /**
     * Cek apakah user memiliki hak akses sebagai admin.
     */
    public function isAdmin(): bool
    {
        return strtolower($this->role ?? '') === 'admin';
    }

    public function assignedReports(): HasMany
    {
        return $this->hasMany(Laporan::class, 'assigned_petugas_id', 'id');
    }

    public function laporans(): HasMany
    {
        return $this->hasMany(Laporan::class, 'id_pengguna', 'id');
    }

    public function createdInformation(): HasMany
    {
        return $this->hasMany(Informasi::class, 'created_by', 'id');
    }

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var list<string>
     */
    protected $hidden = [
        'password',
        'remember_token',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'is_active' => 'boolean',
        ];
    }
}
