"use client";

import { useEffect, useRef, useState } from "react";
import { CircleCheckIcon, Loader2Icon, PrinterIcon } from "lucide-react";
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
import { RupiahInput } from "@/components/kasir/rupiah-input";
import { isDefinitiveRejection } from "@/components/kasir/pending-checkout";
import type { PaymentMethod, Sale, SalePayment } from "@/lib/api";
import { formatNumber, formatRupiah } from "@/lib/format";
import { cn } from "@/lib/utils";

interface PaymentDialogProps {
  open: boolean;
  onOpenChange: (open: boolean) => void;
  /** Total di layar; angka resmi datang dari server setelah tersimpan. */
  total: number;
  itemCount: number;
  /**
   * Pembayaran checkout tertunda (percobaan sebelumnya belum terkonfirmasi).
   * Selama ada, isian pembayaran dikunci dan hanya bisa dikirim ulang apa adanya.
   */
  lockedPayment: SalePayment | null;
  /** Kirim transaksi ke server. Gagal jaringan: lempar ApiError status 0. */
  onSubmit: (payments: SalePayment[]) => Promise<Sale>;
  /** Transaksi tersimpan (dipanggil sekali, sebelum layar kembalian). */
  onPaid: (sale: Sale) => void;
  /** Cetak ulang struk transaksi yang baru selesai. */
  onReprint: (sale: Sale) => void;
  /** Dipanggil setelah kasir menutup layar kembalian. */
  onFinished: () => void;
}

const METHODS: { value: PaymentMethod; label: string }[] = [
  { value: "cash", label: "Tunai" },
  { value: "qris", label: "QRIS" },
  { value: "edc", label: "EDC" },
];

/** Nominal cepat: uang pas, lalu pembulatan ke pecahan uang yang umum. */
function quickAmounts(total: number): number[] {
  const steps = [1000, 5000, 10000, 20000, 50000, 100000];
  const amounts = new Set<number>([total]);
  for (const step of steps) amounts.add(Math.ceil(total / step) * step);
  return [...amounts].filter((a) => a >= total && a > 0).sort((a, b) => a - b).slice(0, 5);
}

export function PaymentDialog({
  open,
  onOpenChange,
  total,
  itemCount,
  lockedPayment,
  onSubmit,
  onPaid,
  onReprint,
  onFinished,
}: PaymentDialogProps) {
  const [method, setMethod] = useState<PaymentMethod>("cash");
  const [cash, setCash] = useState(0);
  const [reference, setReference] = useState("");
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState<{ message: string; retry: boolean } | null>(null);
  const [sale, setSale] = useState<Sale | null>(null);

  // Mulai bersih setiap kali dialog dibuka.
  const [wasOpen, setWasOpen] = useState(open);
  if (open !== wasOpen) {
    setWasOpen(open);
    if (open) {
      setMethod(lockedPayment?.method ?? "cash");
      setCash(lockedPayment?.method === "cash" ? lockedPayment.amount : 0);
      setReference(lockedPayment?.reference_no ?? "");
      setError(lockedPayment ? { message: "Percobaan sebelumnya belum terkonfirmasi. Kirim ulang dengan pembayaran yang sama.", retry: true } : null);
      setSale(null);
    }
  }

  const locked = lockedPayment !== null;
  const submitRef = useRef<HTMLButtonElement>(null);

  // Isian terkunci tidak bisa difokus, jadi fokus pindah ke "Coba lagi" supaya Enter tetap jalan.
  useEffect(() => {
    if (open && locked && !busy && !sale) submitRef.current?.focus();
  }, [open, locked, busy, sale]);
  const isCash = method === "cash";
  const amount = isCash ? cash : total;
  const change = cash - total;
  const ready = total > 0 && (isCash ? cash >= total : reference.trim() !== "");

  async function submit() {
    if (!ready || busy) return;
    setBusy(true);
    setError(null);
    try {
      const saved = await onSubmit([
        { method, amount, reference_no: isCash ? null : reference.trim() },
      ]);
      setSale(saved);
      onPaid(saved);
    } catch (e) {
      if (isDefinitiveRejection(e)) {
        setError({ message: e.message, retry: false });
      } else {
        setError({ message: "Tidak bisa terhubung ke server. Coba lagi.", retry: true });
      }
    } finally {
      setBusy(false);
    }
  }

  function finish() {
    onOpenChange(false);
    onFinished();
  }

  return (
    <Dialog
      open={open}
      onOpenChange={(next) => {
        if (busy) return;
        // Setelah tersimpan, menutup dialog berarti transaksi selesai.
        if (!next && sale) finish();
        else onOpenChange(next);
      }}
    >
      <DialogContent className="sm:max-w-md">
        {!sale ? (
          <form
            onSubmit={(e) => {
              e.preventDefault();
              void submit();
            }}
            className="grid gap-4"
          >
            <DialogHeader>
              <DialogTitle>Pembayaran</DialogTitle>
              <DialogDescription>{formatNumber(itemCount)} barang</DialogDescription>
            </DialogHeader>

            <div className="rounded-lg bg-muted p-4 text-center">
              <div className="text-sm text-muted-foreground">Total bayar</div>
              <div className="text-3xl font-bold tabular-nums">{formatRupiah(total)}</div>
            </div>

            <div className="grid grid-cols-3 gap-2" role="radiogroup" aria-label="Metode bayar">
              {METHODS.map((m) => (
                <Button
                  key={m.value}
                  type="button"
                  role="radio"
                  aria-checked={method === m.value}
                  variant={method === m.value ? "default" : "outline"}
                  disabled={busy || locked}
                  onClick={() => {
                    setMethod(m.value);
                    setError(null);
                  }}
                >
                  {m.label}
                </Button>
              ))}
            </div>

            {isCash ? (
              <>
                <div className="grid gap-2">
                  <Label htmlFor="cash">Uang diterima</Label>
                  <RupiahInput id="cash" autoFocus value={cash} onChange={setCash} disabled={busy || locked} />
                  <div className="flex flex-wrap gap-2">
                    {quickAmounts(total).map((value, index) => (
                      <Button
                        key={value}
                        type="button"
                        variant="outline"
                        size="sm"
                        disabled={busy || locked}
                        onClick={() => setCash(value)}
                      >
                        {index === 0 ? "Uang pas" : formatRupiah(value)}
                      </Button>
                    ))}
                  </div>
                </div>

                <div className="flex items-center justify-between rounded-lg border bg-card p-3">
                  <span className="text-sm text-muted-foreground">Kembalian</span>
                  <span
                    className={cn(
                      cash >= total && total > 0
                        ? "text-xl font-semibold tabular-nums text-emerald-600 dark:text-emerald-400"
                        : "text-sm text-muted-foreground",
                    )}
                  >
                    {cash === 0 ? "—" : cash >= total ? formatRupiah(change) : `Kurang ${formatRupiah(-change)}`}
                  </span>
                </div>
              </>
            ) : (
              <div className="grid gap-2">
                <Label htmlFor="reference">No. referensi {method === "qris" ? "QRIS" : "EDC"}</Label>
                <Input
                  id="reference"
                  autoFocus
                  autoComplete="off"
                  maxLength={100}
                  className="h-12 text-base"
                  placeholder={method === "qris" ? "Dari aplikasi QRIS" : "Dari slip EDC"}
                  value={reference}
                  disabled={busy || locked}
                  onChange={(e) => setReference(e.target.value)}
                />
                <p className="text-xs text-muted-foreground">Jumlah dibayar sama dengan total, tanpa kembalian.</p>
              </div>
            )}

            {error && (
              <p role="alert" className="rounded-md bg-destructive/10 p-3 text-sm text-destructive">
                {error.message}
              </p>
            )}

            <DialogFooter>
              <Button type="button" variant="outline" disabled={busy} onClick={() => onOpenChange(false)}>
                Kembali
              </Button>
              <Button ref={submitRef} type="submit" disabled={!ready || busy}>
                {busy && <Loader2Icon className="animate-spin" />}
                {error?.retry ? "Coba lagi" : "Selesaikan"} <Kbd className="ml-1">Enter</Kbd>
              </Button>
            </DialogFooter>
          </form>
        ) : (
          <div className="grid gap-4">
            <DialogHeader className="items-center text-center">
              <CircleCheckIcon className="mx-auto size-12 text-emerald-600 dark:text-emerald-400" />
              <DialogTitle className="text-center">Pembayaran selesai</DialogTitle>
              <DialogDescription className="text-center">No. struk {sale.receipt_no}</DialogDescription>
            </DialogHeader>
            <div className="rounded-lg bg-muted p-4 text-center">
              <div className="text-sm text-muted-foreground">Kembalian</div>
              <div className="text-4xl font-bold tabular-nums">{formatRupiah(sale.change_amount)}</div>
              <div className="mt-1 text-xs text-muted-foreground">
                Diterima {formatRupiah(sale.paid_total)} · Total {formatRupiah(sale.grand_total)}
              </div>
            </div>
            <div className="grid grid-cols-[auto_1fr] gap-2">
              <Button variant="outline" size="lg" className="h-10" onClick={() => onReprint(sale)}>
                <PrinterIcon />
                Cetak ulang
              </Button>
              <Button autoFocus onClick={finish} size="lg" className="h-10">
                Transaksi baru <Kbd className="ml-1">Enter</Kbd>
              </Button>
            </div>
          </div>
        )}
      </DialogContent>
    </Dialog>
  );
}
