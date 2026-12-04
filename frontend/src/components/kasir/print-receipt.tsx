"use client";

import { flushSync } from "react-dom";
import { createRoot, type Root } from "react-dom/client";
import { Receipt } from "@/components/kasir/receipt";
import type { Sale } from "@/lib/api";
import { getPaperWidth } from "@/lib/printer-settings";

const ROOT_ID = "receipt-print-root";
const STYLE_ID = "receipt-print-page";

let root: Root | null = null;

function container(): HTMLElement {
  let el = document.getElementById(ROOT_ID);
  if (!el) {
    el = document.createElement("div");
    el.id = ROOT_ID;
    document.body.appendChild(el);
    root = createRoot(el);
  }
  return el;
}

/**
 * Cetak struk lewat dialog print browser. Hanya #receipt-print-root yang
 * tercetak (lihat @media print di globals.css). Dengan Chrome
 * --kiosk-printing struk langsung keluar ke printer default tanpa dialog.
 */
export function printReceipt(sale: Sale, opts: { reprint: boolean }): void {
  const width = getPaperWidth();
  container();

  let style = document.getElementById(STYLE_ID);
  if (!style) {
    style = document.createElement("style");
    style.id = STYLE_ID;
    document.head.appendChild(style);
  }
  style.textContent = `@page { size: ${width}mm auto; margin: 0; }`;

  flushSync(() => root?.render(<Receipt sale={sale} reprint={opts.reprint} paperWidth={width} />));
  window.print();
}
