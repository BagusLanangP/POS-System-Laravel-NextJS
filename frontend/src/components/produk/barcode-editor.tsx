"use client";

import { useState } from "react";
import { Loader2Icon, ScanBarcodeIcon, StarIcon, Trash2Icon } from "lucide-react";
import { Button } from "@/components/ui/button";
import { Input } from "@/components/ui/input";
import { cn } from "@/lib/utils";

export interface BarcodeItem {
  id?: number;
  barcode: string;
  is_primary: boolean;
}

export const MAX_BARCODES = 20;
const BARCODE_PATTERN = /^[A-Za-z0-9]{1,50}$/;

interface BarcodeEditorProps {
  items: BarcodeItem[];
  onAdd: (code: string) => Promise<void> | void;
  onRemove: (index: number) => void;
  onPrimary: (index: number) => void;
  disabled?: boolean;
  /** Error dari server (mis. barcode milik produk lain). */
  error?: string | null;
}

/** Daftar barcode produk. Scanner mengetik kode lalu Enter, jadi Enter di sini menambah barcode, bukan menyimpan form. */
export function BarcodeEditor({ items, onAdd, onRemove, onPrimary, disabled, error }: BarcodeEditorProps) {
  const [input, setInput] = useState("");
  const [localError, setLocalError] = useState<string | null>(null);
  const [adding, setAdding] = useState(false);

  async function add() {
    const code = input.trim();
    if (code === "") return;
    if (!BARCODE_PATTERN.test(code)) {
      setLocalError("Barcode hanya huruf dan angka, maksimal 50 karakter.");
      return;
    }
    if (items.some((item) => item.barcode === code)) {
      setLocalError("Barcode sudah ada di daftar.");
      setInput("");
      return;
    }
    if (items.length >= MAX_BARCODES) {
      setLocalError(`Maksimal ${MAX_BARCODES} barcode per produk.`);
      return;
    }
    setLocalError(null);
    setAdding(true);
    try {
      await onAdd(code);
      setInput("");
    } catch {
      // Pesan error ditampilkan lewat prop `error`; kode tetap di kolom supaya bisa diperbaiki.
    } finally {
      setAdding(false);
    }
  }

  const message = localError ?? error;

  return (
    <div className="grid gap-2">
      <div className="relative">
        <ScanBarcodeIcon className="pointer-events-none absolute top-1/2 left-2.5 size-4 -translate-y-1/2 text-muted-foreground" />
        <Input
          id="barcode"
          autoFocus
          autoComplete="off"
          placeholder="Scan atau ketik barcode, lalu Enter"
          className="pl-8 font-mono"
          value={input}
          disabled={disabled || adding}
          aria-invalid={message ? true : undefined}
          onChange={(e) => {
            setInput(e.target.value);
            setLocalError(null);
          }}
          onKeyDown={(e) => {
            if (e.key === "Enter") {
              e.preventDefault();
              void add();
            }
          }}
        />
        {adding && <Loader2Icon className="absolute top-1/2 right-2.5 size-4 -translate-y-1/2 animate-spin" />}
      </div>
      {message && <p className="text-xs text-destructive">{message}</p>}
      {items.length === 0 ? (
        <p className="text-xs text-muted-foreground">Belum ada barcode. Produk tetap bisa dijual lewat cari manual.</p>
      ) : (
        <ul className="divide-y rounded-lg border">
          {items.map((item, index) => (
            <li key={item.id ?? item.barcode} className="flex items-center gap-2 px-2 py-1">
              <span className="flex-1 font-mono text-sm">{item.barcode}</span>
              <Button
                type="button"
                variant="ghost"
                size="icon-sm"
                disabled={disabled || item.is_primary}
                aria-label={item.is_primary ? "Barcode utama" : `Jadikan ${item.barcode} barcode utama`}
                title={item.is_primary ? "Barcode utama" : "Jadikan utama"}
                onClick={() => onPrimary(index)}
              >
                <StarIcon className={cn(item.is_primary && "fill-amber-400 text-amber-500")} />
              </Button>
              <Button
                type="button"
                variant="ghost"
                size="icon-sm"
                disabled={disabled}
                aria-label={`Hapus barcode ${item.barcode}`}
                onClick={() => onRemove(index)}
              >
                <Trash2Icon />
              </Button>
            </li>
          ))}
        </ul>
      )}
    </div>
  );
}
