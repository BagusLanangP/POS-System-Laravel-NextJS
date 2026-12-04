<?php

namespace App\Http\Requests\Stock;

use App\DTOs\StockMovementFilters;
use App\Enums\StockMovementType;
use App\Models\Outlet;
use App\Models\StockBalance;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Riwayat mutasi stok gerai. date_from/date_to adalah tanggal kalender di
 * zona waktu gerai (outlets.timezone), bukan UTC.
 */
class IndexStockMovementRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('viewAny', [StockBalance::class, $this->route('outlet')]);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'product_id' => ['nullable', 'integer'],
            'type' => ['nullable', Rule::enum(StockMovementType::class)],
            'date_from' => ['nullable', 'date_format:Y-m-d'],
            'date_to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:date_from'],
            'per_page' => ['nullable', 'integer', 'between:1,100'],
        ];
    }

    public function toFilters(): StockMovementFilters
    {
        /** @var Outlet $outlet */
        $outlet = $this->route('outlet');

        return new StockMovementFilters(
            productId: $this->filled('product_id') ? $this->integer('product_id') : null,
            type: $this->filled('type') ? $this->enum('type', StockMovementType::class) : null,
            from: $this->localDate('date_from', $outlet->timezone)?->startOfDay(),
            to: $this->localDate('date_to', $outlet->timezone)?->endOfDay(),
            perPage: $this->integer('per_page', 15),
        );
    }

    private function localDate(string $key, string $timezone): ?CarbonImmutable
    {
        if (! $this->filled($key)) {
            return null;
        }

        return CarbonImmutable::createFromFormat('!Y-m-d', $this->string($key)->toString(), $timezone) ?: null;
    }
}
