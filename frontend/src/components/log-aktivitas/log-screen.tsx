"use client";

import { useEffect, useState } from "react";
import { DownloadIcon, Loader2Icon, Trash2Icon } from "lucide-react";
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
import { actorName, formatDateTime, subjectText } from "./log-format";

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

  return (
    <div className="flex min-h-0 flex-1 flex-col gap-4 p-4">
      <div className="flex flex-wrap items-end gap-2">
        <label className="flex flex-col gap-1 text-xs text-muted-foreground">
          Dari tanggal
          <Input
            type="date"
            aria-label="Dari tanggal"
            value={from}
            max={to || undefined}
            onChange={(e) => filterChange(() => setFrom(e.target.value))}
          />
        </label>
        <label className="flex flex-col gap-1 text-xs text-muted-foreground">
          Sampai tanggal
          <Input
            type="date"
            aria-label="Sampai tanggal"
            value={to}
            min={from || undefined}
            onChange={(e) => filterChange(() => setTo(e.target.value))}
          />
        </label>
        <label className="flex flex-col gap-1 text-xs text-muted-foreground">
          Pelaku
          <NativeSelect aria-label="Pelaku" value={userId} onChange={(e) => filterChange(() => setUserId(e.target.value))}>
            <option value="">Semua</option>
            {users.map((u) => (
              <option key={u.id} value={u.id}>
                {u.name} ({u.username})
              </option>
            ))}
          </NativeSelect>
        </label>
        <label className="flex flex-col gap-1 text-xs text-muted-foreground">
          Jenis
          <NativeSelect aria-label="Jenis aktivitas" value={group} onChange={(e) => filterChange(() => setGroup(e.target.value))}>
            <option value="">Semua</option>
            {groups.map((g) => (
              <option key={g} value={g}>
                {g}
              </option>
            ))}
          </NativeSelect>
        </label>
        <Input
          aria-label="Cari log"
          placeholder="Cari pelaku atau isi log…"
          className="min-w-48 flex-1"
          value={search}
          onChange={(e) => filterChange(() => setSearch(e.target.value))}
        />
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

      {list.error && !loading ? (
        <div className="flex flex-col items-center gap-2 rounded-lg border p-6 text-sm">
          <p className="text-destructive">{list.error}</p>
          <Button variant="outline" size="sm" onClick={reload}>
            Coba lagi
          </Button>
        </div>
      ) : (
        <div className="min-h-0 flex-1 overflow-auto rounded-lg border">
          <Table>
            <TableHeader>
              <TableRow>
                <TableHead>Waktu</TableHead>
                <TableHead>Pelaku</TableHead>
                <TableHead>Aktivitas</TableHead>
                <TableHead>Objek</TableHead>
              </TableRow>
            </TableHeader>
            <TableBody>
              {list.rows.length === 0 ? (
                <TableRow>
                  <TableCell colSpan={4} className="h-24 text-center text-muted-foreground">
                    {loading ? <Loader2Icon className="mx-auto size-5 animate-spin" /> : "Tidak ada log pada rentang ini."}
                  </TableCell>
                </TableRow>
              ) : (
                list.rows.map((row) => (
                  <TableRow
                    key={row.id}
                    tabIndex={0}
                    className="cursor-pointer"
                    aria-label={`Lihat detail: ${row.label}`}
                    onClick={() => setSelected(row)}
                    onKeyDown={(e) => {
                      if (e.key === "Enter") setSelected(row);
                    }}
                  >
                    <TableCell className="whitespace-nowrap tabular-nums">{formatDateTime(row.created_at)}</TableCell>
                    <TableCell>{actorName(row.actor, row.action)}</TableCell>
                    <TableCell>
                      <span className="mr-2">{row.label}</span>
                      <Badge variant={GROUP_VARIANT[row.group] ?? "outline"}>{row.group}</Badge>
                    </TableCell>
                    <TableCell className="text-muted-foreground">{subjectText(row.subject_type, row.subject_id)}</TableCell>
                  </TableRow>
                ))
              )}
            </TableBody>
          </Table>
        </div>
      )}

      <div className="flex items-center justify-between gap-2 text-sm">
        <span className="text-muted-foreground">
          {list.meta ? `${formatNumber(list.meta.total)} log` : ""}
        </span>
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
