"use client";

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
  const { outlet } = useOutlet();
  const canManage = canManageStock(user?.role);
  const [tab, setTab] = useState<TabKey>("stock");

  if (!outlet) {
    return (
      <div className="flex flex-1 items-center justify-center p-6 text-muted-foreground">
        Gerai belum tersedia.
      </div>
    );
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
            onClick={() => setTab(t.key)}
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
      <div role="tabpanel" className="min-h-0 flex-1 text-muted-foreground">
        {active === "stock" ? (
          <StockTab outletId={outlet.id} canManage={canManage} />
        ) : active === "receipt" ? (
          <ReceiptTab outletId={outlet.id} canManage={canManage} />
        ) : (
          <OpnameTab key={outlet.id} outletId={outlet.id} canManage={canManage} />
        )}
      </div>
    </div>
  );
}
