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

/**
 * Kolom tabel. Satu sumber untuk judul dan baris pengisi di bawah, jadi lebar
 * dan visibilitas per ukuran layar tidak bisa berbeda antara keduanya.
 */
const COLUMNS: { key: string; label: string; className?: string }[] = [
  { key: "no", label: "#", className: "hidden w-12 xl:table-cell" },
  { key: "sku", label: "Kode", className: "hidden w-32 lg:table-cell" },
  { key: "name", label: "Barang" },
  { key: "price", label: "Harga", className: "w-32" },
  { key: "qty", label: "Qty", className: "w-40" },
  { key: "subtotal", label: "Subtotal", className: "w-36" },
  { key: "remove", label: "", className: "w-14" },
];

export function CartTable({ items, selectedId, onSelect, onQtyChange, onRemove }: CartTableProps) {
  const rowRefs = useRef(new Map<number, HTMLTableRowElement>());

  // Gulir ke baris terpilih (barang yang baru di-scan, atau hasil panah atas/bawah).
  useEffect(() => {
    if (selectedId !== null) {
      rowRefs.current.get(selectedId)?.scrollIntoView({ block: "nearest" });
    }
  }, [selectedId, items]);

  // Lebar kolom tetap (table-fixed, diatur di <th>), supaya judul dan isi selalu sejajar dan
  // kolom tidak bergeser saat nama barang panjang atau harga promo muncul. Semua kolom rata
  // kiri dan dipisah garis, seperti lembar kerja.
  const cell = "border-r px-3 py-2.5 text-left last:border-r-0";
  return (
    <table className="h-full w-full min-w-[560px] table-fixed text-base">
      <thead className="sticky top-0 z-10 bg-card text-xs text-muted-foreground">
        <tr className="border-b [&>th]:border-r [&>th]:px-3 [&>th]:py-2 [&>th]:text-left [&>th]:font-medium [&>th:last-child]:border-r-0">
          {COLUMNS.map((column) => (
            <th key={column.key} className={column.className}>
              {column.label ? column.label : <span className="sr-only">Hapus</span>}
            </th>
          ))}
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
              "cursor-pointer border-b align-middle transition-colors last:border-0 hover:bg-muted/50",
              item.productId === selectedId &&
                "bg-highlight/10 shadow-[inset_3px_0_0_var(--color-highlight)] hover:bg-highlight/15",
            )}
          >
            <td className={cn(cell, "hidden text-muted-foreground tabular-nums xl:table-cell")}>{index + 1}</td>
            <td className={cn(cell, "hidden truncate font-mono text-sm text-muted-foreground lg:table-cell")} title={item.sku}>
              {item.sku}
            </td>
            <td className={cell}>
              <div className="truncate font-medium" title={item.name}>
                {item.name}
              </div>
              {/* Layar sempit: kolom Kode disembunyikan, kode pindah ke bawah nama. */}
              <div className="truncate font-mono text-xs text-muted-foreground lg:hidden">{item.sku}</div>
            </td>
            <td className={cn(cell, "tabular-nums")}>
              {item.discount ? (
                <>
                  <div className="text-sm text-muted-foreground line-through">{formatRupiah(item.price)}</div>
                  <div className="font-medium text-primary">{formatRupiah(item.price - item.discount)}</div>
                </>
              ) : (
                formatRupiah(item.price)
              )}
            </td>
            <td className={cell}>
              <div className="flex items-center gap-1">
                <Button
                  variant="outline"
                  size="icon"
                  aria-label={`Kurangi ${item.name}`}
                  tabIndex={-1}
                  onClick={() => onQtyChange(item.productId, item.qty - 1)}
                >
                  <MinusIcon />
                </Button>
                <Input
                  aria-label={`Jumlah ${item.name}`}
                  inputMode="numeric"
                  className="h-8 w-14 px-1 text-center text-base tabular-nums md:text-base"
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
                  size="icon"
                  aria-label={`Tambah ${item.name}`}
                  tabIndex={-1}
                  onClick={() => onQtyChange(item.productId, item.qty + 1)}
                >
                  <PlusIcon />
                </Button>
              </div>
            </td>
            <td className={cn(cell, "font-semibold tabular-nums")}>
              {formatRupiah((item.price - (item.discount ?? 0)) * item.qty)}
            </td>
            <td className={cn(cell, "px-2")}>
              <Button
                variant="ghost"
                size="icon"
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
        {/*
          Baris pengisi: tabel dan garis kolom selalu tampil sampai dasar, termasuk
          saat keranjang kosong. Bentuknya tidak berubah saat barang pertama masuk,
          jadi tidak ada layout yang digambar ulang di tengah scan.
        */}
        <tr aria-hidden={items.length > 0 || undefined} className="h-full">
          {COLUMNS.map((column) => (
            <td key={column.key} className={cn("border-r align-top last:border-r-0", column.className)}>
              {items.length === 0 && column.key === "name" && (
                <div className="flex items-center gap-3 px-3 py-4 text-muted-foreground">
                  <ScanBarcodeIcon className="size-8 shrink-0 stroke-1" />
                  <div>
                    <p className="font-medium text-foreground">Keranjang masih kosong</p>
                    <p className="text-sm">Scan barcode barang, atau tekan F2 untuk mencari manual.</p>
                  </div>
                </div>
              )}
            </td>
          ))}
        </tr>
      </tbody>
    </table>
  );
}
