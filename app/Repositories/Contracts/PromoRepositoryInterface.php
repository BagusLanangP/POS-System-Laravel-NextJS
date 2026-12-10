<?php

namespace App\Repositories\Contracts;

use App\Models\Promo;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

interface PromoRepositoryInterface
{
    /**
     * Promo yang berlaku saat ini untuk produk di gerai tersebut.
     * Promo khusus gerai menang atas promo semua gerai.
     */
    public function findRunning(int $productId, int $outletId): ?Promo;

    /**
     * @param  ?int  $outletId  null = semua; selain itu promo gerai tersebut dan promo semua gerai.
     * @param  ?string  $status  running, upcoming, ended, atau inactive
     * @return LengthAwarePaginator<int, Promo>
     */
    public function paginate(?int $outletId, ?string $search, ?string $status, int $perPage): LengthAwarePaginator;

    /**
     * Harga termurah produk di gerai yang dicakup, atau null kalau belum ada harga.
     */
    public function lowestPrice(int $productId, ?int $outletId): ?int;

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function create(array $attributes): Promo;

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function update(Promo $promo, array $attributes): Promo;
}
