"use client";

import { useCallback, useEffect, useState } from "react";
import { api, type Shift } from "@/lib/api";

export interface CloseResult {
  expected_cash: number;
  counted_cash: number;
  difference: number;
  /** Ringkasan barang dihapus di shift ini; null kalau gagal dimuat. */
  removals: { removal_count: number; cancel_count: number; removal_total: number } | null;
  /** Kas masuk/keluar di luar penjualan; null kalau gagal dimuat. */
  otherCash: { in: number; out: number } | null;
}

/**
 * Shift kasir yang sedang aktif. `enabled` false untuk role selain kasir
 * (mereka tidak membuka shift), supaya tidak ada request sia-sia.
 */
export function useShift(enabled: boolean) {
  const [shift, setShift] = useState<Shift | null>(null);
  const [loading, setLoading] = useState(enabled);
  const [error, setError] = useState<string | null>(null);

  const load = useCallback(
    () =>
      api
        .currentShift()
        .then(({ data }) => {
          setShift(data);
          setError(null);
        })
        .catch((e: unknown) => setError(e instanceof Error ? e.message : "Gagal memuat shift."))
        .finally(() => setLoading(false)),
    [],
  );

  useEffect(() => {
    if (!enabled) return;
    api
      .currentShift()
      .then(({ data }) => setShift(data))
      .catch((e: unknown) => setError(e instanceof Error ? e.message : "Gagal memuat shift."))
      .finally(() => setLoading(false));
  }, [enabled]);

  const refresh = useCallback(async () => {
    setLoading(true);
    await load();
  }, [load]);

  const open = useCallback(async (openingCash: number) => {
    const { data } = await api.openShift(openingCash);
    setShift(data);
  }, []);

  const close = useCallback(
    async (countedCash: number, note?: string): Promise<CloseResult> => {
      if (!shift) throw new Error("Tidak ada shift yang terbuka.");
      const { data } = await api.closeShift(shift.id, countedCash, note);
      const summary = await api
        .shiftSummary(shift.id)
        .then((response) => response.data)
        .catch(() => null);
      return {
        removals: summary && {
          removal_count: summary.removal_count,
          cancel_count: summary.cancel_count,
          removal_total: summary.removal_total,
        },
        otherCash: summary && { in: summary.other_cash_in, out: summary.other_cash_out },
        expected_cash: data.expected_cash ?? 0,
        counted_cash: data.counted_cash ?? countedCash,
        difference: data.difference ?? 0,
      };
    },
    [shift],
  );

  /** Dipanggil setelah kasir melihat hasil tutup shift. */
  const clear = useCallback(() => setShift(null), []);

  return { shift, loading, error, refresh, open, close, clear };
}
