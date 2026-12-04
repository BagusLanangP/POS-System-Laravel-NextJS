"use client";

import { Input } from "@/components/ui/input";
import { cn } from "@/lib/utils";
import { formatNumber } from "@/lib/format";

interface RupiahInputProps {
  id: string;
  value: number;
  onChange: (value: number) => void;
  autoFocus?: boolean;
  disabled?: boolean;
  className?: string;
}

/** Input nominal Rupiah: hanya angka, ditampilkan dengan pemisah ribuan. */
export function RupiahInput({ id, value, onChange, autoFocus, disabled, className }: RupiahInputProps) {
  return (
    <div className="relative">
      <span className="pointer-events-none absolute top-1/2 left-3 -translate-y-1/2 text-muted-foreground">Rp</span>
      <Input
        id={id}
        autoFocus={autoFocus}
        disabled={disabled}
        inputMode="numeric"
        autoComplete="off"
        className={cn("h-12 pl-10 text-right text-xl font-semibold tabular-nums", className)}
        value={value ? formatNumber(value) : ""}
        placeholder="0"
        onChange={(e) => {
          const digits = e.target.value.replace(/\D/g, "").slice(0, 12);
          onChange(digits ? Number.parseInt(digits, 10) : 0);
        }}
      />
    </div>
  );
}
