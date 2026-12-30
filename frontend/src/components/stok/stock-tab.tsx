"use client";

import { useEffect, useState } from "react";
import { Loader2Icon, PencilIcon, SearchIcon } from "lucide-react";
import { toast } from "sonner";
import { toTree } from "@/components/kategori/category-tree";
import { InitialStockDialog } from "@/components/stok/initial-stock-dialog";
import { MinimumDialog } from "@/components/stok/minimum-dialog";
import { MovementsSheet } from "@/components/stok/movements-sheet";
import {
  formatDailySales,
  formatDaysLeft,
  formatLastCounted,
  StockStatusBadge,
  StockViewTabs,
  type StockView,
} from "@/components/stok/stock-status";
import { Button } from "@/components/ui/button";
import { Input } from "@/components/ui/input";
import { NativeSelect } from "@/components/ui/native-select";
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from "@/components/ui/table";
import { api, type Category, type StockBalance, type StockListMeta, type StockSort } from "@/lib/api";
import { formatNumber, formatRupiah } from "@/lib/format";

const PER_PAGE = 25;
/** Sama dengan batas barang per opname. */
const MAX_SELECTED = 500;

const SORTS: { value: StockSort; label: string }[] = [
  { value: "urgent", label: "Paling mendesak" },
  { value: "name", label: "Nama" },
  { value: "qty", label: "Stok terkecil" },
  { value: "last_counted", label: "Paling lama tidak dicek" },
];

interface ListState {
  key: string;
  rows: StockBalance[];
  meta: StockListMeta | null;
  error: string | null;
}

interface StockTabProps {
  outletId: number;
  canManage: boolean;
  /** Naik setiap kali tab Stok dibuka lagi, supaya daftar dimuat ulang. */
  refreshToken?: number;
  onCreateOpname: (products: StockBalance[]) => void;
}

export function StockTab({ outletId, canManage, refreshToken = 0, onCreateOpname }: StockTabProps) {
  const [searchInput, setSearchInput] = useState("");
  const [search, setSearch] = useState("");
  const [view, setView] = useState<StockView>(canManage ? "attention" : "");
  const [categoryId, setCategoryId] = useState("");
  const [sort, setSort] = useState<StockSort>("urgent");
  const [categories, setCategories] = useState<Category[]>([]);
  /** Bertahan saat ganti halaman atau saringan. */
  const [selected, setSelected] = useState<ReadonlyMap<number, StockBalance>>(new Map());
  const [minimumFor, setMinimumFor] = useState<StockBalance | null>(null);
  const [minimumOpen, setMinimumOpen] = useState(false);
  const [page, setPage] = useState(1);
  const [reloadToken, setReloadToken] = useState(0);
  const [list, setList] = useState<ListState>({ key: "", rows: [], meta: null, error: null });
  const [initialFor, setInitialFor] = useState<StockBalance | null>(null);
  const [initialOpen, setInitialOpen] = useState(false);
  const [historyFor, setHistoryFor] = useState<StockBalance | null>(null);
  const [historyOpen, setHistoryOpen] = useState(false);

  // Cari setelah berhenti mengetik 300 ms.
  useEffect(() => {
    const timer = setTimeout(() => {
      setSearch(searchInput.trim());
      setPage(1);
    }, 300);
    return () => clearTimeout(timer);
  }, [searchInput]);

  const key = JSON.stringify([search, view, categoryId, sort, page, outletId, reloadToken, refreshToken]);
  const loading = list.key !== key;

  // Kategori hanya untuk saringan; kalau gagal dimuat, daftar stok tetap bisa dipakai.
  useEffect(() => {
    let cancelled = false;
    api
      .categories()
      .then(({ data }) => {
        if (!cancelled) setCategories(data);
      })
      .catch(() => {});
    return () => {
      cancelled = true;
    };
  }, [refreshToken]);

  useEffect(() => {
    let cancelled = false;
    api
      .stock(outletId, {
        search: search || undefined,
        category_id: categoryId ? Number(categoryId) : undefined,
        status: view || undefined,
        sort,
        page,
        per_page: PER_PAGE,
      })
      .then(({ data, meta }) => {
        if (cancelled) return;
        // Barang bisa keluar dari status ini (mis. setelah opname), jadi halaman terakhir ikut bergeser.
        if (meta && data.length === 0 && page > meta.last_page) setPage(meta.last_page);
        else setList({ key, rows: data, meta, error: null });
      })
      .catch((e: Error) => {
        if (!cancelled) setList({ key, rows: [], meta: null, error: e.message });
      });
    return () => {
      cancelled = true;
    };
  }, [key, search, view, categoryId, sort, page, outletId]);

  const meta = list.meta;
  const showCost = list.rows.some((r) => r.avg_cost !== undefined);
  const colSpan = 6 + (showCost ? 2 : 0) + (canManage ? 2 : 0);
  const pageSelected = list.rows.length > 0 && list.rows.every((r) => selected.has(r.product_id));

  function toggle(rows: StockBalance[], checked: boolean) {
    const next = new Map(selected);
    for (const row of rows) {
      if (checked) next.set(row.product_id, row);
      else next.delete(row.product_id);
    }
    if (next.size > MAX_SELECTED) {
      toast.error(`Maksimal ${MAX_SELECTED} barang per opname.`, { id: "stock-max-selected" });
      return;
    }
    setSelected(next);
  }

  return (
    <div className="flex h-full min-h-0 flex-col gap-4 text-foreground">
      <div className="flex flex-wrap items-center justify-between gap-3">
        <StockViewTabs
          value={view}
          counts={meta?.status_counts}
          onChange={(next) => {
            setView(next);
            setPage(1);
          }}
        />
        {meta?.total_stock_value !== undefined && (
          <div className="text-sm text-muted-foreground">
            Total nilai stok{" "}
            <span className="font-semibold text-foreground tabular-nums">{formatRupiah(meta.total_stock_value)}</span>
          </div>
        )}
      </div>
      <div className="flex flex-wrap items-center gap-3">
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
          className="max-w-56"
          value={categoryId}
          onChange={(e) => {
            setCategoryId(e.target.value);
            setPage(1);
          }}
        >
          <option value="">Semua kategori</option>
          {toTree(categories).map(({ category, depth }) => (
            <option key={category.id} value={category.id}>
              {"— ".repeat(depth) + category.name}
            </option>
          ))}
        </NativeSelect>
        <NativeSelect
          aria-label="Urutkan"
          value={sort}
          onChange={(e) => {
            setSort(e.target.value as StockSort);
            setPage(1);
          }}
        >
          {SORTS.map((option) => (
            <option key={option.value} value={option.value}>
              {option.label}
            </option>
          ))}
        </NativeSelect>
      </div>

      {list.error && !loading ? (
        <div className="flex flex-col items-center gap-2 rounded-lg border bg-card p-6 text-sm">
          <p className="text-destructive">{list.error}</p>
          <Button variant="outline" size="sm" onClick={() => setReloadToken((t) => t + 1)}>
            Coba lagi
          </Button>
        </div>
      ) : (
        <div className="min-h-0 flex-1 overflow-auto rounded-lg border bg-card [&_[data-slot=table-container]]:overflow-visible">
          <Table>
            {/* Judul kolom tetap terlihat saat digulir; garisnya memakai shadow karena border tabel ikut tergulir. */}
            <TableHeader className="sticky top-0 z-10 shadow-[inset_0_-1px_0_var(--border)]">
              <TableRow>
                {canManage && (
                  <TableHead className="w-10">
                    <input
                      type="checkbox"
                      className="size-4 align-middle accent-primary dark:scheme-dark"
                      aria-label="Pilih semua di halaman ini"
                      checked={pageSelected}
                      disabled={loading || list.rows.length === 0}
                      onChange={(e) => toggle(list.rows, e.target.checked)}
                    />
                  </TableHead>
                )}
                <TableHead>Barang</TableHead>
                <TableHead className="text-right">Stok</TableHead>
                <TableHead className="pl-6">Status</TableHead>
                <TableHead className="text-right">Laku</TableHead>
                <TableHead className="text-right">Cukup untuk</TableHead>
                <TableHead className="pl-6">Terakhir dicek</TableHead>
                {showCost && (
                  <>
                    <TableHead className="text-right">Modal rata-rata</TableHead>
                    <TableHead className="text-right">Nilai stok</TableHead>
                  </>
                )}
                {canManage && <TableHead className="pl-6">Batas</TableHead>}
              </TableRow>
            </TableHeader>
            <TableBody>
              {list.rows.length === 0 ? (
                <TableRow>
                  <TableCell colSpan={colSpan} className="h-24 text-center text-muted-foreground">
                    {loading ? (
                      <Loader2Icon className="mx-auto size-5 animate-spin" />
                    ) : view !== "" && search !== "" ? (
                      <div className="flex flex-col items-center gap-2">
                        Tidak ada di status ini.
                        <Button
                          variant="outline"
                          size="sm"
                          onClick={() => {
                            setView("");
                            setPage(1);
                          }}
                        >
                          Cari di semua status
                        </Button>
                      </div>
                    ) : view === "attention" ? (
                      "Tidak ada barang yang perlu dicek."
                    ) : (
                      "Tidak ada produk."
                    )}
                  </TableCell>
                </TableRow>
              ) : (
                list.rows.map((row) => (
                  <TableRow
                    key={row.product_id}
                    className={loading ? "cursor-pointer opacity-60" : "cursor-pointer"}
                    tabIndex={0}
                    onClick={() => {
                      setHistoryFor(row);
                      setHistoryOpen(true);
                    }}
                    onKeyDown={(e) => {
                      if (e.key === "Enter" && e.target === e.currentTarget) {
                        setHistoryFor(row);
                        setHistoryOpen(true);
                      }
                    }}
                  >
                    {canManage && (
                      <TableCell onClick={(e) => e.stopPropagation()}>
                        <input
                          type="checkbox"
                          className="size-4 align-middle accent-primary dark:scheme-dark"
                          aria-label={`Pilih ${row.name}`}
                          checked={selected.has(row.product_id)}
                          onChange={(e) => toggle([row], e.target.checked)}
                        />
                      </TableCell>
                    )}
                    <TableCell className="w-full max-w-0 min-w-48 py-1.5 leading-tight">
                      <div className="truncate font-medium" title={row.name}>
                        {row.name}
                      </div>
                      <div className="font-mono text-xs text-muted-foreground">{row.sku}</div>
                    </TableCell>
                    <TableCell className="text-right tabular-nums">
                      <span className={row.is_negative ? "font-semibold text-destructive" : "font-semibold"}>{formatNumber(row.qty)}</span>{" "}
                      <span className="text-muted-foreground">{row.unit}</span>
                    </TableCell>
                    <TableCell className="pl-6">{row.status && <StockStatusBadge status={row.status} />}</TableCell>
                    <TableCell className="text-right tabular-nums">{formatDailySales(row.daily_sales)}</TableCell>
                    <TableCell className="text-right tabular-nums">{formatDaysLeft(row.days_left)}</TableCell>
                    <TableCell className={row.last_counted_at ? "pl-6" : "pl-6 text-muted-foreground"}>
                      {formatLastCounted(row.last_counted_at)}
                    </TableCell>
                    {showCost && (
                      <>
                        <TableCell className="text-right tabular-nums">
                          {row.avg_cost !== undefined ? formatRupiah(row.avg_cost) : "—"}
                        </TableCell>
                        <TableCell className="text-right tabular-nums">
                          {row.stock_value !== undefined ? formatRupiah(row.stock_value) : "—"}
                        </TableCell>
                      </>
                    )}
                    {canManage && (
                      <TableCell className="pl-4">
                        {row.has_movements === false ? (
                          <Button
                            variant="outline"
                            size="sm"
                            onClick={(e) => {
                              e.stopPropagation();
                              setInitialFor(row);
                              setInitialOpen(true);
                            }}
                          >
                            Isi stok awal
                          </Button>
                        ) : (
                          <Button
                            variant="ghost"
                            size="sm"
                            className={row.min_qty ? "tabular-nums" : "font-normal text-muted-foreground"}
                            aria-label={`Ubah batas ${row.name}`}
                            onClick={(e) => {
                              e.stopPropagation();
                              setMinimumFor(row);
                              setMinimumOpen(true);
                            }}
                          >
                            {row.min_qty ? formatNumber(row.min_qty) : "Otomatis"}
                            <PencilIcon />
                          </Button>
                        )}
                      </TableCell>
                    )}
                  </TableRow>
                ))
              )}
            </TableBody>
          </Table>
        </div>
      )}

      {/* Satu baris tetap: pilihan di kiri, halaman di kanan, supaya tabel tidak bergeser saat barang dicentang. */}
      {((meta && meta.total > 0) || selected.size > 0) && (
        <div className="flex min-h-8 flex-wrap items-center justify-between gap-3 text-sm text-muted-foreground">
          {selected.size > 0 ? (
            <div className="flex items-center gap-2">
              <span className="mr-1 font-medium text-foreground">{formatNumber(selected.size)} barang dipilih</span>
              <Button
                size="sm"
                onClick={() => {
                  onCreateOpname([...selected.values()]);
                  setSelected(new Map());
                }}
              >
                Buat opname
              </Button>
              <Button variant="ghost" size="sm" onClick={() => setSelected(new Map())}>
                Batal pilih
              </Button>
            </div>
          ) : (
            <span>
              {formatNumber(meta?.total ?? 0)} barang{canManage && " · Centang untuk membuat opname"}
            </span>
          )}
          {meta && meta.last_page > 1 && (
            <div className="flex items-center gap-2">
              <span className="mr-1">
                Hal. {meta.current_page} dari {meta.last_page}
              </span>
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
          )}
        </div>
      )}

      <InitialStockDialog
        open={initialOpen}
        onOpenChange={setInitialOpen}
        outletId={outletId}
        product={initialFor}
        onSaved={() => setReloadToken((t) => t + 1)}
      />
      <MinimumDialog
        open={minimumOpen}
        onOpenChange={setMinimumOpen}
        outletId={outletId}
        product={minimumFor}
        onSaved={() => setReloadToken((t) => t + 1)}
      />
      <MovementsSheet open={historyOpen} onOpenChange={setHistoryOpen} outletId={outletId} product={historyFor} />
    </div>
  );
}
