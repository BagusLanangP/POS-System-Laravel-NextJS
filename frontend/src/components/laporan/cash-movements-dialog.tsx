"use client";

import { useEffect, useState } from "react";
import { Loader2Icon } from "lucide-react";
import { Badge } from "@/components/ui/badge";
import { Dialog, DialogContent, DialogDescription, DialogHeader, DialogTitle } from "@/components/ui/dialog";
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from "@/components/ui/table";
import { api, type CashMovement } from "@/lib/api";
import { formatRupiah } from "@/lib/format";

function formatTime(iso: string): string {
  return new Intl.DateTimeFormat("id-ID", { hour: "2-digit", minute: "2-digit" }).format(new Date(iso));
}

interface CashMovementsDialogProps {
  outletId: number;
  /** Kosong = hari ini menurut gerai. */
  date: string | undefined;
  cashier: { id: number; name: string } | null;
  onOpenChange: (open: boolean) => void;
}

interface LoadState {
  key: string;
  items: CashMovement[] | null;
  error: string | null;
}

/** Rincian kas masuk/keluar satu kasir, termasuk yang dibatalkan. */
export function CashMovementsDialog({ outletId, date, cashier, onOpenChange }: CashMovementsDialogProps) {
  const [state, setState] = useState<LoadState>({ key: "", items: null, error: null });
  const key = JSON.stringify([outletId, date, cashier?.id]);
  const loading = state.key !== key;

  useEffect(() => {
    if (!cashier) return;
    let cancelled = false;
    api
      .cashMovementsReport(outletId, date, cashier.id)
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
          <DialogTitle>Kas masuk / keluar · {cashier?.name}</DialogTitle>
          <DialogDescription>Uang yang keluar atau masuk laci di luar penjualan.</DialogDescription>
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
                  <TableHead>Kategori</TableHead>
                  <TableHead>Keterangan</TableHead>
                  <TableHead className="text-right">Keluar</TableHead>
                  <TableHead className="text-right">Masuk</TableHead>
                </TableRow>
              </TableHeader>
              <TableBody>
                {state.items?.map((row) => (
                  <TableRow key={row.id} className={row.cancelled_at ? "text-muted-foreground" : undefined}>
                    <TableCell className="tabular-nums">{formatTime(row.created_at)}</TableCell>
                    <TableCell className="font-medium">{row.category.name}</TableCell>
                    <TableCell className="whitespace-normal">
                      {row.note}
                      {row.cancelled_at && (
                        <p className="mt-1 text-xs">
                          <Badge variant="secondary">Batal</Badge> {row.cancel_reason}
                        </p>
                      )}
                    </TableCell>
                    <TableCell className={`text-right tabular-nums ${row.cancelled_at ? "line-through" : ""}`}>
                      {row.direction === "out" ? formatRupiah(row.amount) : ""}
                    </TableCell>
                    <TableCell className={`text-right tabular-nums ${row.cancelled_at ? "line-through" : ""}`}>
                      {row.direction === "in" ? formatRupiah(row.amount) : ""}
                    </TableCell>
                  </TableRow>
                ))}
              </TableBody>
            </Table>
          </div>
        )}
      </DialogContent>
    </Dialog>
  );
}
