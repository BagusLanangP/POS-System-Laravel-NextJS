"use client";

import { useEffect, useState } from "react";
import { Loader2Icon } from "lucide-react";
import { OpnameDetailDialog } from "@/components/stok/opname-detail-dialog";
import { Button } from "@/components/ui/button";
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from "@/components/ui/table";
import { api, type StockOpname } from "@/lib/api";
import { formatNumber, formatRupiah } from "@/lib/format";

const PER_PAGE = 10;

interface HistoryState {
  key: string;
  rows: StockOpname[];
  lastPage: number;
  error: string | null;
}

interface OpnameHistoryProps {
  outletId: number;
  /** Naik setiap kali ada opname baru, supaya riwayat dimuat ulang dari halaman 1. */
  reloadToken: number;
}

export function OpnameHistory({ outletId, reloadToken }: OpnameHistoryProps) {
  const [page, setPage] = useState(1);
  const [retryToken, setRetryToken] = useState(0);
  const [history, setHistory] = useState<HistoryState>({ key: "", rows: [], lastPage: 1, error: null });
  const [detailId, setDetailId] = useState<number | null>(null);
  const [detailOpen, setDetailOpen] = useState(false);

  // Kembali ke halaman 1 saat ada opname baru (disesuaikan saat render, bukan di effect).
  const [seenToken, setSeenToken] = useState(reloadToken);
  if (seenToken !== reloadToken) {
    setSeenToken(reloadToken);
    setPage(1);
  }

  const key = JSON.stringify([outletId, page, reloadToken, retryToken]);
  const loading = history.key !== key;

  useEffect(() => {
    let cancelled = false;
    api
      .stockOpnames(outletId, { page, per_page: PER_PAGE })
      .then(({ data, meta }) => {
        if (!cancelled) setHistory({ key, rows: data, lastPage: meta?.last_page ?? 1, error: null });
      })
      .catch((e: Error) => {
        if (!cancelled) setHistory({ key, rows: [], lastPage: 1, error: e.message });
      });
    return () => {
      cancelled = true;
    };
  }, [key, outletId, page]);

  const showValue = history.rows.some((h) => h.total_value_difference !== undefined);

  function openDetail(id: number) {
    setDetailId(id);
    setDetailOpen(true);
  }

  return (
    <section className="grid gap-3">
      <h2 className="font-semibold">Riwayat stok opname</h2>
      {history.error && !loading ? (
        <div className="flex flex-col items-center gap-2 rounded-lg border bg-card p-6 text-sm">
          <p className="text-destructive">{history.error}</p>
          <Button variant="outline" size="sm" onClick={() => setRetryToken((t) => t + 1)}>
            Coba lagi
          </Button>
        </div>
      ) : (
        <div className="overflow-auto rounded-lg border bg-card">
          <Table>
            <TableHeader>
              <TableRow>
                <TableHead>Tanggal</TableHead>
                <TableHead>Alasan</TableHead>
                <TableHead className="text-right">Item</TableHead>
                {showValue && <TableHead className="text-right">Nilai selisih</TableHead>}
                <TableHead>Dibuat oleh</TableHead>
              </TableRow>
            </TableHeader>
            <TableBody>
              {history.rows.length === 0 ? (
                <TableRow>
                  <TableCell colSpan={showValue ? 5 : 4} className="h-20 text-center text-muted-foreground">
                    {loading ? <Loader2Icon className="mx-auto size-5 animate-spin" /> : "Belum ada stok opname."}
                  </TableCell>
                </TableRow>
              ) : (
                history.rows.map((h) => (
                  <TableRow
                    key={h.id}
                    tabIndex={0}
                    className={loading ? "cursor-pointer opacity-60" : "cursor-pointer"}
                    onClick={() => openDetail(h.id)}
                    onKeyDown={(e) => {
                      if (e.key === "Enter" && e.target === e.currentTarget) openDetail(h.id);
                    }}
                  >
                    <TableCell>
                      {new Date(h.created_at).toLocaleString("id-ID", { dateStyle: "medium", timeStyle: "short" })}
                    </TableCell>
                    <TableCell className="max-w-xs truncate">{h.reason}</TableCell>
                    <TableCell className="text-right tabular-nums">{formatNumber(h.item_count)}</TableCell>
                    {showValue && (
                      <TableCell className="text-right tabular-nums">
                        {h.total_value_difference !== undefined ? formatRupiah(h.total_value_difference) : "—"}
                      </TableCell>
                    )}
                    <TableCell>{h.created_by.name}</TableCell>
                  </TableRow>
                ))
              )}
            </TableBody>
          </Table>
        </div>
      )}
      {(page > 1 || history.lastPage > 1) && (
        <div className="flex items-center justify-between text-sm text-muted-foreground">
          <span>
            Hal. {page} dari {history.lastPage}
          </span>
          <div className="flex gap-2">
            <Button variant="outline" size="sm" disabled={loading || page <= 1} onClick={() => setPage((p) => p - 1)}>
              Sebelumnya
            </Button>
            <Button
              variant="outline"
              size="sm"
              disabled={loading || page >= history.lastPage}
              onClick={() => setPage((p) => p + 1)}
            >
              Berikutnya
            </Button>
          </div>
        </div>
      )}
      <OpnameDetailDialog open={detailOpen} onOpenChange={setDetailOpen} outletId={outletId} opnameId={detailId} />
    </section>
  );
}
