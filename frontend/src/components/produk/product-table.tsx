"use client";

import { Loader2Icon } from "lucide-react";
import { Badge } from "@/components/ui/badge";
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from "@/components/ui/table";
import type { Product } from "@/lib/api";
import { formatRupiah } from "@/lib/format";

interface ProductTableProps {
  products: Product[];
  loading: boolean;
  onSelect: (product: Product) => void;
}

export function ProductTable({ products, loading, onSelect }: ProductTableProps) {
  return (
    <Table>
      <TableHeader>
        <TableRow>
          <TableHead>SKU</TableHead>
          <TableHead>Nama</TableHead>
          <TableHead>Kategori</TableHead>
          <TableHead>Satuan</TableHead>
          <TableHead>Barcode</TableHead>
          <TableHead className="text-right">Harga</TableHead>
          <TableHead>Status</TableHead>
        </TableRow>
      </TableHeader>
      <TableBody>
        {products.length === 0 ? (
          <TableRow>
            <TableCell colSpan={7} className="h-24 text-center text-muted-foreground">
              {loading ? <Loader2Icon className="mx-auto size-5 animate-spin" /> : "Tidak ada produk."}
            </TableCell>
          </TableRow>
        ) : (
          products.map((product) => {
            const primary = product.barcodes.find((b) => b.is_primary) ?? product.barcodes[0];
            const others = product.barcodes.length - (primary ? 1 : 0);
            return (
              <TableRow
                key={product.id}
                className={loading ? "cursor-pointer opacity-60" : "cursor-pointer"}
                tabIndex={0}
                onClick={() => onSelect(product)}
                onKeyDown={(e) => {
                  if (e.key === "Enter") onSelect(product);
                }}
              >
                <TableCell className="font-mono text-xs">{product.sku}</TableCell>
                <TableCell className="font-medium">{product.name}</TableCell>
                <TableCell>{product.category?.name ?? "—"}</TableCell>
                <TableCell>{product.unit}</TableCell>
                <TableCell className="font-mono text-xs">
                  {primary ? primary.barcode : <span className="text-muted-foreground">—</span>}
                  {others > 0 && <span className="ml-1 text-muted-foreground">+{others}</span>}
                </TableCell>
                <TableCell className="text-right tabular-nums">
                  {product.price != null ? (
                    formatRupiah(product.price)
                  ) : (
                    <Badge variant="destructive">Belum ada harga</Badge>
                  )}
                </TableCell>
                <TableCell>
                  {product.is_active ? <Badge variant="secondary">Aktif</Badge> : <Badge variant="outline">Nonaktif</Badge>}
                </TableCell>
              </TableRow>
            );
          })
        )}
      </TableBody>
    </Table>
  );
}
