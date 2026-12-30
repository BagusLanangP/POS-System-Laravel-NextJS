"use client";

import { useEffect, useRef, useState } from "react";
import { Loader2Icon, PlusIcon, Trash2Icon } from "lucide-react";
import { toast } from "sonner";
import { RupiahInput } from "@/components/kasir/rupiah-input";
import { ProductPicker } from "@/components/stok/product-picker";
import { ReceiptDetailDialog } from "@/components/stok/receipt-detail-dialog";
import { SupplierSheet } from "@/components/supplier/supplier-sheet";
import { Button } from "@/components/ui/button";
import { Input } from "@/components/ui/input";
import { Label } from "@/components/ui/label";
import { NativeSelect } from "@/components/ui/native-select";
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from "@/components/ui/table";
import { api, ApiError, type Product, type StockReceipt, type Supplier } from "@/lib/api";
import { formatNumber, formatRupiah } from "@/lib/format";

const MAX_ROWS = 500;
const MAX_QTY = 1_000_000;
const MAX_COST = 1_000_000_000;
const PER_PAGE = 10;

interface Row {
  product_id: number;
  sku: string;
  name: string;
  unit: string;
  qty: number;
  cost: number;
}

interface HistoryState {
  key: string;
  rows: StockReceipt[];
  lastPage: number;
  error: string | null;
}

interface ReceiptTabProps {
  outletId: number;
  canManage: boolean;
  /** Berubah setiap kali halaman dibuka lagi: daftar supplier dimuat ulang. */
  refreshToken: number;
}

export function ReceiptTab({ outletId, canManage, refreshToken }: ReceiptTabProps) {
  const [supplierId, setSupplierId] = useState("");
  const [suppliers, setSuppliers] = useState<Supplier[]>([]);
  const [supplierLoadFailed, setSupplierLoadFailed] = useState(false);
  const [supplierReload, setSupplierReload] = useState(0);
  const [supplierSheetOpen, setSupplierSheetOpen] = useState(false);
  const [documentNo, setDocumentNo] = useState("");
  const [note, setNote] = useState("");
  const [rows, setRows] = useState<Row[]>([]);
  const rowsRef = useRef<Row[]>([]);
  const [uncertain, setUncertain] = useState(false);
  const [busy, setBusy] = useState(false);
  const [serverErrors, setServerErrors] = useState<Record<string, string[]>>({});
  const [formError, setFormError] = useState<string | null>(null);
  const submitting = useRef(false);

  const [page, setPage] = useState(1);
  const [reloadToken, setReloadToken] = useState(0);
  const [history, setHistory] = useState<HistoryState>({ key: "", rows: [], lastPage: 1, error: null });
  const [detailId, setDetailId] = useState<number | null>(null);
  const [detailOpen, setDetailOpen] = useState(false);

  const key = JSON.stringify([outletId, page, reloadToken]);
  const loading = history.key !== key;

  useEffect(() => {
    let cancelled = false;
    api
      .stockReceipts(outletId, { page, per_page: PER_PAGE })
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

  useEffect(() => {
    let cancelled = false;
    api
      .suppliers()
      .then(({ data }) => {
        if (cancelled) return;
        setSuppliers(data);
        setSupplierLoadFailed(false);
      })
      .catch(() => {
        if (!cancelled) setSupplierLoadFailed(true);
      });
    return () => {
      cancelled = true;
    };
  }, [refreshToken, supplierReload]);

  // Supplier yang sudah terpilih tetap terlihat walau baru dinonaktifkan; server yang menolaknya.
  const supplierOptions = suppliers.filter((s) => s.is_active || String(s.id) === supplierId);

  useEffect(() => {
    rowsRef.current = rows;
  }, [rows]);

  function changeRows(next: (prev: Row[]) => Row[]) {
    setRows(next);
    setUncertain(false);
    setServerErrors({}); // indeks baris bisa bergeser, jadi pesan server lama tidak dipakai lagi
  }

  function addProduct(product: Product) {
    // Satu updater: cek ada/tidak, batas baris, dan batas qty memakai state terbaru,
    // jadi dua pick beruntun untuk produk yang sama tidak membuat baris ganda.
    changeRows((prev) => {
      if (prev.some((r) => r.product_id === product.id)) {
        return prev.map((r) => (r.product_id === product.id ? { ...r, qty: Math.min(r.qty + 1, MAX_QTY) } : r));
      }
      if (prev.length >= MAX_ROWS) {
        toast.error(`Maksimal ${MAX_ROWS} produk per penerimaan.`, { id: "receipt-max-rows" });
        return prev;
      }
      return [
        ...prev,
        { product_id: product.id, sku: product.sku, name: product.name, unit: product.unit, qty: 1, cost: 0 },
      ];
    });
  }

  function updateRow(productId: number, patch: Partial<Row>) {
    changeRows((prev) => prev.map((r) => (r.product_id === productId ? { ...r, ...patch } : r)));
  }

  const rowInvalid = (r: Row) => r.qty < 1 || r.qty > MAX_QTY || r.cost < 0 || r.cost > MAX_COST;
  const canSubmit = canManage && rows.length > 0 && !rows.some(rowInvalid);
  const total = rows.reduce((sum, r) => sum + r.qty * r.cost, 0);

  async function submit() {
    if (submitting.current || !canSubmit) return;
    submitting.current = true;
    setBusy(true);
    setServerErrors({});
    setFormError(null);
    setUncertain(false);
    try {
      const submitted = rows.map((r) => ({ product_id: r.product_id, qty: r.qty, unit_cost: r.cost }));
      await api.createStockReceipt(outletId, {
        ...(supplierId ? { supplier_id: Number(supplierId) } : {}),
        ...(documentNo.trim() ? { document_no: documentNo.trim() } : {}),
        ...(note.trim() ? { note: note.trim() } : {}),
        items: submitted,
      });
      toast.success("Penerimaan barang disimpan.");
      // Hanya baris yang benar-benar terkirim yang dibuang; produk yang baru di-scan saat menyimpan tetap ada.
      const sent = new Set(submitted.map((i) => i.product_id));
      if (rowsRef.current.every((r) => sent.has(r.product_id))) {
        setSupplierId("");
        setDocumentNo("");
        setNote("");
      }
      setRows((prev) => prev.filter((r) => !sent.has(r.product_id)));
      setPage(1);
      setReloadToken((t) => t + 1);
    } catch (e) {
      if (e instanceof ApiError && e.errors) {
        setServerErrors(e.errors);
        const general = Object.entries(e.errors)
          .filter(([field]) => !field.startsWith("items."))
          .flatMap(([, messages]) => messages);
        setFormError(general.length ? general.join(" ") : e.message);
      } else {
        const message = e instanceof Error ? e.message : "Gagal menyimpan penerimaan.";
        setFormError(message);
        toast.error(message);
        if (e instanceof ApiError && (e.status === 0 || e.status >= 500)) {
          // Respons bisa hilang padahal data sudah tersimpan: muat ulang riwayat dan minta pengguna memeriksanya.
          setUncertain(true);
          setPage(1);
          setReloadToken((t) => t + 1);
        }
      }
    } finally {
      submitting.current = false;
      setBusy(false);
    }
  }

  const rowError = (index: number, field: string) => serverErrors[`items.${index}.${field}`]?.[0];

  return (
    <div className="flex h-full min-h-0 flex-col gap-6 overflow-y-auto text-foreground">
      <section className="grid gap-4">
        <div className="grid gap-3 sm:grid-cols-3">
          <div className="grid gap-1.5">
            <Label htmlFor="receipt-supplier">Supplier (opsional)</Label>
            <div className="flex gap-2">
              <NativeSelect
                id="receipt-supplier"
                className="min-w-0 flex-1"
                disabled={busy}
                value={supplierId}
                onChange={(e) => {
                  setSupplierId(e.target.value);
                  setUncertain(false);
                }}
              >
                <option value="">Tanpa supplier</option>
                {supplierOptions.map((s) => (
                  <option key={s.id} value={s.id}>
                    {s.is_active ? s.name : `${s.name} (nonaktif)`}
                  </option>
                ))}
              </NativeSelect>
              <Button type="button" variant="outline" disabled={busy} onClick={() => setSupplierSheetOpen(true)}>
                <PlusIcon />
                Supplier baru
              </Button>
            </div>
            {supplierLoadFailed && (
              <p className="text-sm text-destructive">
                Daftar supplier gagal dimuat.{" "}
                <button type="button" className="underline" onClick={() => setSupplierReload((t) => t + 1)}>
                  Coba lagi
                </button>
              </p>
            )}
            {serverErrors.supplier_id && <p className="text-sm text-destructive">{serverErrors.supplier_id[0]}</p>}
          </div>
          <div className="grid gap-1.5">
            <Label htmlFor="receipt-doc">Nomor faktur / surat jalan (opsional)</Label>
            <Input
              id="receipt-doc"
              maxLength={100}
              disabled={busy}
              value={documentNo}
              onChange={(e) => {
                setDocumentNo(e.target.value);
                setUncertain(false);
              }}
            />
            {serverErrors.document_no && <p className="text-sm text-destructive">{serverErrors.document_no[0]}</p>}
          </div>
          <div className="grid gap-1.5">
            <Label htmlFor="receipt-note">Catatan</Label>
            <Input
              id="receipt-note"
              maxLength={500}
              disabled={busy}
              value={note}
              onChange={(e) => {
                setNote(e.target.value);
                setUncertain(false);
              }}
            />
            {serverErrors.note && <p className="text-sm text-destructive">{serverErrors.note[0]}</p>}
          </div>
        </div>

        <ProductPicker onPick={addProduct} autoFocus disabled={busy} />

        <div className="overflow-auto rounded-lg border bg-card">
          <Table>
            <TableHeader>
              <TableRow>
                <TableHead>SKU</TableHead>
                <TableHead>Nama</TableHead>
                <TableHead className="w-32 text-right">Qty</TableHead>
                <TableHead className="w-48 text-right">Harga beli / satuan</TableHead>
                <TableHead className="w-36 text-right">Subtotal</TableHead>
                <TableHead className="w-12" />
              </TableRow>
            </TableHeader>
            <TableBody>
              {rows.length === 0 ? (
                <TableRow>
                  <TableCell colSpan={6} className="h-20 text-center text-muted-foreground">
                    Scan atau cari produk untuk menambah baris.
                  </TableCell>
                </TableRow>
              ) : (
                rows.map((r, index) => {
                  const qtyError =
                    rowError(index, "qty") ?? (r.qty > MAX_QTY || r.qty < 1 ? "Qty harus 1 sampai 1.000.000." : null);
                  const costError =
                    rowError(index, "unit_cost") ??
                    (r.cost > MAX_COST ? "Harga maksimal Rp 1.000.000.000." : null);
                  const productError = rowError(index, "product_id");
                  return (
                    <TableRow key={r.product_id} className="align-top">
                      <TableCell className="font-mono text-xs">{r.sku}</TableCell>
                      <TableCell>
                        <div className="font-medium">{r.name}</div>
                        {productError && <p className="text-xs text-destructive">{productError}</p>}
                      </TableCell>
                      <TableCell className="text-right">
                        <Input
                          aria-label={`Qty ${r.name}`}
                          inputMode="numeric"
                          autoComplete="off"
                          placeholder="0"
                          disabled={busy}
                          className="h-9 text-right tabular-nums"
                          value={r.qty ? String(r.qty) : ""}
                          onChange={(e) => {
                            const digits = e.target.value.replace(/\D/g, "").slice(0, 7);
                            updateRow(r.product_id, { qty: digits ? Number.parseInt(digits, 10) : 0 });
                          }}
                        />
                        {qtyError && <p className="mt-1 text-xs text-destructive">{qtyError}</p>}
                      </TableCell>
                      <TableCell className="text-right">
                        <RupiahInput
                          id={`cost-${r.product_id}`}
                          value={r.cost}
                          disabled={busy}
                          className="h-9 text-base"
                          onChange={(cost) => updateRow(r.product_id, { cost })}
                        />
                        {costError && <p className="mt-1 text-xs text-destructive">{costError}</p>}
                        {r.cost === 0 && !costError && (
                          <p className="mt-1 text-xs font-medium text-yellow-600 dark:text-yellow-400">Modal Rp 0</p>
                        )}
                      </TableCell>
                      <TableCell className="pt-4 text-right tabular-nums">{formatRupiah(r.qty * r.cost)}</TableCell>
                      <TableCell>
                        <Button
                          type="button"
                          variant="ghost"
                          size="icon"
                          aria-label={`Hapus ${r.name}`}
                          disabled={busy}
                          onClick={() => changeRows((prev) => prev.filter((x) => x.product_id !== r.product_id))}
                        >
                          <Trash2Icon />
                        </Button>
                      </TableCell>
                    </TableRow>
                  );
                })
              )}
            </TableBody>
          </Table>
        </div>

        {serverErrors.items && <p className="text-sm text-destructive">{serverErrors.items[0]}</p>}
        {formError && <p className="text-sm text-destructive">{formError}</p>}
        {uncertain && (
          <div
            role="alert"
            className="flex items-start justify-between gap-3 rounded-lg border border-yellow-500/50 bg-yellow-500/10 p-3 text-sm"
          >
            <p>Status penyimpanan tidak pasti — periksa Riwayat penerimaan sebelum menyimpan ulang.</p>
            <Button type="button" variant="ghost" size="sm" onClick={() => setUncertain(false)}>
              Tutup
            </Button>
          </div>
        )}

        <div className="flex flex-wrap items-center justify-between gap-3">
          <div className="text-sm text-muted-foreground">
            {formatNumber(rows.length)} produk · Total modal{" "}
            <span className="font-semibold text-foreground tabular-nums">{formatRupiah(total)}</span>
          </div>
          <Button type="button" disabled={busy || !canSubmit} onClick={() => void submit()}>
            {busy && <Loader2Icon className="animate-spin" />}
            Simpan penerimaan
          </Button>
        </div>
      </section>

      <section className="grid gap-3">
        <h2 className="font-semibold">Riwayat penerimaan</h2>
        {history.error && !loading ? (
          <div className="flex flex-col items-center gap-2 rounded-lg border bg-card p-6 text-sm">
            <p className="text-destructive">{history.error}</p>
            <Button variant="outline" size="sm" onClick={() => setReloadToken((t) => t + 1)}>
              Coba lagi
            </Button>
          </div>
        ) : (
          <div className="overflow-auto rounded-lg border bg-card">
            <Table>
              <TableHeader>
                <TableRow>
                  <TableHead>Tanggal</TableHead>
                  <TableHead>Supplier</TableHead>
                  <TableHead>No. faktur</TableHead>
                  <TableHead className="text-right">Item</TableHead>
                  {history.rows.some((h) => h.total_cost !== undefined) && (
                    <TableHead className="text-right">Total modal</TableHead>
                  )}
                  <TableHead>Dibuat oleh</TableHead>
                </TableRow>
              </TableHeader>
              <TableBody>
                {history.rows.length === 0 ? (
                  <TableRow>
                    <TableCell colSpan={6} className="h-20 text-center text-muted-foreground">
                      {loading ? <Loader2Icon className="mx-auto size-5 animate-spin" /> : "Belum ada penerimaan."}
                    </TableCell>
                  </TableRow>
                ) : (
                  history.rows.map((h) => (
                    <TableRow
                      key={h.id}
                      tabIndex={0}
                      className={loading ? "cursor-pointer opacity-60" : "cursor-pointer"}
                      onClick={() => {
                        setDetailId(h.id);
                        setDetailOpen(true);
                      }}
                      onKeyDown={(e) => {
                        if (e.key === "Enter" && e.target === e.currentTarget) {
                          setDetailId(h.id);
                          setDetailOpen(true);
                        }
                      }}
                    >
                      <TableCell>
                        {new Date(h.created_at).toLocaleString("id-ID", { dateStyle: "medium", timeStyle: "short" })}
                      </TableCell>
                      <TableCell>{h.supplier_name || "—"}</TableCell>
                      <TableCell>{h.document_no || "—"}</TableCell>
                      <TableCell className="text-right tabular-nums">{formatNumber(h.item_count)}</TableCell>
                      {history.rows.some((x) => x.total_cost !== undefined) && (
                        <TableCell className="text-right tabular-nums">
                          {h.total_cost !== undefined ? formatRupiah(h.total_cost) : "—"}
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
      </section>

      <SupplierSheet
        open={supplierSheetOpen}
        onOpenChange={setSupplierSheetOpen}
        supplier={null}
        onSaved={(created) => {
          setSuppliers((prev) =>
            [...prev, created].sort((a, b) => a.name.localeCompare(b.name, "id", { sensitivity: "base" })),
          );
          setSupplierId(String(created.id));
          setUncertain(false);
        }}
      />
      <ReceiptDetailDialog open={detailOpen} onOpenChange={setDetailOpen} outletId={outletId} receiptId={detailId} />
    </div>
  );
}
