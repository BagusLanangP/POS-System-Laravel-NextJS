const rupiah = new Intl.NumberFormat("id-ID", {
  style: "currency",
  currency: "IDR",
  maximumFractionDigits: 0,
});

const number = new Intl.NumberFormat("id-ID");

export function formatRupiah(value: number): string {
  return rupiah.format(value);
}

export function formatNumber(value: number): string {
  return number.format(value);
}

export const roleLabel: Record<string, string> = {
  owner: "Owner",
  admin: "Admin",
  store_head: "Kepala Toko",
  supervisor: "Supervisor",
  cashier: "Kasir",
};
