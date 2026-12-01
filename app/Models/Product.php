<?php

namespace App\Models;

use App\Enums\Unit;
use Database\Factories\ProductFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Produk berlaku global. Harga ada di OutletPrice (per gerai).
 * Tidak pernah dihapus, hanya dinonaktifkan lewat is_active.
 */
class Product extends Model
{
    /** @use HasFactory<ProductFactory> */
    use HasFactory;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'sku',
        'name',
        'category_id',
        'unit',
        'is_active',
    ];

    /**
     * @var array<string, mixed>
     */
    protected $attributes = [
        'unit' => 'pcs',
        'is_active' => true,
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'unit' => Unit::class,
            'is_active' => 'boolean',
        ];
    }

    /**
     * @return BelongsTo<Category, $this>
     */
    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    /**
     * Barcode utama selalu di urutan pertama, lalu yang paling lama dibuat.
     *
     * @return HasMany<ProductBarcode, $this>
     */
    public function barcodes(): HasMany
    {
        return $this->hasMany(ProductBarcode::class)
            ->orderByDesc('is_primary')
            ->orderBy('id');
    }

    /**
     * @return HasMany<OutletPrice, $this>
     */
    public function prices(): HasMany
    {
        return $this->hasMany(OutletPrice::class);
    }
}
