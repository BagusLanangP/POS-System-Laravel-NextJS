"use client";

import { Receipt } from "@/components/kasir/receipt";
import type { Sale } from "@/lib/api";
import { printDocument } from "@/lib/print";
import { getPaperWidth } from "@/lib/printer-settings";

/**
 * Cetak struk lewat dialog print browser. Dengan Chrome --kiosk-printing
 * struk langsung keluar ke printer default tanpa dialog.
 */
export function printReceipt(sale: Sale, opts: { reprint: boolean }): void {
  const width = getPaperWidth();
  printDocument(
    <Receipt sale={sale} reprint={opts.reprint} paperWidth={width} />,
    `size: ${width}mm auto; margin: 0;`,
  );
}
