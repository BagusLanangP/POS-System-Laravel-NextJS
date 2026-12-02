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
  qty: number;
}

interface CartState {
  items: CartItem[];
  /** Produk terakhir yang di-scan, untuk disorot di tabel */
  lastProductId: number | null;
}

type Action =
  | { type: "add"; product: LookupResult; qty: number }
  | { type: "setQty"; productId: number; qty: number }
  | { type: "remove"; productId: number }
  | { type: "clear" };

export const MAX_QTY = 9999;

function reducer(state: CartState, action: Action): CartState {
  switch (action.type) {
    case "add": {
      const { product, qty } = action;
      const existing = state.items.find((item) => item.productId === product.product_id);
      if (existing) {
        return {
          lastProductId: product.product_id,
          items: state.items.map((item) =>
            item.productId === product.product_id
              ? { ...item, qty: Math.min(item.qty + qty, MAX_QTY), price: product.price }
              : item,
          ),
        };
      }
      return {
        lastProductId: product.product_id,
        items: [
          ...state.items,
          {
            productId: product.product_id,
            sku: product.sku,
            name: product.name,
            unit: product.unit,
            barcode: product.barcode,
            price: product.price,
            qty: Math.min(qty, MAX_QTY),
          },
        ],
      };
    }
    case "setQty":
      if (action.qty <= 0) {
        return { ...state, items: state.items.filter((item) => item.productId !== action.productId) };
      }
      return {
        ...state,
        items: state.items.map((item) =>
          item.productId === action.productId ? { ...item, qty: Math.min(action.qty, MAX_QTY) } : item,
        ),
      };
    case "remove":
      return { ...state, items: state.items.filter((item) => item.productId !== action.productId) };
    case "clear":
      return { items: [], lastProductId: null };
  }
}

export function useCart() {
  const [state, dispatch] = useReducer(reducer, { items: [], lastProductId: null });

  const add = useCallback((product: LookupResult, qty = 1) => dispatch({ type: "add", product, qty }), []);
  const setQty = useCallback((productId: number, qty: number) => dispatch({ type: "setQty", productId, qty }), []);
  const remove = useCallback((productId: number) => dispatch({ type: "remove", productId }), []);
  const clear = useCallback(() => dispatch({ type: "clear" }), []);

  const totals = useMemo(
    () => ({
      itemCount: state.items.reduce((sum, item) => sum + item.qty, 0),
      total: state.items.reduce((sum, item) => sum + item.price * item.qty, 0),
    }),
    [state.items],
  );

  return { items: state.items, lastProductId: state.lastProductId, ...totals, add, setQty, remove, clear };
}
