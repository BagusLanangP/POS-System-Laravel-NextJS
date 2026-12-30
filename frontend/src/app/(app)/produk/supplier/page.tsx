"use client";

import { useEffect, useState } from "react";
import { Loader2Icon, PlusIcon, SearchIcon } from "lucide-react";
import { toast } from "sonner";
import { SupplierSheet } from "@/components/supplier/supplier-sheet";
import { ThemeToggle } from "@/components/theme-toggle";
import { Badge } from "@/components/ui/badge";
import { Button } from "@/components/ui/button";
import { Input } from "@/components/ui/input";
import { NativeSelect } from "@/components/ui/native-select";
import { Separator } from "@/components/ui/separator";
import { SidebarTrigger } from "@/components/ui/sidebar";
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from "@/components/ui/table";
import { api, type Supplier } from "@/lib/api";
import { useAuth } from "@/lib/auth";
import { formatNumber } from "@/lib/format";
import { canManageStock } from "@/lib/permissions";

export default function SupplierPage() {
  const { user } = useAuth();

  return (
    <div className="flex h-full flex-col">
      <header className="flex h-14 shrink-0 items-center gap-2 border-b bg-card px-4">
        <SidebarTrigger className="-ml-1" />
        <Separator orientation="vertical" className="mr-1 data-vertical:h-4 data-vertical:self-center" />
        <h1 className="font-semibold">Supplier</h1>
        <div className="ml-auto">
          <ThemeToggle />
        </div>
      </header>
      {canManageStock(user?.role) ? (
        <SupplierScreen />
      ) : (
        <div className="flex flex-1 items-center justify-center p-6 text-muted-foreground">
          Halaman ini untuk admin dan kepala toko.
        </div>
      )}
    </div>
  );
}

type StatusFilter = "active" | "inactive" | "all";

function SupplierScreen() {
  const [suppliers, setSuppliers] = useState<Supplier[] | null>(null);
  const [loadError, setLoadError] = useState<string | null>(null);
  const [reloadToken, setReloadToken] = useState(0);
  const [search, setSearch] = useState("");
  const [status, setStatus] = useState<StatusFilter>("active");
  const [sheetOpen, setSheetOpen] = useState(false);
  const [selected, setSelected] = useState<Supplier | null>(null);
  const [busyId, setBusyId] = useState<number | null>(null);

  useEffect(() => {
    let cancelled = false;
    api
      .suppliers()
      .then(({ data }) => {
        if (cancelled) return;
        setSuppliers(data);
        setLoadError(null);
      })
      .catch((e: Error) => {
        if (!cancelled) setLoadError(e.message);
      });
    return () => {
      cancelled = true;
    };
  }, [reloadToken]);

  const reload = () => setReloadToken((t) => t + 1);

  function openSheet(supplier: Supplier | null) {
    setSelected(supplier);
    setSheetOpen(true);
  }

  async function toggleActive(supplier: Supplier) {
    setBusyId(supplier.id);
    try {
      await api.updateSupplier(supplier.id, { is_active: !supplier.is_active });
      toast.success(`${supplier.name} ${supplier.is_active ? "dinonaktifkan" : "diaktifkan"}.`);
      reload();
    } catch (e) {
      toast.error(e instanceof Error ? e.message : "Gagal mengubah status supplier.");
    } finally {
      setBusyId(null);
    }
  }

  const query = search.trim().toLowerCase();
  const visible = (suppliers ?? []).filter(
    (s) =>
      (status === "all" || s.is_active === (status === "active")) &&
      (s.name.toLowerCase().includes(query) || (s.phone ?? "").toLowerCase().includes(query)),
  );

  return (
    <div className="flex min-h-0 flex-1 flex-col gap-4 p-4">
      <div className="flex flex-wrap items-center gap-2">
        <div className="relative w-full sm:w-72">
          <SearchIcon className="absolute top-1/2 left-2.5 size-4 -translate-y-1/2 text-muted-foreground" />
          <Input
            aria-label="Cari supplier"
            placeholder="Cari nama atau telepon"
            className="pl-8"
            value={search}
            onChange={(e) => setSearch(e.target.value)}
          />
        </div>
        <NativeSelect aria-label="Status" value={status} onChange={(e) => setStatus(e.target.value as StatusFilter)}>
          <option value="active">Aktif</option>
          <option value="inactive">Nonaktif</option>
          <option value="all">Semua status</option>
        </NativeSelect>
        <Button className="ml-auto" onClick={() => openSheet(null)}>
          <PlusIcon />
          Tambah supplier
        </Button>
      </div>

      {loadError ? (
        <div className="flex flex-col items-center gap-2 rounded-lg border bg-card p-6 text-sm">
          <p className="text-destructive">{loadError}</p>
          <Button variant="outline" size="sm" onClick={reload}>
            Coba lagi
          </Button>
        </div>
      ) : (
        <div className="min-h-0 flex-1 overflow-auto rounded-lg border bg-card">
          <Table>
            <TableHeader>
              <TableRow>
                <TableHead>Nama</TableHead>
                <TableHead>Telepon</TableHead>
                <TableHead>Alamat</TableHead>
                <TableHead>Catatan</TableHead>
                <TableHead>Status</TableHead>
                <TableHead className="text-right">Aksi</TableHead>
              </TableRow>
            </TableHeader>
            <TableBody>
              {visible.length === 0 ? (
                <TableRow>
                  <TableCell colSpan={6} className="h-24 text-center text-muted-foreground">
                    {suppliers === null ? (
                      <Loader2Icon className="mx-auto size-5 animate-spin" />
                    ) : suppliers.length === 0 ? (
                      "Belum ada supplier."
                    ) : (
                      "Tidak ada supplier yang cocok."
                    )}
                  </TableCell>
                </TableRow>
              ) : (
                visible.map((row) => (
                  <TableRow key={row.id}>
                    <TableCell className="font-medium">{row.name}</TableCell>
                    <TableCell>{row.phone ?? "—"}</TableCell>
                    <TableCell className="max-w-64 truncate" title={row.address ?? undefined}>
                      {row.address ?? "—"}
                    </TableCell>
                    <TableCell className="max-w-64 truncate" title={row.note ?? undefined}>
                      {row.note ?? "—"}
                    </TableCell>
                    <TableCell>
                      <Badge variant={row.is_active ? "outline" : "secondary"}>
                        {row.is_active ? "Aktif" : "Nonaktif"}
                      </Badge>
                    </TableCell>
                    <TableCell>
                      <div className="flex justify-end gap-2">
                        <Button
                          size="sm"
                          variant="outline"
                          aria-label={`Ubah ${row.name}`}
                          onClick={() => openSheet(row)}
                        >
                          Ubah
                        </Button>
                        <Button
                          size="sm"
                          variant="outline"
                          aria-label={`${row.is_active ? "Nonaktifkan" : "Aktifkan"} ${row.name}`}
                          disabled={busyId !== null}
                          onClick={() => void toggleActive(row)}
                        >
                          {row.is_active ? "Nonaktifkan" : "Aktifkan"}
                        </Button>
                      </div>
                    </TableCell>
                  </TableRow>
                ))
              )}
            </TableBody>
          </Table>
        </div>
      )}

      {suppliers !== null && !loadError && (
        <p className="text-sm text-muted-foreground">{formatNumber(visible.length)} supplier</p>
      )}

      <SupplierSheet open={sheetOpen} onOpenChange={setSheetOpen} supplier={selected} onSaved={reload} />
    </div>
  );
}
