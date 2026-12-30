"use client";

import { useEffect, useState } from "react";
import { Loader2Icon } from "lucide-react";
import { Badge } from "@/components/ui/badge";
import { Dialog, DialogContent, DialogDescription, DialogHeader, DialogTitle } from "@/components/ui/dialog";
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from "@/components/ui/table";
import { api, type CartCancelReason, type CartRemovalKind, type CartRemovalRow } from "@/lib/api";
import { formatNumber, formatRupiah } from "@/lib/format";

const KIND_LABEL: Record<CartRemovalKind, string> = {
  line_removed: "Hapus baris",
  qty_reduced: "Kurangi qty",
  cart_cancelled: "Batal transaksi",
};

const REASON_LABEL: Record<CartCancelReason, string> = {
  customer_cancelled: "pelanggan batal",
  insufficient_money: "uang kurang",
  input_error: "salah input",
  hold_discarded: "tahanan dibuang",
};

function formatTime(iso: string): string {
  return new Intl.DateTimeFormat("id-ID", { hour: "2-digit", minute: "2-digit", second: "2-digit" }).format(new Date(iso));
}

interface CartRemovalsDialogProps {
  outletId: number;
  /** Kosong = hari ini menurut gerai. */
  date: string | undefined;
  cashier: { id: number; name: string } | null;
  onOpenChange: (open: boolean) => void;
}

interface LoadState {
  key: string;
  items: CartRemovalRow[] | null;
  error: string | null;
}

/** Rincian barang yang dihapus dari keranjang oleh satu kasir pada satu tanggal. */
export function CartRemovalsDialog({ outletId, date, cashier, onOpenChange }: CartRemovalsDialogProps) {
  const [state, setState] = useState<LoadState>({ key: "", items: null, error: null });
  const key = JSON.stringify([outletId, date, cashier?.id]);
  const loading = state.key !== key;

  useEffect(() => {
    if (!cashier) return;
    let cancelled = false;
    api
      .cartRemovalsReport(outletId, date, cashier.id)
      .then(({ data }) => {
        if (!cancelled) setState({ key, items: data.items, error: null });
      })
      .catch((e: Error) => {
        if (!cancelled) setState({ key, items: null, error: e.message });
      });
    return () => {
      cancelled = true;
    };
  }, [key, outletId, date, cashier]);

  return (
    <Dialog open={cashier !== null} onOpenChange={onOpenChange}>
      <DialogContent className="sm:max-w-3xl">
        <DialogHeader>
          <DialogTitle>Barang dihapus · {cashier?.name}</DialogTitle>
          <DialogDescription>
            Barang yang dihapus atau dikurangi dari keranjang sebelum dibayar. Barang ini tidak terjual, jadi stok tidak
            berkurang. Kalau stok fisik kurang saat opname, catatan ini membantu menelusuri.
          </DialogDescription>
        </DialogHeader>
        {loading ? (
          <Loader2Icon className="mx-auto my-8 size-6 animate-spin text-muted-foreground" />
        ) : state.error ? (
          <p className="py-6 text-center text-sm text-destructive">{state.error}</p>
        ) : (
          <div className="max-h-[60vh] overflow-auto rounded-lg border bg-card">
            <Table>
              <TableHeader>
                <TableRow>
                  <TableHead>Jam</TableHead>
                  <TableHead>Barang</TableHead>
                  <TableHead>Jenis</TableHead>
                  <TableHead className="text-right">Qty</TableHead>
                  <TableHead className="text-right">Nilai</TableHead>
                </TableRow>
              </TableHeader>
              <TableBody>
                {state.items?.length === 0 ? (
                  <TableRow>
                    <TableCell colSpan={5} className="h-20 text-center text-muted-foreground">
                      Tidak ada barang yang dihapus.
                    </TableCell>
                  </TableRow>
                ) : (
                  state.items?.map((row) => (
                    <TableRow key={row.id}>
                      <TableCell className="tabular-nums">{formatTime(row.occurred_at)}</TableCell>
                      <TableCell>
                        <p className="font-medium">{row.product?.name ?? "—"}</p>
                        <p className="text-xs text-muted-foreground">{row.product?.sku}</p>
                      </TableCell>
                      <TableCell>
                        <Badge variant={row.kind === "cart_cancelled" ? "secondary" : "outline"}>{KIND_LABEL[row.kind]}</Badge>
                        {row.reason && <p className="mt-1 text-xs text-muted-foreground">{REASON_LABEL[row.reason]}</p>}
                      </TableCell>
                      <TableCell className="text-right tabular-nums">{formatNumber(row.qty)}</TableCell>
                      <TableCell className="text-right tabular-nums">{formatRupiah(row.line_value)}</TableCell>
                    </TableRow>
                  ))
                )}
              </TableBody>
            </Table>
          </div>
        )}
      </DialogContent>
    </Dialog>
  );
}
