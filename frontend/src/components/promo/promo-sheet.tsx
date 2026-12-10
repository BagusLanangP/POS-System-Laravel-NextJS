"use client";

import { useState } from "react";
import { Loader2Icon } from "lucide-react";
import { toast } from "sonner";
import { RupiahInput } from "@/components/kasir/rupiah-input";
import { fieldErrors } from "@/components/produk/product-sheet";
import { ProductPicker } from "@/components/promo/product-picker";
import { endOfDay, lastDay, startOfDay, toDateInput } from "@/components/promo/promo-dates";
import { Button } from "@/components/ui/button";
import { Input } from "@/components/ui/input";
import { Label } from "@/components/ui/label";
import { NativeSelect } from "@/components/ui/native-select";
import { Sheet, SheetContent, SheetDescription, SheetFooter, SheetHeader, SheetTitle } from "@/components/ui/sheet";
import { api, type Outlet, type ProductListItem, type Promo, type PromoType } from "@/lib/api";
import { formatRupiah } from "@/lib/format";

interface PromoSheetProps {
  open: boolean;
  onOpenChange: (open: boolean) => void;
  /** null = promo baru. */
  promo: Promo | null;
  outlet: Outlet | null;
  /** Hanya admin yang boleh membuat promo untuk semua gerai. */
  isAdmin: boolean;
  onSaved: () => void;
}

interface FormState {
  product: ProductListItem | null;
  allOutlets: boolean;
  type: PromoType;
  value: number;
  start: string;
  end: string;
}

function initialForm(promo: Promo | null, isAdmin: boolean): FormState {
  const today = toDateInput(new Date());
  if (!promo) return { product: null, allOutlets: isAdmin, type: "percent", value: 0, start: today, end: today };
  return {
    product: { ...promo.product, unit: "", is_active: true },
    allOutlets: promo.outlet === null,
    type: promo.type,
    value: promo.value,
    start: toDateInput(new Date(promo.starts_at)),
    end: toDateInput(lastDay(promo.ends_at)),
  };
}

export function PromoSheet({ open, onOpenChange, promo, outlet, isAdmin, onSaved }: PromoSheetProps) {
  const [form, setForm] = useState<FormState>(() => initialForm(promo, isAdmin));
  const [errors, setErrors] = useState<Record<string, string>>({});
  const [busy, setBusy] = useState(false);

  const [wasOpen, setWasOpen] = useState(false);
  if (open !== wasOpen) {
    setWasOpen(open);
    if (open) {
      setForm(initialForm(promo, isAdmin));
      setErrors({});
    }
  }

  const editing = promo !== null;
  const price = form.product?.price;
  const discount =
    price == null || !form.value
      ? null
      : Math.min(price, form.type === "percent" ? Math.floor((price * form.value + 50) / 100) : form.value);

  function set<K extends keyof FormState>(key: K, value: FormState[K]) {
    setForm((f) => ({ ...f, [key]: value }));
    setErrors({});
  }

  async function submit(event: React.FormEvent) {
    event.preventDefault();
    const problems: Record<string, string> = {};
    if (!form.product) problems.product_id = "Pilih barangnya.";
    if (!form.value) problems.value = "Isi besar diskon.";
    if (!form.start) problems.starts_at = "Isi tanggal mulai.";
    if (!form.end) problems.ends_at = "Isi tanggal selesai.";
    else if (form.start && form.end < form.start) problems.ends_at = "Tidak boleh sebelum tanggal mulai.";
    setErrors(problems);
    if (!form.product || Object.keys(problems).length > 0) return;

    const terms = { type: form.type, value: form.value, starts_at: startOfDay(form.start), ends_at: endOfDay(form.end) };
    setBusy(true);
    try {
      if (promo) {
        await api.updatePromo(promo.id, terms);
      } else {
        await api.createPromo({
          ...terms,
          product_id: form.product.id,
          outlet_id: form.allOutlets ? null : (outlet?.id ?? null),
        });
      }
      toast.success("Promo tersimpan.");
      onSaved();
      onOpenChange(false);
    } catch (e) {
      setErrors(fieldErrors(e));
    } finally {
      setBusy(false);
    }
  }

  const error = (field: string) => errors[field] && <p className="text-xs text-destructive">{errors[field]}</p>;

  return (
    <Sheet open={open} onOpenChange={onOpenChange}>
      <SheetContent className="w-full gap-0 sm:max-w-md">
        <SheetHeader className="border-b">
          <SheetTitle>{editing ? "Ubah promo" : "Tambah promo"}</SheetTitle>
          <SheetDescription>Diskon per barang, otomatis terpotong saat di-scan.</SheetDescription>
        </SheetHeader>

        <form className="flex min-h-0 flex-1 flex-col" onSubmit={(e) => void submit(e)}>
          <div className="grid flex-1 content-start gap-4 overflow-auto p-4">
            <div className="grid gap-2">
              <Label htmlFor="promo-product">Barang</Label>
              {editing ? (
                <p className="text-sm font-medium">{promo.product.name}</p>
              ) : (
                <ProductPicker value={form.product} onChange={(p) => set("product", p)} outletId={outlet?.id} />
              )}
              {error("product_id")}
            </div>

            {isAdmin && !editing && outlet && (
              <div className="grid gap-2">
                <Label htmlFor="promo-scope">Berlaku di</Label>
                <NativeSelect
                  id="promo-scope"
                  className="w-full"
                  value={form.allOutlets ? "all" : "one"}
                  onChange={(e) => set("allOutlets", e.target.value === "all")}
                >
                  <option value="all">Semua gerai</option>
                  <option value="one">
                    {outlet.code} · {outlet.name}
                  </option>
                </NativeSelect>
              </div>
            )}

            <div className="grid gap-2">
              <Label htmlFor="promo-type">Jenis diskon</Label>
              <NativeSelect
                id="promo-type"
                className="w-full"
                value={form.type}
                onChange={(e) => {
                  setForm((f) => ({ ...f, type: e.target.value as PromoType, value: 0 }));
                  setErrors({});
                }}
              >
                <option value="percent">Persen (%)</option>
                <option value="nominal">Potongan rupiah</option>
              </NativeSelect>
            </div>

            <div className="grid gap-2">
              <Label htmlFor="promo-value">{form.type === "percent" ? "Diskon (%)" : "Potongan per barang"}</Label>
              {form.type === "percent" ? (
                <Input
                  id="promo-value"
                  inputMode="numeric"
                  autoComplete="off"
                  placeholder="10"
                  value={form.value || ""}
                  onChange={(e) => set("value", Math.min(100, Number(e.target.value.replace(/\D/g, "")) || 0))}
                />
              ) : (
                <RupiahInput id="promo-value" value={form.value} onChange={(v) => set("value", v)} />
              )}
              {price != null && discount !== null && (
                <p className="text-xs text-muted-foreground">
                  Harga jadi {formatRupiah(price - discount)} (dari {formatRupiah(price)}).
                </p>
              )}
              {error("value")}
            </div>

            <div className="grid grid-cols-2 gap-3">
              <div className="grid content-start gap-2">
                <Label htmlFor="promo-start">Mulai</Label>
                <Input id="promo-start" type="date" value={form.start} onChange={(e) => set("start", e.target.value)} />
                {error("starts_at")}
              </div>
              <div className="grid content-start gap-2">
                <Label htmlFor="promo-end">Sampai</Label>
                <Input id="promo-end" type="date" min={form.start} value={form.end} onChange={(e) => set("end", e.target.value)} />
                {error("ends_at")}
              </div>
            </div>

            {errors._form && <p className="text-sm text-destructive">{errors._form}</p>}
          </div>

          <SheetFooter className="flex-row justify-end border-t">
            <Button type="submit" disabled={busy}>
              {busy && <Loader2Icon className="animate-spin" />}
              Simpan
            </Button>
          </SheetFooter>
        </form>
      </SheetContent>
    </Sheet>
  );
}
