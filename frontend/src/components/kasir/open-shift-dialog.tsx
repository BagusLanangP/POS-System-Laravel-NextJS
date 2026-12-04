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
import { Label } from "@/components/ui/label";
import { RupiahInput } from "@/components/kasir/rupiah-input";
import { ApiError } from "@/lib/api";

interface OpenShiftDialogProps {
  open: boolean;
  onOpenShift: (openingCash: number) => Promise<void>;
}

/** Wajib diisi sebelum jualan: tidak bisa ditutup tanpa membuka shift. */
export function OpenShiftDialog({ open, onOpenShift }: OpenShiftDialogProps) {
  const [cash, setCash] = useState(0);
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState<string | null>(null);

  async function submit(event: React.FormEvent) {
    event.preventDefault();
    setBusy(true);
    setError(null);
    try {
      await onOpenShift(cash);
      setCash(0);
    } catch (e) {
      setError(e instanceof ApiError || e instanceof Error ? e.message : "Gagal membuka shift.");
    } finally {
      setBusy(false);
    }
  }

  return (
    <Dialog open={open} disablePointerDismissal onOpenChange={() => {}}>
      <DialogContent className="sm:max-w-sm" showCloseButton={false}>
        <form onSubmit={submit} className="grid gap-4">
          <DialogHeader>
            <DialogTitle>Buka shift</DialogTitle>
            <DialogDescription>Hitung uang di laci, lalu masukkan sebagai modal awal.</DialogDescription>
          </DialogHeader>
          <div className="grid gap-2">
            <Label htmlFor="opening-cash">Modal awal laci</Label>
            <RupiahInput id="opening-cash" autoFocus value={cash} onChange={setCash} disabled={busy} />
          </div>
          {error && <p className="text-sm text-destructive">{error}</p>}
          <DialogFooter>
            <Button type="submit" disabled={busy} className="w-full sm:w-auto">
              {busy && <Loader2Icon className="animate-spin" />}
              Buka shift
            </Button>
          </DialogFooter>
        </form>
      </DialogContent>
    </Dialog>
  );
}
