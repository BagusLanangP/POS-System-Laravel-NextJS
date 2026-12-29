<?php

namespace App\Models;

use App\DTOs\StockInsight;
use Database\Factories\StockBalanceFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Saldo stok per gerai dan produk: cache dari SUM(stock_movements.qty_change)
 * plus modal rata-rata tertimbang. Kunci komposit (outlet_id, product_id).
 * Hanya diubah lewat StockService.
 */
class StockBalance extends Model
{
    /** @use HasFactory<StockBalanceFactory> */
    use HasFactory;

    public const CREATED_AT = null;

    public $incrementing = false;

    /** Hasil monitoring; hanya terisi di daftar stok. Bukan kolom database. */
    public ?StockInsight $insight = null;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'outlet_id',
        'product_id',
        'qty',
        'avg_cost',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'qty' => 'integer',
            'avg_cost' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<Outlet, $this>
     */
    public function outlet(): BelongsTo
    {
        return $this->belongsTo(Outlet::class);
    }

    /**
     * @return BelongsTo<Product, $this>
     */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    /**
     * The table has a composite primary key (outlet_id, product_id), which
     * Eloquent does not support; scope save/refresh queries on both columns.
     *
     * @param  Builder<static>  $query
     * @return Builder<static>
     */
    protected function setKeysForSaveQuery($query)
    {
        return $query
            ->where('outlet_id', $this->getOriginal('outlet_id') ?? $this->getAttribute('outlet_id'))
            ->where('product_id', $this->getOriginal('product_id') ?? $this->getAttribute('product_id'));
    }

    /**
     * @param  Builder<static>  $query
     * @return Builder<static>
     */
    protected function setKeysForSelectQuery($query)
    {
        return $this->setKeysForSaveQuery($query);
    }
}
