"use client";

import { useEffect, useState } from "react";
import { Loader2Icon } from "lucide-react";
import { Button } from "@/components/ui/button";
import { Sheet, SheetContent, SheetDescription, SheetHeader, SheetTitle } from "@/components/ui/sheet";
import { api, type StockBalance, type StockMovement, type StockMovementType } from "@/lib/api";
import { formatNumber, formatRupiah } from "@/lib/format";

const TYPE_LABEL: Record<StockMovementType, string> = {
  initial: "Stok awal",
  receive: "Barang masuk",
  sale: "Penjualan",
  void: "Void",
  adjustment: "Opname",
};

interface MovementsSheetProps {
  open: boolean;
  onOpenChange: (open: boolean) => void;
  outletId: number;
  product: StockBalance | null;
}

interface MovementsState {
  key: string;
  movements: StockMovement[];
  total: number;
  error: string | null;
}

export function MovementsSheet({ open, onOpenChange, outletId, product }: MovementsSheetProps) {
  const [reloadToken, setReloadToken] = useState(0);
  const [state, setState] = useState<MovementsState>({ key: "", movements: [], total: 0, error: null });

  const productId = product?.product_id;
  const key = JSON.stringify([open, outletId, productId, reloadToken]);
  const loading = open && productId !== undefined && state.key !== key;

  useEffect(() => {
    if (!open || productId === undefined) return;
    let cancelled = false;
    api
      .stockMovements(outletId, { product_id: productId, per_page: 100 })
      .then(({ data, meta }) => {
        if (!cancelled) setState({ key, movements: data, total: meta?.total ?? data.length, error: null });
      })
      .catch((e: Error) => {
        if (!cancelled) setState({ key, movements: [], total: 0, error: e.message });
      });
    return () => {
      cancelled = true;
    };
  }, [key, open, outletId, productId]);

  const current = state.key === key ? state : null;

  return (
    <Sheet open={open} onOpenChange={onOpenChange}>
      <SheetContent className="w-full gap-0 sm:max-w-md">
        <SheetHeader className="border-b">
          <SheetTitle>Riwayat stok</SheetTitle>
          <SheetDescription>{product ? `${product.sku} · ${product.name}` : ""}</SheetDescription>
        </SheetHeader>
        <div className="min-h-0 flex-1 overflow-y-auto p-4">
          {loading || !current ? (
            <Loader2Icon className="mx-auto mt-6 size-5 animate-spin text-muted-foreground" />
          ) : current.error ? (
            <div className="flex flex-col items-center gap-2 p-4 text-sm">
              <p className="text-destructive">{current.error}</p>
              <Button variant="outline" size="sm" onClick={() => setReloadToken((t) => t + 1)}>
                Coba lagi
              </Button>
            </div>
          ) : current.movements.length === 0 ? (
            <p className="p-4 text-center text-sm text-muted-foreground">Belum ada riwayat stok.</p>
          ) : (
            <ul className="grid gap-3">
              {current.movements.map((m) => (
                <li key={m.id} className="grid gap-1 rounded-lg border bg-card p-3 text-sm">
                  <div className="flex items-center justify-between gap-2">
                    <span className="font-medium">{TYPE_LABEL[m.type] ?? m.type}</span>
                    <span
                      className={
                        m.qty_change < 0 ? "font-semibold text-destructive tabular-nums" : "font-semibold tabular-nums"
                      }
                    >
                      {m.qty_change > 0 ? "+" : ""}
                      {formatNumber(m.qty_change)}
                    </span>
                  </div>
                  <div className="text-xs text-muted-foreground">
                    {new Date(m.created_at).toLocaleString("id-ID", { dateStyle: "medium", timeStyle: "short" })} ·{" "}
                    {m.created_by.name}
                  </div>
                  {m.unit_cost != null && (
                    <div className="text-xs text-muted-foreground">Modal {formatRupiah(m.unit_cost)} / satuan</div>
                  )}
                  {m.note && <div className="text-xs">{m.note}</div>}
                </li>
              ))}
            </ul>
          )}
          {current && !current.error && current.total > current.movements.length && (
            <p className="mt-3 text-center text-xs text-muted-foreground">
              Menampilkan {formatNumber(current.movements.length)} mutasi terbaru dari {formatNumber(current.total)}
            </p>
          )}
        </div>
      </SheetContent>
    </Sheet>
  );
}
