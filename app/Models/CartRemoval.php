<?php

namespace App\Models;

use App\Enums\CartCancelReason;
use App\Enums\CartRemovalKind;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Barang yang dikurangi dari keranjang sebelum dibayar. Append-only: database
 * menolak UPDATE dan DELETE (trigger cart_removals_no_update_delete).
 * Tulis lewat CartRemovalService.
 */
class CartRemoval extends Model
{
    public const UPDATED_AT = null;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'client_uuid',
        'outlet_id',
        'shift_id',
        'cashier_id',
        'product_id',
        'kind',
        'batch_uuid',
        'reason',
        'qty',
        'unit_price',
        'unit_discount',
        'line_value',
        'business_date',
        'occurred_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'kind' => CartRemovalKind::class,
            'reason' => CartCancelReason::class,
            'qty' => 'integer',
            'unit_price' => 'integer',
            'unit_discount' => 'integer',
            'line_value' => 'integer',
            'business_date' => 'date:Y-m-d',
            'occurred_at' => 'datetime',
            'created_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<Product, $this>
     */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function cashier(): BelongsTo
    {
        return $this->belongsTo(User::class, 'cashier_id');
    }
}
