<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Baris penjualan dengan snapshot nama, barcode, dan harga saat terjual.
 * unit_cost (modal saat terjual) disembunyikan dari serialisasi: hanya untuk
 * laporan laba.
 */
class SaleItem extends Model
{
    /**
     * @var list<string>
     */
    protected $fillable = [
        'sale_id',
        'product_id',
        'product_name',
        'barcode',
        'qty',
        'unit_price',
        'discount_amount',
        'promo_id',
        'line_total',
        'unit_cost',
    ];

    /**
     * @var list<string>
     */
    protected $hidden = ['unit_cost'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'qty' => 'integer',
            'unit_price' => 'integer',
            'discount_amount' => 'integer',
            'line_total' => 'integer',
            'unit_cost' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<Sale, $this>
     */
    public function sale(): BelongsTo
    {
        return $this->belongsTo(Sale::class);
    }

    /**
     * @return BelongsTo<Product, $this>
     */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }
}
