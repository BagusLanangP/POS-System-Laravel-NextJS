<?php

namespace App\Services;

use App\Enums\PromoType;
use App\Enums\Role;
use App\Exceptions\PromoInvalidPeriodException;
use App\Exceptions\PromoInvalidValueException;
use App\Exceptions\PromoOverlapException;
use App\Models\Promo;
use App\Models\User;
use App\Repositories\Contracts\PromoRepositoryInterface;
use App\Support\QueryErrors;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

/**
 * Kelola promo (BP-05). Tumpang-tindih periode dijaga database lewat
 * constraint promos_no_overlap.
 */
class PromoService
{
    public function __construct(
        private readonly PromoRepositoryInterface $promos,
        private readonly AuditService $audit,
    ) {}

    /**
     * Kepala toko hanya melihat promo gerainya dan promo semua gerai.
     *
     * @return LengthAwarePaginator<int, Promo>
     */
    public function paginate(User $user, ?int $outletId, ?string $search, ?string $status, int $perPage): LengthAwarePaginator
    {
        if ($user->role !== Role::Admin) {
            $outletId = $user->outlet_id;
        }

        return $this->promos->paginate($outletId, $search, $status, $perPage);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function create(array $attributes): Promo
    {
        $promo = new Promo($attributes);
        $this->assertPeriod($promo);
        $this->assertValue($promo);

        return $this->guardOverlap(function () use ($attributes): Promo {
            $promo = $this->promos->create([...$attributes, 'is_active' => true]);
            $this->audit->record('promo.created', $promo, self::snapshot($promo));

            return $promo->load(['product', 'outlet']);
        });
    }

    /**
     * Produk dan gerai tidak bisa diganti; buat promo baru untuk itu.
     *
     * @param  array<string, mixed>  $changes
     */
    public function update(Promo $promo, array $changes): Promo
    {
        $old = self::snapshot($promo);
        $next = (clone $promo)->fill($changes);
        $this->assertPeriod($next);

        // Nilai hanya dicek kalau diubah, supaya promo lama tetap bisa dihentikan
        // walaupun harga produknya sudah turun.
        if (array_key_exists('type', $changes) || array_key_exists('value', $changes)) {
            $this->assertValue($next);
        }

        return $this->guardOverlap(function () use ($promo, $changes, $old): Promo {
            $promo = $this->promos->update($promo, $changes);
            $this->audit->record('promo.updated', $promo, ['old' => $old, 'new' => self::snapshot($promo)]);

            return $promo->load(['product', 'outlet']);
        });
    }

    private function assertPeriod(Promo $promo): void
    {
        if ($promo->ends_at->lessThanOrEqualTo($promo->starts_at)) {
            throw new PromoInvalidPeriodException;
        }
    }

    private function assertValue(Promo $promo): void
    {
        if ($promo->type === PromoType::Percent) {
            if ($promo->value > 100) {
                throw new PromoInvalidValueException('Diskon persen paling besar 100.');
            }

            return;
        }

        $price = $this->promos->lowestPrice($promo->product_id, $promo->outlet_id);
        if ($price !== null && $promo->value > $price) {
            throw new PromoInvalidValueException(
                'Potongan melebihi harga barang (Rp '.number_format($price, 0, ',', '.').').',
            );
        }
    }

    /**
     * @param  callable(): Promo  $write
     */
    private function guardOverlap(callable $write): Promo
    {
        try {
            return DB::transaction($write);
        } catch (QueryException $e) {
            if (QueryErrors::isExclusionViolation($e, 'promos_no_overlap')) {
                throw new PromoOverlapException;
            }

            throw $e;
        }
    }

    /**
     * @return array<string, mixed>
     */
    private static function snapshot(Promo $promo): array
    {
        return [
            'product_id' => $promo->product_id,
            'outlet_id' => $promo->outlet_id,
            'type' => $promo->type->value,
            'value' => $promo->value,
            'starts_at' => $promo->starts_at->toIso8601String(),
            'ends_at' => $promo->ends_at->toIso8601String(),
            'is_active' => $promo->is_active,
        ];
    }
}
