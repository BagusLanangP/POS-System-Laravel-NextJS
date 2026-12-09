"use client";

import { useEffect, useRef, useState } from "react";
import { SearchIcon } from "lucide-react";
import { Input } from "@/components/ui/input";
import { api, type Product } from "@/lib/api";

interface ProductPickerProps {
  onPick: (product: Product) => void;
  autoFocus?: boolean;
  disabled?: boolean;
}

interface Found {
  /** "type": hasil ketikan (tampil selama teks sama); "enter": hasil Enter (kolom sudah dikosongkan). */
  source: "type" | "enter";
  query: string;
  products: Product[];
  error: string | null;
}

/** Cari produk (ketik atau scan barcode lalu Enter). Setelah memilih, kolom dikosongkan dan tetap fokus. */
export function ProductPicker({ onPick, autoFocus, disabled }: ProductPickerProps) {
  const [input, setInput] = useState("");
  const [query, setQuery] = useState("");
  const [found, setFound] = useState<Found | null>(null);
  const inputRef = useRef<HTMLInputElement>(null);
  const requestId = useRef(0);
  const onPickRef = useRef(onPick);

  useEffect(() => {
    onPickRef.current = onPick;
  });

  // Fokus kembali setelah picker diaktifkan lagi (mis. selesai menyimpan), bukan saat mount.
  const wasDisabled = useRef(disabled);
  useEffect(() => {
    if (wasDisabled.current && !disabled) inputRef.current?.focus();
    wasDisabled.current = disabled;
  }, [disabled]);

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
        if (!cancelled) setFound({ source: "type", query, products: data, error: null });
      })
      .catch((e: Error) => {
        if (!cancelled) setFound({ source: "type", query, products: [], error: e.message });
      });
    return () => {
      cancelled = true;
    };
  }, [query]);

  function pick(product: Product) {
    onPickRef.current(product);
    setFound(null);
    inputRef.current?.focus();
  }

  async function onEnter() {
    const text = input.trim();
    if (!text) return;
    // Kosongkan kolom sekarang: scan berikutnya tidak boleh menyambung ke teks ini.
    // Setiap Enter diselesaikan sendiri-sendiri, jadi tidak ada scan yang hilang.
    const id = ++requestId.current;
    setInput("");
    setQuery("");
    setFound(null);
    try {
      const { data } = await api.products({ search: text, is_active: 1, per_page: 10 });
      if (data.length === 1) {
        pick(data[0]);
      } else if (id === requestId.current) {
        setFound({ source: "enter", query: text, products: data, error: null });
      }
    } catch (e) {
      if (id === requestId.current) {
        setFound({
          source: "enter",
          query: text,
          products: [],
          error: e instanceof Error ? e.message : "Gagal mencari produk.",
        });
      }
    }
  }

  const current = found && (found.source === "enter" || found.query === input.trim()) ? found : null;

  return (
    <div className="relative">
      <SearchIcon className="pointer-events-none absolute top-1/2 left-2.5 size-4 -translate-y-1/2 text-muted-foreground" />
      <Input
        ref={inputRef}
        aria-label="Cari produk"
        autoFocus={autoFocus}
        disabled={disabled}
        autoComplete="off"
        placeholder="Scan barcode atau cari nama/SKU lalu Enter…"
        className="pl-8"
        value={input}
        onChange={(e) => {
          setInput(e.target.value);
          setFound((f) => (f?.source === "enter" ? null : f));
        }}
        onKeyDown={(e) => {
          if (e.key === "Enter" && !e.nativeEvent.isComposing) {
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
            <p className="p-3 text-sm text-muted-foreground">{current.source === "enter" ? `Produk "${current.query}" tidak ditemukan.` : "Produk tidak ditemukan."}</p>
          ) : (
            <ul className="max-h-64 overflow-y-auto">
              {current.products.map((p) => (
                <li key={p.id}>
                  <button
                    type="button"
                    className="flex w-full items-center justify-between gap-3 px-3 py-2 text-left text-sm hover:bg-accent focus-visible:bg-accent focus-visible:outline-none"
                    onClick={() => {
                      setInput("");
                      setQuery("");
                      pick(p);
                    }}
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
