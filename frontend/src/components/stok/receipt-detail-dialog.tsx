"use client";

import { useEffect, useState } from "react";
import { Loader2Icon } from "lucide-react";
import { Button } from "@/components/ui/button";
import { Dialog, DialogContent, DialogDescription, DialogHeader, DialogTitle } from "@/components/ui/dialog";
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from "@/components/ui/table";
import { api, type StockReceipt } from "@/lib/api";
import { formatNumber, formatRupiah } from "@/lib/format";

interface ReceiptDetailDialogProps {
  open: boolean;
  onOpenChange: (open: boolean) => void;
  outletId: number;
  receiptId: number | null;
}

interface DetailState {
  key: string;
  receipt: StockReceipt | null;
  error: string | null;
}

export function ReceiptDetailDialog({ open, onOpenChange, outletId, receiptId }: ReceiptDetailDialogProps) {
  const [reloadToken, setReloadToken] = useState(0);
  const [state, setState] = useState<DetailState>({ key: "", receipt: null, error: null });

  const key = JSON.stringify([open, outletId, receiptId, reloadToken]);
  const loading = open && receiptId !== null && state.key !== key;

  useEffect(() => {
    if (!open || receiptId === null) return;
    let cancelled = false;
    api
      .stockReceipt(outletId, receiptId)
      .then(({ data }) => {
        if (!cancelled) setState({ key, receipt: data, error: null });
      })
      .catch((e: Error) => {
        if (!cancelled) setState({ key, receipt: null, error: e.message });
      });
    return () => {
      cancelled = true;
    };
  }, [key, open, outletId, receiptId]);

  const current = state.key === key ? state : null;
  const receipt = current?.receipt ?? null;
  const showCost = receipt?.items?.some((i) => i.unit_cost !== undefined) ?? false;

  return (
    <Dialog open={open} onOpenChange={onOpenChange}>
      <DialogContent className="sm:max-w-2xl">
        <DialogHeader>
          <DialogTitle>Detail penerimaan barang</DialogTitle>
          <DialogDescription>
            {receipt
              ? `${new Date(receipt.created_at).toLocaleString("id-ID", { dateStyle: "medium", timeStyle: "short" })} · ${receipt.created_by.name}`
              : ""}
          </DialogDescription>
        </DialogHeader>
        {loading || !current ? (
          <Loader2Icon className="mx-auto my-6 size-5 animate-spin text-muted-foreground" />
        ) : current.error ? (
          <div className="flex flex-col items-center gap-2 p-4 text-sm">
            <p className="text-destructive">{current.error}</p>
            <Button variant="outline" size="sm" onClick={() => setReloadToken((t) => t + 1)}>
              Coba lagi
            </Button>
          </div>
        ) : receipt ? (
          <div className="grid gap-3 text-sm">
            <dl className="grid grid-cols-[auto_1fr] gap-x-4 gap-y-1">
              <dt className="text-muted-foreground">Supplier</dt>
              <dd>{receipt.supplier_name || "—"}</dd>
              <dt className="text-muted-foreground">No. faktur</dt>
              <dd>{receipt.document_no || "—"}</dd>
              <dt className="text-muted-foreground">Catatan</dt>
              <dd>{receipt.note || "—"}</dd>
            </dl>
            <div className="max-h-80 overflow-auto rounded-lg border bg-card">
              <Table>
                <TableHeader>
                  <TableRow>
                    <TableHead>SKU</TableHead>
                    <TableHead>Nama</TableHead>
                    <TableHead className="text-right">Qty</TableHead>
                    {showCost && (
                      <>
                        <TableHead className="text-right">Harga beli</TableHead>
                        <TableHead className="text-right">Subtotal</TableHead>
                      </>
                    )}
                  </TableRow>
                </TableHeader>
                <TableBody>
                  {(receipt.items ?? []).map((item) => (
                    <TableRow key={item.product_id}>
                      <TableCell className="font-mono text-xs">{item.sku}</TableCell>
                      <TableCell className="font-medium">{item.name}</TableCell>
                      <TableCell className="text-right tabular-nums">{formatNumber(item.qty)}</TableCell>
                      {showCost && (
                        <>
                          <TableCell className="text-right tabular-nums">
                            {item.unit_cost !== undefined ? formatRupiah(item.unit_cost) : "—"}
                          </TableCell>
                          <TableCell className="text-right tabular-nums">
                            {item.line_cost !== undefined ? formatRupiah(item.line_cost) : "—"}
                          </TableCell>
                        </>
                      )}
                    </TableRow>
                  ))}
                </TableBody>
              </Table>
            </div>
            {receipt.total_cost !== undefined && (
              <div className="text-right">
                Total modal <span className="font-semibold tabular-nums">{formatRupiah(receipt.total_cost)}</span>
              </div>
            )}
          </div>
        ) : null}
      </DialogContent>
    </Dialog>
  );
}
