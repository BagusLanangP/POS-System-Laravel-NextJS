<?php

namespace App\Models;

use App\Enums\ShiftStatus;
use Database\Factories\ShiftFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Shift kasir: modal awal laci, uang yang seharusnya ada (expected_cash, ikut
 * bertambah setiap penjualan tunai), dan hasil hitung saat ditutup.
 * `difference` dihitung database (kolom generated).
 */
class Shift extends Model
{
    /** @use HasFactory<ShiftFactory> */
    use HasFactory;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'outlet_id',
        'cashier_id',
        'opened_at',
        'closed_at',
        'opening_cash',
        'expected_cash',
        'counted_cash',
        'status',
        'closing_note',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => ShiftStatus::class,
            'opened_at' => 'datetime',
            'closed_at' => 'datetime',
            'opening_cash' => 'integer',
            'expected_cash' => 'integer',
            'counted_cash' => 'integer',
            'difference' => 'integer',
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
     * @return BelongsTo<User, $this>
     */
    public function cashier(): BelongsTo
    {
        return $this->belongsTo(User::class, 'cashier_id');
    }

    public function isOpen(): bool
    {
        return $this->status === ShiftStatus::Open;
    }

    /**
     * Shift terbuka yang dibuka di tanggal bisnis sebelum hari ini (zona waktu
     * gerai). Kasir harus menutupnya dulu sebelum bisa jualan lagi.
     */
    public function isStale(): bool
    {
        return $this->isOpen()
            && $this->outlet->businessDate($this->opened_at)->lt($this->outlet->businessDate());
    }
}
