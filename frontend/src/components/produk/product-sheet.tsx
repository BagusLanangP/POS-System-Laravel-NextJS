"use client";

import Link from "next/link";
import { useEffect, useRef, useState } from "react";
import { Loader2Icon } from "lucide-react";
import { toast } from "sonner";
import { BarcodeEditor, type BarcodeItem } from "@/components/produk/barcode-editor";
import { RupiahInput } from "@/components/kasir/rupiah-input";
import { Button } from "@/components/ui/button";
import { Input } from "@/components/ui/input";
import { Label } from "@/components/ui/label";
import { NativeSelect } from "@/components/ui/native-select";
import { Sheet, SheetContent, SheetDescription, SheetFooter, SheetHeader, SheetTitle } from "@/components/ui/sheet";
import { formatRupiah } from "@/lib/format";
import { ApiError, UNITS, api, type Category, type Outlet, type Product, type Unit, type UpdateProductBody } from "@/lib/api";

interface ProductSheetProps {
  open: boolean;
  onOpenChange: (open: boolean) => void;
  /** null = tambah produk baru. */
  product: Product | null;
  categories: Category[];
  outlet: Outlet | null;
  /** Produk tersimpan (daftar perlu dimuat ulang). */
  onSaved: (product: Product) => void;
}

interface FormState {
  sku: string;
  name: string;
  categoryId: string;
  unit: Unit;
  isActive: boolean;
  price: number;
}

const EMPTY_FORM: FormState = { sku: "", name: "", categoryId: "", unit: "pcs", isActive: true, price: 0 };

function formFrom(product: Product): FormState {
  return {
    sku: product.sku,
    name: product.name,
    categoryId: product.category ? String(product.category.id) : "",
    unit: product.unit,
    isActive: product.is_active,
    price: product.price ?? 0,
  };
}

/** Error server per field. Error domain (SKU_TAKEN, BARCODE_TAKEN) tidak punya `errors`, jadi dipetakan dari kodenya. */
export function fieldErrors(e: unknown): Record<string, string> {
  if (!(e instanceof ApiError)) return { _form: "Terjadi kesalahan." };
  if (e.errors) {
    const result: Record<string, string> = {};
    for (const [key, messages] of Object.entries(e.errors)) {
      const field = key.startsWith("barcodes") ? "barcodes" : key;
      result[field] ??= messages[0];
    }
    return result;
  }
  if (e.code === "SKU_TAKEN" || e.code === "SKU_IMMUTABLE") return { sku: e.message };
  if (e.code === "BARCODE_TAKEN") return { barcodes: e.message };
  return { _form: e.message };
}

export function ProductSheet({ open, onOpenChange, product, categories, outlet, onSaved }: ProductSheetProps) {
  // Produk yang sedang diubah. Bisa berbeda dari prop: setelah tambah berhasil tapi harga gagal, panel pindah ke mode ubah.
  const [current, setCurrent] = useState<Product | null>(product);
  const [form, setForm] = useState<FormState>(EMPTY_FORM);
  const [barcodes, setBarcodes] = useState<BarcodeItem[]>([]);
  const [errors, setErrors] = useState<Record<string, string>>({});
  const [busy, setBusy] = useState(false);
  const [formKey, setFormKey] = useState(0);
  const [barcodeInput, setBarcodeInput] = useState("");

  const [wasOpen, setWasOpen] = useState(false);
  if (open !== wasOpen) {
    setWasOpen(open);
    if (open) {
      setCurrent(product);
      setForm(product ? formFrom(product) : EMPTY_FORM);
      setBarcodes(product ? product.barcodes : []);
      setErrors({});
      setBarcodeInput("");
      setFormKey((k) => k + 1);
    }
  }

  const editing = current !== null;
  const currentId = current?.id;

  // Produk yang sedang tampil di panel. Respons yang datang terlambat untuk produk lain diabaikan,
  // supaya barcode produk A tidak muncul (lalu terhapus) di panel produk B.
  const activeIdRef = useRef<number | null>(null);
  useEffect(() => {
    activeIdRef.current = open ? (currentId ?? null) : null;
  }, [open, currentId]);

  // Muat ulang produk saat panel ubah dibuka supaya barcode sesuai server.
  useEffect(() => {
    if (!open || currentId === undefined) return;
    let cancelled = false;
    api
      .product(currentId)
      .then(({ data }) => {
        if (!cancelled) setBarcodes(data.barcodes);
      })
      .catch(() => {});
    return () => {
      cancelled = true;
    };
  }, [open, currentId]);

  // Harga pokok rata-rata di gerai ini, supaya harga jual bisa ditentukan dengan melihat modalnya.
  // `value` null = belum ada harga pokok. Hasil untuk produk lain diabaikan lewat `id`.
  const [cost, setCost] = useState<{ id: number; value: number | null } | null>(null);
  const currentSku = current?.sku;
  const outletId = outlet?.id;
  useEffect(() => {
    if (!open || currentId === undefined || currentSku === undefined || outletId === undefined) return;
    let cancelled = false;
    api
      .stock(outletId, { search: currentSku, per_page: 20 })
      .then(({ data }) => {
        if (cancelled) return;
        const row = data.find((item) => item.product_id === currentId);
        setCost({ id: currentId, value: row?.avg_cost && row.avg_cost > 0 ? row.avg_cost : null });
      })
      .catch(() => {});
    return () => {
      cancelled = true;
    };
  }, [open, currentId, currentSku, outletId]);
  const knownCost = editing && cost?.id === currentId ? cost : null;

  function set<K extends keyof FormState>(key: K, value: FormState[K]) {
    setForm((f) => ({ ...f, [key]: value }));
    setErrors((e) => ({ ...e, [key === "categoryId" ? "category_id" : key]: "" }));
  }

  async function reloadBarcodes(product: Product) {
    const { data } = await api.product(product.id);
    if (activeIdRef.current !== product.id) return;
    setBarcodes(data.barcodes);
    // Kolom barcode di daftar ikut berubah, meski panel ditutup tanpa Simpan.
    onSaved(product);
  }

  async function addBarcode(code: string) {
    setErrors((e) => ({ ...e, barcodes: "" }));
    if (!current) {
      setBarcodes((items) => [...items, { barcode: code, is_primary: items.length === 0 }]);
      return;
    }
    try {
      await api.addBarcode(current.id, code, barcodes.length === 0);
      await reloadBarcodes(current);
    } catch (e) {
      setErrors((prev) => ({ ...prev, barcodes: fieldErrors(e).barcodes ?? (e as Error).message }));
      throw e;
    }
  }

  async function barcodeAction(action: () => Promise<unknown>) {
    if (!current) return;
    setBusy(true);
    setErrors((e) => ({ ...e, barcodes: "" }));
    try {
      await action();
      await reloadBarcodes(current);
    } catch (e) {
      setErrors((prev) => ({ ...prev, barcodes: (e as Error).message }));
    } finally {
      setBusy(false);
    }
  }

  function removeBarcode(index: number) {
    const item = barcodes[index];
    if (!current) {
      setBarcodes((items) => {
        const rest = items.filter((_, i) => i !== index);
        if (item.is_primary && rest.length > 0) rest[0] = { ...rest[0], is_primary: true };
        return rest;
      });
      return;
    }
    if (item.id === undefined || !window.confirm(`Hapus barcode ${item.barcode}?`)) return;
    void barcodeAction(() => api.deleteBarcode(item.id!));
  }

  function makePrimary(index: number) {
    const item = barcodes[index];
    if (!current) {
      setBarcodes((items) => items.map((b, i) => ({ ...b, is_primary: i === index })));
      return;
    }
    if (item.id !== undefined) void barcodeAction(() => api.makePrimaryBarcode(item.id!));
  }

  async function savePrice(product: Product): Promise<boolean> {
    if (!outlet || form.price <= 0 || form.price === (product.price ?? 0)) return true;
    try {
      await api.setPrice(outlet.id, product.id, form.price);
      return true;
    } catch (e) {
      const errs = fieldErrors(e);
      setErrors((prev) => ({ ...prev, price: errs["prices.0.price"] ?? errs._form ?? Object.values(errs)[0] }));
      return false;
    }
  }

  async function create(again: boolean) {
    const { data: created } = await api.createProduct({
      sku: form.sku.trim(),
      name: form.name.trim(),
      category_id: Number(form.categoryId),
      unit: form.unit,
      barcodes: barcodes.map(({ barcode, is_primary }) => ({ barcode, is_primary })),
    });
    const priceOk = await savePrice({ ...created, price: null });
    const saved = { ...created, price: priceOk && form.price > 0 ? form.price : null };
    onSaved(saved);

    if (!priceOk) {
      // Produk sudah tersimpan: jangan dibuat ulang saat Simpan ditekan lagi.
      setCurrent(saved);
      setBarcodes(created.barcodes);
      return;
    }

    toast.success(`Produk ${created.name} disimpan.`);
    if (again) {
      setForm({ ...EMPTY_FORM, categoryId: form.categoryId, unit: form.unit });
      setBarcodes([]);
      setBarcodeInput("");
      setFormKey((k) => k + 1);
    } else {
      onOpenChange(false);
    }
  }

  async function update(product: Product) {
    const changes: UpdateProductBody = {};
    if (form.name.trim() !== product.name) changes.name = form.name.trim();
    if (form.categoryId !== String(product.category?.id ?? "")) changes.category_id = Number(form.categoryId);
    if (form.unit !== product.unit) changes.unit = form.unit;
    if (form.isActive !== product.is_active) changes.is_active = form.isActive;

    let updated = product;
    if (Object.keys(changes).length > 0) {
      const { data } = await api.updateProduct(product.id, changes);
      updated = data;
    }
    const priceOk = await savePrice(product);
    const price = priceOk && form.price > 0 ? form.price : product.price;
    const saved = { ...updated, price };
    setCurrent(saved);
    onSaved(saved);
    if (!priceOk) return;

    toast.success(`Produk ${saved.name} disimpan.`);
    onOpenChange(false);
  }

  async function submit(again: boolean) {
    if (busy) return;
    if (barcodeInput.trim() !== "") {
      setErrors({ barcodes: "Tekan Enter untuk menambahkan barcode yang diketik, atau kosongkan kolomnya." });
      document.getElementById("barcode")?.focus();
      return;
    }
    setBusy(true);
    setErrors({});
    try {
      if (current) await update(current);
      else await create(again);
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
          <SheetTitle>{editing ? "Ubah produk" : "Tambah produk"}</SheetTitle>
          <SheetDescription>{editing ? current.name : "Scan barcode lalu lengkapi data produk."}</SheetDescription>
        </SheetHeader>

        <form
          key={formKey}
          className="flex min-h-0 flex-1 flex-col"
          onSubmit={(e) => {
            e.preventDefault();
            void submit(false);
          }}
        >
          <div className="grid flex-1 content-start gap-4 overflow-y-auto p-4">
            <Field label="Barcode" htmlFor="barcode" error={null}>
              <BarcodeEditor
                items={barcodes}
                input={barcodeInput}
                onInputChange={setBarcodeInput}
                onAdd={addBarcode}
                onRemove={removeBarcode}
                onPrimary={makePrimary}
                disabled={busy}
                error={errors.barcodes || null}
              />
            </Field>

            <Field label="SKU" htmlFor="sku" error={errors.sku}>
              <Input
                id="sku"
                autoComplete="off"
                maxLength={50}
                className="font-mono uppercase"
                readOnly={editing}
                disabled={busy}
                value={form.sku}
                aria-invalid={errors.sku ? true : undefined}
                onChange={(e) => set("sku", e.target.value.toUpperCase())}
              />
              {editing && <p className="text-xs text-muted-foreground">SKU tidak bisa diubah setelah produk dibuat.</p>}
            </Field>

            <Field label="Nama" htmlFor="name" error={errors.name}>
              <Input
                id="name"
                autoComplete="off"
                maxLength={150}
                disabled={busy}
                value={form.name}
                aria-invalid={errors.name ? true : undefined}
                onChange={(e) => set("name", e.target.value)}
              />
            </Field>

            <div className="grid grid-cols-[1fr_auto] gap-3">
              <Field label="Kategori" htmlFor="category" error={errors.category_id}>
                <NativeSelect
                  id="category"
                  className="w-full"
                  disabled={busy}
                  value={form.categoryId}
                  aria-invalid={errors.category_id ? true : undefined}
                  onChange={(e) => set("categoryId", e.target.value)}
                >
                  <option value="">Pilih kategori</option>
                  {categories.map((c) => (
                    <option key={c.id} value={c.id}>
                      {c.name}
                    </option>
                  ))}
                </NativeSelect>
                {categories.length === 0 && (
                  <p className="text-xs text-muted-foreground">
                    Belum ada kategori?{" "}
                    <Link href="/pengaturan/kategori" className="underline">
                      Buat dulu di Pengaturan → Kategori produk
                    </Link>
                    .
                  </p>
                )}
              </Field>
              <Field label="Satuan" htmlFor="unit" error={errors.unit}>
                <NativeSelect
                  id="unit"
                  disabled={busy}
                  value={form.unit}
                  onChange={(e) => set("unit", e.target.value as Unit)}
                >
                  {UNITS.map((u) => (
                    <option key={u} value={u}>
                      {u}
                    </option>
                  ))}
                </NativeSelect>
              </Field>
            </div>

            {outlet && (
              <Field label={`Harga jual di ${outlet.name}`} htmlFor="price" error={errors.price}>
                <RupiahInput
                  id="price"
                  className="h-9 text-base"
                  disabled={busy}
                  value={form.price}
                  onChange={(value) => set("price", value)}
                />
                <p className="text-xs text-muted-foreground">
                  {editing ? "Kosongkan untuk membiarkan harga tetap." : "Opsional. Tanpa harga, produk belum bisa dijual."}
                </p>
                {knownCost && <CostHint cost={knownCost.value} price={form.price} />}
              </Field>
            )}

            {editing && (
              <label className="flex items-center gap-2 text-sm">
                <input
                  type="checkbox"
                  className="size-4 accent-primary"
                  disabled={busy}
                  checked={form.isActive}
                  onChange={(e) => set("isActive", e.target.checked)}
                />
                Aktif (bisa dijual di kasir)
              </label>
            )}

            {errors._form && (
              <p role="alert" className="rounded-md bg-destructive/10 p-3 text-sm text-destructive">
                {errors._form}
              </p>
            )}
          </div>

          <SheetFooter className="flex-row justify-end border-t">
            {!editing && (
              <Button type="button" variant="outline" disabled={busy} onClick={() => void submit(true)}>
                Simpan & tambah lagi
              </Button>
            )}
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

function Field({
  label,
  htmlFor,
  error,
  children,
}: {
  label: string;
  htmlFor?: string;
  error: string | null | undefined;
  children: React.ReactNode;
}) {
  return (
    <div className="grid gap-1.5">
      <Label htmlFor={htmlFor}>{label}</Label>
      {children}
      {error && <p className="text-xs text-destructive">{error}</p>}
    </div>
  );
}

/** Harga pokok rata-rata dan laba per satuan, ditampilkan di bawah kolom harga jual. */
function CostHint({ cost, price }: { cost: number | null; price: number }) {
  if (cost === null) {
    return (
      <p className="rounded-md bg-muted px-2.5 py-1.5 text-xs text-muted-foreground">
        Harga pokok belum ada. Isi lewat menu Stok (stok awal) atau Barang masuk.
      </p>
    );
  }
  const profit = price - cost;
  const percent = price > 0 ? Math.abs(Math.round((profit / price) * 100)) : 0;
  return (
    <div className="space-y-0.5 rounded-md bg-muted px-2.5 py-1.5 text-xs">
      <div className="flex justify-between">
        <span className="text-muted-foreground">Harga pokok rata-rata</span>
        <span className="font-medium tabular-nums">{formatRupiah(cost)}</span>
      </div>
      {price > 0 && (
        <div className={`flex justify-between ${profit <= 0 ? "text-destructive" : ""}`}>
          <span className={profit <= 0 ? "" : "text-muted-foreground"}>
            {profit <= 0 ? "Rugi per satuan" : "Laba per satuan"}
          </span>
          <span className="font-medium tabular-nums">
            {formatRupiah(Math.abs(profit))} ({percent}%)
          </span>
        </div>
      )}
    </div>
  );
}
