"use client";

import { useState } from "react";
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
import { heldTotal, MAX_HELD, type HeldCart } from "@/components/kasir/held-carts";
import { formatNumber, formatRupiah } from "@/lib/format";

function formatTime(iso: string): string {
  return new Intl.DateTimeFormat("id-ID", { hour: "2-digit", minute: "2-digit" }).format(new Date(iso));
}

interface HoldCartDialogProps {
  open: boolean;
  onOpenChange: (open: boolean) => void;
  itemCount: number;
  total: number;
  onHold: (note: string) => void;
}

/** Tahan transaksi: catatan opsional supaya kasir ingat milik siapa. Enter langsung menahan. */
export function HoldCartDialog({ open, onOpenChange, itemCount, total, onHold }: HoldCartDialogProps) {
  const [note, setNote] = useState("");
  const [wasOpen, setWasOpen] = useState(open);
  if (open !== wasOpen) {
    setWasOpen(open);
    if (open) setNote("");
  }

  return (
    <Dialog open={open} onOpenChange={onOpenChange}>
      <DialogContent className="sm:max-w-sm">
        <form
          className="grid gap-4"
          onSubmit={(event) => {
            event.preventDefault();
            onHold(note);
          }}
        >
          <DialogHeader>
            <DialogTitle>Tahan transaksi</DialogTitle>
            <DialogDescription>
              {formatNumber(itemCount)} barang senilai {formatRupiah(total)} disimpan sementara. Keranjang dikosongkan
              untuk pelanggan berikutnya.
            </DialogDescription>
          </DialogHeader>
          <div className="grid gap-2">
            <Label htmlFor="hold-note">Catatan (opsional)</Label>
            <Input
              id="hold-note"
              autoFocus
              autoComplete="off"
              maxLength={60}
              placeholder="Contoh: ibu baju merah, ambil dompet"
              value={note}
              onChange={(e) => setNote(e.target.value)}
            />
          </div>
          <DialogFooter>
            <Button type="button" variant="outline" onClick={() => onOpenChange(false)}>
              Kembali
            </Button>
            <Button type="submit">
              Tahan
              <Kbd className="ml-1 bg-primary-foreground/15 text-primary-foreground">Enter</Kbd>
            </Button>
          </DialogFooter>
        </form>
      </DialogContent>
    </Dialog>
  );
}

interface HeldCartsDialogProps {
  open: boolean;
  onOpenChange: (open: boolean) => void;
  carts: HeldCart[];
  /** Keranjang sekarang tidak kosong: melanjutkan tahanan akan menahan keranjang ini dulu. */
  cartInUse: boolean;
  /** false saat tidak bisa berjualan (shift lama, checkout tertunda): daftar hanya bisa dilihat/dibuang. */
  canResume: boolean;
  onResume: (cart: HeldCart) => void;
  onDiscard: (cart: HeldCart) => void;
}

/** Daftar transaksi yang ditahan. Angka 1–5 langsung melanjutkan tahanan itu. */
export function HeldCartsDialog({ open, onOpenChange, carts, cartInUse, canResume, onResume, onDiscard }: HeldCartsDialogProps) {
  const [confirmId, setConfirmId] = useState<string | null>(null);
  const [wasOpen, setWasOpen] = useState(open);
  if (open !== wasOpen) {
    setWasOpen(open);
    if (open) setConfirmId(null);
  }
  const swapBlocked = cartInUse && carts.length >= MAX_HELD;
  const resumeBlocked = !canResume || swapBlocked;

  return (
    <Dialog open={open} onOpenChange={onOpenChange}>
      <DialogContent
        className="sm:max-w-lg"
        onKeyDown={(event) => {
          const index = Number.parseInt(event.key, 10) - 1;
          const target = event.target as HTMLElement;
          if (confirmId || resumeBlocked || target.tagName === "INPUT") return;
          if (index >= 0 && index < carts.length) {
            event.preventDefault();
            onResume(carts[index]);
          }
        }}
      >
        <DialogHeader>
          <DialogTitle>Transaksi ditahan</DialogTitle>
          <DialogDescription>
            {cartInUse
              ? "Keranjang sekarang akan ditahan dulu sebelum transaksi yang dipilih dilanjutkan."
              : "Pilih transaksi untuk dilanjutkan."}
          </DialogDescription>
        </DialogHeader>
        {carts.length === 0 ? (
          <p className="py-6 text-center text-sm text-muted-foreground">Tidak ada transaksi yang ditahan.</p>
        ) : (
          <ul className="grid gap-2">
            {carts.map((cart, index) => {
              const itemCount = cart.items.reduce((sum, item) => sum + item.qty, 0);
              return (
                <li key={cart.id} className="flex flex-wrap items-center gap-3 rounded-lg border bg-card p-3">
                  <Kbd>{index + 1}</Kbd>
                  <div className="min-w-0 flex-1">
                    <p className="truncate font-medium">{cart.note || `Transaksi ${formatTime(cart.heldAt)}`}</p>
                    <p className="text-xs text-muted-foreground">
                      {formatTime(cart.heldAt)} · {formatNumber(itemCount)} barang ·{" "}
                      <span className="tabular-nums">{formatRupiah(heldTotal(cart))}</span>
                    </p>
                  </div>
                  {confirmId === cart.id ? (
                    <div className="flex items-center gap-2">
                      <span className="text-sm">Buang?</span>
                      <Button size="sm" variant="outline" onClick={() => setConfirmId(null)}>
                        Tidak
                      </Button>
                      <Button
                        size="sm"
                        variant="destructive"
                        autoFocus
                        onClick={() => {
                          setConfirmId(null);
                          onDiscard(cart);
                        }}
                      >
                        Ya, buang
                      </Button>
                    </div>
                  ) : (
                    <div className="flex items-center gap-2">
                      <Button size="sm" variant="outline" onClick={() => setConfirmId(cart.id)}>
                        Buang
                      </Button>
                      <Button size="sm" autoFocus={index === 0} disabled={resumeBlocked} onClick={() => onResume(cart)}>
                        Lanjutkan
                      </Button>
                    </div>
                  )}
                </li>
              );
            })}
          </ul>
        )}
        {swapBlocked && (
          <p className="text-sm text-destructive">
            Sudah ada {MAX_HELD} transaksi ditahan. Selesaikan atau batalkan keranjang sekarang dulu.
          </p>
        )}
        <DialogFooter>
          <Button variant="outline" onClick={() => onOpenChange(false)}>
            Tutup
          </Button>
        </DialogFooter>
      </DialogContent>
    </Dialog>
  );
}
