import type { PaymentMethod, Sale } from "@/lib/api";
import type { PaperWidth } from "@/lib/printer-settings";

const METHOD_LABEL: Record<PaymentMethod, string> = { cash: "Tunai", qris: "QRIS", edc: "EDC" };

const number = new Intl.NumberFormat("id-ID");

/** dd/MM/yyyy HH:mm di zona waktu gerai. */
function formatReceiptTime(iso: string, timeZone: string): string {
  const parts = Object.fromEntries(
    new Intl.DateTimeFormat("en-GB", {
      timeZone,
      day: "2-digit",
      month: "2-digit",
      year: "numeric",
      hour: "2-digit",
      minute: "2-digit",
      hourCycle: "h23",
    })
      .formatToParts(new Date(iso))
      .map((p) => [p.type, p.value]),
  );
  return `${parts.day}/${parts.month}/${parts.year} ${parts.hour}:${parts.minute}`;
}

function Row({ left, right, bold, indent }: { left: string; right: string; bold?: boolean; indent?: boolean }) {
  return (
    <div
      style={{
        display: "flex",
        justifyContent: "space-between",
        gap: "1ch",
        fontWeight: bold ? 700 : 400,
        paddingLeft: indent ? "2ch" : 0,
      }}
    >
      <span>{left}</span>
      <span style={{ whiteSpace: "nowrap" }}>{right}</span>
    </div>
  );
}

const rule = <div style={{ borderTop: "1px dashed #000", margin: "4px 0" }} />;

/**
 * Struk belanja untuk printer thermal. Semua angka dari server. Tidak ada
 * baris PPN: toko belum PKP.
 */
export function Receipt({ sale, reprint, paperWidth }: { sale: Sale; reprint: boolean; paperWidth: PaperWidth }) {
  const { outlet } = sale;
  return (
    <div
      style={{
        width: `${paperWidth - 6}mm`,
        padding: "2mm 3mm",
        fontFamily: "ui-monospace, 'Courier New', monospace",
        fontSize: paperWidth === 58 ? "10px" : "12px",
        lineHeight: 1.35,
        color: "#000",
        background: "#fff",
      }}
    >
      <div style={{ textAlign: "center" }}>
        <div style={{ fontWeight: 700, fontSize: "1.15em" }}>{outlet.name}</div>
        {outlet.address && <div>{outlet.address}</div>}
        {outlet.phone && <div>Telp {outlet.phone}</div>}
      </div>
      {rule}
      <Row left="No" right={sale.receipt_no} />
      {reprint && <div style={{ textAlign: "center", fontWeight: 700 }}>CETAK ULANG</div>}
      {sale.void && (
        <div style={{ textAlign: "center", fontWeight: 700, fontSize: "1.15em", margin: "2px 0" }}>*** DIBATALKAN ***</div>
      )}
      <Row left="Tgl" right={formatReceiptTime(sale.created_at, outlet.timezone)} />
      <Row left="Kasir" right={sale.cashier.name} />
      {rule}
      {(sale.items ?? []).map((item) => (
        <div key={item.product_id}>
          <div>{item.product_name}</div>
          <Row
            indent
            left={`${number.format(item.qty)} x ${number.format(item.unit_price)}`}
            right={number.format(item.unit_price * item.qty)}
          />
          {item.discount_amount > 0 && <Row indent left="Diskon" right={`-${number.format(item.discount_amount)}`} />}
        </div>
      ))}
      {rule}
      <Row left="Subtotal" right={number.format(sale.subtotal)} />
      {sale.discount_total > 0 && <Row left="Diskon" right={`-${number.format(sale.discount_total)}`} />}
      <Row left="TOTAL" right={number.format(sale.grand_total)} bold />
      {(sale.payments ?? []).map((payment, index) => (
        <div key={index}>
          <Row left={METHOD_LABEL[payment.method]} right={number.format(payment.amount)} />
          {payment.reference_no && <div style={{ paddingLeft: "2ch" }}>Ref {payment.reference_no}</div>}
        </div>
      ))}
      <Row left="Kembali" right={number.format(sale.change_amount)} />
      {sale.void && (
        <>
          {rule}
          <div>Dibatalkan {formatReceiptTime(sale.void.voided_at, outlet.timezone)}</div>
          <div>Alasan: {sale.void.reason}</div>
          <div>Disetujui: {sale.void.approved_by.name}</div>
        </>
      )}
      {rule}
      <div style={{ textAlign: "center" }}>Terima kasih</div>
    </div>
  );
}
