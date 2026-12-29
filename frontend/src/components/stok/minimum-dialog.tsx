"use client";

import { useState } from "react";
import { Loader2Icon } from "lucide-react";
import { toast } from "sonner";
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
import { api, type StockBalance } from "@/lib/api";

const MAX_QTY = 1_000_000;

interface MinimumDialogProps {
  open: boolean;
  onOpenChange: (open: boolean) => void;
  outletId: number;
  product: StockBalance | null;
  onSaved: () => void;
}

/** Batas stok khusus satu barang; kosong = kembali ke hitungan otomatis. */
export function MinimumDialog({ open, onOpenChange, outletId, product, onSaved }: MinimumDialogProps) {
  const [value, setValue] = useState("");
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState<string | null>(null);

  const [wasOpen, setWasOpen] = useState(open);
  if (open !== wasOpen) {
    setWasOpen(open);
    if (open) {
      setValue(product?.min_qty ? String(product.min_qty) : "");
      setError(null);
    }
  }

  const qty = value === "" ? null : Number.parseInt(value, 10);
  const valid = qty === null || (qty >= 1 && qty <= MAX_QTY);

  async function submit(event: React.FormEvent) {
    event.preventDefault();
    if (!product || !valid) return;
    setBusy(true);
    setError(null);
    try {
      if (qty === null) await api.removeStockMinimum(outletId, product.product_id);
      else await api.setStockMinimum(outletId, product.product_id, qty);
      toast.success(qty === null ? `${product.name} kembali ke hitungan otomatis.` : `Batas ${product.name} disimpan.`);
      onOpenChange(false);
      onSaved();
    } catch (e) {
      setError(e instanceof Error ? e.message : "Gagal menyimpan batas stok.");
    } finally {
      setBusy(false);
    }
  }

  return (
    <Dialog open={open} onOpenChange={(next) => !busy && onOpenChange(next)}>
      <DialogContent className="sm:max-w-sm">
        <form onSubmit={submit} className="grid gap-4">
          <DialogHeader>
            <DialogTitle>Batas stok</DialogTitle>
            <DialogDescription>{product ? `${product.sku} · ${product.name}` : ""}</DialogDescription>
          </DialogHeader>
          <div className="grid gap-2">
            <Label htmlFor="stock-minimum">Kritis bila stok kurang dari{product ? ` (${product.unit})` : ""}</Label>
            <Input
              id="stock-minimum"
              autoFocus
              inputMode="numeric"
              autoComplete="off"
              placeholder="Otomatis dari penjualan"
              disabled={busy}
              value={value}
              onChange={(e) => setValue(e.target.value.replace(/\D/g, "").slice(0, 7))}
            />
            <p className="text-sm text-muted-foreground">
              Batas ini menggantikan hitungan otomatis. Kosongkan untuk kembali otomatis.
            </p>
            {!valid && <p className="text-sm text-destructive">Batas harus 1 sampai 1.000.000.</p>}
          </div>
          {error && <p className="text-sm text-destructive">{error}</p>}
          <DialogFooter>
            <Button type="button" variant="outline" disabled={busy} onClick={() => onOpenChange(false)}>
              Batal
            </Button>
            <Button type="submit" disabled={busy || !valid}>
              {busy && <Loader2Icon className="animate-spin" />}
              Simpan
            </Button>
          </DialogFooter>
        </form>
      </DialogContent>
    </Dialog>
  );
}
