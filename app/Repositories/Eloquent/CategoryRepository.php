<?php

namespace App\Repositories\Eloquent;

use App\Models\Category;
use App\Repositories\Contracts\CategoryRepositoryInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class CategoryRepository extends BaseRepository implements CategoryRepositoryInterface
{
    protected function model(): Model
    {
        return new Category;
    }

    public function allWithCounts(): Collection
    {
        return Category::query()
            ->withCount(['children', 'products'])
            ->orderBy('name')
            ->get();
    }

    public function nameExists(string $name, ?int $parentId, ?int $exceptId = null): bool
    {
        return Category::query()
            ->where('name', $name)
            ->when(
                $parentId === null,
                fn ($query) => $query->whereNull('parent_id'),
                fn ($query) => $query->where('parent_id', $parentId),
            )
            ->when($exceptId !== null, fn ($query) => $query->whereKeyNot($exceptId))
            ->exists();
    }

    public function isSelfOrAncestor(int $categoryId, int $candidateId): bool
    {
        // Telusuri dari $candidateId ke atas. UNION (bukan UNION ALL) berhenti
        // sendiri walaupun data lama sudah terlanjur melingkar.
        $row = DB::selectOne(<<<'SQL'
            WITH RECURSIVE chain AS (
                SELECT id, parent_id FROM categories WHERE id = ?
                UNION
                SELECT c.id, c.parent_id FROM categories c JOIN chain ON c.id = chain.parent_id
            )
            SELECT EXISTS (SELECT 1 FROM chain WHERE id = ?) AS found
            SQL, [$candidateId, $categoryId]);

        return (bool) $row->found;
    }

    public function isInUse(Category $category): bool
    {
        return $category->children()->exists() || $category->products()->exists();
    }

    public function lockTree(): void
    {
        DB::statement("SELECT pg_advisory_xact_lock(hashtext('categories_tree'))");
    }
}
