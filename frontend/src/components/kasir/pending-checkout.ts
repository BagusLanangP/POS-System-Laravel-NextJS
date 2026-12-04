import type { CartItem } from "@/components/kasir/use-cart";
import { ApiError, type CreateSaleBody, type SalePayment } from "@/lib/api";

/**
 * Checkout yang sudah dikirim tapi belum dikonfirmasi server. Disimpan di
 * localStorage supaya kalau respons hilang (jaringan putus, halaman di-refresh)
 * kasir mengirim ulang dengan client_uuid yang sama, dan server mengembalikan
 * transaksi yang sudah ada alih-alih mencatat dua kali.
 *
 * Disimpan per user: kasir lain yang login di PC yang sama tidak melihat
 * (dan tidak bisa mengirim) transaksi tertunda milik kasir sebelumnya.
 */
export interface PendingCheckout {
  clientUuid: string;
  userId: number;
  shiftId: number;
  items: CreateSaleBody["items"];
  payments: SalePayment[];
  /** Isi keranjang untuk ditampilkan lagi setelah refresh. */
  cart: CartItem[];
  createdAt: string;
}

const key = (userId: number) => `pos.pendingCheckout.${userId}`;

export function loadPending(userId: number): PendingCheckout | null {
  try {
    const raw = localStorage.getItem(key(userId));
    const pending = raw ? (JSON.parse(raw) as PendingCheckout) : null;
    return pending?.userId === userId ? pending : null;
  } catch {
    return null;
  }
}

export function savePending(pending: PendingCheckout): void {
  try {
    localStorage.setItem(key(pending.userId), JSON.stringify(pending));
  } catch {
    // Penyimpanan diblokir: perlindungan setelah refresh hilang, tapi kirim ulang di dialog tetap memakai UUID yang sama.
  }
}

export function clearPending(userId: number): void {
  try {
    localStorage.removeItem(key(userId));
  } catch {
    // abaikan
  }
}

/**
 * Server sudah menjawab dan menolak transaksi ini, jadi pasti tidak tersimpan:
 * checkout tertunda boleh dihapus. Error lain (jaringan, 5xx, 401 sesi habis,
 * 408, 429) belum pasti, jadi checkout tertunda tetap disimpan.
 */
export function isDefinitiveRejection(error: unknown): error is ApiError {
  return error instanceof ApiError && [400, 403, 404, 409, 422].includes(error.status);
}

export function toSaleBody(pending: PendingCheckout): CreateSaleBody {
  return { client_uuid: pending.clientUuid, items: pending.items, payments: pending.payments };
}
