"use client";

import { useRef, useState } from "react";
import { Loader2Icon } from "lucide-react";
import { toast } from "sonner";
import { selfAndDescendants, toTree } from "@/components/kategori/category-tree";
import { fieldErrors } from "@/components/produk/product-sheet";
import { Button } from "@/components/ui/button";
import { Input } from "@/components/ui/input";
import { Label } from "@/components/ui/label";
import { NativeSelect } from "@/components/ui/native-select";
import { Sheet, SheetContent, SheetDescription, SheetFooter, SheetHeader, SheetTitle } from "@/components/ui/sheet";
import { api, type Category } from "@/lib/api";

interface CategorySheetProps {
  open: boolean;
  onOpenChange: (open: boolean) => void;
  /** null = tambah kategori baru. */
  category: Category | null;
  categories: Category[];
  onSaved: () => void;
}

export function CategorySheet({ open, onOpenChange, category, categories, onSaved }: CategorySheetProps) {
  const nameRef = useRef<HTMLInputElement>(null);
  const [name, setName] = useState("");
  const [parentId, setParentId] = useState("");
  const [minimum, setMinimum] = useState("");
  const [errors, setErrors] = useState<Record<string, string>>({});
  const [busy, setBusy] = useState(false);

  const [wasOpen, setWasOpen] = useState(false);
  if (open !== wasOpen) {
    setWasOpen(open);
    if (open) {
      setName(category?.name ?? "");
      setParentId(category?.parent_id ? String(category.parent_id) : "");
      setMinimum(category?.stock_minimum ? String(category.stock_minimum) : "");
      setErrors({});
    }
  }

  const editing = category !== null;
  const blocked = editing ? selfAndDescendants(categories, category.id) : new Set<number>();
  const parents = toTree(categories).filter((node) => !blocked.has(node.category.id));

  async function submit(again: boolean) {
    if (!name.trim()) {
      setErrors({ name: "Nama wajib diisi." });
      return;
    }
    setBusy(true);
    setErrors({});
    try {
      const body = {
        name: name.trim(),
        parent_id: parentId ? Number(parentId) : null,
        stock_minimum: minimum ? Number(minimum) : null,
      };
      if (editing) await api.updateCategory(category.id, body);
      else await api.createCategory(body);
      toast.success(`Kategori ${body.name} disimpan.`);
      onSaved();
      if (again) {
        setName("");
        nameRef.current?.focus();
      } else {
        onOpenChange(false);
      }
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
          <SheetTitle>{editing ? "Ubah kategori" : "Tambah kategori"}</SheetTitle>
          <SheetDescription>Kategori dipakai untuk mengelompokkan produk.</SheetDescription>
        </SheetHeader>

        <form
          className="flex min-h-0 flex-1 flex-col"
          onSubmit={(e) => {
            e.preventDefault();
            void submit(false);
          }}
        >
          <div className="grid flex-1 content-start gap-4 overflow-y-auto p-4">
            <div className="grid gap-1.5">
              <Label htmlFor="category-name">Nama</Label>
              {/* readOnly, bukan disabled, supaya fokus tetap di sini untuk kategori berikutnya. */}
              <Input
                ref={nameRef}
                id="category-name"
                autoFocus
                autoComplete="off"
                maxLength={100}
                readOnly={busy}
                value={name}
                aria-invalid={errors.name ? true : undefined}
                onChange={(e) => {
                  setName(e.target.value);
                  setErrors({});
                }}
              />
              {errors.name && <p className="text-xs text-destructive">{errors.name}</p>}
            </div>

            <div className="grid gap-1.5">
              <Label htmlFor="category-parent">Induk (boleh kosong)</Label>
              <NativeSelect
                id="category-parent"
                className="w-full"
                disabled={busy}
                value={parentId}
                onChange={(e) => setParentId(e.target.value)}
              >
                <option value="">Tidak ada (kategori utama)</option>
                {parents.map(({ category: option, depth }) => (
                  <option key={option.id} value={option.id}>
                    {"— ".repeat(depth) + option.name}
                  </option>
                ))}
              </NativeSelect>
              {errors.parent_id && <p className="text-xs text-destructive">{errors.parent_id}</p>}
            </div>

            <div className="grid gap-1.5">
              <Label htmlFor="category-minimum">Batas stok awal (boleh kosong)</Label>
              <Input
                id="category-minimum"
                inputMode="numeric"
                autoComplete="off"
                disabled={busy}
                value={minimum}
                aria-invalid={errors.stock_minimum ? true : undefined}
                onChange={(e) => setMinimum(e.target.value.replace(/\D/g, "").slice(0, 7))}
              />
              <p className="text-xs text-muted-foreground">
                Dipakai untuk status Kritis selama barang belum punya riwayat 14 hari. Kosong = mengikuti induk.
              </p>
              {errors.stock_minimum && <p className="text-xs text-destructive">{errors.stock_minimum}</p>}
            </div>

            {errors._form && (
              <p role="alert" className="rounded-md bg-destructive/10 p-3 text-sm text-destructive">
                {errors._form}
              </p>
            )}
          </div>

          <SheetFooter className="flex-row justify-end border-t">
            {!editing && (
              <Button type="button" variant="outline" disabled={busy} onClick={() => void submit(true)}>
                Simpan &amp; tambah lagi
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
