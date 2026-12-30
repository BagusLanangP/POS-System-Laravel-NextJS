"use client";

import { useEffect, useState } from "react";
import { PlusIcon, SearchIcon } from "lucide-react";
import { ProductSheet } from "@/components/produk/product-sheet";
import { ProductTable } from "@/components/produk/product-table";
import { ThemeToggle } from "@/components/theme-toggle";
import { Button } from "@/components/ui/button";
import { Input } from "@/components/ui/input";
import { NativeSelect } from "@/components/ui/native-select";
import { Separator } from "@/components/ui/separator";
import { SidebarTrigger } from "@/components/ui/sidebar";
import { api, type Category, type PageMeta, type Product } from "@/lib/api";
import { useAuth } from "@/lib/auth";
import { formatNumber } from "@/lib/format";
import { useOutlet } from "@/lib/outlet";
import { isAdminLevel } from "@/lib/permissions";

const PER_PAGE = 25;

type StatusFilter = "1" | "0" | "";

export default function ProdukPage() {
  const { user } = useAuth();

  return (
    <div className="flex h-full flex-col">
      <header className="flex h-14 shrink-0 items-center gap-2 border-b bg-card px-4">
        <SidebarTrigger className="-ml-1" />
        <Separator orientation="vertical" className="mr-1 data-vertical:h-4 data-vertical:self-center" />
        <h1 className="font-semibold">Produk</h1>
        <div className="ml-auto">
          <ThemeToggle />
        </div>
      </header>
      {isAdminLevel(user?.role) ? (
        <ProductScreen />
      ) : (
        <div className="flex flex-1 items-center justify-center p-6 text-muted-foreground">
          Halaman ini untuk admin.
        </div>
      )}
    </div>
  );
}

interface ListState {
  key: string;
  products: Product[];
  meta: PageMeta | null;
  error: string | null;
}

function ProductScreen() {
  const { outlet } = useOutlet();
  const outletId = outlet?.id;

  const [searchInput, setSearchInput] = useState("");
  const [search, setSearch] = useState("");
  const [categoryId, setCategoryId] = useState("");
  const [status, setStatus] = useState<StatusFilter>("1");
  const [page, setPage] = useState(1);
  const [reloadToken, setReloadToken] = useState(0);
  const [categories, setCategories] = useState<Category[]>([]);
  const [list, setList] = useState<ListState>({ key: "", products: [], meta: null, error: null });
  const [sheetOpen, setSheetOpen] = useState(false);
  const [selected, setSelected] = useState<Product | null>(null);

  function openSheet(product: Product | null) {
    setSelected(product);
    setSheetOpen(true);
  }

  // Cari setelah berhenti mengetik 300 ms.
  useEffect(() => {
    const timer = setTimeout(() => {
      setSearch(searchInput.trim());
      setPage(1);
    }, 300);
    return () => clearTimeout(timer);
  }, [searchInput]);

  useEffect(() => {
    api
      .categories()
      .then(({ data }) => setCategories(data))
      .catch(() => setCategories([]));
  }, []);

  const key = JSON.stringify([search, categoryId, status, page, outletId, reloadToken]);
  const loading = list.key !== key;

  useEffect(() => {
    let cancelled = false;
    api
      .products({
        search: search || undefined,
        category_id: categoryId ? Number(categoryId) : undefined,
        is_active: status === "" ? undefined : (Number(status) as 0 | 1),
        outlet_id: outletId,
        page,
        per_page: PER_PAGE,
      })
      .then(({ data, meta }) => {
        if (!cancelled) setList({ key, products: data, meta, error: null });
      })
      .catch((e: Error) => {
        if (!cancelled) setList({ key, products: [], meta: null, error: e.message });
      });
    return () => {
      cancelled = true;
    };
  }, [key, search, categoryId, status, page, outletId]);

  const meta = list.meta;

  return (
    <div className="flex min-h-0 flex-1 flex-col gap-4 p-4">
      <div className="flex flex-wrap items-center gap-2">
        <div className="relative min-w-60 flex-1">
          <SearchIcon className="pointer-events-none absolute top-1/2 left-2.5 size-4 -translate-y-1/2 text-muted-foreground" />
          <Input
            aria-label="Cari produk"
            placeholder="Cari nama, SKU, atau scan barcode…"
            className="pl-8"
            value={searchInput}
            onChange={(e) => setSearchInput(e.target.value)}
          />
        </div>
        <NativeSelect
          aria-label="Kategori"
          value={categoryId}
          onChange={(e) => {
            setCategoryId(e.target.value);
            setPage(1);
          }}
        >
          <option value="">Semua kategori</option>
          {categories.map((c) => (
            <option key={c.id} value={c.id}>
              {c.name}
            </option>
          ))}
        </NativeSelect>
        <NativeSelect
          aria-label="Status"
          value={status}
          onChange={(e) => {
            setStatus(e.target.value as StatusFilter);
            setPage(1);
          }}
        >
          <option value="1">Aktif</option>
          <option value="0">Nonaktif</option>
          <option value="">Semua status</option>
        </NativeSelect>
        <Button className="ml-auto" onClick={() => openSheet(null)}>
          <PlusIcon />
          Tambah produk
        </Button>
      </div>

      {list.error && !loading ? (
        <div className="flex flex-col items-center gap-2 rounded-lg border bg-card p-6 text-sm">
          <p className="text-destructive">{list.error}</p>
          <Button variant="outline" size="sm" onClick={() => setReloadToken((t) => t + 1)}>
            Coba lagi
          </Button>
        </div>
      ) : (
        <div className="min-h-0 flex-1 overflow-auto rounded-lg border bg-card">
          <ProductTable products={list.products} loading={loading} onSelect={openSheet} />
        </div>
      )}

      <ProductSheet
        open={sheetOpen}
        onOpenChange={setSheetOpen}
        product={selected}
        categories={categories}
        outlet={outlet}
        onSaved={() => setReloadToken((t) => t + 1)}
      />

      {meta && meta.total > 0 && (
        <div className="flex items-center justify-between text-sm text-muted-foreground">
          <span>
            {formatNumber(meta.total)} produk · Hal. {meta.current_page} dari {meta.last_page}
          </span>
          <div className="flex gap-2">
            <Button variant="outline" size="sm" disabled={loading || page <= 1} onClick={() => setPage((p) => p - 1)}>
              Sebelumnya
            </Button>
            <Button
              variant="outline"
              size="sm"
              disabled={loading || page >= meta.last_page}
              onClick={() => setPage((p) => p + 1)}
            >
              Berikutnya
            </Button>
          </div>
        </div>
      )}
    </div>
  );
}
