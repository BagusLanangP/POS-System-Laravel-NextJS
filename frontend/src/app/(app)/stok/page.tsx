"use client";

import { Loader2Icon } from "lucide-react";
import { useState } from "react";
import { OpnameTab } from "@/components/stok/opname-tab";
import { ReceiptTab } from "@/components/stok/receipt-tab";
import { StockTab } from "@/components/stok/stock-tab";
import { Separator } from "@/components/ui/separator";
import { SidebarTrigger } from "@/components/ui/sidebar";
import { useAuth } from "@/lib/auth";
import { useOutlet } from "@/lib/outlet";
import { canManageStock } from "@/lib/permissions";
import { cn } from "@/lib/utils";

type TabKey = "stock" | "receipt" | "opname";

export default function StokPage() {
  return (
    <div className="flex h-full flex-col">
      <header className="flex h-14 shrink-0 items-center gap-2 border-b px-4">
        <SidebarTrigger className="-ml-1" />
        <Separator orientation="vertical" className="mr-1 data-vertical:h-4 data-vertical:self-center" />
        <h1 className="font-semibold">Stok</h1>
      </header>
      <StockScreen />
    </div>
  );
}

function StockScreen() {
  const { user } = useAuth();
  const { outlet, missing } = useOutlet();
  const canManage = canManageStock(user?.role);
  const [tab, setTab] = useState<TabKey>("stock");
  // Tab dipasang saat pertama dibuka dan tetap terpasang, supaya isian form tidak hilang saat pindah tab.
  const [visited, setVisited] = useState<TabKey[]>(["stock"]);
  const [stockRefresh, setStockRefresh] = useState(0);

  if (!outlet) {
    return (
      <div className="flex flex-1 items-center justify-center p-6 text-muted-foreground">
        {missing ? "Gerai belum tersedia." : <Loader2Icon className="size-6 animate-spin" />}
      </div>
    );
  }

  function selectTab(next: TabKey) {
    if (next === "stock" && tab !== "stock") setStockRefresh((n) => n + 1); // tampilkan stok terbaru
    setVisited((v) => (v.includes(next) ? v : [...v, next]));
    setTab(next);
  }

  const tabs: { key: TabKey; label: string }[] = [{ key: "stock", label: "Stok" }];
  if (canManage) {
    tabs.push({ key: "receipt", label: "Barang masuk" }, { key: "opname", label: "Stok opname" });
  }
  const active = tabs.some((t) => t.key === tab) ? tab : "stock";

  return (
    <div className="flex min-h-0 flex-1 flex-col gap-4 p-4">
      <div role="tablist" aria-label="Bagian stok" className="flex gap-1 border-b">
        {tabs.map((t) => (
          <button
            key={t.key}
            type="button"
            role="tab"
            aria-selected={active === t.key}
            onClick={() => selectTab(t.key)}
            className={cn(
              "-mb-px border-b-2 px-3 py-2 text-sm font-medium transition-colors",
              active === t.key
                ? "border-primary text-foreground"
                : "border-transparent text-muted-foreground hover:text-foreground",
            )}
          >
            {t.label}
          </button>
        ))}
      </div>
      <div className="min-h-0 flex-1 text-muted-foreground">
        <div role="tabpanel" hidden={active !== "stock"} className="h-full">
          <StockTab key={outlet.id} outletId={outlet.id} canManage={canManage} refreshToken={stockRefresh} />
        </div>
        {canManage && visited.includes("receipt") && (
          <div role="tabpanel" hidden={active !== "receipt"} className="h-full">
            <ReceiptTab key={outlet.id} outletId={outlet.id} canManage={canManage} />
          </div>
        )}
        {canManage && visited.includes("opname") && (
          <div role="tabpanel" hidden={active !== "opname"} className="h-full">
            <OpnameTab key={outlet.id} outletId={outlet.id} canManage={canManage} />
          </div>
        )}
      </div>
    </div>
  );
}
