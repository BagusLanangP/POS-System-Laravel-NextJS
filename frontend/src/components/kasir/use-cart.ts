"use client";

import { useCallback, useMemo, useReducer } from "react";
import type { LookupResult } from "@/lib/api";

export interface CartItem {
  productId: number;
  sku: string;
  name: string;
  unit: string;
  barcode: string | null;
  price: number;
  /** Potongan promo per unit. Kosong pada keranjang tertunda yang disimpan versi lama. */
  discount?: number;
  qty: number;
}

interface CartState {
  items: CartItem[];
  /**
   * Baris yang sedang dipilih (disorot di tabel). Otomatis pindah ke barang yang
   * baru di-scan, dan bisa dipindah dengan panah atas/bawah.
   */
  selectedId: number | null;
}

type Action =
  | { type: "add"; product: LookupResult; qty: number }
  | { type: "setQty"; productId: number; qty: number }
  | { type: "remove"; productId: number }
  | { type: "select"; productId: number }
  | { type: "moveSelection"; delta: number }
  | { type: "adjustSelectedQty"; delta: number }
  | { type: "removeSelected" }
  | { type: "clear" };

export const MAX_QTY = 9999;

/** Hapus satu baris; kalau baris itu sedang dipilih, pilihan pindah ke baris di bawahnya (atau di atasnya kalau baris terakhir). */
function withoutItem(state: CartState, productId: number): CartState {
  const index = state.items.findIndex((item) => item.productId === productId);
  if (index === -1) return state;
  const items = state.items.filter((item) => item.productId !== productId);
  if (state.selectedId !== productId) return { ...state, items };
  const next = items[Math.min(index, items.length - 1)];
  return { items, selectedId: next?.productId ?? null };
}

function reducer(state: CartState, action: Action): CartState {
  switch (action.type) {
    case "add": {
      const { product, qty } = action;
      const existing = state.items.find((item) => item.productId === product.product_id);
      if (existing) {
        return {
          selectedId: product.product_id,
          items: state.items.map((item) =>
            item.productId === product.product_id
              ? {
                  ...item,
                  qty: Math.min(item.qty + qty, MAX_QTY),
                  price: product.price,
                  discount: product.promo?.discount_amount ?? 0,
                }
              : item,
          ),
        };
      }
      return {
        selectedId: product.product_id,
        items: [
          ...state.items,
          {
            productId: product.product_id,
            sku: product.sku,
            name: product.name,
            unit: product.unit,
            barcode: product.barcode,
            price: product.price,
            discount: product.promo?.discount_amount ?? 0,
            qty: Math.min(qty, MAX_QTY),
          },
        ],
      };
    }
    case "setQty":
      if (action.qty <= 0) return withoutItem(state, action.productId);
      return {
        ...state,
        items: state.items.map((item) =>
          item.productId === action.productId ? { ...item, qty: Math.min(action.qty, MAX_QTY) } : item,
        ),
      };
    case "remove":
      return withoutItem(state, action.productId);
    case "select":
      return state.items.some((item) => item.productId === action.productId)
        ? { ...state, selectedId: action.productId }
        : state;
    case "moveSelection": {
      if (state.items.length === 0) return state;
      const current = state.items.findIndex((item) => item.productId === state.selectedId);
      // Belum ada pilihan: panah atas mulai dari baris terakhir, panah bawah dari baris pertama.
      const start = current === -1 ? (action.delta < 0 ? state.items.length : -1) : current;
      const index = Math.max(0, Math.min(state.items.length - 1, start + action.delta));
      return { ...state, selectedId: state.items[index].productId };
    }
    // Dihitung dari state terbaru, jadi tombol yang ditekan cepat atau ditahan tetap terhitung semua.
    case "adjustSelectedQty": {
      const selected = state.items.find((item) => item.productId === state.selectedId);
      if (!selected) return state;
      return reducer(state, { type: "setQty", productId: selected.productId, qty: selected.qty + action.delta });
    }
    case "removeSelected":
      return state.selectedId === null ? state : withoutItem(state, state.selectedId);
    case "clear":
      return { items: [], selectedId: null };
  }
}

/** `initialItems`: keranjang yang dipulihkan dari checkout tertunda setelah refresh. */
export function useCart(initialItems: CartItem[] = []) {
  const [state, dispatch] = useReducer(reducer, {
    items: initialItems,
    selectedId: initialItems.at(-1)?.productId ?? null,
  });

  const add = useCallback((product: LookupResult, qty = 1) => dispatch({ type: "add", product, qty }), []);
  const setQty = useCallback((productId: number, qty: number) => dispatch({ type: "setQty", productId, qty }), []);
  const remove = useCallback((productId: number) => dispatch({ type: "remove", productId }), []);
  const select = useCallback((productId: number) => dispatch({ type: "select", productId }), []);
  const moveSelection = useCallback((delta: number) => dispatch({ type: "moveSelection", delta }), []);
  const adjustSelectedQty = useCallback((delta: number) => dispatch({ type: "adjustSelectedQty", delta }), []);
  const removeSelected = useCallback(() => dispatch({ type: "removeSelected" }), []);
  const clear = useCallback(() => dispatch({ type: "clear" }), []);

  const totals = useMemo(() => {
    const subtotal = state.items.reduce((sum, item) => sum + item.price * item.qty, 0);
    // Hanya untuk tampilan; total resmi dihitung server saat bayar.
    const discount = state.items.reduce((sum, item) => sum + (item.discount ?? 0) * item.qty, 0);
    const total = subtotal - discount;
    return {
      itemCount: state.items.reduce((sum, item) => sum + item.qty, 0),
      subtotal,
      discount,
      total,
    };
  }, [state.items]);

  const selectedItem = state.items.find((item) => item.productId === state.selectedId) ?? null;

  return {
    items: state.items,
    selectedId: state.selectedId,
    selectedItem,
    ...totals,
    add,
    setQty,
    remove,
    select,
    moveSelection,
    adjustSelectedQty,
    removeSelected,
    clear,
  };
}
