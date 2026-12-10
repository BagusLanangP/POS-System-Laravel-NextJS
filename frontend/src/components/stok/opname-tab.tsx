"use client";

import { useRef, useState } from "react";
import { Loader2Icon, Trash2Icon } from "lucide-react";
import { toast } from "sonner";
import { OpnameHistory } from "@/components/stok/opname-history";
import { OpnameStatus, signed } from "@/components/stok/opname-status";
import { ProductPicker } from "@/components/stok/product-picker";
import { Button } from "@/components/ui/button";
import { Input } from "@/components/ui/input";
import { Label } from "@/components/ui/label";
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from "@/components/ui/table";
import { api, ApiError, type Product, type StockOpname } from "@/lib/api";
import { formatNumber, formatRupiah } from "@/lib/format";

const MAX_ROWS = 500;
const MAX_QTY = 1_000_000;

interface Row {
  product_id: number;
  sku: string;
  name: string;
  /** null = belum diketahui (sedang dimuat atau gagal dimuat). */
  system: number | null;
  systemError: string | null;
  /** Kosong sampai diisi; kosong tidak pernah dianggap 0. */
  counted: string;
}

interface OpnameTabProps {
  outletId: number;
  canManage: boolean;
}

export function OpnameTab({ outletId, canManage }: OpnameTabProps) {
  const [reason, setReason] = useState("");
  const [rows, setRows] = useState<Row[]>([]);
  const rowsRef = useRef<Row[]>([]);
  const [busy, setBusy] = useState(false);
  const [serverErrors, setServerErrors] = useState<Record<string, string[]>>({});
  const [formError, setFormError] = useState<string | null>(null);
  const [result, setResult] = useState<StockOpname | null>(null);
  const [uncertain, setUncertain] = useState(false);
  const [reloadToken, setReloadToken] = useState(0);
  const submitting = useRef(false);
  const countedInputs = useRef<Record<number, HTMLInputElement | null>>({});
  const loadSeq = useRef<Record<number, number>>({});

  // Satu pintu perubahan baris: rowsRef selalu yang terbaru, jadi pengecekan "sudah ada"
  // dan jawaban yang datang terlambat tidak memakai state basi.
  function commit(next: Row[], keepErrors = false) {
    rowsRef.current = next;
    setRows(next);
    if (!keepErrors) {
      setServerErrors({});
      setUncertain(false);
    } // indeks baris bisa bergeser, pesan server lama tidak dipakai lagi
  }

  function patchRow(productId: number, patch: Partial<Row>, keepErrors = false) {
    if (!rowsRef.current.some((r) => r.product_id === productId)) return; // baris sudah dihapus
    commit(
      rowsRef.current.map((r) => (r.product_id === productId ? { ...r, ...patch } : r)),
      keepErrors,
    );
  }

  function loadSystemQty(productId: number, sku: string) {
    const seq = (loadSeq.current[productId] ?? 0) + 1;
    loadSeq.current[productId] = seq;
    patchRow(productId, { system: null, systemError: null }, true);
    api
      .stock(outletId, { search: sku, per_page: 100 })
      .then(({ data }) => {
        if (loadSeq.current[productId] !== seq) return;
        const found = data.find((b) => b.product_id === productId);
        // Daftar stok memuat semua produk aktif, jadi "tidak ada" berarti pencarian meleset, bukan stok 0.
        if (!found) {
          patchRow(productId, { system: null, systemError: "Stok sistem tidak ditemukan, coba lagi" }, true);
          return;
        }
        patchRow(productId, { system: found.qty, systemError: null }, true);
      })
      .catch((e: Error) => {
        if (loadSeq.current[productId] !== seq) return;
        patchRow(productId, { system: null, systemError: e.message || "Gagal memuat stok sistem." }, true);
      });
  }

  // Picker memfokuskan dirinya sendiri setelah onPick, jadi fokus baris ditunda satu frame.
  function focusCounted(productId: number) {
    requestAnimationFrame(() => countedInputs.current[productId]?.focus());
  }

  function addProduct(product: Product) {
    const current = rowsRef.current;
    if (current.some((r) => r.product_id === product.id)) {
      focusCounted(product.id);
      return;
    }
    if (current.length >= MAX_ROWS) {
      toast.error(`Maksimal ${MAX_ROWS} produk per opname.`, { id: "opname-max-rows" });
      return;
    }
    commit([
      ...current,
      { product_id: product.id, sku: product.sku, name: product.name, system: null, systemError: null, counted: "" },
    ]);
    loadSystemQty(product.id, product.sku);
  }

  const countedNum = (r: Row) => (r.counted === "" ? null : Number.parseInt(r.counted, 10));
  const rowReady = (r: Row) => {
    const n = countedNum(r);
    return r.system !== null && n !== null && n <= MAX_QTY;
  };
  const canSubmit = canManage && reason.trim() !== "" && rows.length > 0 && rows.every(rowReady);

  async function submit() {
    if (submitting.current || !canSubmit) return;
    submitting.current = true;
    setBusy(true);
    setServerErrors({});
    setFormError(null);
    setUncertain(false);
    try {
      const submitted = rowsRef.current.map((r) => ({
        product_id: r.product_id,
        counted_qty: Number.parseInt(r.counted, 10),
      }));
      const { data } = await api.createStockOpname(outletId, { reason: reason.trim(), items: submitted });
      toast.success("Stok opname disimpan.");
      setResult(data);
      // Hanya baris yang benar-benar terkirim yang dibuang; produk yang baru di-scan saat menyimpan tetap ada.
      const sent = new Set(submitted.map((i) => i.product_id));
      for (const id of sent) delete loadSeq.current[id];
      const remaining = rowsRef.current.filter((r) => !sent.has(r.product_id));
      if (remaining.length === 0) setReason("");
      commit(remaining);
      setReloadToken((t) => t + 1);
    } catch (e) {
      if (e instanceof ApiError && e.errors) {
        setServerErrors(e.errors);
        const general = Object.entries(e.errors)
          .filter(([field]) => !field.startsWith("items."))
          .flatMap(([, messages]) => messages);
        setFormError(general.length ? general.join(" ") : e.message);
      } else {
        const message = e instanceof Error ? e.message : "Gagal menyimpan stok opname.";
        setFormError(message);
        toast.error(message);
        if (e instanceof ApiError && (e.status === 0 || e.status >= 500)) {
          // Respons bisa hilang padahal data sudah tersimpan: muat ulang riwayat dan minta pengguna memeriksanya.
          setUncertain(true);
          setReloadToken((t) => t + 1);
        }
      }
    } finally {
      submitting.current = false;
      setBusy(false);
    }
  }

  const rowError = (index: number, field: string) => serverErrors[`items.${index}.${field}`]?.[0];
  const hasEmptyCount = rows.some((r) => r.counted === "");

  return (
    <div className="flex h-full min-h-0 flex-col gap-6 overflow-y-auto text-foreground">
      <section className="grid gap-4">
        <div className="grid gap-1.5">
          <Label htmlFor="opname-reason">Alasan</Label>
          <Input
            id="opname-reason"
            maxLength={255}
            disabled={busy}
            placeholder="Mis. hitung fisik akhir bulan"
            value={reason}
            onChange={(e) => {
              setReason(e.target.value);
              setUncertain(false);
            }}
          />
          {serverErrors.reason && <p className="text-sm text-destructive">{serverErrors.reason[0]}</p>}
        </div>

        <ProductPicker onPick={addProduct} autoFocus disabled={busy} />

        <div className="overflow-auto rounded-lg border">
          <Table>
            <TableHeader>
              <TableRow>
                <TableHead>SKU</TableHead>
                <TableHead>Nama</TableHead>
                <TableHead className="w-28 text-right">Stok sistem</TableHead>
                <TableHead className="w-36 text-right">Hasil hitung</TableHead>
                <TableHead className="w-28 text-right">Selisih</TableHead>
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
                  const n = countedNum(r);
                  const diff = n !== null && r.system !== null ? n - r.system : null;
                  const countError =
                    rowError(index, "counted_qty") ?? (n !== null && n > MAX_QTY ? "Maksimal 1.000.000." : null);
                  const productError = rowError(index, "product_id");
                  return (
                    <TableRow key={r.product_id} className="align-top">
                      <TableCell className="font-mono text-xs">{r.sku}</TableCell>
                      <TableCell>
                        <div className="font-medium">{r.name}</div>
                        {productError && <p className="text-xs text-destructive">{productError}</p>}
                      </TableCell>
                      <TableCell className="pt-4 text-right tabular-nums">
                        {r.system !== null ? (
                          formatNumber(r.system)
                        ) : r.systemError ? (
                          <div className="flex flex-col items-end gap-1">
                            <span className="text-xs text-destructive">{r.systemError}</span>
                            <Button
                              type="button"
                              variant="outline"
                              size="xs"
                              disabled={busy}
                              onClick={() => loadSystemQty(r.product_id, r.sku)}
                            >
                              Coba lagi
                            </Button>
                          </div>
                        ) : (
                          <Loader2Icon className="ml-auto size-4 animate-spin text-muted-foreground" />
                        )}
                      </TableCell>
                      <TableCell className="text-right">
                        <Input
                          ref={(el) => {
                            countedInputs.current[r.product_id] = el;
                          }}
                          aria-label={`Hasil hitung ${r.name}`}
                          inputMode="numeric"
                          autoComplete="off"
                          placeholder="Isi"
                          disabled={busy}
                          className="h-9 text-right tabular-nums"
                          value={r.counted}
                          onChange={(e) =>
                            patchRow(r.product_id, { counted: e.target.value.replace(/\D/g, "").slice(0, 7) })
                          }
                        />
                        {countError && <p className="mt-1 text-xs text-destructive">{countError}</p>}
                      </TableCell>
                      <TableCell
                        className={
                          "pt-4 text-right tabular-nums " +
                          (diff === null || diff === 0 ? "" : diff > 0 ? "text-sky-600 dark:text-sky-400" : "text-destructive")
                        }
                      >
                        {diff === null ? "" : signed(diff)}
                      </TableCell>
                      <TableCell>
                        <Button
                          type="button"
                          variant="ghost"
                          size="icon"
                          aria-label={`Hapus ${r.name}`}
                          disabled={busy}
                          onClick={() => {
                            delete loadSeq.current[r.product_id];
                            commit(rowsRef.current.filter((x) => x.product_id !== r.product_id));
                          }}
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
            <p>Status penyimpanan tidak pasti — periksa Riwayat opname sebelum menyimpan ulang.</p>
            <Button type="button" variant="ghost" size="sm" onClick={() => setUncertain(false)}>
              Tutup
            </Button>
          </div>
        )}

        <div className="flex flex-wrap items-center justify-between gap-3">
          <div className="text-sm text-muted-foreground">
            {formatNumber(rows.length)} produk
            {hasEmptyCount && " · Isi semua hasil hitung untuk menyimpan"}
            {" · Selisih di atas hanya perkiraan"}
          </div>
          <Button type="button" disabled={busy || !canSubmit} onClick={() => void submit()}>
            {busy && <Loader2Icon className="animate-spin" />}
            Simpan opname
          </Button>
        </div>
      </section>

      {result && (
        <section className="grid gap-3 rounded-lg border p-4" aria-label="Hasil stok opname">
          <div className="flex items-center justify-between gap-3">
            <h2 className="font-semibold">Hasil stok opname</h2>
            <Button type="button" variant="ghost" size="sm" onClick={() => setResult(null)}>
              Tutup
            </Button>
          </div>
          <p className="text-sm text-muted-foreground">
            Selisih final dihitung server saat menyimpan, bisa berbeda dari perkiraan bila stok berubah saat Anda
            menghitung.
          </p>
          <div className="overflow-auto rounded-lg border">
            <Table>
              <TableHeader>
                <TableRow>
                  <TableHead>SKU</TableHead>
                  <TableHead>Nama</TableHead>
                  <TableHead className="text-right">Stok sistem</TableHead>
                  <TableHead className="text-right">Hasil hitung</TableHead>
                  <TableHead className="text-right">Selisih</TableHead>
                  <TableHead>Status</TableHead>
                </TableRow>
              </TableHeader>
              <TableBody>
                {(result.items ?? []).map((item) => (
                  <TableRow key={item.product_id}>
                    <TableCell className="font-mono text-xs">{item.sku}</TableCell>
                    <TableCell className="font-medium">{item.name}</TableCell>
                    <TableCell className="text-right tabular-nums">{formatNumber(item.system_qty)}</TableCell>
                    <TableCell className="text-right tabular-nums">{formatNumber(item.counted_qty)}</TableCell>
                    <TableCell className="text-right tabular-nums">{signed(item.difference)}</TableCell>
                    <TableCell>
                      <OpnameStatus status={item.status} />
                    </TableCell>
                  </TableRow>
                ))}
              </TableBody>
            </Table>
          </div>
          {result.total_value_difference !== undefined && (
            <div className="text-right text-sm">
              Total nilai selisih{" "}
              <span className="font-semibold tabular-nums">{formatRupiah(result.total_value_difference)}</span>
            </div>
          )}
        </section>
      )}

      <OpnameHistory outletId={outletId} reloadToken={reloadToken} />
    </div>
  );
}
