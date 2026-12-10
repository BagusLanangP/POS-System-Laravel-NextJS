import { Badge } from "@/components/ui/badge";
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from "@/components/ui/table";
import type { CashierReportRow } from "@/lib/api";
import { formatNumber, formatRupiah } from "@/lib/format";

function Difference({ value }: { value: number | null }) {
  if (value === null) return <span className="text-muted-foreground">—</span>;
  if (value === 0) return <span>Pas</span>;
  return value < 0 ? (
    <span className="font-medium text-destructive">Kurang {formatRupiah(-value)}</span>
  ) : (
    <span className="font-medium">Lebih {formatRupiah(value)}</span>
  );
}

const money = "text-right tabular-nums";

export function CashierTable({ rows }: { rows: CashierReportRow[] }) {
  return (
    <Table>
      <TableHeader>
        <TableRow>
          <TableHead>Kasir</TableHead>
          <TableHead>Selisih kas</TableHead>
          <TableHead className="text-right">Transaksi</TableHead>
          <TableHead className="text-right">Omzet bersih</TableHead>
          <TableHead className="text-right">Tunai bersih</TableHead>
          <TableHead className="text-right">QRIS</TableHead>
          <TableHead className="text-right">EDC</TableHead>
          <TableHead className="text-right">Void</TableHead>
          <TableHead className="text-right">Shift</TableHead>
          <TableHead className="text-right">Omzet kotor</TableHead>
          <TableHead className="text-right">Diskon</TableHead>
          <TableHead className="text-right">Rata-rata</TableHead>
        </TableRow>
      </TableHeader>
      <TableBody>
        {rows.length === 0 ? (
          <TableRow>
            <TableCell colSpan={12} className="h-24 text-center text-muted-foreground">
              Tidak ada transaksi atau shift pada tanggal ini.
            </TableCell>
          </TableRow>
        ) : (
          rows.map((row) => (
            <TableRow key={row.cashier.id}>
              <TableCell>
                <p className="font-medium">{row.cashier.name}</p>
                <p className="text-xs text-muted-foreground">{row.cashier.username}</p>
              </TableCell>
              <TableCell>
                <div className="flex items-center gap-2">
                  <Difference value={row.cash_difference} />
                  {row.open_shift_count > 0 && (
                    <Badge variant="outline">{formatNumber(row.open_shift_count)} shift belum ditutup</Badge>
                  )}
                </div>
              </TableCell>
              <TableCell className={money}>{formatNumber(row.sales_count)}</TableCell>
              <TableCell className={`${money} font-medium`}>{formatRupiah(row.net_total)}</TableCell>
              <TableCell className={money}>{formatRupiah(row.cash_net)}</TableCell>
              <TableCell className={money}>{formatRupiah(row.qris_total)}</TableCell>
              <TableCell className={money}>{formatRupiah(row.edc_total)}</TableCell>
              <TableCell className={money}>
                {row.void_count === 0 ? "0" : `${formatNumber(row.void_count)} · ${formatRupiah(row.void_total)}`}
              </TableCell>
              <TableCell className={money}>{formatNumber(row.shift_count)}</TableCell>
              <TableCell className={money}>{formatRupiah(row.gross_total)}</TableCell>
              <TableCell className={money}>{formatRupiah(row.discount_total)}</TableCell>
              <TableCell className={money}>{formatRupiah(row.average_per_sale)}</TableCell>
            </TableRow>
          ))
        )}
      </TableBody>
    </Table>
  );
}
