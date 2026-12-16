"use client";

import { useEffect, useRef } from "react";
import { MinusIcon, PlusIcon, ScanBarcodeIcon, Trash2Icon } from "lucide-react";
import { Button } from "@/components/ui/button";
import { Input } from "@/components/ui/input";
import { cn } from "@/lib/utils";
import { formatRupiah } from "@/lib/format";
import { MAX_QTY, type CartItem } from "./use-cart";

interface CartTableProps {
  items: CartItem[];
  selectedId: number | null;
  /** focusScan false saat yang diklik kotak qty, supaya kasir bisa mengetik jumlah */
  onSelect: (productId: number, focusScan: boolean) => void;
  /** `typed`: dari kotak jumlah yang sedang diketik (pengurangan dihitung bersih setelah selesai). */
  onQtyChange: (productId: number, qty: number, typed?: boolean) => void;
  onRemove: (productId: number) => void;
}

export function CartTable({ items, selectedId, onSelect, onQtyChange, onRemove }: CartTableProps) {
  const rowRefs = useRef(new Map<number, HTMLTableRowElement>());

  // Gulir ke baris terpilih (barang yang baru di-scan, atau hasil panah atas/bawah).
  useEffect(() => {
    if (selectedId !== null) {
      rowRefs.current.get(selectedId)?.scrollIntoView({ block: "nearest" });
    }
  }, [selectedId, items]);

  if (items.length === 0) {
    return (
      <div className="flex h-full flex-col items-center justify-center gap-3 p-8 text-center text-muted-foreground">
        <ScanBarcodeIcon className="size-12 stroke-1" />
        <div>
          <p className="font-medium text-foreground">Keranjang masih kosong</p>
          <p className="text-sm">Scan barcode barang, atau tekan F2 untuk mencari manual.</p>
        </div>
      </div>
    );
  }

  return (
    <table className="w-full min-w-[400px] text-base">
      <thead className="sticky top-0 z-10 bg-card text-xs text-muted-foreground [&_th]:py-2">
        <tr className="border-b">
          <th className="hidden w-10 px-2 py-2.5 xl:px-3 text-left font-medium xl:table-cell">#</th>
          <th className="px-2 py-2.5 xl:px-3 text-left font-medium">Barang</th>
          <th className="px-2 py-2.5 xl:px-3 text-right font-medium">Harga</th>
          <th className="px-2 py-2.5 xl:px-3 text-center font-medium">Qty</th>
          <th className="px-2 py-2.5 xl:px-3 text-right font-medium">Subtotal</th>
          <th className="w-10 px-2 py-2.5 xl:px-3" />
        </tr>
      </thead>
      <tbody>
        {items.map((item, index) => (
          <tr
            key={item.productId}
            ref={(el) => {
              if (el) rowRefs.current.set(item.productId, el);
              else rowRefs.current.delete(item.productId);
            }}
            data-selected={item.productId === selectedId || undefined}
            onClick={(e) => onSelect(item.productId, !(e.target as HTMLElement).closest("input"))}
            className={cn(
              "cursor-pointer border-b transition-colors last:border-0 hover:bg-muted/50",
              item.productId === selectedId &&
                "bg-highlight/10 shadow-[inset_3px_0_0_var(--color-highlight)] hover:bg-highlight/15",
            )}
          >
            <td className="hidden px-2 py-2.5 xl:px-3 text-muted-foreground tabular-nums xl:table-cell">{index + 1}</td>
            <td className="px-2 py-2.5 xl:px-3">
              <div className="leading-snug font-medium">{item.name}</div>
              <div className="text-xs text-muted-foreground">{item.sku}</div>
            </td>
            <td className="px-2 py-2.5 xl:px-3 text-right tabular-nums">
              {item.discount ? (
                <>
                  <div className="text-sm text-muted-foreground line-through">{formatRupiah(item.price)}</div>
                  <div className="font-medium text-primary">{formatRupiah(item.price - item.discount)}</div>
                </>
              ) : (
                formatRupiah(item.price)
              )}
            </td>
            <td className="px-2 py-2.5 xl:px-3">
              <div className="flex items-center justify-center gap-1">
                <Button
                  variant="outline"
                  size="icon-sm"
                  aria-label={`Kurangi ${item.name}`}
                  tabIndex={-1}
                  onClick={() => onQtyChange(item.productId, item.qty - 1)}
                >
                  <MinusIcon />
                </Button>
                <Input
                  aria-label={`Jumlah ${item.name}`}
                  inputMode="numeric"
                  className="h-8 w-14 px-1 text-center text-base tabular-nums"
                  value={item.qty}
                  // Pilih seluruh angka saat diklik, supaya angka baru menggantikan yang lama.
                  // preventDefault di mouseup mencegah browser membatalkan pilihan itu.
                  onFocus={(e) => e.target.select()}
                  onMouseUp={(e) => e.preventDefault()}
                  onKeyDown={(e) => {
                    // Selesai mengetik jumlah: kembali ke kolom scan.
                    if (e.key === "Enter") onSelect(item.productId, true);
                  }}
                  onChange={(e) => {
                    const qty = Number.parseInt(e.target.value.replace(/\D/g, ""), 10);
                    if (!Number.isNaN(qty) && qty > 0) onQtyChange(item.productId, Math.min(qty, MAX_QTY), true);
                  }}
                />
                <Button
                  variant="outline"
                  size="icon-sm"
                  aria-label={`Tambah ${item.name}`}
                  tabIndex={-1}
                  onClick={() => onQtyChange(item.productId, item.qty + 1)}
                >
                  <PlusIcon />
                </Button>
              </div>
            </td>
            <td className="px-2 py-2.5 xl:px-3 text-right font-semibold tabular-nums">
              {formatRupiah((item.price - (item.discount ?? 0)) * item.qty)}
            </td>
            <td className="px-2 py-2.5 xl:px-3">
              <Button
                variant="ghost"
                size="icon-sm"
                aria-label={`Hapus ${item.name}`}
                tabIndex={-1}
                className="text-muted-foreground hover:text-destructive"
                onClick={() => onRemove(item.productId)}
              >
                <Trash2Icon />
              </Button>
            </td>
          </tr>
        ))}
      </tbody>
    </table>
  );
}
