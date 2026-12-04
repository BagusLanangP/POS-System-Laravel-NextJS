/** Lebar kertas printer struk, disimpan per PC kasir. */
export type PaperWidth = 58 | 80;

const KEY = "pos.paperWidth";

export function getPaperWidth(): PaperWidth {
  try {
    return localStorage.getItem(KEY) === "58" ? 58 : 80;
  } catch {
    return 80;
  }
}

export function setPaperWidth(width: PaperWidth): void {
  try {
    localStorage.setItem(KEY, String(width));
  } catch {
    // Penyimpanan diblokir: pakai default 80 mm.
  }
}
