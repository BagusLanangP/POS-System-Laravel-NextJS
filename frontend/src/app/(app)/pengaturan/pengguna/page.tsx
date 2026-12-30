"use client";

import { useEffect, useState } from "react";
import { Loader2Icon, PlusIcon } from "lucide-react";
import { toast } from "sonner";
import { DeactivateUserDialog } from "@/components/pengguna/deactivate-user-dialog";
import { UserRowActions } from "@/components/pengguna/user-row-actions";
import { UserSheet } from "@/components/pengguna/user-sheet";
import { ThemeToggle } from "@/components/theme-toggle";
import { Badge } from "@/components/ui/badge";
import { Button } from "@/components/ui/button";
import { Separator } from "@/components/ui/separator";
import { SidebarTrigger } from "@/components/ui/sidebar";
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from "@/components/ui/table";
import { api, type Outlet, type PageMeta, type User } from "@/lib/api";
import { useAuth } from "@/lib/auth";
import { formatNumber, roleLabel } from "@/lib/format";
import { isAdminLevel } from "@/lib/permissions";

const PER_PAGE = 25;

export default function PenggunaPage() {
  const { user } = useAuth();

  return (
    <div className="flex h-full flex-col">
      <header className="flex h-14 shrink-0 items-center gap-2 border-b bg-card px-4">
        <SidebarTrigger className="-ml-1" />
        <Separator orientation="vertical" className="mr-1 data-vertical:h-4 data-vertical:self-center" />
        <h1 className="font-semibold">Pengguna</h1>
        <div className="ml-auto">
          <ThemeToggle />
        </div>
      </header>
      {isAdminLevel(user?.role) ? (
        <UserScreen />
      ) : (
        <div className="flex flex-1 items-center justify-center p-6 text-muted-foreground">
          Halaman ini untuk admin.
        </div>
      )}
    </div>
  );
}

interface ListState {
  key: string;
  users: User[];
  meta: PageMeta | null;
  error: string | null;
}

function UserScreen() {
  const { user: me } = useAuth();
  const [page, setPage] = useState(1);
  const [reloadToken, setReloadToken] = useState(0);
  const [outlets, setOutlets] = useState<Outlet[]>([]);
  const [list, setList] = useState<ListState>({ key: "", users: [], meta: null, error: null });
  const [sheetOpen, setSheetOpen] = useState(false);
  const [selected, setSelected] = useState<User | null>(null);
  const [deactivating, setDeactivating] = useState<User | null>(null);
  const [activatingId, setActivatingId] = useState<number | null>(null);

  function openSheet(target: User | null) {
    if (target?.role === "owner" && me?.role !== "owner") {
      toast.info("Akun owner hanya bisa diubah oleh owner.");
      return;
    }
    setSelected(target);
    setSheetOpen(true);
  }

  const reload = () => setReloadToken((t) => t + 1);

  async function activate(target: User) {
    setActivatingId(target.id);
    try {
      await api.updateUser(target.id, { is_active: true });
      toast.success(`${target.name} diaktifkan.`);
      reload();
    } catch (e) {
      toast.error(e instanceof Error ? e.message : "Gagal mengaktifkan pengguna.");
    } finally {
      setActivatingId(null);
    }
  }

  useEffect(() => {
    api
      .outlets()
      .then(({ data }) => setOutlets(data))
      .catch(() => setOutlets([]));
  }, []);

  const key = JSON.stringify([page, reloadToken]);
  const loading = list.key !== key;

  useEffect(() => {
    let cancelled = false;
    api
      .users({ page, per_page: PER_PAGE })
      .then(({ data, meta }) => {
        if (!cancelled) setList({ key, users: data, meta, error: null });
      })
      .catch((e: Error) => {
        if (!cancelled) setList({ key, users: [], meta: null, error: e.message });
      });
    return () => {
      cancelled = true;
    };
  }, [key, page]);

  const meta = list.meta;

  return (
    <div className="flex min-h-0 flex-1 flex-col gap-4 p-4">
      <div className="flex items-center justify-between gap-2">
        <p className="text-sm text-muted-foreground">
          Akun yang bisa masuk ke aplikasi. Pengguna tidak dihapus, hanya dinonaktifkan.
        </p>
        <Button className="shrink-0" onClick={() => openSheet(null)}>
          <PlusIcon />
          Tambah pengguna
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
                <TableHead>Nama</TableHead>
                <TableHead>Username</TableHead>
                <TableHead>Peran</TableHead>
                <TableHead>Gerai</TableHead>
                <TableHead>ID kasir</TableHead>
                <TableHead>PIN void</TableHead>
                <TableHead>Status</TableHead>
                <TableHead className="text-right">Aksi</TableHead>
              </TableRow>
            </TableHeader>
            <TableBody>
              {list.users.length === 0 ? (
                <TableRow>
                  <TableCell colSpan={8} className="h-24 text-center text-muted-foreground">
                    {loading ? <Loader2Icon className="mx-auto size-5 animate-spin" /> : "Belum ada pengguna."}
                  </TableCell>
                </TableRow>
              ) : (
                list.users.map((row) => (
                  <TableRow
                    key={row.id}
                    className={loading ? "cursor-pointer opacity-60" : "cursor-pointer"}
                    tabIndex={0}
                    onClick={() => openSheet(row)}
                    onKeyDown={(e) => {
                      if (e.key === "Enter") openSheet(row);
                    }}
                  >
                    <TableCell className="font-medium">{row.name}</TableCell>
                    <TableCell className="font-mono text-xs">{row.username}</TableCell>
                    <TableCell>{roleLabel[row.role] ?? row.role}</TableCell>
                    <TableCell>{row.outlet ? `${row.outlet.code} · ${row.outlet.name}` : "Semua gerai"}</TableCell>
                    <TableCell className="font-mono text-xs">
                      {row.login_code ?? <span className="text-muted-foreground">—</span>}
                    </TableCell>
                    <TableCell className="text-muted-foreground">
                      {row.role === "store_head" || row.role === "supervisor"
                        ? row.has_pin
                          ? "Ada"
                          : "Belum ada"
                        : "—"}
                    </TableCell>
                    <TableCell>
                      {row.is_active === false ? (
                        <Badge variant="secondary">Nonaktif</Badge>
                      ) : (
                        <Badge variant="outline">Aktif</Badge>
                      )}
                    </TableCell>
                    {/* Klik di area aksi tidak boleh ikut membuka form ubah milik baris. */}
                    <TableCell onClick={(e) => e.stopPropagation()} onKeyDown={(e) => e.stopPropagation()}>
                      <UserRowActions
                        user={row}
                        isSelf={row.id === me?.id}
                        locked={row.role === "owner" && me?.role !== "owner"}
                        busy={activatingId === row.id}
                        onEdit={() => openSheet(row)}
                        onDeactivate={() => setDeactivating(row)}
                        onActivate={() => void activate(row)}
                      />
                    </TableCell>
                  </TableRow>
                ))
              )}
            </TableBody>
          </Table>
        </div>
      )}

      <UserSheet
        open={sheetOpen}
        onOpenChange={setSheetOpen}
        user={selected}
        outlets={outlets}
        onSaved={reload}
      />

      <DeactivateUserDialog
        user={deactivating}
        onOpenChange={(open) => !open && setDeactivating(null)}
        onDone={reload}
      />

      {meta && meta.total > 0 && (
        <div className="flex items-center justify-between text-sm text-muted-foreground">
          <span>
            {formatNumber(meta.total)} pengguna · Hal. {meta.current_page} dari {meta.last_page}
          </span>
          <div className="flex gap-2">
            <Button variant="outline" size="sm" disabled={loading || page <= 1} onClick={() => setPage((p) => p - 1)}>
              Sebelumnya
            </Button>
            <Button
              variant="outline"
              size="sm"
              disabled={loading || page >= meta.last_page}
              onClick={() => setPage((p) => p + 1)}
            >
              Berikutnya
            </Button>
          </div>
        </div>
      )}
    </div>
  );
}
