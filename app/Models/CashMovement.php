<?php

namespace App\Models;

use App\Enums\CashDirection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Uang keluar/masuk laci di luar penjualan. Tidak bisa dihapus, hanya
 * dibatalkan. Tulis lewat CashMovementService.
 */
class CashMovement extends Model
{
    public const UPDATED_AT = null;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'client_uuid', 'outlet_id', 'shift_id', 'cashier_id', 'category_id',
        'direction', 'amount', 'note', 'cancelled_at', 'cancel_reason',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'direction' => CashDirection::class,
            'amount' => 'integer',
            'created_at' => 'datetime',
            'cancelled_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<CashCategory, $this>
     */
    public function category(): BelongsTo
    {
        return $this->belongsTo(CashCategory::class);
    }

    /**
     * @return BelongsTo<Shift, $this>
     */
    public function shift(): BelongsTo
    {
        return $this->belongsTo(Shift::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function cashier(): BelongsTo
    {
        return $this->belongsTo(User::class, 'cashier_id');
    }
}
