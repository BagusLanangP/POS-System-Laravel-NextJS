"use client";

import { useState } from "react";
import { Loader2Icon } from "lucide-react";
import { toast } from "sonner";
import { fieldErrors } from "@/components/produk/product-sheet";
import { Button } from "@/components/ui/button";
import { Input } from "@/components/ui/input";
import { Label } from "@/components/ui/label";
import { Sheet, SheetContent, SheetDescription, SheetFooter, SheetHeader, SheetTitle } from "@/components/ui/sheet";
import { api, type Supplier } from "@/lib/api";

const FIELDS = [
  { key: "name", label: "Nama", maxLength: 150 },
  { key: "phone", label: "Telepon (opsional)", maxLength: 50 },
  { key: "address", label: "Alamat (opsional)", maxLength: 255 },
  { key: "note", label: "Catatan (opsional)", maxLength: 1000 },
] as const;

type FormValues = Record<(typeof FIELDS)[number]["key"], string>;

interface SupplierSheetProps {
  open: boolean;
  onOpenChange: (open: boolean) => void;
  /** null = tambah supplier baru. */
  supplier: Supplier | null;
  onSaved: (supplier: Supplier) => void;
}

/** Dipakai halaman Supplier dan form Barang masuk. */
export function SupplierSheet({ open, onOpenChange, supplier, onSaved }: SupplierSheetProps) {
  const [values, setValues] = useState<FormValues>({ name: "", phone: "", address: "", note: "" });
  const [errors, setErrors] = useState<Record<string, string>>({});
  const [busy, setBusy] = useState(false);

  const [wasOpen, setWasOpen] = useState(false);
  if (open !== wasOpen) {
    setWasOpen(open);
    if (open) {
      setValues({
        name: supplier?.name ?? "",
        phone: supplier?.phone ?? "",
        address: supplier?.address ?? "",
        note: supplier?.note ?? "",
      });
      setErrors({});
    }
  }

  async function submit() {
    if (busy) return;
    if (!values.name.trim()) {
      setErrors({ name: "Nama wajib diisi." });
      return;
    }
    setBusy(true);
    setErrors({});
    try {
      const body = {
        name: values.name.trim(),
        phone: values.phone.trim() || null,
        address: values.address.trim() || null,
        note: values.note.trim() || null,
      };
      const { data } = supplier ? await api.updateSupplier(supplier.id, body) : await api.createSupplier(body);
      toast.success(`Supplier ${data.name} disimpan.`);
      onSaved(data);
      onOpenChange(false);
    } catch (e) {
      setErrors(fieldErrors(e));
    } finally {
      setBusy(false);
    }
  }

  return (
    <Sheet open={open} onOpenChange={(next) => !busy && onOpenChange(next)}>
      <SheetContent className="w-full gap-0 sm:max-w-md">
        <SheetHeader className="border-b">
          <SheetTitle>{supplier ? "Ubah supplier" : "Tambah supplier"}</SheetTitle>
          <SheetDescription>Supplier dipilih saat mencatat barang masuk.</SheetDescription>
        </SheetHeader>

        <form
          className="flex min-h-0 flex-1 flex-col"
          onSubmit={(e) => {
            e.preventDefault();
            void submit();
          }}
        >
          <div className="grid flex-1 content-start gap-4 overflow-y-auto p-4">
            {FIELDS.map(({ key, label, maxLength }) => (
              <div key={key} className="grid gap-1.5">
                <Label htmlFor={`supplier-${key}`}>{label}</Label>
                <Input
                  id={`supplier-${key}`}
                  autoFocus={key === "name"}
                  autoComplete="off"
                  maxLength={maxLength}
                  disabled={busy}
                  value={values[key]}
                  aria-invalid={errors[key] ? true : undefined}
                  onChange={(e) => {
                    const value = e.target.value;
                    setValues((prev) => ({ ...prev, [key]: value }));
                    setErrors({});
                  }}
                />
                {errors[key] && <p className="text-xs text-destructive">{errors[key]}</p>}
              </div>
            ))}

            {errors._form && (
              <p role="alert" className="rounded-md bg-destructive/10 p-3 text-sm text-destructive">
                {errors._form}
              </p>
            )}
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
