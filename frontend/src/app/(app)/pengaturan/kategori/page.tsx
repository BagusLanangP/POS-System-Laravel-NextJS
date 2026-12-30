"use client";

import { useEffect, useState } from "react";
import { Loader2Icon, PencilIcon, PlusIcon, Trash2Icon } from "lucide-react";
import { toast } from "sonner";
import { CategorySheet } from "@/components/kategori/category-sheet";
import { toTree } from "@/components/kategori/category-tree";
import { ThemeToggle } from "@/components/theme-toggle";
import { Button } from "@/components/ui/button";
import { Separator } from "@/components/ui/separator";
import { SidebarTrigger } from "@/components/ui/sidebar";
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from "@/components/ui/table";
import { api, type Category } from "@/lib/api";
import { useAuth } from "@/lib/auth";
import { formatNumber } from "@/lib/format";
import { isAdminLevel } from "@/lib/permissions";

export default function KategoriPage() {
  const { user } = useAuth();

  return (
    <div className="flex h-full flex-col">
      <header className="flex h-14 shrink-0 items-center gap-2 border-b bg-card px-4">
        <SidebarTrigger className="-ml-1" />
        <Separator orientation="vertical" className="mr-1 data-vertical:h-4 data-vertical:self-center" />
        <h1 className="font-semibold">Kategori produk</h1>
        <div className="ml-auto">
          <ThemeToggle />
        </div>
      </header>
      {isAdminLevel(user?.role) ? (
        <CategoryScreen />
      ) : (
        <div className="flex flex-1 items-center justify-center p-6 text-muted-foreground">
          Halaman ini untuk admin.
        </div>
      )}
    </div>
  );
}

interface ListState {
  token: number;
  categories: Category[];
  error: string | null;
}

function CategoryScreen() {
  const [reloadToken, setReloadToken] = useState(0);
  const [list, setList] = useState<ListState>({ token: -1, categories: [], error: null });
  const [sheetOpen, setSheetOpen] = useState(false);
  const [selected, setSelected] = useState<Category | null>(null);

  const loading = list.token !== reloadToken;
  const reload = () => setReloadToken((t) => t + 1);

  useEffect(() => {
    let cancelled = false;
    api
      .categories()
      .then(({ data }) => {
        if (!cancelled) setList({ token: reloadToken, categories: data, error: null });
      })
      .catch((e: Error) => {
        if (!cancelled) setList({ token: reloadToken, categories: [], error: e.message });
      });
    return () => {
      cancelled = true;
    };
  }, [reloadToken]);

  function openSheet(category: Category | null) {
    setSelected(category);
    setSheetOpen(true);
  }

  async function remove(category: Category) {
    if (!window.confirm(`Hapus kategori ${category.name}?`)) return;
    try {
      await api.deleteCategory(category.id);
      toast.success(`Kategori ${category.name} dihapus.`);
    } catch (e) {
      toast.error(e instanceof Error ? e.message : "Gagal menghapus kategori.");
    }
    reload();
  }

  const nodes = toTree(list.categories);

  return (
    <div className="flex min-h-0 flex-1 flex-col gap-4 p-4">
      <div className="flex items-center justify-between gap-2">
        <p className="text-sm text-muted-foreground">
          Setiap produk wajib punya kategori. Yang masih dipakai tidak bisa dihapus.
        </p>
        <Button className="shrink-0" onClick={() => openSheet(null)}>
          <PlusIcon />
          Tambah kategori
        </Button>
      </div>

      {list.error && !loading ? (
        <div className="flex flex-col items-center gap-2 rounded-lg border bg-card p-6 text-sm">
          <p className="text-destructive">{list.error}</p>
          <Button variant="outline" size="sm" onClick={reload}>
            Coba lagi
          </Button>
        </div>
      ) : (
        <div className="min-h-0 flex-1 overflow-auto rounded-lg border bg-card">
          <Table>
            <TableHeader>
              <TableRow>
                <TableHead>Nama</TableHead>
                <TableHead className="text-right">Produk</TableHead>
                <TableHead className="text-right">Batas stok awal</TableHead>
                <TableHead className="w-24 text-right">Aksi</TableHead>
              </TableRow>
            </TableHeader>
            <TableBody>
              {nodes.length === 0 ? (
                <TableRow>
                  <TableCell colSpan={4} className="h-24 text-center text-muted-foreground">
                    {loading ? <Loader2Icon className="mx-auto size-5 animate-spin" /> : "Belum ada kategori."}
                  </TableCell>
                </TableRow>
              ) : (
                nodes.map(({ category, depth }) => {
                  const inUse = (category.products_count ?? 0) > 0 || (category.children_count ?? 0) > 0;
                  return (
                    <TableRow key={category.id}>
                      <TableCell className={depth === 0 ? "font-medium" : undefined}>
                        <span style={{ paddingLeft: `${depth * 1.5}rem` }}>{category.name}</span>
                      </TableCell>
                      <TableCell className="text-right tabular-nums">{formatNumber(category.products_count ?? 0)}</TableCell>
                      <TableCell className="text-right tabular-nums">
                        {category.stock_minimum ? formatNumber(category.stock_minimum) : "—"}
                      </TableCell>
                      <TableCell className="text-right">
                        <Button variant="ghost" size="icon-sm" aria-label={`Ubah ${category.name}`} onClick={() => openSheet(category)}>
                          <PencilIcon />
                        </Button>
                        <Button
                          variant="ghost"
                          size="icon-sm"
                          aria-label={`Hapus ${category.name}`}
                          title={inUse ? "Masih punya produk atau sub-kategori" : "Hapus"}
                          disabled={inUse || loading}
                          onClick={() => void remove(category)}
                        >
                          <Trash2Icon />
                        </Button>
                      </TableCell>
                    </TableRow>
                  );
                })
              )}
            </TableBody>
          </Table>
        </div>
      )}

      <CategorySheet
        open={sheetOpen}
        onOpenChange={setSheetOpen}
        category={selected}
        categories={list.categories}
        onSaved={reload}
      />
    </div>
  );
}
