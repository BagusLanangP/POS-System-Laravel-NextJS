"use client";

import { useEffect, useState } from "react";
import { Loader2Icon, RefreshCwIcon } from "lucide-react";
import { CartRemovalsDialog } from "@/components/laporan/cart-removals-dialog";
import { CashMovementsDialog } from "@/components/laporan/cash-movements-dialog";
import { CashierTable } from "@/components/laporan/cashier-table";
import { ReportSummary } from "@/components/laporan/report-summary";
import { ThemeToggle } from "@/components/theme-toggle";
import { Button } from "@/components/ui/button";
import { Input } from "@/components/ui/input";
import { NativeSelect } from "@/components/ui/native-select";
import { Separator } from "@/components/ui/separator";
import { SidebarTrigger } from "@/components/ui/sidebar";
import { api, type CashierReport, type Outlet, type OutletReport } from "@/lib/api";
import { useAuth } from "@/lib/auth";
import { useOutlet } from "@/lib/outlet";
import { isAdminLevel } from "@/lib/permissions";

export default function LaporanPage() {
  const { user } = useAuth();

  return (
    <div className="flex h-full flex-col">
      <header className="flex h-14 shrink-0 items-center gap-2 border-b bg-card px-4">
        <SidebarTrigger className="-ml-1" />
        <Separator orientation="vertical" className="mr-1 data-vertical:h-4 data-vertical:self-center" />
        <h1 className="font-semibold">Laporan harian</h1>
        <div className="ml-auto">
          <ThemeToggle />
        </div>
      </header>
      {user && user.role !== "cashier" ? (
        <ReportScreen isAdmin={isAdminLevel(user.role)} />
      ) : (
        <div className="flex flex-1 items-center justify-center p-6 text-center text-muted-foreground">
          Laporan untuk admin, kepala toko, dan supervisor.
        </div>
      )}
    </div>
  );
}

interface ReportState {
  key: string;
  data: { outlet: OutletReport; cashiers: CashierReport } | null;
  error: string | null;
}

function ReportScreen({ isAdmin }: { isAdmin: boolean }) {
  const { outlet, missing } = useOutlet();
  const [outlets, setOutlets] = useState<Outlet[]>([]);
  const [chosenOutletId, setChosenOutletId] = useState<number | null>(null);
  // Kosong = hari ini menurut zona waktu gerai (ditentukan server).
  const [date, setDate] = useState("");
  const [reloadToken, setReloadToken] = useState(0);
  const [report, setReport] = useState<ReportState>({ key: "", data: null, error: null });
  const [removalsOf, setRemovalsOf] = useState<{ id: number; name: string } | null>(null);

  const [cashOf, setCashOf] = useState<{ id: number; name: string } | null>(null);

  const outletId = chosenOutletId ?? outlet?.id;

  useEffect(() => {
    if (!isAdmin) return;
    api
      .outlets()
      .then(({ data }) => setOutlets(data))
      .catch(() => setOutlets([]));
  }, [isAdmin]);

  const key = JSON.stringify([outletId, date, reloadToken]);
  const loading = report.key !== key;

  useEffect(() => {
    if (outletId === undefined) return;
    let cancelled = false;
    Promise.all([api.dailyOutletReport(outletId, date || undefined), api.dailyCashierReport(outletId, date || undefined)])
      .then(([summary, cashiers]) => {
        if (!cancelled) setReport({ key, data: { outlet: summary.data, cashiers: cashiers.data }, error: null });
      })
      .catch((e: Error) => {
        if (!cancelled) setReport({ key, data: null, error: e.message });
      });
    return () => {
      cancelled = true;
    };
  }, [key, outletId, date]);

  if (missing) {
    return <p className="p-6 text-center text-muted-foreground">Belum ada gerai aktif.</p>;
  }

  // Angka lama tidak pernah ditampilkan di bawah tanggal atau gerai yang baru.
  const data = loading ? null : report.data;
  const shownDate = date || report.data?.outlet.date || "";

  return (
    <div className="flex min-h-0 flex-1 flex-col gap-4 overflow-auto p-4">
      <div className="flex flex-wrap items-center gap-2">
        <Input type="date" aria-label="Tanggal laporan" className="w-44" value={shownDate} onChange={(e) => setDate(e.target.value)} />
        {outlets.length > 1 && (
          <NativeSelect aria-label="Gerai" value={outletId ?? ""} onChange={(e) => setChosenOutletId(Number(e.target.value))}>
            {outlets.map((o) => (
              <option key={o.id} value={o.id}>
                {o.code} · {o.name}
              </option>
            ))}
          </NativeSelect>
        )}
        <Button variant="outline" onClick={() => setReloadToken((t) => t + 1)} disabled={loading}>
          <RefreshCwIcon />
          Muat ulang
        </Button>
      </div>

      {!loading && report.error ? (
        <div className="flex flex-col items-center gap-2 rounded-lg border bg-card p-6 text-sm">
          <p className="text-destructive">{report.error}</p>
          <Button variant="outline" size="sm" onClick={() => setReloadToken((t) => t + 1)}>
            Coba lagi
          </Button>
        </div>
      ) : data ? (
        <>
          <ReportSummary report={data.outlet} />
          <h2 className="font-semibold">Per kasir</h2>
          <div className="shrink-0 overflow-x-auto rounded-lg border bg-card">
            <CashierTable rows={data.cashiers.cashiers} onShowRemovals={setRemovalsOf} onShowCash={setCashOf} />
          </div>
          {outletId !== undefined && (
            <CashMovementsDialog
              outletId={outletId}
              date={date || undefined}
              cashier={cashOf}
              onOpenChange={(open) => {
                if (!open) setCashOf(null);
              }}
            />
          )}
          {outletId !== undefined && (
            <CartRemovalsDialog
              outletId={outletId}
              date={date || undefined}
              cashier={removalsOf}
              onOpenChange={(open) => {
                if (!open) setRemovalsOf(null);
              }}
            />
          )}
        </>
      ) : (
        <Loader2Icon className="mx-auto mt-10 size-6 animate-spin text-muted-foreground" />
      )}
    </div>
  );
}
