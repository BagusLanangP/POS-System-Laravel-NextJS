"use client";

import { useEffect, useRef, useState } from "react";
import { SearchIcon } from "lucide-react";
import { Input } from "@/components/ui/input";
import { api, type Product } from "@/lib/api";

interface ProductPickerProps {
  onPick: (product: Product) => void;
  autoFocus?: boolean;
}

interface Found {
  query: string;
  products: Product[];
  error: string | null;
}

/** Cari produk (ketik atau scan barcode lalu Enter). Setelah memilih, kolom dikosongkan dan tetap fokus. */
export function ProductPicker({ onPick, autoFocus }: ProductPickerProps) {
  const [input, setInput] = useState("");
  const [query, setQuery] = useState("");
  const [found, setFound] = useState<Found | null>(null);
  const inputRef = useRef<HTMLInputElement>(null);
  const inputValueRef = useRef("");

  // Cari setelah berhenti mengetik 250 ms.
  useEffect(() => {
    const timer = setTimeout(() => setQuery(input.trim()), 250);
    return () => clearTimeout(timer);
  }, [input]);

  useEffect(() => {
    if (!query) return;
    let cancelled = false;
    api
      .products({ search: query, is_active: 1, per_page: 10 })
      .then(({ data }) => {
        if (!cancelled) setFound({ query, products: data, error: null });
      })
      .catch((e: Error) => {
        if (!cancelled) setFound({ query, products: [], error: e.message });
      });
    return () => {
      cancelled = true;
    };
  }, [query]);

  function pick(product: Product) {
    onPick(product);
    inputValueRef.current = "";
    setInput("");
    setQuery("");
    setFound(null);
    inputRef.current?.focus();
  }

  async function onEnter() {
    const text = input.trim();
    if (!text) return;
    // Scanner mengetik cepat lalu Enter: cari langsung, tanpa menunggu jeda mengetik.
    try {
      const { data } = await api.products({ search: text, is_active: 1, per_page: 10 });
      if (inputValueRef.current.trim() !== text) return; // sudah berubah, abaikan respons lama
      if (data.length === 1) pick(data[0]);
      else setFound({ query: text, products: data, error: null });
    } catch (e) {
      if (inputValueRef.current.trim() !== text) return;
      setFound({ query: text, products: [], error: e instanceof Error ? e.message : "Gagal mencari produk." });
    }
  }

  const current = found && found.query === input.trim() ? found : null;

  return (
    <div className="relative">
      <SearchIcon className="pointer-events-none absolute top-1/2 left-2.5 size-4 -translate-y-1/2 text-muted-foreground" />
      <Input
        ref={inputRef}
        aria-label="Cari produk"
        autoFocus={autoFocus}
        autoComplete="off"
        placeholder="Scan barcode atau cari nama/SKU lalu Enter…"
        className="pl-8"
        value={input}
        onChange={(e) => {
          inputValueRef.current = e.target.value;
          setInput(e.target.value);
        }}
        onKeyDown={(e) => {
          if (e.key === "Enter") {
            e.preventDefault();
            void onEnter();
          }
        }}
      />
      {current && (
        <div className="absolute z-20 mt-1 w-full overflow-hidden rounded-lg border bg-popover text-popover-foreground shadow-md">
          {current.error ? (
            <p className="p-3 text-sm text-destructive">{current.error}</p>
          ) : current.products.length === 0 ? (
            <p className="p-3 text-sm text-muted-foreground">Produk tidak ditemukan.</p>
          ) : (
            <ul className="max-h-64 overflow-y-auto">
              {current.products.map((p) => (
                <li key={p.id}>
                  <button
                    type="button"
                    className="flex w-full items-center justify-between gap-3 px-3 py-2 text-left text-sm hover:bg-accent focus-visible:bg-accent focus-visible:outline-none"
                    onClick={() => pick(p)}
                  >
                    <span className="font-medium">{p.name}</span>
                    <span className="font-mono text-xs text-muted-foreground">{p.sku}</span>
                  </button>
                </li>
              ))}
            </ul>
          )}
        </div>
      )}
    </div>
  );
}
