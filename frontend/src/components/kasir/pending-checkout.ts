import type { CartItem } from "@/components/kasir/use-cart";
import type { CreateSaleBody, SalePayment } from "@/lib/api";

/**
 * Checkout yang sudah dikirim tapi belum dikonfirmasi server. Disimpan di
 * localStorage supaya kalau respons hilang (jaringan putus, halaman di-refresh)
 * kasir mengirim ulang dengan client_uuid yang sama, dan server mengembalikan
 * transaksi yang sudah ada alih-alih mencatat dua kali.
 */
export interface PendingCheckout {
  clientUuid: string;
  shiftId: number;
  items: CreateSaleBody["items"];
  payments: SalePayment[];
  /** Isi keranjang untuk ditampilkan lagi setelah refresh. */
  cart: CartItem[];
  createdAt: string;
}

const KEY = "pos.pendingCheckout";

export function loadPending(): PendingCheckout | null {
  try {
    const raw = localStorage.getItem(KEY);
    return raw ? (JSON.parse(raw) as PendingCheckout) : null;
  } catch {
    return null;
  }
}

export function savePending(pending: PendingCheckout): void {
  try {
    localStorage.setItem(KEY, JSON.stringify(pending));
  } catch {
    // Penyimpanan diblokir: perlindungan setelah refresh hilang, tapi kirim ulang di dialog tetap memakai UUID yang sama.
  }
}

export function clearPending(): void {
  try {
    localStorage.removeItem(KEY);
  } catch {
    // abaikan
  }
}

export function toSaleBody(pending: PendingCheckout): CreateSaleBody {
  return { client_uuid: pending.clientUuid, items: pending.items, payments: pending.payments };
}
