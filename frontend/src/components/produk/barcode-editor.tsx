"use client";

import { useRef, useState } from "react";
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
  /** Isi kolom barcode (dikelola induk supaya kode yang belum di-Enter tidak hilang diam-diam saat Simpan). */
  input: string;
  onInputChange: (value: string) => void;
  onAdd: (code: string) => Promise<void> | void;
  onRemove: (index: number) => void;
  onPrimary: (index: number) => void;
  disabled?: boolean;
  /** Error dari server (mis. barcode milik produk lain). */
  error?: string | null;
}

/** Daftar barcode produk. Scanner mengetik kode lalu Enter, jadi Enter di sini menambah barcode, bukan menyimpan form. */
export function BarcodeEditor({ items, input, onInputChange, onAdd, onRemove, onPrimary, disabled, error }: BarcodeEditorProps) {
  const inputRef = useRef<HTMLInputElement>(null);
  const [localError, setLocalError] = useState<string | null>(null);
  const [pending, setPending] = useState(0);
  // Kode yang sedang dikirim. Penambahan diantrekan supaya scan berturut-turut tidak hilang
  // dan tidak dikirim bersamaan.
  const queueRef = useRef<Promise<void>>(Promise.resolve());
  const pendingCodes = useRef(new Set<string>());

  function add() {
    const code = input.trim();
    if (code === "") return;
    if (!BARCODE_PATTERN.test(code)) {
      setLocalError("Barcode hanya huruf dan angka, maksimal 50 karakter.");
      return;
    }
    if (items.some((item) => item.barcode === code) || pendingCodes.current.has(code)) {
      setLocalError("Barcode sudah ada di daftar.");
      onInputChange("");
      return;
    }
    if (items.length + pendingCodes.current.size >= MAX_BARCODES) {
      setLocalError(`Maksimal ${MAX_BARCODES} barcode per produk.`);
      return;
    }
    setLocalError(null);
    // Kolom langsung dikosongkan dan tetap aktif, siap untuk scan berikutnya.
    onInputChange("");
    pendingCodes.current.add(code);
    setPending((n) => n + 1);
    queueRef.current = queueRef.current
      .then(() => onAdd(code))
      .catch(() => {
        // Pesan error tampil lewat prop `error`. Kembalikan kodenya supaya bisa diperbaiki,
        // kecuali admin sudah mengetik kode lain.
        if (inputRef.current?.value === "") onInputChange(code);
      })
      .finally(() => {
        pendingCodes.current.delete(code);
        setPending((n) => n - 1);
      });
  }

  const message = localError ?? error;

  return (
    <div className="grid gap-2">
      <div className="relative">
        <ScanBarcodeIcon className="pointer-events-none absolute top-1/2 left-2.5 size-4 -translate-y-1/2 text-muted-foreground" />
        <Input
          ref={inputRef}
          id="barcode"
          autoFocus
          autoComplete="off"
          placeholder="Scan atau ketik barcode, lalu Enter"
          className="pl-8 font-mono"
          value={input}
          // Tidak pernah dinonaktifkan selama menyimpan: input disabled kehilangan fokus, jadi scan berikutnya hilang.
          disabled={disabled}
          aria-invalid={message ? true : undefined}
          onChange={(e) => {
            onInputChange(e.target.value);
            setLocalError(null);
          }}
          onKeyDown={(e) => {
            if (e.key === "Enter") {
              e.preventDefault();
              add();
            }
          }}
        />
        {pending > 0 && <Loader2Icon className="absolute top-1/2 right-2.5 size-4 -translate-y-1/2 animate-spin" />}
      </div>
      {message && <p className="text-xs text-destructive">{message}</p>}
      {items.length === 0 ? (
        <p className="text-xs text-muted-foreground">Belum ada barcode. Produk tetap bisa dijual lewat cari manual.</p>
      ) : (
        <ul className="divide-y rounded-lg border bg-card">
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
