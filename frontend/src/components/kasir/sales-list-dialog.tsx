"use client";

import { useEffect, useState } from "react";
import { Loader2Icon, PrinterIcon } from "lucide-react";
import { Button } from "@/components/ui/button";
import { Dialog, DialogContent, DialogDescription, DialogHeader, DialogTitle } from "@/components/ui/dialog";
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from "@/components/ui/table";
import { api, type Sale } from "@/lib/api";
import { formatRupiah } from "@/lib/format";

interface SalesListDialogProps {
  open: boolean;
  onOpenChange: (open: boolean) => void;
  onReprint: (sale: Sale) => void;
}

function formatTime(iso: string, timeZone: string): string {
  return new Intl.DateTimeFormat("id-ID", { timeZone, hour: "2-digit", minute: "2-digit" }).format(new Date(iso));
}

/** Transaksi shift aktif (terbaru dulu), untuk cetak ulang struk. */
export function SalesListDialog({ open, onOpenChange, onReprint }: SalesListDialogProps) {
  const [sales, setSales] = useState<Sale[] | null>(null);
  const [error, setError] = useState<string | null>(null);
  const [printingId, setPrintingId] = useState<number | null>(null);

  useEffect(() => {
    if (!open) return;
    api
      .sales({ per_page: 50 })
      .then(({ data }) => {
        setSales(data);
        setError(null);
      })
      .catch((e: unknown) => setError(e instanceof Error ? e.message : "Gagal memuat transaksi."));
  }, [open]);

  async function reprint(id: number) {
    setPrintingId(id);
    try {
      const { data } = await api.sale(id);
      onReprint(data);
    } catch (e) {
      setError(e instanceof Error ? e.message : "Gagal memuat transaksi.");
    } finally {
      setPrintingId(null);
    }
  }

  return (
    <Dialog open={open} onOpenChange={onOpenChange}>
      <DialogContent className="sm:max-w-lg">
        <DialogHeader>
          <DialogTitle>Transaksi shift ini</DialogTitle>
          <DialogDescription>50 transaksi terakhir. Pilih untuk mencetak ulang struk.</DialogDescription>
        </DialogHeader>
        {error && <p className="text-sm text-destructive">{error}</p>}
        {sales === null && !error ? (
          <div className="flex justify-center py-6 text-muted-foreground">
            <Loader2Icon className="size-5 animate-spin" />
          </div>
        ) : sales && sales.length === 0 ? (
          <p className="py-6 text-center text-sm text-muted-foreground">Belum ada transaksi di shift ini.</p>
        ) : (
          <div className="max-h-[60vh] overflow-auto">
            <Table>
              <TableHeader>
                <TableRow>
                  <TableHead>No. struk</TableHead>
                  <TableHead>Jam</TableHead>
                  <TableHead className="text-right">Total</TableHead>
                  <TableHead />
                </TableRow>
              </TableHeader>
              <TableBody>
                {sales?.map((sale) => (
                  <TableRow key={sale.id}>
                    <TableCell className="font-mono text-xs">{sale.receipt_no}</TableCell>
                    <TableCell>{formatTime(sale.created_at, sale.outlet.timezone)}</TableCell>
                    <TableCell className="text-right tabular-nums">{formatRupiah(sale.grand_total)}</TableCell>
                    <TableCell className="text-right">
                      <Button
                        size="sm"
                        variant="outline"
                        disabled={printingId !== null}
                        onClick={() => void reprint(sale.id)}
                      >
                        {printingId === sale.id ? <Loader2Icon className="animate-spin" /> : <PrinterIcon />}
                        Cetak ulang
                      </Button>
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
