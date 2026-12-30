"use client";

import { Loader2Icon } from "lucide-react";
import { useRouter } from "next/navigation";
import { useState } from "react";
import { OpnameTab } from "@/components/stok/opname-tab";
import { ReceiptTab } from "@/components/stok/receipt-tab";
import { StockTab } from "@/components/stok/stock-tab";
import { ThemeToggle } from "@/components/theme-toggle";
import { Separator } from "@/components/ui/separator";
import { SidebarTrigger } from "@/components/ui/sidebar";
import type { StockBalance } from "@/lib/api";
import { useAuth } from "@/lib/auth";
import { useOutlet } from "@/lib/outlet";
import { canManageStock } from "@/lib/permissions";

export type StockSection = "stock" | "receipt" | "opname";

const TITLES: Record<StockSection, string> = {
  stock: "Stok",
  receipt: "Barang masuk",
  opname: "Stok opname",
};

/** Bagian stok yang cocok dengan alamat halaman, atau null kalau bukan halaman stok. */
export function stockSectionFor(pathname: string): StockSection | null {
  if (pathname === "/produk/stok") return "stock";
  if (pathname === "/produk/barang-masuk") return "receipt";
  if (pathname === "/produk/opname") return "opname";
  return null;
}

interface StockWorkspaceProps {
  /** Bagian yang sedang dibuka; null = pengguna ada di halaman lain (isian form tetap disimpan). */
  section: StockSection | null;
}

/**
 * Tiga halaman stok (Stok, Barang masuk, Stok opname) dirender di sini, bukan di page.tsx masing-masing,
 * supaya form yang setengah terisi tidak hilang saat pengguna pindah menu. Bagian dipasang saat pertama
 * dibuka dan tetap terpasang; yang tidak aktif hanya disembunyikan.
 */
export function StockWorkspace({ section }: StockWorkspaceProps) {
  const { user } = useAuth();
  const { outlet, missing } = useOutlet();
  const canManage = canManageStock(user?.role);

  const router = useRouter();
  /** Barang yang dipilih di Stok dan belum diterima form opname. */
  const [incoming, setIncoming] = useState<StockBalance[] | null>(null);
  const [visited, setVisited] = useState<StockSection[]>(section ? [section] : []);
  const [stockRefresh, setStockRefresh] = useState(0);
  const [receiptRefresh, setReceiptRefresh] = useState(0);
  const [previous, setPrevious] = useState<StockSection | null>(section);

  // Menyesuaikan state saat bagian berganti (bukan lewat effect). Masuk ke Stok = tampilkan stok terbaru;
  // masuk ke Barang masuk = tampilkan supplier terbaru.
  if (section !== previous) {
    setPrevious(section);
    if (section) {
      setVisited((v) => (v.includes(section) ? v : [...v, section]));
      if (section === "stock") setStockRefresh((n) => n + 1);
      if (section === "receipt") setReceiptRefresh((n) => n + 1);
    }
  }

  const active = section;
  const forbidden = active !== null && active !== "stock" && !canManage;

  return (
    <div hidden={active === null} className="h-full">
      <div className="flex h-full flex-col">
        <header className="flex h-14 shrink-0 items-center gap-2 border-b bg-card px-4">
          <SidebarTrigger className="-ml-1" />
          <Separator orientation="vertical" className="mr-1 data-vertical:h-4 data-vertical:self-center" />
          <h1 className="font-semibold">{active ? TITLES[active] : "Stok"}</h1>
          <div className="ml-auto">
            <ThemeToggle />
          </div>
        </header>
        {!outlet ? (
          <div className="flex flex-1 items-center justify-center p-6 text-muted-foreground">
            {missing ? "Gerai belum tersedia." : <Loader2Icon className="size-6 animate-spin" />}
          </div>
        ) : forbidden ? (
          <div className="flex flex-1 items-center justify-center p-6 text-muted-foreground">
            Halaman ini untuk admin dan kepala toko.
          </div>
        ) : (
          <div className="flex min-h-0 flex-1 flex-col gap-4 p-4">
            <div className="min-h-0 flex-1 text-muted-foreground">
              {visited.includes("stock") && (
                <div role="region" aria-label="Stok" hidden={active !== "stock"} className="h-full">
                  <StockTab
                    key={outlet.id}
                    outletId={outlet.id}
                    canManage={canManage}
                    refreshToken={stockRefresh}
                    onCreateOpname={(products) => {
                      setIncoming(products);
                      router.push("/produk/opname");
                    }}
                  />
                </div>
              )}
              {canManage && visited.includes("receipt") && (
                <div role="region" aria-label="Barang masuk" hidden={active !== "receipt"} className="h-full">
                  <ReceiptTab
                    key={outlet.id}
                    outletId={outlet.id}
                    canManage={canManage}
                    refreshToken={receiptRefresh}
                  />
                </div>
              )}
              {canManage && visited.includes("opname") && (
                <div role="region" aria-label="Stok opname" hidden={active !== "opname"} className="h-full">
                  <OpnameTab
                    key={outlet.id}
                    outletId={outlet.id}
                    canManage={canManage}
                    incoming={incoming}
                    onIncomingTaken={() => setIncoming(null)}
                  />
                </div>
              )}
            </div>
          </div>
        )}
      </div>
    </div>
  );
}
