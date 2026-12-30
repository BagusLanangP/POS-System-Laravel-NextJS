"use client";

import { useEffect, useState } from "react";
import { Button } from "@/components/ui/button";
import { Input } from "@/components/ui/input";
import { api, type ProductListItem } from "@/lib/api";
import { formatRupiah } from "@/lib/format";

interface ProductPickerProps {
  value: ProductListItem | null;
  onChange: (product: ProductListItem | null) => void;
  outletId?: number;
}

/** Cari barang dengan nama, SKU, atau scan barcode, lalu pilih satu. */
export function ProductPicker({ value, onChange, outletId }: ProductPickerProps) {
  const [search, setSearch] = useState("");
  const [results, setResults] = useState<{ term: string; items: ProductListItem[] }>({ term: "", items: [] });
  const term = search.trim();

  useEffect(() => {
    if (!term) return;
    let cancelled = false;
    const timer = setTimeout(() => {
      api
        .searchProducts(term, outletId)
        .then(({ data }) => {
          if (!cancelled) setResults({ term, items: data });
        })
        .catch(() => {
          if (!cancelled) setResults({ term, items: [] });
        });
    }, 250);
    return () => {
      cancelled = true;
      clearTimeout(timer);
    };
  }, [term, outletId]);

  if (value) {
    return (
      <div className="flex items-center justify-between gap-2 rounded-lg border bg-card p-3 text-sm">
        <div>
          <div className="font-medium">{value.name}</div>
          <div className="text-xs text-muted-foreground">
            {value.sku}
            {value.price != null && ` · ${formatRupiah(value.price)}`}
          </div>
        </div>
        <Button type="button" variant="outline" size="sm" onClick={() => onChange(null)}>
          Ganti
        </Button>
      </div>
    );
  }

  return (
    <div className="grid gap-1">
      <Input
        id="promo-product"
        autoFocus
        autoComplete="off"
        placeholder="Cari nama, SKU, atau scan barcode…"
        value={search}
        onChange={(e) => setSearch(e.target.value)}
        // Enter dari scanner tidak boleh menyimpan form.
        onKeyDown={(e) => {
          if (e.key !== "Enter") return;
          e.preventDefault();
          if (results.term === term && results.items.length === 1) onChange(results.items[0]);
        }}
      />
      {term && results.term === term && (
        <div className="max-h-52 overflow-auto rounded-lg border bg-card">
          {results.items.length === 0 ? (
            <p className="p-3 text-sm text-muted-foreground">Barang tidak ditemukan.</p>
          ) : (
            results.items.map((product) => (
              <button
                key={product.id}
                type="button"
                className="flex w-full justify-between gap-2 px-3 py-2 text-left text-sm hover:bg-muted"
                onClick={() => onChange(product)}
              >
                <span>{product.name}</span>
                <span className="shrink-0 text-muted-foreground">
                  {product.price != null ? formatRupiah(product.price) : product.sku}
                </span>
              </button>
            ))
          )}
        </div>
      )}
    </div>
  );
}
