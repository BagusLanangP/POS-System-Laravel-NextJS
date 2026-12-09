import { formatNumber } from "@/lib/format";
import { cn } from "@/lib/utils";

export type OpnameItemStatus = "match" | "over" | "short";

const LABEL: Record<OpnameItemStatus, string> = { match: "Cocok", over: "Lebih", short: "Kurang" };
const COLOR: Record<OpnameItemStatus, string> = {
  match: "text-emerald-600 dark:text-emerald-400",
  over: "text-sky-600 dark:text-sky-400",
  short: "text-destructive",
};

export function OpnameStatus({ status }: { status: OpnameItemStatus }) {
  return <span className={cn("font-medium", COLOR[status])}>{LABEL[status]}</span>;
}

export function signed(value: number): string {
  return value > 0 ? `+${formatNumber(value)}` : formatNumber(value);
}
