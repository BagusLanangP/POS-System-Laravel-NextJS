"use client";

import { useState } from "react";
import { Loader2Icon } from "lucide-react";
import { toast } from "sonner";
import { RupiahInput } from "@/components/kasir/rupiah-input";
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
import { api, ApiError, type StockBalance } from "@/lib/api";

const MAX_QTY = 1_000_000;

interface InitialStockDialogProps {
  open: boolean;
  onOpenChange: (open: boolean) => void;
  outletId: number;
  product: StockBalance | null;
  onSaved: () => void;
}

export function InitialStockDialog({ open, onOpenChange, outletId, product, onSaved }: InitialStockDialogProps) {
  const [qty, setQty] = useState("");
  const [cost, setCost] = useState(0);
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState<string | null>(null);

  const [wasOpen, setWasOpen] = useState(open);
  if (open !== wasOpen) {
    setWasOpen(open);
    if (open) {
      setQty("");
      setCost(0);
      setError(null);
    }
  }

  const qtyNumber = qty ? Number.parseInt(qty, 10) : 0;
  const qtyValid = qtyNumber >= 1 && qtyNumber <= MAX_QTY;

  async function submit(event: React.FormEvent) {
    event.preventDefault();
    if (!product || !qtyValid) return;
    setBusy(true);
    setError(null);
    try {
      await api.initializeStock(outletId, [
        { product_id: product.product_id, qty: qtyNumber, ...(cost > 0 ? { unit_cost: cost } : {}) },
      ]);
      toast.success(`Stok awal ${product.name} disimpan.`);
      onOpenChange(false);
      onSaved();
    } catch (e) {
      if (e instanceof ApiError && e.code === "STOCK_ALREADY_INITIALIZED") {
        setError("Produk ini sudah punya riwayat stok. Koreksi lewat Stok opname.");
      } else {
        setError(e instanceof Error ? e.message : "Gagal menyimpan stok awal.");
      }
    } finally {
      setBusy(false);
    }
  }

  return (
    <Dialog open={open} onOpenChange={(next) => !busy && onOpenChange(next)}>
      <DialogContent className="sm:max-w-sm">
        <form onSubmit={submit} className="grid gap-4">
          <DialogHeader>
            <DialogTitle>Isi stok awal</DialogTitle>
            <DialogDescription>{product ? `${product.sku} · ${product.name}` : ""}</DialogDescription>
          </DialogHeader>
          <div className="grid gap-2">
            <Label htmlFor="initial-qty">Jumlah{product ? ` (${product.unit})` : ""}</Label>
            <Input
              id="initial-qty"
              autoFocus
              inputMode="numeric"
              autoComplete="off"
              placeholder="0"
              disabled={busy}
              value={qty}
              onChange={(e) => setQty(e.target.value.replace(/\D/g, "").slice(0, 7))}
            />
            {qty && !qtyValid && (
              <p className="text-sm text-destructive">Jumlah harus 1 sampai 1.000.000.</p>
            )}
          </div>
          <div className="grid gap-2">
            <Label htmlFor="initial-cost">Harga modal per satuan (opsional)</Label>
            <RupiahInput id="initial-cost" value={cost} onChange={setCost} disabled={busy} />
          </div>
          {error && <p className="text-sm text-destructive">{error}</p>}
          <DialogFooter>
            <Button type="button" variant="outline" disabled={busy} onClick={() => onOpenChange(false)}>
              Batal
            </Button>
            <Button type="submit" disabled={busy || !qtyValid}>
              {busy && <Loader2Icon className="animate-spin" />}
              Simpan
            </Button>
          </DialogFooter>
        </form>
      </DialogContent>
    </Dialog>
  );
}
