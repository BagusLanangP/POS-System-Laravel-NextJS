/**
 * Tarif PPN yang sudah termasuk di harga jual (doc.md bagian 9: harga sudah
 * termasuk PPN, tanpa kolom pajak). Ubah di sini kalau tarifnya berubah.
 */
export const PPN_RATE_PERCENT = 11;

/**
 * Nilai PPN di dalam harga yang sudah termasuk PPN.
 * Contoh tarif 11%: harga 111 = DPP 100 + PPN 11, jadi PPN = harga × 11/111.
 * Hanya informasi untuk kasir; angka resmi di struk nanti dihitung server.
 */
export function includedPpn(amount: number): number {
  return Math.round((amount * PPN_RATE_PERCENT) / (100 + PPN_RATE_PERCENT));
}
