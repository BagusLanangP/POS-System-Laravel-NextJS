"use client";

import { useEffect, useState } from "react";
import { ChevronRightIcon, DownloadIcon, InboxIcon, Loader2Icon, RotateCcwIcon, SearchIcon, Trash2Icon } from "lucide-react";
import { toast } from "sonner";
import { LogDetailSheet } from "@/components/log-aktivitas/log-detail-sheet";
import { PurgeDialog } from "@/components/log-aktivitas/purge-dialog";
import { toDateInput } from "@/components/promo/promo-dates";
import { Badge } from "@/components/ui/badge";
import { Button } from "@/components/ui/button";
import { Input } from "@/components/ui/input";
import { NativeSelect } from "@/components/ui/native-select";
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from "@/components/ui/table";
import {
  api,
  downloadAuditCsv,
  type AuditAction,
  type AuditLogEntry,
  type AuditLogQuery,
  type PageMeta,
  type User,
} from "@/lib/api";
import { formatNumber } from "@/lib/format";
import { cn } from "@/lib/utils";
import { actorName, formatDate, formatTime, subjectText } from "./log-format";

const PER_PAGE = 25;

/** Pembersihan tidak dibatasi grup; badge hanya membantu mata memilah. */
const GROUP_VARIANT: Record<string, "default" | "secondary" | "outline" | "destructive"> = {
  Keamanan: "destructive",
  "Log aktivitas": "secondary",
  Sistem: "secondary",
};

interface ListState {
  key: string;
  rows: AuditLogEntry[];
  meta: PageMeta | null;
  error: string | null;
}

function daysAgo(days: number): string {
  const date = new Date();
  date.setDate(date.getDate() - days);
  return toDateInput(date);
}

function FilterField({ label, htmlFor, children }: { label: string; htmlFor: string; children: React.ReactNode }) {
  return (
    <div className="flex min-w-0 flex-col gap-1.5">
      <label htmlFor={htmlFor} className="text-xs font-medium text-muted-foreground">
        {label}
      </label>
      {children}
    </div>
  );
}

export function LogScreen({ canPurge }: { canPurge: boolean }) {
  const [from, setFrom] = useState(() => daysAgo(30));
  const [to, setTo] = useState("");
  const [userId, setUserId] = useState("");
  const [group, setGroup] = useState("");
  const [search, setSearch] = useState("");
  const [page, setPage] = useState(1);
  const [reloadToken, setReloadToken] = useState(0);
  const [list, setList] = useState<ListState>({ key: "", rows: [], meta: null, error: null });
  const [users, setUsers] = useState<User[]>([]);
  const [actions, setActions] = useState<AuditAction[]>([]);
  const [selected, setSelected] = useState<AuditLogEntry | null>(null);
  const [purgeOpen, setPurgeOpen] = useState(false);
  const [downloading, setDownloading] = useState(false);

  const term = search.trim();
  const query: AuditLogQuery = {
    from: from || undefined,
    to: to || undefined,
    user_id: userId ? Number(userId) : undefined,
    group: group || undefined,
    q: term || undefined,
  };
  const key = JSON.stringify([query, page, reloadToken]);
  const loading = list.key !== key;
  const reload = () => setReloadToken((t) => t + 1);

  // Pilihan filter (pelaku dan jenis) dimuat sekali.
  useEffect(() => {
    api
      .users({ per_page: 100 })
      .then(({ data }) => setUsers(data))
      .catch(() => setUsers([]));
    api
      .auditActions()
      .then(({ data }) => setActions(data))
      .catch(() => setActions([]));
  }, []);

  useEffect(() => {
    let cancelled = false;
    const timer = setTimeout(
      () => {
        api
          .auditLogs({ ...query, page, per_page: PER_PAGE })
          .then(({ data, meta }) => {
            if (!cancelled) setList({ key, rows: data, meta, error: null });
          })
          .catch((e: Error) => {
            if (!cancelled) setList({ key, rows: [], meta: null, error: e.message });
          });
      },
      term ? 250 : 0,
    );
    return () => {
      cancelled = true;
      clearTimeout(timer);
    };
    // query dibentuk dari state yang sama dengan key.
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [key]);

  const groups = [...new Set(actions.map((a) => a.group))];
  const lastPage = list.meta?.last_page ?? 1;

  function filterChange(apply: () => void) {
    apply();
    setPage(1);
  }

  async function download() {
    setDownloading(true);
    try {
      await downloadAuditCsv(query);
      toast.success("Log diunduh.");
      reload();
    } catch (e) {
      toast.error(e instanceof Error ? e.message : "Gagal mengunduh log.");
    } finally {
      setDownloading(false);
    }
  }

  const isDefaultFilter = from === daysAgo(30) && !to && !userId && !group && !search;

  function resetFilters() {
    setFrom(daysAgo(30));
    setTo("");
    setUserId("");
    setGroup("");
    setSearch("");
    setPage(1);
  }

  return (
    <div className="flex min-h-0 flex-1 flex-col gap-4 overflow-y-auto p-4 md:p-6">
      <div className="flex flex-wrap items-center justify-between gap-3">
        <div className="relative w-full sm:max-w-sm">
          <SearchIcon className="pointer-events-none absolute top-1/2 left-2.5 size-4 -translate-y-1/2 text-muted-foreground" />
          <Input
            aria-label="Cari log"
            placeholder="Cari pelaku atau isi log…"
            className="pl-8"
            value={search}
            onChange={(e) => filterChange(() => setSearch(e.target.value))}
          />
        </div>
        <div className="flex flex-wrap items-center gap-2">
          <Button variant="outline" disabled={downloading} onClick={() => void download()}>
            {downloading ? <Loader2Icon className="animate-spin" /> : <DownloadIcon />}
            Unduh CSV
          </Button>
          {canPurge && (
            <Button variant="outline" onClick={() => setPurgeOpen(true)}>
              <Trash2Icon />
              Bersihkan log…
            </Button>
          )}
        </div>
      </div>

      <div className="grid grid-cols-1 gap-3 rounded-lg border bg-muted/30 p-3 sm:grid-cols-2 lg:grid-cols-[1fr_1fr_1.3fr_1.3fr_auto] lg:items-end">
        <FilterField label="Dari tanggal" htmlFor="log-from">
          <Input
            id="log-from"
            type="date"
            value={from}
            max={to || undefined}
            onChange={(e) => filterChange(() => setFrom(e.target.value))}
          />
        </FilterField>
        <FilterField label="Sampai tanggal" htmlFor="log-to">
          <Input
            id="log-to"
            type="date"
            value={to}
            min={from || undefined}
            onChange={(e) => filterChange(() => setTo(e.target.value))}
          />
        </FilterField>
        <FilterField label="Pelaku" htmlFor="log-user">
          <NativeSelect
            id="log-user"
            className="w-full"
            value={userId}
            onChange={(e) => filterChange(() => setUserId(e.target.value))}
          >
            <option value="">Semua pelaku</option>
            {users.map((u) => (
              <option key={u.id} value={u.id}>
                {u.name} ({u.username})
              </option>
            ))}
          </NativeSelect>
        </FilterField>
        <FilterField label="Jenis aktivitas" htmlFor="log-group">
          <NativeSelect
            id="log-group"
            className="w-full"
            value={group}
            onChange={(e) => filterChange(() => setGroup(e.target.value))}
          >
            <option value="">Semua jenis</option>
            {groups.map((g) => (
              <option key={g} value={g}>
                {g}
              </option>
            ))}
          </NativeSelect>
        </FilterField>
        <Button variant="ghost" disabled={isDefaultFilter} onClick={resetFilters} className="sm:justify-self-start">
          <RotateCcwIcon />
          Atur ulang
        </Button>
      </div>

      {list.error && !loading ? (
        <div className="flex flex-col items-center gap-2 rounded-lg border p-8 text-sm">
          <p className="text-destructive">{list.error}</p>
          <Button variant="outline" size="sm" onClick={reload}>
            Coba lagi
          </Button>
        </div>
      ) : (
        <div className="shrink-0 overflow-x-auto rounded-lg border">
          <Table>
            <TableHeader className="bg-muted/40">
              <TableRow className="hover:bg-transparent">
                <TableHead className="w-44 pl-4">Waktu</TableHead>
                <TableHead>Pelaku</TableHead>
                <TableHead>Aktivitas</TableHead>
                <TableHead>Jenis</TableHead>
                <TableHead className="hidden xl:table-cell">Objek</TableHead>
                <TableHead className="hidden w-8 xl:table-cell" />
              </TableRow>
            </TableHeader>
            <TableBody>
              {list.rows.length === 0 ? (
                <TableRow className="hover:bg-transparent">
                  <TableCell colSpan={6} className="h-40 text-center text-muted-foreground">
                    {loading ? (
                      <Loader2Icon className="mx-auto size-5 animate-spin" />
                    ) : (
                      <div className="flex flex-col items-center gap-2">
                        <InboxIcon className="size-6" />
                        <span>Tidak ada log pada rentang ini.</span>
                      </div>
                    )}
                  </TableCell>
                </TableRow>
              ) : (
                list.rows.map((row) => (
                  <TableRow
                    key={row.id}
                    tabIndex={0}
                    className={cn("cursor-pointer", loading && "opacity-60")}
                    aria-label={`Lihat detail: ${row.label}`}
                    onClick={() => setSelected(row)}
                    onKeyDown={(e) => {
                      if (e.key === "Enter") setSelected(row);
                    }}
                  >
                    <TableCell className="py-2.5 pl-4 whitespace-nowrap">
                      <div className="tabular-nums">{formatDate(row.created_at)}</div>
                      <div className="text-xs text-muted-foreground tabular-nums">{formatTime(row.created_at)}</div>
                    </TableCell>
                    <TableCell className="py-2.5">
                      <div className="font-medium">{actorName(row.actor, row.action)}</div>
                      {row.actor && <div className="text-xs text-muted-foreground">{row.actor.username}</div>}
                    </TableCell>
                    <TableCell className="py-2.5 font-medium">{row.label}</TableCell>
                    <TableCell className="py-2.5">
                      <Badge variant={GROUP_VARIANT[row.group] ?? "outline"}>{row.group}</Badge>
                    </TableCell>
                    <TableCell className="hidden py-2.5 text-muted-foreground xl:table-cell">
                      {subjectText(row.subject_type, row.subject_id)}
                    </TableCell>
                    <TableCell className="hidden py-2.5 pr-3 text-muted-foreground xl:table-cell">
                      <ChevronRightIcon className="size-4" />
                    </TableCell>
                  </TableRow>
                ))
              )}
            </TableBody>
          </Table>
        </div>
      )}

      <div className="flex flex-wrap items-center justify-between gap-2 text-sm">
        <span className="text-muted-foreground">{list.meta ? `${formatNumber(list.meta.total)} log` : ""}</span>
        {lastPage > 1 && (
          <div className="flex items-center gap-2">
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
      </div>

      <LogDetailSheet entry={selected} onOpenChange={(open) => !open && setSelected(null)} />
      {canPurge && <PurgeDialog open={purgeOpen} onOpenChange={setPurgeOpen} onPurged={reload} />}
    </div>
  );
}
