"use client";

import { useEffect, useState } from "react";
import { Ban, Loader2Icon, PrinterIcon } from "lucide-react";
import { Badge } from "@/components/ui/badge";
import { Button } from "@/components/ui/button";
import { Dialog, DialogContent, DialogDescription, DialogHeader, DialogTitle } from "@/components/ui/dialog";
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from "@/components/ui/table";
import { api, type Sale } from "@/lib/api";
import { formatRupiah } from "@/lib/format";
import { VoidSaleDialog } from "@/components/kasir/void-sale-dialog";

interface SalesListDialogProps {
  open: boolean;
  onOpenChange: (open: boolean) => void;
  onReprint: (sale: Sale) => void;
  /** Transaksi baru saja di-void: cetak struk DIBATALKAN. */
  onVoided: (sale: Sale) => void;
}

function formatTime(iso: string, timeZone: string): string {
  return new Intl.DateTimeFormat("id-ID", { timeZone, hour: "2-digit", minute: "2-digit" }).format(new Date(iso));
}

/** Transaksi shift aktif (terbaru dulu), untuk cetak ulang struk dan void. */
export function SalesListDialog({ open, onOpenChange, onReprint, onVoided }: SalesListDialogProps) {
  const [sales, setSales] = useState<Sale[] | null>(null);
  const [error, setError] = useState<string | null>(null);
  const [printingId, setPrintingId] = useState<number | null>(null);
  const [voidTarget, setVoidTarget] = useState<Sale | null>(null);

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

  function handleVoided(voided: Sale) {
    setSales((current) => current?.map((s) => (s.id === voided.id ? voided : s)) ?? null);
    setVoidTarget(null);
    onVoided(voided);
  }

  return (
    <>
    <Dialog open={open} onOpenChange={onOpenChange}>
      <DialogContent className="sm:max-w-2xl">
        <DialogHeader>
          <DialogTitle>Transaksi shift ini</DialogTitle>
          <DialogDescription>50 transaksi terakhir. Cetak ulang struk atau batalkan transaksi.</DialogDescription>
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
                    <TableCell className="font-mono text-xs">
                      {sale.receipt_no}
                      {sale.status === "voided" && (
                        <Badge variant="destructive" className="ml-2" title={sale.void?.reason}>
                          BATAL
                        </Badge>
                      )}
                    </TableCell>
                    <TableCell>{formatTime(sale.created_at, sale.outlet.timezone)}</TableCell>
                    <TableCell
                      className={
                        sale.status === "voided"
                          ? "text-right tabular-nums text-muted-foreground line-through"
                          : "text-right tabular-nums"
                      }
                    >
                      {formatRupiah(sale.grand_total)}
                    </TableCell>
                    <TableCell className="space-x-2 text-right whitespace-nowrap">
                      {sale.status === "completed" && (
                        <Button
                          size="sm"
                          variant="destructive"
                          disabled={printingId !== null}
                          onClick={() => setVoidTarget(sale)}
                        >
                          <Ban />
                          Batalkan
                        </Button>
                      )}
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
    <VoidSaleDialog sale={voidTarget} onOpenChange={(next) => !next && setVoidTarget(null)} onVoided={handleVoided} />
    </>
  );
}
