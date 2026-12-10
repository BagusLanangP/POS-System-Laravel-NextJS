<?php

namespace App\Repositories\Eloquent;

use App\Models\OutletPrice;
use App\Models\Promo;
use App\Repositories\Contracts\PromoRepositoryInterface;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;

class PromoRepository implements PromoRepositoryInterface
{
    public function findRunning(int $productId, int $outletId): ?Promo
    {
        return Promo::query()
            ->where('product_id', $productId)
            ->where('is_active', true)
            ->where(fn (Builder $q) => $q->where('outlet_id', $outletId)->orWhereNull('outlet_id'))
            ->where('starts_at', '<=', now())
            ->where('ends_at', '>', now())
            // false diurutkan sebelum true: baris ber-gerai lebih dulu.
            ->orderByRaw('outlet_id IS NULL')
            ->first();
    }

    public function paginate(?int $outletId, ?string $search, ?string $status, int $perPage): LengthAwarePaginator
    {
        $query = Promo::query()->with(['product', 'outlet']);

        if ($outletId !== null) {
            $query->where(fn (Builder $q) => $q->where('outlet_id', $outletId)->orWhereNull('outlet_id'));
        }

        if ($search !== null) {
            $like = '%'.addcslashes($search, '%_\\').'%';
            $query->whereHas('product', fn (Builder $q) => $q->where(
                fn (Builder $p) => $p->where('name', 'ilike', $like)->orWhere('sku', 'ilike', $like),
            ));
        }

        match ($status) {
            'running' => $query->where('is_active', true)->where('starts_at', '<=', now())->where('ends_at', '>', now()),
            'upcoming' => $query->where('is_active', true)->where('starts_at', '>', now()),
            'ended' => $query->where('is_active', true)->where('ends_at', '<=', now()),
            'inactive' => $query->where('is_active', false),
            default => null,
        };

        return $query->orderByDesc('starts_at')->orderByDesc('id')->paginate($perPage);
    }

    public function lowestPrice(int $productId, ?int $outletId): ?int
    {
        $price = OutletPrice::query()
            ->where('product_id', $productId)
            ->when($outletId !== null, fn (Builder $q) => $q->where('outlet_id', $outletId))
            ->min('price');

        return $price === null ? null : (int) $price;
    }

    public function create(array $attributes): Promo
    {
        return Promo::query()->create($attributes);
    }

    public function update(Promo $promo, array $attributes): Promo
    {
        $promo->update($attributes);

        return $promo;
    }
}
