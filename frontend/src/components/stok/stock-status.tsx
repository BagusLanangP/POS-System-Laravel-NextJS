import { Badge } from "@/components/ui/badge";
import type { StockStatus } from "@/lib/api";
import { formatNumber } from "@/lib/format";
import { cn } from "@/lib/utils";

/** "" = semua status. */
export type StockView = StockStatus | "attention" | "";

export const ATTENTION: StockStatus[] = ["negative", "out", "critical"];

const STATUS: Record<StockStatus, { label: string; className: string; hint: string }> = {
  negative: {
    label: "Minus",
    className: "border-transparent bg-destructive text-white",
    hint: "Stok di bawah 0: ada barang masuk yang belum dicatat atau salah scan",
  },
  out: { label: "Habis", className: "border-transparent bg-destructive/10 text-destructive dark:bg-destructive/20", hint: "Stok 0 dan masih dijual" },
  critical: {
    label: "Kritis",
    className: "border-transparent bg-amber-100 text-amber-900 dark:bg-amber-500/20 dark:text-amber-200",
    hint: "Stok hanya cukup untuk 7 hari atau kurang, atau di bawah batas",
  },
  idle: { label: "Tidak bergerak", className: "border-border text-foreground", hint: "Ada stok, tetapi tidak terjual selama 60 hari" },
  empty: { label: "Kosong", className: "border-border text-muted-foreground", hint: "Stok 0 dan tidak dijual lagi" },
  safe: {
    label: "Aman",
    className: "border-transparent bg-emerald-100 text-emerald-900 dark:bg-emerald-500/20 dark:text-emerald-200",
    hint: "Stok cukup",
  },
};

export function StockStatusBadge({ status }: { status: StockStatus }) {
  return (
    <Badge variant="outline" className={STATUS[status].className} title={STATUS[status].hint}>
      {STATUS[status].label}
    </Badge>
  );
}

const VIEWS: { value: StockView; label: string }[] = [
  { value: "attention", label: "Perlu dicek" },
  ...(["negative", "out", "critical", "idle", "safe"] as const).map((value) => ({ value, label: STATUS[value].label })),
  { value: "", label: "Semua" },
];

interface StockViewTabsProps {
  value: StockView;
  counts: Record<StockStatus, number> | undefined;
  onChange: (value: StockView) => void;
}

export function StockViewTabs({ value, counts, onChange }: StockViewTabsProps) {
  const count = (view: StockView) => {
    if (!counts) return null;
    if (view === "") return Object.values(counts).reduce((sum, n) => sum + n, 0);
    if (view === "attention") return ATTENTION.reduce((sum, status) => sum + counts[status], 0);
    return counts[view];
  };

  return (
    <div role="group" aria-label="Status stok" className="flex max-w-full divide-x divide-border overflow-x-auto rounded-lg border bg-card">
      {VIEWS.map((view) => {
        const total = count(view.value);
        const active = view.value === value;
        return (
          <button
            key={view.value}
            type="button"
            aria-pressed={active}
            className={cn(
              "flex h-9 shrink-0 items-center gap-2 px-3 text-sm outline-none first:rounded-l-lg last:rounded-r-lg focus-visible:ring-3 focus-visible:ring-ring/50 focus-visible:ring-inset",
              active ? "bg-primary font-medium text-primary-foreground" : "hover:bg-muted",
            )}
            onClick={() => onChange(view.value)}
          >
            {view.label}
            {total !== null && (
              <span
                className={cn(
                  "min-w-5 rounded-full px-1.5 text-center text-xs leading-5 font-semibold tabular-nums",
                  active ? "bg-primary-foreground/20" : "bg-muted",
                )}
              >
                {formatNumber(total)}
              </span>
            )}
          </button>
        );
      })}
    </div>
  );
}

/** "4/hari", atau "0,3/hari" untuk barang yang lambat. */
export function formatDailySales(value: number | null | undefined): string {
  if (value == null) return "—";
  return value < 0.1 ? "<0,1/hari" : `${formatNumber(Math.round(value * 10) / 10)}/hari`;
}

export function formatDaysLeft(value: number | null | undefined): string {
  if (value == null) return "—";
  return value < 1 ? "<1 hari" : `±${formatNumber(Math.floor(value))} hari`;
}

export function formatLastCounted(iso: string | null | undefined): string {
  if (!iso) return "Belum pernah";
  const day = (date: Date) => Date.UTC(date.getFullYear(), date.getMonth(), date.getDate());
  const days = Math.round((day(new Date()) - day(new Date(iso))) / 86_400_000);
  return days <= 0 ? "Hari ini" : days === 1 ? "Kemarin" : `${formatNumber(days)} hari lalu`;
}
