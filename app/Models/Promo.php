<?php

namespace App\Models;

use App\Enums\PromoType;
use Database\Factories\PromoFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Diskon per barang (BP-05). outlet_id kosong berarti berlaku di semua gerai.
 * Periodenya [starts_at, ends_at). Promo tidak dihapus, hanya dinonaktifkan.
 */
class Promo extends Model
{
    /** @use HasFactory<PromoFactory> */
    use HasFactory;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'product_id',
        'outlet_id',
        'type',
        'value',
        'starts_at',
        'ends_at',
        'is_active',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'type' => PromoType::class,
            'value' => 'integer',
            'starts_at' => 'immutable_datetime',
            'ends_at' => 'immutable_datetime',
            'is_active' => 'boolean',
        ];
    }

    /** Potongan per unit, tidak pernah melebihi harga. */
    public function discountFor(int $unitPrice): int
    {
        $discount = $this->type === PromoType::Percent
            // Pembulatan half up dengan bilangan bulat, tanpa float.
            ? intdiv($unitPrice * $this->value + 50, 100)
            : $this->value;

        return min($discount, $unitPrice);
    }

    /** inactive, upcoming, running, atau ended. */
    public function status(): string
    {
        return match (true) {
            ! $this->is_active => 'inactive',
            $this->starts_at->isFuture() => 'upcoming',
            $this->ends_at->lessThanOrEqualTo(now()) => 'ended',
            default => 'running',
        };
    }

    /**
     * @return BelongsTo<Product, $this>
     */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    /**
     * @return BelongsTo<Outlet, $this>
     */
    public function outlet(): BelongsTo
    {
        return $this->belongsTo(Outlet::class);
    }
}
