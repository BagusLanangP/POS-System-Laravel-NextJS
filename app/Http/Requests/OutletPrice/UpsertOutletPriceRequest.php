<?php

namespace App\Http\Requests\OutletPrice;

use App\Models\OutletPrice;
use App\Models\Product;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class UpsertOutletPriceRequest extends FormRequest
{
    public const MAX_ROWS = 500;

    /**
     * Batas atas harga per produk, untuk menangkap salah ketik (Rp1 miliar).
     */
    public const MAX_PRICE = 1_000_000_000;

    public function authorize(): bool
    {
        return $this->user()->can('manage', [OutletPrice::class, $this->route('outlet')]);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'prices' => ['required', 'array', 'min:1', 'max:'.self::MAX_ROWS],
            'prices.*.product_id' => ['required', 'integer', 'distinct'],
            // Rupiah bulat, sudah termasuk PPN.
            'prices.*.price' => ['required', 'integer', 'min:1', 'max:'.self::MAX_PRICE],
        ];
    }

    /**
     * Cek keberadaan produk dengan satu query, bukan satu query per baris.
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                $rows = $this->input('prices');
                if (! is_array($rows) || count($rows) > self::MAX_ROWS) {
                    return;
                }

                $ids = collect($rows)->pluck('product_id')->filter(fn ($id): bool => is_int($id) || ctype_digit((string) $id));
                $existing = Product::query()->whereIn('id', $ids->map(fn ($id): int => (int) $id)->all())->pluck('id')->flip();

                foreach ($rows as $index => $row) {
                    $id = $row['product_id'] ?? null;
                    if ($id !== null && ! $existing->has((int) $id)) {
                        $validator->errors()->add("prices.{$index}.product_id", 'Produk tidak ditemukan.');
                    }
                }
            },
        ];
    }

    /**
     * @return array<int, int> product_id => price
     */
    public function prices(): array
    {
        $prices = [];
        foreach ($this->validated('prices') as $row) {
            $prices[(int) $row['product_id']] = (int) $row['price'];
        }

        return $prices;
    }
}
