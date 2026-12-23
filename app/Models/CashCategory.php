<?php

namespace App\Models;

use App\Enums\CashDirection;
use Illuminate\Database\Eloquent\Model;

/**
 * Jenis kas masuk/keluar. Tidak dihapus: yang tidak dipakai dinonaktifkan.
 */
class CashCategory extends Model
{
    /**
     * @var list<string>
     */
    protected $fillable = ['name', 'direction', 'is_active'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['direction' => CashDirection::class, 'is_active' => 'boolean'];
    }
}
