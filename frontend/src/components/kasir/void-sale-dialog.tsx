"use client";

import { useState } from "react";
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
import { api, type Sale } from "@/lib/api";
import { formatRupiah } from "@/lib/format";

interface VoidSaleDialogProps {
  /** Transaksi yang mau dibatalkan; null = dialog tertutup. */
  sale: Sale | null;
  onOpenChange: (open: boolean) => void;
  /** Dipanggil dengan transaksi yang sudah berstatus voided. */
  onVoided: (sale: Sale) => void;
}

/**
 * Kasir mengisi alasan, lalu supervisor/kepala toko mengetik username dan PIN-nya
 * di perangkat kasir (doc.md 5.2).
 */
export function VoidSaleDialog({ sale, onOpenChange, onVoided }: VoidSaleDialogProps) {
  const [reason, setReason] = useState("");
  const [username, setUsername] = useState("");
  const [pin, setPin] = useState("");
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState<string | null>(null);

  // Mulai bersih setiap kali dialog dibuka untuk transaksi lain.
  const [shownId, setShownId] = useState<number | null>(null);
  if ((sale?.id ?? null) !== shownId) {
    setShownId(sale?.id ?? null);
    setReason("");
    setUsername("");
    setPin("");
    setError(null);
  }

  const ready = reason.trim().length >= 3 && username.trim() !== "" && pin !== "";

  async function submit() {
    if (!sale || !ready || busy) return;
    setBusy(true);
    setError(null);
    try {
      const { data } = await api.voidSale(sale.id, {
        reason: reason.trim(),
        supervisor_username: username.trim(),
        supervisor_pin: pin,
      });
      onVoided(data);
    } catch (e) {
      setPin("");
      setError(e instanceof Error ? e.message : "Gagal membatalkan transaksi.");
    } finally {
      setBusy(false);
    }
  }

  return (
    <Dialog open={sale !== null} onOpenChange={(next) => !busy && onOpenChange(next)}>
      <DialogContent className="sm:max-w-md">
        <form
          className="grid gap-4"
          onSubmit={(e) => {
            e.preventDefault();
            void submit();
          }}
        >
          <DialogHeader>
            <DialogTitle>Batalkan transaksi</DialogTitle>
            <DialogDescription>
              {sale && (
                <>
                  {sale.receipt_no} · {formatRupiah(sale.grand_total)}
                </>
              )}
              <br />
              Stok dikembalikan dan uang tunai dikeluarkan dari laci. Butuh persetujuan supervisor.
            </DialogDescription>
          </DialogHeader>

          <div className="grid gap-2">
            <Label htmlFor="void-reason">Alasan</Label>
            <Input
              id="void-reason"
              autoFocus
              autoComplete="off"
              maxLength={255}
              placeholder="Mis. salah scan, pembeli batal"
              value={reason}
              disabled={busy}
              onChange={(e) => setReason(e.target.value)}
            />
          </div>
          <div className="grid grid-cols-2 gap-3">
            <div className="grid gap-2">
              <Label htmlFor="void-username">Username supervisor</Label>
              <Input
                id="void-username"
                autoComplete="off"
                autoCapitalize="none"
                maxLength={50}
                value={username}
                disabled={busy}
                onChange={(e) => setUsername(e.target.value)}
              />
            </div>
            <div className="grid gap-2">
              <Label htmlFor="void-pin">PIN</Label>
              <Input
                id="void-pin"
                type="password"
                inputMode="numeric"
                autoComplete="off"
                maxLength={20}
                value={pin}
                disabled={busy}
                onChange={(e) => setPin(e.target.value)}
              />
            </div>
          </div>

          {error && (
            <p role="alert" className="rounded-md bg-destructive/10 p-3 text-sm text-destructive">
              {error}
            </p>
          )}

          <DialogFooter>
            <Button type="button" variant="outline" disabled={busy} onClick={() => onOpenChange(false)}>
              Kembali
            </Button>
            <Button type="submit" variant="destructive" disabled={!ready || busy}>
              {busy && <Loader2Icon className="animate-spin" />}
              Batalkan transaksi
            </Button>
          </DialogFooter>
        </form>
      </DialogContent>
    </Dialog>
  );
}
