<?php

namespace App\Services;

use App\Models\Supplier;
use App\Repositories\Contracts\SupplierRepositoryInterface;
use App\Support\AuditDiff;
use App\Support\QueryErrors;
use Illuminate\Database\QueryException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Master supplier: nama unik, tidak dihapus melainkan dinonaktifkan.
 */
class SupplierService
{
    private const FIELDS = ['name', 'phone', 'address', 'note', 'is_active'];

    public function __construct(
        private readonly SupplierRepositoryInterface $suppliers,
        private readonly AuditService $audit,
    ) {}

    /**
     * Semua supplier, termasuk yang nonaktif, urut nama.
     *
     * @return Collection<int, Supplier>
     */
    public function all(): Collection
    {
        return $this->suppliers->ordered();
    }

    /**
     * @param  array{name: string, phone?: ?string, address?: ?string, note?: ?string}  $attributes
     */
    public function create(array $attributes): Supplier
    {
        $this->assertNameAvailable($attributes['name']);

        return $this->persist(function () use ($attributes): Supplier {
            /** @var Supplier $supplier */
            $supplier = $this->suppliers->create($attributes);

            $this->audit->record('supplier.created', $supplier, $supplier->only(self::FIELDS));

            return $supplier;
        });
    }

    /**
     * @param  array{name?: string, phone?: ?string, address?: ?string, note?: ?string, is_active?: bool}  $attributes
     */
    public function update(Supplier $supplier, array $attributes): Supplier
    {
        if (isset($attributes['name'])) {
            $this->assertNameAvailable($attributes['name'], $supplier->id);
        }

        return $this->persist(function () use ($supplier, $attributes): Supplier {
            $before = $supplier->only(self::FIELDS);

            /** @var Supplier $supplier */
            $supplier = $this->suppliers->update($supplier, $attributes);

            $changes = AuditDiff::between($before, $supplier->only(self::FIELDS), self::FIELDS);
            if ($changes !== null) {
                $this->audit->record('supplier.updated', $supplier, $changes);
            }

            return $supplier;
        });
    }

    private function assertNameAvailable(string $name, ?int $exceptId = null): void
    {
        if ($this->suppliers->nameExists($name, $exceptId)) {
            throw $this->nameTaken();
        }
    }

    /**
     * @param  callable(): Supplier  $callback
     */
    private function persist(callable $callback): Supplier
    {
        try {
            return DB::transaction($callback);
        } catch (QueryException $e) {
            if (QueryErrors::isUniqueViolation($e, 'suppliers_name_unique')) {
                throw $this->nameTaken();
            }

            throw $e;
        }
    }

    private function nameTaken(): ValidationException
    {
        return ValidationException::withMessages([
            'name' => 'Nama supplier sudah dipakai. Cek juga supplier yang nonaktif.',
        ]);
    }
}
