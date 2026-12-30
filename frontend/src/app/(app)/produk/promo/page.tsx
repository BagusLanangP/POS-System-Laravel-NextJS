"use client";

import { useEffect, useState } from "react";
import { Loader2Icon, PencilIcon, PlusIcon } from "lucide-react";
import { toast } from "sonner";
import { formatPeriod } from "@/components/promo/promo-dates";
import { PromoSheet } from "@/components/promo/promo-sheet";
import { ThemeToggle } from "@/components/theme-toggle";
import { Badge } from "@/components/ui/badge";
import { Button } from "@/components/ui/button";
import { Input } from "@/components/ui/input";
import { NativeSelect } from "@/components/ui/native-select";
import { Separator } from "@/components/ui/separator";
import { SidebarTrigger } from "@/components/ui/sidebar";
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from "@/components/ui/table";
import { api, type PageMeta, type Promo, type PromoStatus } from "@/lib/api";
import { useAuth } from "@/lib/auth";
import { formatRupiah } from "@/lib/format";
import { useOutlet } from "@/lib/outlet";
import { canManageStock, isAdminLevel } from "@/lib/permissions";

const STATUS: Record<PromoStatus, { label: string; variant: "default" | "secondary" | "outline" }> = {
  running: { label: "Berjalan", variant: "default" },
  upcoming: { label: "Akan datang", variant: "secondary" },
  ended: { label: "Selesai", variant: "outline" },
  inactive: { label: "Dihentikan", variant: "outline" },
};

export default function PromoPage() {
  const { user } = useAuth();

  return (
    <div className="flex h-full flex-col">
      <header className="flex h-14 shrink-0 items-center gap-2 border-b bg-card px-4">
        <SidebarTrigger className="-ml-1" />
        <Separator orientation="vertical" className="mr-1 data-vertical:h-4 data-vertical:self-center" />
        <h1 className="font-semibold">Promo</h1>
        <div className="ml-auto">
          <ThemeToggle />
        </div>
      </header>
      {canManageStock(user?.role) ? (
        <PromoScreen isAdmin={isAdminLevel(user?.role)} />
      ) : (
        <div className="flex flex-1 items-center justify-center p-6 text-muted-foreground">
          Halaman ini untuk admin dan kepala toko.
        </div>
      )}
    </div>
  );
}

interface ListState {
  key: string;
  promos: Promo[];
  meta: PageMeta | null;
  error: string | null;
}

function PromoScreen({ isAdmin }: { isAdmin: boolean }) {
  const { outlet } = useOutlet();
  const [search, setSearch] = useState("");
  const [status, setStatus] = useState<PromoStatus | "">("");
  const [page, setPage] = useState(1);
  const [reloadToken, setReloadToken] = useState(0);
  const [list, setList] = useState<ListState>({ key: "", promos: [], meta: null, error: null });
  const [sheetOpen, setSheetOpen] = useState(false);
  const [selected, setSelected] = useState<Promo | null>(null);

  const term = search.trim();
  const key = JSON.stringify([term, status, page, reloadToken]);
  const loading = list.key !== key;
  const reload = () => setReloadToken((t) => t + 1);

  useEffect(() => {
    let cancelled = false;
    const timer = setTimeout(
      () => {
        api
          .promos({ search: term, status, page })
          .then(({ data, meta }) => {
            if (!cancelled) setList({ key, promos: data, meta, error: null });
          })
          .catch((e: Error) => {
            if (!cancelled) setList({ key, promos: [], meta: null, error: e.message });
          });
      },
      term ? 250 : 0,
    );
    return () => {
      cancelled = true;
      clearTimeout(timer);
    };
  }, [key, term, status, page]);

  function openSheet(promo: Promo | null) {
    setSelected(promo);
    setSheetOpen(true);
  }

  async function setActive(promo: Promo, active: boolean) {
    if (!active && !window.confirm(`Hentikan promo ${promo.product.name}? Harga kembali normal.`)) return;
    try {
      await api.updatePromo(promo.id, { is_active: active });
      toast.success(active ? "Promo diaktifkan lagi." : "Promo dihentikan.");
    } catch (e) {
      toast.error(e instanceof Error ? e.message : "Gagal mengubah promo.");
    }
    reload();
  }

  const lastPage = list.meta?.last_page ?? 1;

  return (
    <div className="flex min-h-0 flex-1 flex-col gap-4 p-4">
      <div className="flex flex-wrap items-center gap-2">
        <Input
          aria-label="Cari barang"
          placeholder="Cari nama atau SKU…"
          className="min-w-48 flex-1"
          value={search}
          onChange={(e) => {
            setSearch(e.target.value);
            setPage(1);
          }}
        />
        <NativeSelect
          aria-label="Status promo"
          value={status}
          onChange={(e) => {
            setStatus(e.target.value as PromoStatus | "");
            setPage(1);
          }}
        >
          <option value="">Semua status</option>
          {Object.entries(STATUS).map(([value, { label }]) => (
            <option key={value} value={value}>
              {label}
            </option>
          ))}
        </NativeSelect>
        <Button onClick={() => openSheet(null)}>
          <PlusIcon />
          Tambah promo
        </Button>
      </div>

      {list.error && !loading ? (
        <div className="flex flex-col items-center gap-2 rounded-lg border bg-card p-6 text-sm">
          <p className="text-destructive">{list.error}</p>
          <Button variant="outline" size="sm" onClick={reload}>
            Coba lagi
          </Button>
        </div>
      ) : (
        <div className="min-h-0 flex-1 overflow-auto rounded-lg border bg-card">
          <Table>
            <TableHeader>
              <TableRow>
                <TableHead>Barang</TableHead>
                <TableHead className="text-right">Diskon</TableHead>
                <TableHead>Periode</TableHead>
                <TableHead>Gerai</TableHead>
                <TableHead>Status</TableHead>
                <TableHead className="text-right">Aksi</TableHead>
              </TableRow>
            </TableHeader>
            <TableBody>
              {list.promos.length === 0 ? (
                <TableRow>
                  <TableCell colSpan={6} className="h-24 text-center text-muted-foreground">
                    {loading ? <Loader2Icon className="mx-auto size-5 animate-spin" /> : "Belum ada promo."}
                  </TableCell>
                </TableRow>
              ) : (
                list.promos.map((promo) => {
                  const canEdit = isAdmin || promo.outlet !== null;
                  return (
                    <TableRow key={promo.id}>
                      <TableCell>
                        <div className="font-medium">{promo.product.name}</div>
                        <div className="text-xs text-muted-foreground">{promo.product.sku}</div>
                      </TableCell>
                      <TableCell className="text-right tabular-nums">
                        {promo.type === "percent" ? `${promo.value}%` : formatRupiah(promo.value)}
                      </TableCell>
                      <TableCell>{formatPeriod(promo.starts_at, promo.ends_at)}</TableCell>
                      <TableCell>{promo.outlet?.code ?? "Semua"}</TableCell>
                      <TableCell>
                        <Badge variant={STATUS[promo.status].variant}>{STATUS[promo.status].label}</Badge>
                      </TableCell>
                      <TableCell className="text-right whitespace-nowrap">
                        {canEdit && (
                          <>
                            <Button
                              variant="ghost"
                              size="icon-sm"
                              aria-label={`Ubah promo ${promo.product.name}`}
                              onClick={() => openSheet(promo)}
                            >
                              <PencilIcon />
                            </Button>
                            <Button variant="outline" size="sm" disabled={loading} onClick={() => void setActive(promo, !promo.is_active)}>
                              {promo.is_active ? "Hentikan" : "Aktifkan"}
                            </Button>
                          </>
                        )}
                      </TableCell>
                    </TableRow>
                  );
                })
              )}
            </TableBody>
          </Table>
        </div>
      )}

      {lastPage > 1 && (
        <div className="flex items-center justify-end gap-2 text-sm">
          <span className="text-muted-foreground">
            Hal. {page} dari {lastPage}
          </span>
          <Button variant="outline" size="sm" disabled={page <= 1 || loading} onClick={() => setPage(page - 1)}>
            Sebelumnya
          </Button>
          <Button variant="outline" size="sm" disabled={page >= lastPage || loading} onClick={() => setPage(page + 1)}>
            Berikutnya
          </Button>
        </div>
      )}

      <PromoSheet
        open={sheetOpen}
        onOpenChange={setSheetOpen}
        promo={selected}
        outlet={outlet}
        isAdmin={isAdmin}
        onSaved={reload}
      />
    </div>
  );
}
