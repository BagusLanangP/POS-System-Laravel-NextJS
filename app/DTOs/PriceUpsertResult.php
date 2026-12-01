<?php

namespace App\DTOs;

use App\Models\Product;
use Illuminate\Support\Collection;

final readonly class PriceUpsertResult
{
    /**
     * @param  Collection<int, Product>  $prices  Produk dengan atribut `price` di gerai tersebut.
     */
    public function __construct(
        public int $created,
        public int $updated,
        public int $unchanged,
        public Collection $prices,
    ) {}
}
