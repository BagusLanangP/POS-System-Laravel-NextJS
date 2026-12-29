<?php

namespace App\Services;

use App\Exceptions\CategoryCycleException;
use App\Exceptions\CategoryInUseException;
use App\Models\Category;
use App\Repositories\Contracts\CategoryRepositoryInterface;
use App\Support\AuditDiff;
use App\Support\QueryErrors;
use Illuminate\Database\QueryException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Aturan kategori (BP-03):
 * - Nama unik di bawah induk yang sama (kategori utama dihitung satu grup).
 * - Induk tidak boleh membentuk lingkaran.
 * - Kategori yang masih punya sub-kategori atau produk tidak bisa dihapus.
 */
class CategoryService
{
    /** Field yang dicatat di audit log. */
    private const FIELDS = ['name', 'parent_id', 'stock_minimum'];

    public function __construct(
        private readonly CategoryRepositoryInterface $categories,
        private readonly AuditService $audit,
    ) {}

    /**
     * @return Collection<int, Category>
     */
    public function all(): Collection
    {
        return $this->categories->allWithCounts();
    }

    public function create(string $name, ?int $parentId, ?int $stockMinimum = null): Category
    {
        $this->assertNameAvailable($name, $parentId);

        return $this->persist(function () use ($name, $parentId, $stockMinimum): Category {
            /** @var Category $category */
            $category = $this->categories->create(['name' => $name, 'parent_id' => $parentId, 'stock_minimum' => $stockMinimum]);

            $this->audit->record('category.created', $category, $category->only(self::FIELDS));

            return $category;
        });
    }

    /**
     * @param  array{name?: string, parent_id?: int|null, stock_minimum?: int|null}  $attributes
     */
    public function update(Category $category, array $attributes): Category
    {
        $name = $attributes['name'] ?? $category->name;
        $parentId = array_key_exists('parent_id', $attributes) ? $attributes['parent_id'] : $category->parent_id;
        $stockMinimum = array_key_exists('stock_minimum', $attributes) ? $attributes['stock_minimum'] : $category->stock_minimum;

        $this->assertNameAvailable($name, $parentId, $category->id);

        return $this->persist(function () use ($category, $name, $parentId, $stockMinimum): Category {
            if ($parentId !== null && $parentId !== $category->parent_id) {
                $this->categories->lockTree();

                if ($this->categories->isSelfOrAncestor($category->id, $parentId)) {
                    throw new CategoryCycleException;
                }
            }

            $before = $category->only(self::FIELDS);

            /** @var Category $category */
            $category = $this->categories->update($category, ['name' => $name, 'parent_id' => $parentId, 'stock_minimum' => $stockMinimum]);

            $changes = AuditDiff::between($before, $category->only(self::FIELDS), self::FIELDS);
            if ($changes !== null) {
                $this->audit->record('category.updated', $category, $changes);
            }

            return $category;
        });
    }

    public function delete(Category $category): void
    {
        if ($this->categories->isInUse($category)) {
            throw new CategoryInUseException;
        }

        try {
            DB::transaction(function () use ($category): void {
                $snapshot = $category->only(self::FIELDS);

                $this->categories->delete($category);
                $this->audit->record('category.deleted', $category, $snapshot);
            });
        } catch (QueryException $e) {
            // Sub-kategori atau produk baru ditambahkan setelah pengecekan di atas.
            if (QueryErrors::isForeignKeyViolation($e)) {
                throw new CategoryInUseException;
            }

            throw $e;
        }
    }

    private function assertNameAvailable(string $name, ?int $parentId, ?int $exceptId = null): void
    {
        if ($this->categories->nameExists($name, $parentId, $exceptId)) {
            throw $this->nameTaken();
        }
    }

    /**
     * Jalankan penyimpanan di transaksi. Pelanggaran UNIQUE(parent_id, name)
     * akibat request bersamaan diubah menjadi error validasi yang sama.
     *
     * @param  callable(): Category  $callback
     */
    private function persist(callable $callback): Category
    {
        try {
            return DB::transaction($callback);
        } catch (QueryException $e) {
            if (QueryErrors::isUniqueViolation($e, 'categories_parent_id_name_unique')) {
                throw $this->nameTaken();
            }

            throw $e;
        }
    }

    private function nameTaken(): ValidationException
    {
        return ValidationException::withMessages([
            'name' => 'Nama kategori sudah dipakai di level yang sama.',
        ]);
    }
}
