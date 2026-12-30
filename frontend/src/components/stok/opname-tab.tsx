"use client";

import { useEffect, useRef, useState } from "react";
import { Loader2Icon, PrinterIcon, Trash2Icon } from "lucide-react";
import { toast } from "sonner";
import { printCountSheet } from "@/components/stok/count-sheet";
import { OpnameHistory } from "@/components/stok/opname-history";
import { OpnameStatus, signed } from "@/components/stok/opname-status";
import { ProductPicker } from "@/components/stok/product-picker";
import { Button } from "@/components/ui/button";
import { Input } from "@/components/ui/input";
import { Label } from "@/components/ui/label";
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from "@/components/ui/table";
import { api, ApiError, type Product, type StockBalance, type StockOpname } from "@/lib/api";
import { formatNumber, formatRupiah } from "@/lib/format";

const MAX_ROWS = 500;
const MAX_QTY = 1_000_000;

interface Row {
  product_id: number;
  sku: string;
  name: string;
  unit: string;
  /**
   * Hanya untuk mendeteksi salah ketik, tidak ditampilkan supaya hitungan jujur.
   * null = belum diketahui; pemeriksaan dilewati.
   */
  system: number | null;
  /** Kosong sampai diisi; kosong tidak pernah dianggap 0. */
  counted: string;
}

interface OpnameTabProps {
  outletId: number;
  canManage: boolean;
  /** Barang dari halaman Stok yang harus ditambahkan ke isian. */
  incoming: StockBalance[] | null;
  onIncomingTaken: () => void;
}

/** Hitungan yang berbeda jauh dari sistem: minimal 10 dan lebih dari setengah stok sistem. */
function looksWrong(row: Row): boolean {
  if (row.system === null || row.counted === "") return false;
  const difference = Math.abs(Number.parseInt(row.counted, 10) - row.system);
  return difference >= 10 && difference > Math.abs(row.system) / 2;
}

export function OpnameTab({ outletId, canManage, incoming, onIncomingTaken }: OpnameTabProps) {
  const [reason, setReason] = useState("");
  const [rows, setRows] = useState<Row[]>([]);
  const rowsRef = useRef<Row[]>([]);
  const [busy, setBusy] = useState(false);
  const [serverErrors, setServerErrors] = useState<Record<string, string[]>>({});
  const [formError, setFormError] = useState<string | null>(null);
  const [result, setResult] = useState<StockOpname | null>(null);
  const [uncertain, setUncertain] = useState(false);
  const [reloadToken, setReloadToken] = useState(0);
  /** Barang yang diminta diperiksa lagi; null = belum diperiksa. */
  const [recheck, setRecheck] = useState<ReadonlySet<number> | null>(null);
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
      setRecheck(null);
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
    api
      .stock(outletId, { search: sku, per_page: 100 })
      .then(({ data }) => {
        if (loadSeq.current[productId] !== seq) return;
        const found = data.find((b) => b.product_id === productId);
        if (found) patchRow(productId, { system: found.qty }, true);
      })
      // Tanpa stok sistem, opname tetap bisa disimpan; hanya pemeriksaan salah ketik yang dilewati.
      .catch(() => {});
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
      { product_id: product.id, sku: product.sku, name: product.name, unit: product.unit, system: null, counted: "" },
    ]);
    loadSystemQty(product.id, product.sku);
  }

  // Ditambahkan ke isian yang sudah ada: hasil hitung yang sudah diketik tidak disentuh.
  function addFromStock(products: StockBalance[]) {
    const current = rowsRef.current;
    const known = new Set(current.map((r) => r.product_id));
    const added = products.filter((p) => !known.has(p.product_id));
    const fits = added.slice(0, MAX_ROWS - current.length);
    if (fits.length < added.length) {
      toast.error(`Maksimal ${MAX_ROWS} produk per opname. ${added.length - fits.length} barang tidak ditambahkan.`);
    }
    if (fits.length === 0) return;
    commit([
      ...current,
      ...fits.map((p) => ({
        product_id: p.product_id,
        sku: p.sku,
        name: p.name,
        unit: p.unit,
        system: p.qty,
        counted: "",
      })),
    ]);
    setReason((r) => (r.trim() === "" ? "Cek stok" : r));
    focusCounted(fits[0].product_id);
  }

  const addFromStockRef = useRef(addFromStock);
  useEffect(() => {
    addFromStockRef.current = addFromStock;
  });
  useEffect(() => {
    if (!incoming || busy) return; // selama menyimpan, tunggu sampai selesai
    addFromStockRef.current(incoming);
    onIncomingTaken();
  }, [incoming, busy, onIncomingTaken]);

  const countedNum = (r: Row) => (r.counted === "" ? null : Number.parseInt(r.counted, 10));
  const rowReady = (r: Row) => {
    const n = countedNum(r);
    return n !== null && n <= MAX_QTY;
  };
  const canSubmit = canManage && reason.trim() !== "" && rows.length > 0 && rows.every(rowReady);

  async function submit() {
    if (submitting.current || !canSubmit) return;
    // Selisih tidak ditampilkan, jadi hitungan yang janggal diminta diperiksa sekali lagi (tanpa angka).
    if (recheck === null) {
      const suspicious = rowsRef.current.filter(looksWrong).map((r) => r.product_id);
      if (suspicious.length > 0) {
        setRecheck(new Set(suspicious));
        focusCounted(suspicious[0]);
        return;
      }
    }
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
    // Lebar dibatasi supaya kolom hitung tidak jauh dari nama barangnya.
    <div className="-m-1 flex h-full min-h-0 flex-col gap-8 overflow-y-auto p-1 text-foreground *:w-full *:max-w-5xl">
      <section className="grid gap-4">
        <div className="grid items-start gap-4 md:grid-cols-2">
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

          <div className="grid gap-1.5">
            <span className="text-sm leading-none font-medium">Tambah barang</span>
            <ProductPicker onPick={addProduct} autoFocus disabled={busy} />
          </div>
        </div>

        <div className="overflow-auto rounded-lg border bg-card">
          <Table>
            <TableHeader>
              <TableRow>
                <TableHead>Barang</TableHead>
                <TableHead className="w-44 text-right">Hasil hitung</TableHead>
                <TableHead className="w-16">Satuan</TableHead>
                <TableHead className="w-12" />
              </TableRow>
            </TableHeader>
            <TableBody>
              {rows.length === 0 ? (
                <TableRow>
                  <TableCell colSpan={4} className="h-20 text-center text-muted-foreground">
                    Scan atau cari barang di atas, atau centang barang di halaman Stok.
                  </TableCell>
                </TableRow>
              ) : (
                rows.map((r, index) => {
                  const n = countedNum(r);
                  const countError =
                    rowError(index, "counted_qty") ?? (n !== null && n > MAX_QTY ? "Maksimal 1.000.000." : null);
                  const productError = rowError(index, "product_id");
                  return (
                    <TableRow key={r.product_id}>
                      <TableCell>
                        <div className="font-medium">{r.name}</div>
                        <div className="font-mono text-xs text-muted-foreground">{r.sku}</div>
                        {productError && <p className="text-xs text-destructive">{productError}</p>}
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
                        {recheck?.has(r.product_id) && (
                          <p className="mt-1 text-xs font-medium text-destructive">Periksa lagi hitungan ini</p>
                        )}
                      </TableCell>
                      <TableCell className="text-muted-foreground">{r.unit}</TableCell>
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

        {recheck !== null && (
          <p role="alert" className="rounded-lg border border-yellow-500/50 bg-yellow-500/10 p-3 text-sm">
            {formatNumber(recheck.size)} hitungan berbeda jauh dari catatan. Periksa barang yang ditandai, lalu perbaiki
            atau simpan bila sudah benar.
          </p>
        )}

        <div className="flex flex-wrap items-center justify-between gap-3">
          <div className="text-sm text-muted-foreground">
            {formatNumber(rows.length)} barang
            {hasEmptyCount && " · Isi semua hasil hitung untuk menyimpan"}
            {" · Selisih tampil setelah disimpan"}
          </div>
          <div className="flex gap-2">
            <Button
              type="button"
              variant="outline"
              disabled={rows.length === 0}
              onClick={() => printCountSheet(reason, rows)}
            >
              <PrinterIcon />
              Cetak lembar hitung
            </Button>
            <Button type="button" disabled={busy || !canSubmit} onClick={() => void submit()}>
              {busy && <Loader2Icon className="animate-spin" />}
              {recheck === null ? "Simpan opname" : "Tetap simpan"}
            </Button>
          </div>
        </div>
      </section>

      {result && (
        <section className="grid gap-3 rounded-lg border bg-card p-4" aria-label="Hasil stok opname">
          <div className="flex items-center justify-between gap-3">
            <h2 className="font-semibold">Hasil stok opname</h2>
            <Button type="button" variant="ghost" size="sm" onClick={() => setResult(null)}>
              Tutup
            </Button>
          </div>
          <p className="text-sm text-muted-foreground">
            Selisih dihitung dari stok sistem saat opname disimpan.
          </p>
          <div className="overflow-auto rounded-lg border bg-card">
            <Table>
              <TableHeader>
                <TableRow>
                  <TableHead>Barang</TableHead>
                  <TableHead className="text-right">Stok sistem</TableHead>
                  <TableHead className="text-right">Hasil hitung</TableHead>
                  <TableHead className="text-right">Selisih</TableHead>
                  <TableHead>Status</TableHead>
                </TableRow>
              </TableHeader>
              <TableBody>
                {(result.items ?? []).map((item) => (
                  <TableRow key={item.product_id}>
                    <TableCell>
                      <div className="font-medium">{item.name}</div>
                      <div className="font-mono text-xs text-muted-foreground">{item.sku}</div>
                    </TableCell>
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
