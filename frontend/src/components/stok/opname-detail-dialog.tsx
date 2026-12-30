"use client";

import { useEffect, useState } from "react";
import { Loader2Icon } from "lucide-react";
import { OpnameStatus, signed } from "@/components/stok/opname-status";
import { Button } from "@/components/ui/button";
import { Dialog, DialogContent, DialogDescription, DialogHeader, DialogTitle } from "@/components/ui/dialog";
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from "@/components/ui/table";
import { api, type StockOpname } from "@/lib/api";
import { formatNumber, formatRupiah } from "@/lib/format";

interface OpnameDetailDialogProps {
  open: boolean;
  onOpenChange: (open: boolean) => void;
  outletId: number;
  opnameId: number | null;
}

interface DetailState {
  key: string;
  opname: StockOpname | null;
  error: string | null;
}

export function OpnameDetailDialog({ open, onOpenChange, outletId, opnameId }: OpnameDetailDialogProps) {
  const [reloadToken, setReloadToken] = useState(0);
  const [state, setState] = useState<DetailState>({ key: "", opname: null, error: null });

  const key = JSON.stringify([open, outletId, opnameId, reloadToken]);
  const loading = open && opnameId !== null && state.key !== key;

  useEffect(() => {
    if (!open || opnameId === null) return;
    let cancelled = false;
    api
      .stockOpname(outletId, opnameId)
      .then(({ data }) => {
        if (!cancelled) setState({ key, opname: data, error: null });
      })
      .catch((e: Error) => {
        if (!cancelled) setState({ key, opname: null, error: e.message });
      });
    return () => {
      cancelled = true;
    };
  }, [key, open, outletId, opnameId]);

  const current = state.key === key ? state : null;
  const opname = current?.opname ?? null;
  const showCost = opname?.items?.some((i) => i.value_difference !== undefined) ?? false;

  return (
    <Dialog open={open} onOpenChange={onOpenChange}>
      <DialogContent className="sm:max-w-3xl">
        <DialogHeader>
          <DialogTitle>Detail stok opname</DialogTitle>
          <DialogDescription>
            {opname
              ? `${new Date(opname.created_at).toLocaleString("id-ID", { dateStyle: "medium", timeStyle: "short" })} · ${opname.created_by.name}`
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
        ) : opname ? (
          <div className="grid gap-3 text-sm">
            <dl className="grid grid-cols-[auto_1fr] gap-x-4 gap-y-1">
              <dt className="text-muted-foreground">Alasan</dt>
              <dd>{opname.reason}</dd>
            </dl>
            <div className="max-h-80 overflow-auto rounded-lg border bg-card">
              <Table>
                <TableHeader>
                  <TableRow>
                    <TableHead>SKU</TableHead>
                    <TableHead>Nama</TableHead>
                    <TableHead className="text-right">Stok sistem</TableHead>
                    <TableHead className="text-right">Hasil hitung</TableHead>
                    <TableHead className="text-right">Selisih</TableHead>
                    <TableHead>Status</TableHead>
                    {showCost && <TableHead className="text-right">Nilai selisih</TableHead>}
                  </TableRow>
                </TableHeader>
                <TableBody>
                  {(opname.items ?? []).map((item) => (
                    <TableRow key={item.product_id}>
                      <TableCell className="font-mono text-xs">{item.sku}</TableCell>
                      <TableCell className="font-medium">{item.name}</TableCell>
                      <TableCell className="text-right tabular-nums">{formatNumber(item.system_qty)}</TableCell>
                      <TableCell className="text-right tabular-nums">{formatNumber(item.counted_qty)}</TableCell>
                      <TableCell className="text-right tabular-nums">{signed(item.difference)}</TableCell>
                      <TableCell>
                        <OpnameStatus status={item.status} />
                      </TableCell>
                      {showCost && (
                        <TableCell className="text-right tabular-nums">
                          {item.value_difference !== undefined ? formatRupiah(item.value_difference) : "—"}
                        </TableCell>
                      )}
                    </TableRow>
                  ))}
                </TableBody>
              </Table>
            </div>
            {opname.total_value_difference !== undefined && (
              <div className="text-right">
                Total nilai selisih{" "}
                <span className="font-semibold tabular-nums">{formatRupiah(opname.total_value_difference)}</span>
              </div>
            )}
          </div>
        ) : null}
      </DialogContent>
    </Dialog>
  );
}
