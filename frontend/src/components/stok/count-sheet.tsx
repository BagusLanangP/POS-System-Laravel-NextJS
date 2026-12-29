import { printDocument } from "@/lib/print";
import { formatNumber } from "@/lib/format";

interface CountSheetRow {
  product_id: number;
  sku: string;
  name: string;
  unit: string;
}

/** Lembar hitung untuk dibawa ke rak. Sengaja tanpa stok sistem supaya hitungan jujur. */
export function printCountSheet(reason: string, rows: CountSheetRow[]): void {
  const cell = "border border-black px-2 py-1.5 text-left";
  printDocument(
    <div className="bg-white text-sm text-black">
      <h1 className="text-lg font-semibold">Lembar hitung stok</h1>
      <p className="mb-3">
        {reason.trim() || "Stok opname"} · {new Date().toLocaleString("id-ID", { dateStyle: "long", timeStyle: "short" })} ·{" "}
        {formatNumber(rows.length)} produk
      </p>
      <table className="w-full border-collapse">
        <thead>
          <tr>
            <th className={cell}>No</th>
            <th className={cell}>SKU</th>
            <th className={cell}>Nama</th>
            <th className={cell}>Satuan</th>
            <th className={`${cell} w-32`}>Hasil hitung</th>
          </tr>
        </thead>
        <tbody>
          {rows.map((row, index) => (
            <tr key={row.product_id} className="break-inside-avoid">
              <td className={cell}>{index + 1}</td>
              <td className={cell}>{row.sku}</td>
              <td className={cell}>{row.name}</td>
              <td className={cell}>{row.unit}</td>
              <td className={cell} />
            </tr>
          ))}
        </tbody>
      </table>
      <p className="mt-4">Dihitung oleh: ______________________</p>
    </div>,
    "size: A4; margin: 12mm;",
  );
}
