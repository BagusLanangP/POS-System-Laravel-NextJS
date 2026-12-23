<?php

namespace App\Services;

use App\Enums\CashDirection;
use App\Models\CashCategory;
use App\Repositories\Contracts\CashCategoryRepositoryInterface;
use App\Support\AuditDiff;
use App\Support\QueryErrors;
use Illuminate\Database\QueryException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Kategori kas: nama unik per arah, arah tidak bisa diubah (catatan lama
 * memakainya), tidak dihapus melainkan dinonaktifkan.
 */
class CashCategoryService
{
    public function __construct(
        private readonly CashCategoryRepositoryInterface $categories,
        private readonly AuditService $audit,
    ) {}

    /**
     * @return Collection<int, CashCategory>
     */
    public function all(): Collection
    {
        return $this->categories->ordered();
    }

    public function create(string $name, CashDirection $direction): CashCategory
    {
        $this->assertNameAvailable($name, $direction);

        return $this->persist(function () use ($name, $direction): CashCategory {
            /** @var CashCategory $category */
            $category = $this->categories->create(['name' => $name, 'direction' => $direction, 'is_active' => true]);

            $this->audit->record('cash_category.created', $category, ['name' => $name, 'direction' => $direction->value]);

            return $category;
        });
    }

    /**
     * @param  array{name?: string, is_active?: bool}  $attributes
     */
    public function update(CashCategory $category, array $attributes): CashCategory
    {
        if (isset($attributes['name'])) {
            $this->assertNameAvailable($attributes['name'], $category->direction, $category->id);
        }

        return $this->persist(function () use ($category, $attributes): CashCategory {
            $before = $category->only(['name', 'is_active']);

            /** @var CashCategory $category */
            $category = $this->categories->update($category, $attributes);

            $changes = AuditDiff::between($before, $category->only(['name', 'is_active']), ['name', 'is_active']);
            if ($changes !== null) {
                $this->audit->record('cash_category.updated', $category, $changes);
            }

            return $category;
        });
    }

    private function assertNameAvailable(string $name, CashDirection $direction, ?int $exceptId = null): void
    {
        if ($this->categories->nameExists($name, $direction, $exceptId)) {
            throw $this->nameTaken();
        }
    }

    /**
     * @param  callable(): CashCategory  $callback
     */
    private function persist(callable $callback): CashCategory
    {
        try {
            return DB::transaction($callback);
        } catch (QueryException $e) {
            if (QueryErrors::isUniqueViolation($e, 'cash_categories_direction_name_unique')) {
                throw $this->nameTaken();
            }

            throw $e;
        }
    }

    private function nameTaken(): ValidationException
    {
        return ValidationException::withMessages(['name' => 'Nama kategori sudah dipakai.']);
    }
}
