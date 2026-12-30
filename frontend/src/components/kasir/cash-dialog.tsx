"use client";

import { useEffect, useState } from "react";
import { Loader2Icon } from "lucide-react";
import { toast } from "sonner";
import { RupiahInput } from "@/components/kasir/rupiah-input";
import { Badge } from "@/components/ui/badge";
import { Button } from "@/components/ui/button";
import { Dialog, DialogContent, DialogDescription, DialogHeader, DialogTitle } from "@/components/ui/dialog";
import { Input } from "@/components/ui/input";
import { Label } from "@/components/ui/label";
import { NativeSelect } from "@/components/ui/native-select";
import { api, type CashCategory, type CashDirection, type CashMovement } from "@/lib/api";
import { formatRupiah } from "@/lib/format";

interface CashDialogProps {
  open: boolean;
  onOpenChange: (open: boolean) => void;
  shiftId: number | null;
}

/** Catat uang keluar/masuk laci di luar penjualan, saat uangnya berpindah. */
export function CashDialog({ open, onOpenChange, shiftId }: CashDialogProps) {
  return (
    <Dialog open={open} onOpenChange={onOpenChange}>
      <DialogContent className="max-h-[90vh] overflow-y-auto sm:max-w-md">
        <DialogHeader>
          <DialogTitle>Kas masuk / keluar</DialogTitle>
          <DialogDescription>Catat saat uang diambil dari atau dimasukkan ke laci.</DialogDescription>
        </DialogHeader>
        {/* Isi dipasang ulang setiap dialog dibuka, jadi form selalu bersih. */}
        {open && shiftId !== null && <CashForm shiftId={shiftId} />}
      </DialogContent>
    </Dialog>
  );
}

function errorMessage(error: unknown, fallback: string): string {
  return error instanceof Error ? error.message : fallback;
}

function CashForm({ shiftId }: { shiftId: number }) {
  const [categories, setCategories] = useState<CashCategory[]>([]);
  const [movements, setMovements] = useState<CashMovement[]>([]);
  const [direction, setDirection] = useState<CashDirection>("out");
  const [categoryId, setCategoryId] = useState<number | null>(null);
  const [amount, setAmount] = useState(0);
  const [note, setNote] = useState("");
  // Dipakai ulang kalau pengiriman gagal, supaya tidak tercatat dua kali.
  const [clientUuid, setClientUuid] = useState(() => crypto.randomUUID());
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState<string | null>(null);
  const [cancelling, setCancelling] = useState<number | null>(null);
  const [reason, setReason] = useState("");

  const options = categories.filter((c) => c.is_active && c.direction === direction);
  const selected = options.find((c) => c.id === categoryId) ?? options[0];
  const canSave = selected !== undefined && amount > 0 && note.trim() !== "" && !busy;

  useEffect(() => {
    let cancelled = false;
    Promise.all([api.cashCategories(), api.cashMovements(shiftId)])
      .then(([cats, list]) => {
        if (cancelled) return;
        setCategories(cats.data);
        setMovements(list.data);
      })
      .catch((e: unknown) => {
        if (!cancelled) setError(errorMessage(e, "Gagal memuat data kas."));
      });
    return () => {
      cancelled = true;
    };
  }, [shiftId]);

  async function reload() {
    const { data } = await api.cashMovements(shiftId);
    setMovements(data);
  }

  async function save(event: React.FormEvent) {
    event.preventDefault();
    if (!canSave || !selected) return;
    setBusy(true);
    setError(null);
    try {
      await api.recordCashMovement(shiftId, {
        client_uuid: clientUuid,
        category_id: selected.id,
        amount,
        note: note.trim(),
      });
      toast.success(`${selected.direction === "out" ? "Kas keluar" : "Kas masuk"} ${formatRupiah(amount)} dicatat.`);
      setAmount(0);
      setNote("");
      setClientUuid(crypto.randomUUID());
      await reload();
    } catch (e) {
      setError(errorMessage(e, "Gagal mencatat kas."));
      await reload().catch(() => undefined);
    } finally {
      setBusy(false);
    }
  }

  async function cancel(id: number) {
    setBusy(true);
    setError(null);
    try {
      await api.cancelCashMovement(id, reason.trim());
      setCancelling(null);
      setReason("");
      await reload();
    } catch (e) {
      setError(errorMessage(e, "Gagal membatalkan catatan."));
      await reload().catch(() => undefined);
    } finally {
      setBusy(false);
    }
  }

  return (
    <div className="grid gap-4">
      <form onSubmit={save} className="grid gap-3">
        <div className="grid grid-cols-2 gap-2" role="radiogroup" aria-label="Jenis kas">
          {(["out", "in"] as const).map((value) => (
            <Button
              key={value}
              type="button"
              role="radio"
              aria-checked={direction === value}
              variant={direction === value ? "default" : "outline"}
              onClick={() => {
                setDirection(value);
                setCategoryId(null);
              }}
            >
              {value === "out" ? "Uang keluar" : "Uang masuk"}
            </Button>
          ))}
        </div>
        <div className="grid gap-2">
          <Label htmlFor="cash-category">Kategori</Label>
          <NativeSelect
            id="cash-category"
            value={selected?.id ?? ""}
            disabled={busy}
            onChange={(e) => setCategoryId(Number(e.target.value))}
          >
            {options.map((c) => (
              <option key={c.id} value={c.id}>
                {c.name}
              </option>
            ))}
          </NativeSelect>
        </div>
        <div className="grid gap-2">
          <Label htmlFor="cash-amount">Nominal</Label>
          <RupiahInput id="cash-amount" autoFocus value={amount} onChange={setAmount} disabled={busy} />
        </div>
        <div className="grid gap-2">
          <Label htmlFor="cash-note">Keterangan</Label>
          <Input
            id="cash-note"
            value={note}
            maxLength={255}
            placeholder="Contoh: galon 2 buah"
            disabled={busy}
            onChange={(e) => setNote(e.target.value)}
          />
        </div>
        {error && <p className="text-sm text-destructive">{error}</p>}
        <Button type="submit" disabled={!canSave}>
          {busy && <Loader2Icon className="animate-spin" />}
          Simpan
        </Button>
      </form>

      {movements.length > 0 && (
        <div className="grid gap-2 border-t pt-3">
          <p className="text-sm font-medium">Sudah dicatat di shift ini</p>
          <ul className="grid max-h-56 gap-2 overflow-y-auto">
            {movements.map((row) => (
              <li key={row.id} className="grid gap-2 rounded-lg border bg-card p-2 text-sm">
                <div className="flex items-start gap-2">
                  <div className={row.cancelled_at ? "min-w-0 flex-1 text-muted-foreground line-through" : "min-w-0 flex-1"}>
                    <p className="font-medium">{row.category.name}</p>
                    <p className="text-xs break-words text-muted-foreground">{row.note}</p>
                  </div>
                  <span className={row.cancelled_at ? "text-muted-foreground line-through tabular-nums" : "tabular-nums"}>
                    {row.direction === "out" ? "−" : "+"}
                    {formatRupiah(row.amount)}
                  </span>
                  {row.cancelled_at ? (
                    <Badge variant="secondary">Batal</Badge>
                  ) : (
                    <Button
                      type="button"
                      size="sm"
                      variant="outline"
                      disabled={busy}
                      onClick={() => {
                        setCancelling(cancelling === row.id ? null : row.id);
                        setReason("");
                      }}
                    >
                      Batalkan
                    </Button>
                  )}
                </div>
                {cancelling === row.id && !row.cancelled_at && (
                  <form
                    className="flex gap-2"
                    onSubmit={(e) => {
                      e.preventDefault();
                      if (reason.trim()) void cancel(row.id);
                    }}
                  >
                    <Input
                      autoFocus
                      aria-label="Alasan batal"
                      placeholder="Alasan batal"
                      maxLength={255}
                      value={reason}
                      onChange={(e) => setReason(e.target.value)}
                    />
                    <Button type="submit" size="sm" variant="destructive" disabled={busy || !reason.trim()}>
                      Ya, batalkan
                    </Button>
                  </form>
                )}
              </li>
            ))}
          </ul>
        </div>
      )}
    </div>
  );
}
