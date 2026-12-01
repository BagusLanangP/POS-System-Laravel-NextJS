<?php

namespace App\Repositories\Contracts;

use App\Models\Category;
use Illuminate\Support\Collection;

interface CategoryRepositoryInterface extends RepositoryInterface
{
    /**
     * Semua kategori dengan children_count dan products_count.
     *
     * @return Collection<int, Category>
     */
    public function allWithCounts(): Collection;

    public function nameExists(string $name, ?int $parentId, ?int $exceptId = null): bool;

    /**
     * Apakah $categoryId adalah $candidateId sendiri atau salah satu induk di atasnya.
     */
    public function isSelfOrAncestor(int $categoryId, int $candidateId): bool;

    public function isInUse(Category $category): bool;

    /**
     * Kunci perubahan struktur pohon sampai transaksi selesai, supaya dua
     * pemindahan bersamaan tidak membentuk lingkaran.
     */
    public function lockTree(): void;
}
