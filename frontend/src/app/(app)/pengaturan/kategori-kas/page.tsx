"use client";

import { useEffect, useState } from "react";
import { Loader2Icon } from "lucide-react";
import { toast } from "sonner";
import { ThemeToggle } from "@/components/theme-toggle";
import { Badge } from "@/components/ui/badge";
import { Button } from "@/components/ui/button";
import { Input } from "@/components/ui/input";
import { NativeSelect } from "@/components/ui/native-select";
import { Separator } from "@/components/ui/separator";
import { SidebarTrigger } from "@/components/ui/sidebar";
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from "@/components/ui/table";
import { api, ApiError, type CashCategory, type CashDirection } from "@/lib/api";
import { useAuth } from "@/lib/auth";
import { isAdminLevel } from "@/lib/permissions";

export default function KategoriKasPage() {
  const { user } = useAuth();

  return (
    <div className="flex h-full flex-col">
      <header className="flex h-14 shrink-0 items-center gap-2 border-b bg-card px-4">
        <SidebarTrigger className="-ml-1" />
        <Separator orientation="vertical" className="mr-1 data-vertical:h-4 data-vertical:self-center" />
        <h1 className="font-semibold">Kategori kas</h1>
        <div className="ml-auto">
          <ThemeToggle />
        </div>
      </header>
      {isAdminLevel(user?.role) ? (
        <CategoryScreen />
      ) : (
        <div className="flex flex-1 items-center justify-center p-6 text-muted-foreground">
          Halaman ini untuk admin.
        </div>
      )}
    </div>
  );
}

/** Pesan validasi nama lebih berguna daripada "Validation failed.". */
function errorMessage(error: unknown): string {
  if (error instanceof ApiError) return error.errors?.name?.[0] ?? error.message;
  return "Terjadi kesalahan.";
}

function CategoryScreen() {
  const [categories, setCategories] = useState<CashCategory[] | null>(null);
  const [loadError, setLoadError] = useState<string | null>(null);
  const [name, setName] = useState("");
  const [direction, setDirection] = useState<CashDirection>("out");
  const [editing, setEditing] = useState<{ id: number; name: string } | null>(null);
  const [busy, setBusy] = useState(false);

  useEffect(() => {
    api
      .cashCategories()
      .then(({ data }) => setCategories(data))
      .catch((e: Error) => setLoadError(e.message));
  }, []);

  async function run(action: () => Promise<unknown>, success: string, done?: () => void) {
    setBusy(true);
    try {
      await action();
      const { data } = await api.cashCategories();
      setCategories(data);
      done?.();
      toast.success(success);
    } catch (e) {
      toast.error(errorMessage(e));
    } finally {
      setBusy(false);
    }
  }

  function add(event: React.FormEvent) {
    event.preventDefault();
    if (!name.trim()) return;
    void run(() => api.createCashCategory({ name: name.trim(), direction }), "Kategori ditambah.", () => setName(""));
  }

  function rename(event: React.FormEvent) {
    event.preventDefault();
    if (!editing?.name.trim()) return;
    const { id, name: next } = editing;
    void run(() => api.updateCashCategory(id, { name: next.trim() }), "Kategori diperbarui.", () => setEditing(null));
  }

  return (
    <div className="flex min-h-0 flex-1 flex-col gap-4 p-4">
      <p className="text-sm text-muted-foreground">
        Pilihan yang muncul saat kasir mencatat kas. Kategori tidak dihapus, hanya dinonaktifkan.
      </p>
      <form onSubmit={add} className="flex flex-wrap items-center gap-2">
        <NativeSelect aria-label="Jenis kas" value={direction} onChange={(e) => setDirection(e.target.value as CashDirection)}>
          <option value="out">Uang keluar</option>
          <option value="in">Uang masuk</option>
        </NativeSelect>
        <Input
          aria-label="Nama kategori baru"
          placeholder="Nama kategori baru"
          className="w-64"
          maxLength={100}
          value={name}
          onChange={(e) => setName(e.target.value)}
        />
        <Button type="submit" disabled={busy || !name.trim()}>
          Tambah
        </Button>
      </form>

      {loadError ? (
        <p className="text-sm text-destructive">{loadError}</p>
      ) : categories === null ? (
        <Loader2Icon className="mx-auto mt-10 size-6 animate-spin text-muted-foreground" />
      ) : (
        <div className="min-h-0 flex-1 overflow-auto rounded-lg border bg-card">
          <Table>
            <TableHeader>
              <TableRow>
                <TableHead>Nama</TableHead>
                <TableHead>Jenis</TableHead>
                <TableHead>Status</TableHead>
                <TableHead className="text-right">Aksi</TableHead>
              </TableRow>
            </TableHeader>
            <TableBody>
              {categories.map((row) => (
                <TableRow key={row.id}>
                  <TableCell className="font-medium">
                    {editing?.id === row.id ? (
                      <form onSubmit={rename} className="flex gap-2">
                        <Input
                          autoFocus
                          aria-label="Nama kategori"
                          maxLength={100}
                          value={editing.name}
                          onChange={(e) => setEditing({ id: row.id, name: e.target.value })}
                        />
                        <Button type="submit" size="sm" disabled={busy}>
                          Simpan
                        </Button>
                        <Button type="button" size="sm" variant="outline" onClick={() => setEditing(null)}>
                          Batal
                        </Button>
                      </form>
                    ) : (
                      row.name
                    )}
                  </TableCell>
                  <TableCell>{row.direction === "out" ? "Uang keluar" : "Uang masuk"}</TableCell>
                  <TableCell>
                    <Badge variant={row.is_active ? "outline" : "secondary"}>{row.is_active ? "Aktif" : "Nonaktif"}</Badge>
                  </TableCell>
                  <TableCell>
                    <div className="flex justify-end gap-2">
                      <Button size="sm" variant="outline" disabled={busy} onClick={() => setEditing({ id: row.id, name: row.name })}>
                        Ubah nama
                      </Button>
                      <Button
                        size="sm"
                        variant="outline"
                        disabled={busy}
                        onClick={() =>
                          void run(
                            () => api.updateCashCategory(row.id, { is_active: !row.is_active }),
                            row.is_active ? "Kategori dinonaktifkan." : "Kategori diaktifkan.",
                          )
                        }
                      >
                        {row.is_active ? "Nonaktifkan" : "Aktifkan"}
                      </Button>
                    </div>
                  </TableCell>
                </TableRow>
              ))}
            </TableBody>
          </Table>
        </div>
      )}
    </div>
  );
}
