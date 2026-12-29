"use client";

import { flushSync } from "react-dom";
import { createRoot, type Root } from "react-dom/client";

const ROOT_ID = "print-root";
const STYLE_ID = "print-page";

let root: Root | null = null;

/**
 * Cetak satu dokumen lewat dialog print browser. Hanya #print-root yang tercetak
 * (lihat @media print di globals.css); isinya diganti setiap kali mencetak.
 */
export function printDocument(content: React.ReactNode, page: string): void {
  if (!document.getElementById(ROOT_ID)) {
    const el = document.createElement("div");
    el.id = ROOT_ID;
    document.body.appendChild(el);
    root = createRoot(el);
  }

  let style = document.getElementById(STYLE_ID);
  if (!style) {
    style = document.createElement("style");
    style.id = STYLE_ID;
    document.head.appendChild(style);
  }
  style.textContent = `@page { ${page} }`;

  flushSync(() => root?.render(content));
  window.print();
}
