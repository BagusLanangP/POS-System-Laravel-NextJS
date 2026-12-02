"use client";

import { useEffect, useState } from "react";
import { Loader2Icon, SearchIcon } from "lucide-react";
import { Badge } from "@/components/ui/badge";
import { Dialog, DialogContent, DialogDescription, DialogHeader, DialogTitle } from "@/components/ui/dialog";
import { Input } from "@/components/ui/input";
import { api, type ProductListItem } from "@/lib/api";
import { formatRupiah } from "@/lib/format";
import { cn } from "@/lib/utils";

interface ProductSearchDialogProps {
  open: boolean;
  onOpenChange: (open: boolean) => void;
  outletId?: number;
  onSelect: (product: ProductListItem) => void;
}

export function ProductSearchDialog({ open, onOpenChange, outletId, onSelect }: ProductSearchDialogProps) {
  const [query, setQuery] = useState("");
  const [results, setResults] = useState<ProductListItem[]>([]);
  const [loading, setLoading] = useState(false);
  const [error, setError] = useState<string | null>(null);
  const [active, setActive] = useState(0);

  // Kosongkan pencarian setiap kali dialog dibuka.
  const [wasOpen, setWasOpen] = useState(open);
  if (open !== wasOpen) {
    setWasOpen(open);
    if (open) {
      setQuery("");
      setResults([]);
      setError(null);
      setActive(0);
    }
  }

  useEffect(() => {
    const term = query.trim();
    if (!open || term.length < 2) return;

    let cancelled = false;
    const timer = setTimeout(() => {
      setLoading(true);
      api
        .searchProducts(term, outletId)
        .then(({ data }) => {
          if (cancelled) return;
          setResults(data);
          setActive(0);
          setError(null);
        })
        .catch(() => !cancelled && setError("Gagal mencari produk."))
        .finally(() => !cancelled && setLoading(false));
    }, 250);

    return () => {
      cancelled = true;
      clearTimeout(timer);
    };
  }, [query, open, outletId]);

  const visible = query.trim().length >= 2 ? results : [];

  function choose(product: ProductListItem | undefined) {
    if (!product || product.price == null) return;
    onSelect(product);
  }

  function onKeyDown(event: React.KeyboardEvent) {
    if (event.key === "ArrowDown") {
      event.preventDefault();
      setActive((i) => Math.min(i + 1, visible.length - 1));
    } else if (event.key === "ArrowUp") {
      event.preventDefault();
      setActive((i) => Math.max(i - 1, 0));
    } else if (event.key === "Enter") {
      event.preventDefault();
      choose(visible[active]);
    }
  }

  return (
    <Dialog open={open} onOpenChange={onOpenChange}>
      <DialogContent className="gap-0 p-0 sm:max-w-xl">
        <DialogHeader className="border-b p-4">
          <DialogTitle>Cari produk</DialogTitle>
          <DialogDescription>Ketik nama, awalan SKU, atau barcode. Pilih dengan ↑ ↓ lalu Enter.</DialogDescription>
          <div className="relative mt-2">
            <SearchIcon className="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-muted-foreground" />
            <Input
              autoFocus
              value={query}
              onChange={(e) => setQuery(e.target.value)}
              onKeyDown={onKeyDown}
              placeholder="Contoh: teh botol"
              className="h-10 pl-9"
            />
            {loading && (
              <Loader2Icon className="absolute top-1/2 right-3 size-4 -translate-y-1/2 animate-spin text-muted-foreground" />
            )}
          </div>
        </DialogHeader>

        <div className="max-h-80 overflow-y-auto p-2">
          {error && <p className="p-4 text-center text-sm text-destructive">{error}</p>}
          {!error && query.trim().length < 2 && (
            <p className="p-4 text-center text-sm text-muted-foreground">Ketik minimal 2 huruf.</p>
          )}
          {!error && query.trim().length >= 2 && !loading && visible.length === 0 && (
            <p className="p-4 text-center text-sm text-muted-foreground">Produk tidak ditemukan.</p>
          )}
          <ul role="listbox" aria-label="Hasil pencarian">
            {visible.map((product, index) => {
              const noPrice = product.price == null;
              return (
                <li key={product.id} role="option" aria-selected={index === active} aria-disabled={noPrice}>
                  <button
                    type="button"
                    disabled={noPrice}
                    onMouseEnter={() => setActive(index)}
                    onClick={() => choose(product)}
                    className={cn(
                      "flex w-full items-center justify-between gap-3 rounded-md px-3 py-2 text-left text-sm",
                      index === active && "bg-muted",
                      noPrice && "cursor-not-allowed opacity-60",
                    )}
                  >
                    <span>
                      <span className="block font-medium">{product.name}</span>
                      <span className="block text-xs text-muted-foreground">
                        {product.sku} · {product.unit}
                      </span>
                    </span>
                    {noPrice ? (
                      <Badge variant="outline">Harga belum diisi</Badge>
                    ) : (
                      <span className="font-medium tabular-nums">{formatRupiah(product.price!)}</span>
                    )}
                  </button>
                </li>
              );
            })}
          </ul>
        </div>
      </DialogContent>
    </Dialog>
  );
}
