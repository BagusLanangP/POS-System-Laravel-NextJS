import type { Category } from "@/lib/api";

export interface CategoryNode {
  category: Category;
  /** 0 = kategori utama. */
  depth: number;
}

/** Daftar datar dari server disusun jadi urutan pohon: induk diikuti anak-anaknya, urut nama. */
export function toTree(categories: Category[]): CategoryNode[] {
  const byParent = new Map<number | null, Category[]>();
  for (const category of categories) {
    byParent.set(category.parent_id, [...(byParent.get(category.parent_id) ?? []), category]);
  }

  const nodes: CategoryNode[] = [];
  const walk = (parentId: number | null, depth: number) => {
    const children = [...(byParent.get(parentId) ?? [])].sort((a, b) => a.name.localeCompare(b.name, "id"));
    for (const category of children) {
      nodes.push({ category, depth });
      walk(category.id, depth + 1);
    }
  };
  walk(null, 0);
  return nodes;
}

/** Kategori itu sendiri dan semua turunannya: tidak boleh dipilih sebagai induknya. */
export function selfAndDescendants(categories: Category[], id: number): Set<number> {
  const ids = new Set([id]);
  for (const { category } of toTree(categories)) {
    if (category.parent_id !== null && ids.has(category.parent_id)) ids.add(category.id);
  }
  return ids;
}
