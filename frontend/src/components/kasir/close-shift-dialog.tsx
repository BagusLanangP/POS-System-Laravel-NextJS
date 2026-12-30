"use client";

import { useEffect, useState } from "react";
import { Loader2Icon } from "lucide-react";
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
import { Label } from "@/components/ui/label";
import { RupiahInput } from "@/components/kasir/rupiah-input";
import type { CloseResult } from "@/components/kasir/use-shift";
import { api, type CashMovement } from "@/lib/api";
import { formatNumber, formatRupiah } from "@/lib/format";

interface CloseShiftDialogProps {
  open: boolean;
  onOpenChange: (open: boolean) => void;
  onCloseShift: (countedCash: number, note?: string) => Promise<CloseResult>;
  /** Dipanggil setelah kasir menekan OK di layar hasil. */
  onDone: () => void;
  shiftId: number | null;
  /** Buka dialog Kas untuk uang yang belum dicatat; kosong kalau shift tidak bisa mencatat lagi. */
  onRecordCash?: () => void;
}

/** Pengingat sebelum menghitung uang: apa saja yang sudah dicatat di luar penjualan. */
function CashReminder({ shiftId, onRecordCash }: { shiftId: number; onRecordCash?: () => void }) {
  const [movements, setMovements] = useState<CashMovement[] | null>(null);
  const [failed, setFailed] = useState(false);

  useEffect(() => {
    api
      .cashMovements(shiftId)
      .then(({ data }) => setMovements(data.filter((row) => !row.cancelled_at)))
      .catch(() => setFailed(true));
  }, [shiftId]);

  return (
    <div className="grid gap-2 rounded-lg border bg-card p-3 text-sm">
      <p className="font-medium">Ada uang keluar/masuk yang belum dicatat?</p>
      {failed ? (
        <p className="text-destructive">Daftar kas gagal dimuat.</p>
      ) : movements === null ? (
        <p className="text-muted-foreground">Memuat…</p>
      ) : movements.length === 0 ? (
        <p className="text-muted-foreground">Belum ada kas keluar/masuk di shift ini.</p>
      ) : (
        <ul className="grid max-h-32 gap-1 overflow-y-auto">
          {movements.map((row) => (
            <li key={row.id} className="flex justify-between gap-3">
              <span className="min-w-0 truncate text-muted-foreground">
                {row.category.name} · {row.note}
              </span>
              <span className="tabular-nums">
                {row.direction === "out" ? "−" : "+"}
                {formatRupiah(row.amount)}
              </span>
            </li>
          ))}
        </ul>
      )}
      {onRecordCash && (
        <Button type="button" variant="outline" size="sm" onClick={onRecordCash}>
          Catat kas dulu
        </Button>
      )}
    </div>
  );
}

/**
 * Hitung buta: angka yang seharusnya ada di laci baru ditampilkan setelah
 * kasir memasukkan hasil hitungannya.
 */
export function CloseShiftDialog({ open, onOpenChange, onCloseShift, onDone, shiftId, onRecordCash }: CloseShiftDialogProps) {
  const [cash, setCash] = useState(0);
  const [note, setNote] = useState("");
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState<string | null>(null);
  const [result, setResult] = useState<CloseResult | null>(null);

  const [wasOpen, setWasOpen] = useState(open);
  if (open !== wasOpen) {
    setWasOpen(open);
    if (open) {
      setCash(0);
      setNote("");
      setError(null);
      setResult(null);
    }
  }

  async function submit(event: React.FormEvent) {
    event.preventDefault();
    setBusy(true);
    setError(null);
    try {
      setResult(await onCloseShift(cash, note.trim() || undefined));
    } catch (e) {
      setError(e instanceof Error ? e.message : "Gagal menutup shift.");
    } finally {
      setBusy(false);
    }
  }

  function finish() {
    onOpenChange(false);
    onDone();
  }

  return (
    <Dialog
      open={open}
      onOpenChange={(next) => {
        if (!next && result) finish();
        else if (!busy) onOpenChange(next);
      }}
    >
      <DialogContent className="sm:max-w-sm">
        {!result ? (
          <form onSubmit={submit} className="grid gap-4">
            <DialogHeader>
              <DialogTitle>Tutup shift</DialogTitle>
              <DialogDescription>Hitung semua uang di laci, lalu masukkan jumlahnya.</DialogDescription>
            </DialogHeader>
            {open && shiftId !== null && <CashReminder shiftId={shiftId} onRecordCash={onRecordCash} />}
            <div className="grid gap-2">
              <Label htmlFor="counted-cash">Uang di laci</Label>
              <RupiahInput id="counted-cash" autoFocus value={cash} onChange={setCash} disabled={busy} />
            </div>
            <div className="grid gap-2">
              <Label htmlFor="closing-note">Catatan (opsional)</Label>
              <Input id="closing-note" value={note} maxLength={1000} onChange={(e) => setNote(e.target.value)} />
            </div>
            {error && <p className="text-sm text-destructive">{error}</p>}
            <DialogFooter>
              <Button type="button" variant="outline" disabled={busy} onClick={() => onOpenChange(false)}>
                Kembali
              </Button>
              <Button type="submit" disabled={busy}>
                {busy && <Loader2Icon className="animate-spin" />}
                Tutup shift
              </Button>
            </DialogFooter>
          </form>
        ) : (
          <div className="grid gap-4">
            <DialogHeader>
              <DialogTitle>Shift ditutup</DialogTitle>
              <DialogDescription>Serahkan uang laci sesuai prosedur toko.</DialogDescription>
            </DialogHeader>
            <dl className="grid gap-2 rounded-lg bg-muted p-4 text-sm">
              <div className="flex justify-between">
                <dt className="text-muted-foreground">Seharusnya</dt>
                <dd className="tabular-nums">{formatRupiah(result.expected_cash)}</dd>
              </div>
              <div className="flex justify-between">
                <dt className="text-muted-foreground">Dihitung</dt>
                <dd className="tabular-nums">{formatRupiah(result.counted_cash)}</dd>
              </div>
              <div className="flex justify-between font-semibold">
                <dt>Selisih</dt>
                <dd className={result.difference < 0 ? "text-destructive tabular-nums" : "tabular-nums"}>
                  {formatRupiah(result.difference)}
                </dd>
              </div>
            </dl>
            {result.otherCash && (
              <dl className="grid gap-2 rounded-lg border bg-card p-4 text-sm">
                <div className="flex justify-between">
                  <dt className="text-muted-foreground">Kas keluar di luar penjualan</dt>
                  <dd className="tabular-nums">{formatRupiah(result.otherCash.out)}</dd>
                </div>
                <div className="flex justify-between">
                  <dt className="text-muted-foreground">Kas masuk di luar penjualan</dt>
                  <dd className="tabular-nums">{formatRupiah(result.otherCash.in)}</dd>
                </div>
              </dl>
            )}
            {result.removals && (
              <dl className="grid gap-2 rounded-lg border bg-card p-4 text-sm">
                <div className="flex justify-between">
                  <dt className="text-muted-foreground">Barang dihapus dari keranjang</dt>
                  <dd className="tabular-nums">{formatNumber(result.removals.removal_count)}×</dd>
                </div>
                <div className="flex justify-between">
                  <dt className="text-muted-foreground">Transaksi dibatalkan</dt>
                  <dd className="tabular-nums">{formatNumber(result.removals.cancel_count)}×</dd>
                </div>
                <div className="flex justify-between">
                  <dt className="text-muted-foreground">Nilai dihapus</dt>
                  <dd className="tabular-nums">{formatRupiah(result.removals.removal_total)}</dd>
                </div>
              </dl>
            )}
            <Button autoFocus onClick={finish}>
              OK
            </Button>
          </div>
        )}
      </DialogContent>
    </Dialog>
  );
}
