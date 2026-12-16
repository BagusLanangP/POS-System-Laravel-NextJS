"use client";

import { useCallback, useEffect, useRef } from "react";
import { isDefinitiveRejection } from "@/components/kasir/pending-checkout";
import { api, type CartRemovalEvent } from "@/lib/api";

/**
 * Catatan barang yang dihapus dari keranjang, dikirim ke server di latar
 * belakang. Kasir tidak menunggu dan tidak melihat apa pun.
 *
 * Antrean disimpan di localStorage per user, jadi catatan tidak hilang saat
 * jaringan putus atau halaman di-refresh; dikirim lagi otomatis. Setiap
 * kejadian punya client_uuid, jadi kiriman ganda diabaikan server.
 */
interface QueuedRemoval {
  shiftId: number;
  event: CartRemovalEvent;
}

const MAX_BATCH = 200;
const RETRY_MS = 30_000;
const key = (userId: number) => `pos.cartRemovals.${userId}`;

function load(userId: number): QueuedRemoval[] {
  try {
    const raw = localStorage.getItem(key(userId));
    return raw ? (JSON.parse(raw) as QueuedRemoval[]) : [];
  } catch {
    return [];
  }
}

function save(userId: number, queue: QueuedRemoval[]): void {
  try {
    if (queue.length === 0) localStorage.removeItem(key(userId));
    else localStorage.setItem(key(userId), JSON.stringify(queue));
  } catch {
    // Penyimpanan diblokir: catatan tetap dicoba dikirim selama halaman terbuka.
  }
}

export type RemovalDraft = Omit<CartRemovalEvent, "client_uuid" | "occurred_at">;

export function useRemovalQueue(userId: number) {
  // Cadangan di memori kalau localStorage tidak bisa dipakai.
  const memory = useRef<QueuedRemoval[]>([]);
  const flushing = useRef(false);

  const read = useCallback(() => {
    const stored = load(userId);
    return stored.length > 0 ? stored : memory.current;
  }, [userId]);

  const write = useCallback(
    (queue: QueuedRemoval[]) => {
      memory.current = queue;
      save(userId, queue);
    },
    [userId],
  );

  const flush = useCallback(async () => {
    if (flushing.current || userId === 0) return;
    flushing.current = true;
    try {
      for (;;) {
        const queue = read();
        if (queue.length === 0) return;
        const shiftId = queue[0].shiftId;
        const batch = queue.filter((item) => item.shiftId === shiftId).slice(0, MAX_BATCH);
        try {
          await api.recordCartRemovals(
            shiftId,
            batch.map((item) => item.event),
          );
        } catch (error) {
          // Ditolak server (misalnya shift bukan milik user ini): dibuang supaya antrean tidak macet.
          // Error lain (jaringan, sesi habis): dicoba lagi nanti.
          if (!isDefinitiveRejection(error)) return;
        }
        const sent = new Set(batch.map((item) => item.event.client_uuid));
        write(read().filter((item) => !sent.has(item.event.client_uuid)));
      }
    } finally {
      flushing.current = false;
    }
  }, [userId, read, write]);

  const record = useCallback(
    (shiftId: number, drafts: RemovalDraft[]) => {
      if (drafts.length === 0) return;
      const occurredAt = new Date().toISOString();
      const added = drafts.map((draft) => ({
        shiftId,
        event: { ...draft, client_uuid: crypto.randomUUID(), occurred_at: occurredAt },
      }));
      write([...read(), ...added]);
      void flush();
    },
    [read, write, flush],
  );

  useEffect(() => {
    void flush();
    const timer = window.setInterval(() => void flush(), RETRY_MS);
    return () => window.clearInterval(timer);
  }, [flush]);

  return { record };
}
