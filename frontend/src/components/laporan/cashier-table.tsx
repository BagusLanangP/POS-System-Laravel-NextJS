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

/**
 * Nilai barang dihapus di atas persentase ini dari omzet bersih diberi tanda.
 * Patokan awal; sesuaikan setelah ada data beberapa minggu dari toko.
 */
const REMOVAL_WARN_RATIO = 0.05;

function Removals({ row, onShow }: { row: CashierReportRow; onShow: () => void }) {
  if (row.removal_count === 0 && row.cancel_count === 0) return <span>0</span>;
  const warn = row.removal_total > 0 && row.removal_total > row.net_total * REMOVAL_WARN_RATIO;
  return (
    <button
      type="button"
      onClick={onShow}
      className="inline-flex flex-col items-end gap-0.5 rounded-md px-1 text-right underline-offset-4 hover:underline focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
      title="Lihat rincian"
    >
      <span className={warn ? "font-medium text-destructive" : undefined}>
        {warn && "⚠ "}
        {formatNumber(row.removal_count)}× · {formatRupiah(row.removal_total)}
      </span>
      {row.cancel_count > 0 && (
        <span className="text-xs text-muted-foreground">{formatNumber(row.cancel_count)} transaksi dibatalkan</span>
      )}
    </button>
  );
}

function OtherCash({ row, onShow }: { row: CashierReportRow; onShow: () => void }) {
  if (row.movement_in === 0 && row.movement_out === 0 && row.movement_cancelled_count === 0) {
    return <span className="text-muted-foreground">—</span>;
  }
  return (
    <button
      type="button"
      onClick={onShow}
      className="inline-flex flex-col items-start gap-0.5 rounded-md px-1 text-left tabular-nums underline-offset-4 hover:underline focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
      title="Lihat rincian"
    >
      {row.movement_out > 0 && <span>Keluar {formatRupiah(row.movement_out)}</span>}
      {row.movement_in > 0 && <span>Masuk {formatRupiah(row.movement_in)}</span>}
      {row.movement_cancelled_count > 0 && (
        <span className="text-xs text-muted-foreground">{formatNumber(row.movement_cancelled_count)} dibatalkan</span>
      )}
    </button>
  );
}

export function CashierTable({
  rows,
  onShowRemovals,
  onShowCash,
}: {
  rows: CashierReportRow[];
  onShowRemovals: (cashier: CashierReportRow["cashier"]) => void;
  onShowCash: (cashier: CashierReportRow["cashier"]) => void;
}) {
  return (
    <Table>
      <TableHeader>
        <TableRow>
          <TableHead>Kasir</TableHead>
          <TableHead>Selisih kas</TableHead>
          <TableHead>Kas lain</TableHead>
          <TableHead className="text-right">Transaksi</TableHead>
          <TableHead className="text-right">Omzet bersih</TableHead>
          <TableHead className="text-right">Tunai bersih</TableHead>
          <TableHead className="text-right">QRIS</TableHead>
          <TableHead className="text-right">EDC</TableHead>
          <TableHead className="text-right">Void</TableHead>
          <TableHead className="text-right">Dihapus</TableHead>
          <TableHead className="text-right">Shift</TableHead>
          <TableHead className="text-right">Omzet kotor</TableHead>
          <TableHead className="text-right">Diskon</TableHead>
          <TableHead className="text-right">Rata-rata</TableHead>
        </TableRow>
      </TableHeader>
      <TableBody>
        {rows.length === 0 ? (
          <TableRow>
            <TableCell colSpan={14} className="h-24 text-center text-muted-foreground">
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
              <TableCell>
                <OtherCash row={row} onShow={() => onShowCash(row.cashier)} />
              </TableCell>
              <TableCell className={money}>{formatNumber(row.sales_count)}</TableCell>
              <TableCell className={`${money} font-medium`}>{formatRupiah(row.net_total)}</TableCell>
              <TableCell className={money}>{formatRupiah(row.cash_net)}</TableCell>
              <TableCell className={money}>{formatRupiah(row.qris_total)}</TableCell>
              <TableCell className={money}>{formatRupiah(row.edc_total)}</TableCell>
              <TableCell className={money}>
                {row.void_count === 0 ? "0" : `${formatNumber(row.void_count)} · ${formatRupiah(row.void_total)}`}
              </TableCell>
              <TableCell className={money}>
                <Removals row={row} onShow={() => onShowRemovals(row.cashier)} />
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
