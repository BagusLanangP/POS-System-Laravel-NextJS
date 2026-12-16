"use client";

import { useCallback, useState } from "react";
import type { CartItem } from "@/components/kasir/use-cart";

/**
 * Transaksi yang ditahan (hold): pelanggan lupa dompet atau mau ambil barang
 * lagi, sementara antrean di belakangnya dilayani dulu.
 *
 * Disimpan di localStorage per user di PC kasir, bukan di server: tahanan
 * hanya hidup beberapa menit dan tidak memengaruhi stok atau laporan. Harga
 * di sini hanya untuk tampilan; saat dibayar, server menghitung ulang.
 */
export interface HeldCart {
  id: string;
  /** Shift saat ditahan; dipakai untuk mencatat kalau tahanan dibuang. */
  shiftId: number;
  note: string;
  items: CartItem[];
  heldAt: string;
}

export const MAX_HELD = 5;
const key = (userId: number) => `pos.heldCarts.${userId}`;

function load(userId: number): HeldCart[] {
  try {
    const raw = localStorage.getItem(key(userId));
    return raw ? (JSON.parse(raw) as HeldCart[]) : [];
  } catch {
    return [];
  }
}

function save(userId: number, carts: HeldCart[]): void {
  try {
    if (carts.length === 0) localStorage.removeItem(key(userId));
    else localStorage.setItem(key(userId), JSON.stringify(carts));
  } catch {
    // Penyimpanan diblokir: tahanan tetap ada selama halaman tidak di-refresh.
  }
}

export function heldTotal(cart: HeldCart): number {
  return cart.items.reduce((sum, item) => sum + (item.price - (item.discount ?? 0)) * item.qty, 0);
}

export function useHeldCarts(userId: number) {
  const [carts, setCarts] = useState<HeldCart[]>(() => load(userId));

  const update = useCallback(
    (next: (current: HeldCart[]) => HeldCart[]) => {
      setCarts((current) => {
        const result = next(current);
        save(userId, result);
        return result;
      });
    },
    [userId],
  );

  const hold = useCallback(
    (shiftId: number, items: CartItem[], note: string) => {
      const held: HeldCart = { id: crypto.randomUUID(), shiftId, note: note.trim(), items, heldAt: new Date().toISOString() };
      update((current) => [...current, held]);
    },
    [update],
  );

  /** Keluarkan dari daftar tahanan (dilanjutkan atau dibuang). */
  const take = useCallback(
    (id: string) => {
      update((current) => current.filter((cart) => cart.id !== id));
    },
    [update],
  );

  return { carts, hold, take };
}
