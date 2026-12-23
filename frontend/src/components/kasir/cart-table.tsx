"use client";

import { useEffect, useRef } from "react";
import { MinusIcon, PlusIcon, Trash2Icon } from "lucide-react";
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
  { key: "qty", label: "Qty", className: "w-36" },
  { key: "discount", label: "Diskon", className: "w-32" },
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
  // kiri dan dipisah garis, seperti lembar kerja. Tinggi baris 40px (h-10) sama dengan jarak
  // garis di baris pengisi.
  const cell = "border-r px-3 py-0 text-left last:border-r-0";
  return (
    <table className="h-full w-full min-w-[680px] table-fixed text-base text-foreground">
      <thead className="sticky top-0 z-10 bg-green-800 text-sm text-white">
        <tr className="[&>th]:border-r [&>th]:border-white/40 [&>th]:px-3 [&>th]:py-2 [&>th]:text-left [&>th]:font-semibold [&>th:last-child]:border-r-0">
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
              "h-10 cursor-pointer border-b align-middle hover:bg-muted",
              item.productId === selectedId &&
                // Seperti sel terpilih di spreadsheet: biru muda dengan bingkai biru. Bingkainya
                // tetap terlihat walau warna mudanya pudar di monitor toko.
                "bg-blue-200 outline-2 -outline-offset-2 outline-blue-700 hover:bg-blue-200 dark:bg-blue-900 dark:outline-blue-400 dark:hover:bg-blue-900",
            )}
          >
            <td className={cn(cell, "hidden text-muted-foreground tabular-nums xl:table-cell")}>{index + 1}</td>
            <td className={cn(cell, "hidden truncate font-mono text-sm lg:table-cell")} title={item.sku}>
              {item.sku}
            </td>
            <td className={cell}>
              <div className="truncate font-medium" title={item.name}>
                {item.name}
              </div>
              {/* Layar sempit: kolom Kode disembunyikan, kode pindah ke bawah nama. */}
              <div className="truncate font-mono text-xs lg:hidden">{item.sku}</div>
            </td>
            <td className={cn(cell, "tabular-nums")}>
              {formatRupiah(item.price)}
            </td>
            <td className={cell}>
              <div className="flex items-center gap-1">
                <Button
                  variant="outline"
                  size="icon-sm"
                  className="rounded-sm"
                  aria-label={`Kurangi ${item.name}`}
                  tabIndex={-1}
                  onClick={() => onQtyChange(item.productId, item.qty - 1)}
                >
                  <MinusIcon />
                </Button>
                <Input
                  aria-label={`Jumlah ${item.name}`}
                  data-qty-input={item.productId}
                  inputMode="numeric"
                  className="h-7 w-12 rounded-sm bg-background px-1 text-center text-base font-medium tabular-nums md:text-base dark:bg-background"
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
                  className="rounded-sm"
                  aria-label={`Tambah ${item.name}`}
                  tabIndex={-1}
                  onClick={() => onQtyChange(item.productId, item.qty + 1)}
                >
                  <PlusIcon />
                </Button>
              </div>
            </td>
            <td className={cn(cell, "tabular-nums")}>
              {item.discount ? (
                <span className="font-medium text-green-800 dark:text-green-300">−{formatRupiah(item.discount * item.qty)}</span>
              ) : (
                <span>—</span>
              )}
            </td>
            <td className={cn(cell, "font-semibold tabular-nums")}>
              {formatRupiah((item.price - (item.discount ?? 0)) * item.qty)}
            </td>
            <td className={cn(cell, "px-2")}>
              <Button
                variant="ghost"
                size="icon-sm"
                aria-label={`Hapus ${item.name}`}
                tabIndex={-1}
                className="text-current hover:text-destructive"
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
          jadi tidak ada layout yang digambar ulang di tengah scan. Garis mendatarnya
          digambar tiap 40px, jadi terlihat seperti baris kosong di spreadsheet.
        */}
        <tr
          aria-hidden
          className="h-full bg-[repeating-linear-gradient(to_bottom,transparent_0_39px,var(--border)_39px_40px)]"
        >
          {COLUMNS.map((column) => (
            <td key={column.key} className={cn("border-r last:border-r-0", column.className)} />
          ))}
        </tr>
      </tbody>
    </table>
  );
}
