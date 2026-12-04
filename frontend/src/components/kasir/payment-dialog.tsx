"use client";

import { useState } from "react";
import { CircleCheckIcon, TriangleAlertIcon } from "lucide-react";
import { Button } from "@/components/ui/button";
import {
  Dialog,
  DialogContent,
  DialogDescription,
  DialogFooter,
  DialogHeader,
  DialogTitle,
} from "@/components/ui/dialog";
import { Input } from "@/components/ui/input";
import { Kbd } from "@/components/ui/kbd";
import { Label } from "@/components/ui/label";
import { formatNumber, formatRupiah } from "@/lib/format";

interface PaymentDialogProps {
  open: boolean;
  onOpenChange: (open: boolean) => void;
  total: number;
  itemCount: number;
  /** Dipanggil setelah kasir menutup layar kembalian */
  onFinished: () => void;
}

/** Nominal cepat: uang pas, lalu pembulatan ke pecahan uang yang umum. */
function quickAmounts(total: number): number[] {
  const steps = [1000, 5000, 10000, 20000, 50000, 100000];
  const amounts = new Set<number>([total]);
  for (const step of steps) amounts.add(Math.ceil(total / step) * step);
  return [...amounts].filter((a) => a >= total && a > 0).sort((a, b) => a - b).slice(0, 5);
}

export function PaymentDialog({ open, onOpenChange, total, itemCount, onFinished }: PaymentDialogProps) {
  const [cash, setCash] = useState(0);
  const [done, setDone] = useState(false);

  // Mulai bersih setiap kali dialog dibuka.
  const [wasOpen, setWasOpen] = useState(open);
  if (open !== wasOpen) {
    setWasOpen(open);
    if (open) {
      setCash(0);
      setDone(false);
    }
  }

  const change = cash - total;
  const enough = cash >= total && total > 0;

  function confirm() {
    if (enough) setDone(true);
  }

  function finish() {
    onOpenChange(false);
    onFinished();
  }

  return (
    <Dialog
      open={open}
      onOpenChange={(next) => {
        // Setelah dibayar, menutup dialog berarti transaksi selesai.
        if (!next && done) finish();
        else onOpenChange(next);
      }}
    >
      <DialogContent className="sm:max-w-md">
        {!done ? (
          <form
            onSubmit={(e) => {
              e.preventDefault();
              confirm();
            }}
            className="grid gap-4"
          >
            <DialogHeader>
              <DialogTitle>Pembayaran tunai</DialogTitle>
              <DialogDescription>{formatNumber(itemCount)} barang</DialogDescription>
            </DialogHeader>

            <div className="rounded-lg bg-muted p-4 text-center">
              <div className="text-sm text-muted-foreground">Total bayar</div>
              <div className="text-3xl font-bold tabular-nums">{formatRupiah(total)}</div>
            </div>

            <div className="grid gap-2">
              <Label htmlFor="cash">Uang diterima</Label>
              <div className="relative">
                <span className="pointer-events-none absolute top-1/2 left-3 -translate-y-1/2 text-muted-foreground">
                  Rp
                </span>
                <Input
                  id="cash"
                  autoFocus
                  inputMode="numeric"
                  autoComplete="off"
                  className="h-12 pl-10 text-right text-xl font-semibold tabular-nums"
                  value={cash ? formatNumber(cash) : ""}
                  placeholder="0"
                  onChange={(e) => {
                    const digits = e.target.value.replace(/\D/g, "").slice(0, 12);
                    setCash(digits ? Number.parseInt(digits, 10) : 0);
                  }}
                />
              </div>
              <div className="flex flex-wrap gap-2">
                {quickAmounts(total).map((amount, index) => (
                  <Button key={amount} type="button" variant="outline" size="sm" onClick={() => setCash(amount)}>
                    {index === 0 ? "Uang pas" : formatRupiah(amount)}
                  </Button>
                ))}
              </div>
            </div>

            <div className="flex items-center justify-between rounded-lg border p-3">
              <span className="text-sm text-muted-foreground">Kembalian</span>
              <span
                className={
                  enough
                    ? "text-xl font-semibold tabular-nums text-emerald-600 dark:text-emerald-400"
                    : "text-sm text-muted-foreground"
                }
              >
                {cash === 0 ? "—" : enough ? formatRupiah(change) : `Kurang ${formatRupiah(-change)}`}
              </span>
            </div>

            <DialogFooter>
              <Button type="button" variant="outline" onClick={() => onOpenChange(false)}>
                Kembali
              </Button>
              <Button type="submit" disabled={!enough}>
                Selesaikan <Kbd className="ml-1">Enter</Kbd>
              </Button>
            </DialogFooter>
          </form>
        ) : (
          <div className="grid gap-4">
            <DialogHeader className="items-center text-center">
              <CircleCheckIcon className="mx-auto size-12 text-emerald-600 dark:text-emerald-400" />
              <DialogTitle className="text-center">Pembayaran selesai</DialogTitle>
              <DialogDescription className="text-center">Berikan kembalian ke pembeli.</DialogDescription>
            </DialogHeader>
            <div className="rounded-lg bg-muted p-4 text-center">
              <div className="text-sm text-muted-foreground">Kembalian</div>
              <div className="text-4xl font-bold tabular-nums">{formatRupiah(change)}</div>
              <div className="mt-1 text-xs text-muted-foreground">
                Diterima {formatRupiah(cash)} · Total {formatRupiah(total)}
              </div>
            </div>
            <p className="flex items-start gap-2 rounded-md bg-amber-500/10 p-3 text-xs text-amber-700 dark:text-amber-300">
              <TriangleAlertIcon className="mt-0.5 size-4 shrink-0" />
              Mode demo: transaksi belum disimpan ke server. Penyimpanan dan cetak struk dibuat di Fase 6.
            </p>
            <Button autoFocus onClick={finish} size="lg" className="h-10">
              Transaksi baru <Kbd className="ml-1">Enter</Kbd>
            </Button>
          </div>
        )}
      </DialogContent>
    </Dialog>
  );
}
