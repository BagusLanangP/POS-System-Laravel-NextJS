<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Database\Factories\OutletFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Outlet extends Model
{
    /** @use HasFactory<OutletFactory> */
    use HasFactory;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'code',
        'name',
        'year_established',
        'phone',
        'address',
        'description',
        'timezone',
        'is_active',
    ];

    /**
     * Nilai default sama dengan default di migration, supaya model baru
     * langsung punya nilai yang benar tanpa harus di-refresh.
     *
     * @var array<string, mixed>
     */
    protected $attributes = [
        'timezone' => 'Asia/Makassar',
        'is_active' => true,
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'year_established' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    /**
     * @return HasMany<User, $this>
     */
    public function users(): HasMany
    {
        return $this->hasMany(User::class);
    }

    /**
     * Tanggal bisnis (00:00) di zona waktu gerai untuk waktu $at (default sekarang).
     * Dipakai untuk nomor struk, laporan harian, dan penanda shift lewat hari.
     */
    public function businessDate(?CarbonInterface $at = null): CarbonImmutable
    {
        return CarbonImmutable::instance($at ?? now())
            ->setTimezone($this->timezone)
            ->startOfDay();
    }
}
