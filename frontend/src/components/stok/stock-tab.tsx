"use client";

import { useEffect, useState } from "react";
import { Loader2Icon, SearchIcon } from "lucide-react";
import { InitialStockDialog } from "@/components/stok/initial-stock-dialog";
import { MovementsSheet } from "@/components/stok/movements-sheet";
import { Badge } from "@/components/ui/badge";
import { Button } from "@/components/ui/button";
import { Input } from "@/components/ui/input";
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from "@/components/ui/table";
import { api, type StockBalance, type StockListMeta } from "@/lib/api";
import { formatNumber, formatRupiah } from "@/lib/format";

const PER_PAGE = 25;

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
}

export function StockTab({ outletId, canManage, refreshToken = 0 }: StockTabProps) {
  const [searchInput, setSearchInput] = useState("");
  const [search, setSearch] = useState("");
  const [negative, setNegative] = useState(false);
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

  const key = JSON.stringify([search, negative, page, outletId, reloadToken, refreshToken]);
  const loading = list.key !== key;

  useEffect(() => {
    let cancelled = false;
    api
      .stock(outletId, { search: search || undefined, negative, page, per_page: PER_PAGE })
      .then(({ data, meta }) => {
        if (!cancelled) setList({ key, rows: data, meta, error: null });
      })
      .catch((e: Error) => {
        if (!cancelled) setList({ key, rows: [], meta: null, error: e.message });
      });
    return () => {
      cancelled = true;
    };
  }, [key, search, negative, page, outletId]);

  const meta = list.meta;
  const showCost = list.rows.some((r) => r.avg_cost !== undefined);
  const colSpan = 5 + (showCost ? 2 : 0) + (canManage ? 1 : 0);

  return (
    <div className="flex h-full min-h-0 flex-col gap-4 text-foreground">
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
        <label className="flex items-center gap-2 text-sm">
          <input
            type="checkbox"
            className="size-4"
            checked={negative}
            onChange={(e) => {
              setNegative(e.target.checked);
              setPage(1);
            }}
          />
          Stok minus
        </label>
        {meta?.total_stock_value !== undefined && (
          <div className="ml-auto text-sm text-muted-foreground">
            Total nilai stok{" "}
            <span className="font-semibold text-foreground tabular-nums">{formatRupiah(meta.total_stock_value)}</span>
          </div>
        )}
      </div>

      {list.error && !loading ? (
        <div className="flex flex-col items-center gap-2 rounded-lg border p-6 text-sm">
          <p className="text-destructive">{list.error}</p>
          <Button variant="outline" size="sm" onClick={() => setReloadToken((t) => t + 1)}>
            Coba lagi
          </Button>
        </div>
      ) : (
        <div className="min-h-0 flex-1 overflow-auto rounded-lg border">
          <Table>
            <TableHeader>
              <TableRow>
                <TableHead>SKU</TableHead>
                <TableHead>Nama</TableHead>
                <TableHead>Satuan</TableHead>
                <TableHead className="text-right">Qty</TableHead>
                {showCost && (
                  <>
                    <TableHead className="text-right">Modal rata-rata</TableHead>
                    <TableHead className="text-right">Nilai stok</TableHead>
                  </>
                )}
                {canManage && <TableHead className="w-32" />}
              </TableRow>
            </TableHeader>
            <TableBody>
              {list.rows.length === 0 ? (
                <TableRow>
                  <TableCell colSpan={colSpan} className="h-24 text-center text-muted-foreground">
                    {loading ? <Loader2Icon className="mx-auto size-5 animate-spin" /> : "Tidak ada produk."}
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
                    <TableCell className="font-mono text-xs">{row.sku}</TableCell>
                    <TableCell className="font-medium">{row.name}</TableCell>
                    <TableCell>{row.unit}</TableCell>
                    <TableCell className="text-right tabular-nums">
                      {row.is_negative ? (
                        <Badge variant="destructive">{formatNumber(row.qty)}</Badge>
                      ) : (
                        formatNumber(row.qty)
                      )}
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
                      <TableCell className="text-right">
                        {row.qty === 0 && (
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

      <InitialStockDialog
        open={initialOpen}
        onOpenChange={setInitialOpen}
        outletId={outletId}
        product={initialFor}
        onSaved={() => setReloadToken((t) => t + 1)}
      />
      <MovementsSheet open={historyOpen} onOpenChange={setHistoryOpen} outletId={outletId} product={historyFor} />
    </div>
  );
}
