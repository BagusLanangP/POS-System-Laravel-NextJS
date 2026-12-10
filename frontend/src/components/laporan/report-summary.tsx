import { Card, CardContent, CardHeader, CardTitle } from "@/components/ui/card";
import type { OutletReport } from "@/lib/api";
import { formatNumber, formatRupiah } from "@/lib/format";

function Figure({ label, value, note }: { label: string; value: string; note?: string }) {
  return (
    <Card size="sm">
      <CardHeader>
        <CardTitle className="text-sm font-normal text-muted-foreground">{label}</CardTitle>
      </CardHeader>
      <CardContent>
        <p className="text-xl font-semibold tabular-nums">{value}</p>
        {note && <p className="text-xs text-muted-foreground">{note}</p>}
      </CardContent>
    </Card>
  );
}

export function ReportSummary({ report }: { report: OutletReport }) {
  return (
    <div className="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
      <Figure
        label="Omzet bersih"
        value={formatRupiah(report.net_total)}
        note={`Kotor ${formatRupiah(report.gross_total)} · diskon ${formatRupiah(report.discount_total)}`}
      />
      <Figure label="Jumlah transaksi" value={formatNumber(report.sales_count)} />
      <Figure label="Rata-rata per struk" value={formatRupiah(report.average_per_sale)} />
      <Figure
        label="Void"
        value={`${formatNumber(report.void_count)} transaksi`}
        note={`Senilai ${formatRupiah(report.void_total)}, tidak masuk omzet`}
      />
      <Figure label="Tunai bersih" value={formatRupiah(report.cash_net)} note="Sudah dikurangi kembalian" />
      <Figure label="QRIS" value={formatRupiah(report.qris_total)} />
      <Figure label="EDC" value={formatRupiah(report.edc_total)} />
    </div>
  );
}
