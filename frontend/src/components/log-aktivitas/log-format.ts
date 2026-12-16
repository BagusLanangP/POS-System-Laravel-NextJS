const dateOnly = new Intl.DateTimeFormat("id-ID", { day: "numeric", month: "short", year: "numeric" });
const timeOnly = new Intl.DateTimeFormat("id-ID", { hour: "2-digit", minute: "2-digit", second: "2-digit" });
const dateTime = new Intl.DateTimeFormat("id-ID", {
  day: "numeric",
  month: "short",
  year: "numeric",
  hour: "2-digit",
  minute: "2-digit",
  second: "2-digit",
});

export function formatDateTime(iso: string): string {
  // id-ID memakai titik pada jam; samakan dengan kolom tabel (titik dua).
  return dateTime.format(new Date(iso)).replace(/(\d{2})\.(\d{2})\.(\d{2})$/, "$1:$2:$3");
}

export function formatDate(iso: string): string {
  return dateOnly.format(new Date(iso));
}

/** Jam saja, dengan titik dua (id-ID memakai titik) supaya mudah dibaca. */
export function formatTime(iso: string): string {
  return timeOnly.format(new Date(iso)).replaceAll(".", ":");
}

/** Nilai payload ditampilkan sebagai teks biasa (tidak pernah sebagai HTML). */
export function formatValue(value: unknown): string {
  if (value === null || value === undefined) return "—";
  if (typeof value === "string") return value;
  if (typeof value === "number" || typeof value === "boolean") return String(value);
  return JSON.stringify(value);
}

export function actorName(actor: { name: string; username: string } | null, action: string): string {
  if (actor) return actor.name;
  return action === "auth.login_failed" ? "(tidak dikenal)" : "Sistem";
}

const SUBJECT_LABEL: Record<string, string> = {
  shift: "Shift",
  sale: "Transaksi",
  product: "Produk",
  product_barcode: "Barcode",
  category: "Kategori",
  outlet: "Gerai",
  user: "Pengguna",
  promo: "Promo",
  stock_receipt: "Barang masuk",
  stock_opname: "Stok opname",
};

export function subjectText(type: string | null, id: number | null): string {
  if (!type) return "—";
  const label = SUBJECT_LABEL[type] ?? type;
  return id === null ? label : `${label} #${id}`;
}
