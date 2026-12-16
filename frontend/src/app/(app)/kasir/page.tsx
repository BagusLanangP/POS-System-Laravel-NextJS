"use client";

import { useCallback, useEffect, useRef, useState } from "react";
import {
  BanknoteIcon,
  CheckIcon,
  ClockIcon,
  Loader2Icon,
  LockIcon,
  MenuIcon,
  PauseIcon,
  ScanBarcodeIcon,
  SearchIcon,
  ListRestartIcon,
  XIcon,
} from "lucide-react";
import { toast } from "sonner";
import { CartTable } from "@/components/kasir/cart-table";
import { CloseShiftDialog } from "@/components/kasir/close-shift-dialog";
import { MAX_HELD, useHeldCarts, type HeldCart } from "@/components/kasir/held-carts";
import { HeldCartsDialog, HoldCartDialog } from "@/components/kasir/held-carts-dialog";
import {
  clearPending,
  isDefinitiveRejection,
  loadPending,
  savePending,
  toSaleBody,
  type PendingCheckout,
} from "@/components/kasir/pending-checkout";
import { OpenShiftDialog } from "@/components/kasir/open-shift-dialog";
import { PaymentDialog } from "@/components/kasir/payment-dialog";
import { printReceipt } from "@/components/kasir/print-receipt";
import { useRemovalQueue } from "@/components/kasir/removal-queue";
import { ProductSearchDialog } from "@/components/kasir/product-search-dialog";
import { SalesListDialog } from "@/components/kasir/sales-list-dialog";
import { useCart, type CartItem } from "@/components/kasir/use-cart";
import { useShift } from "@/components/kasir/use-shift";
import { ThemeToggle } from "@/components/theme-toggle";
import { Badge } from "@/components/ui/badge";
import { Button } from "@/components/ui/button";
import {
  Dialog,
  DialogContent,
  DialogDescription,
  DialogFooter,
  DialogHeader,
  DialogTitle,
} from "@/components/ui/dialog";
import {
  DropdownMenu,
  DropdownMenuContent,
  DropdownMenuItem,
  DropdownMenuRadioGroup,
  DropdownMenuRadioItem,
  DropdownMenuSeparator,
  DropdownMenuTrigger,
} from "@/components/ui/dropdown-menu";
import { Input } from "@/components/ui/input";
import { Kbd } from "@/components/ui/kbd";
import { Separator } from "@/components/ui/separator";
import { SidebarTrigger } from "@/components/ui/sidebar";
import { ApiError, api, type CartCancelReason, type Sale, type SalePayment } from "@/lib/api";
import { useAuth } from "@/lib/auth";
import { formatNumber, formatRupiah } from "@/lib/format";
import { useOutlet } from "@/lib/outlet";
import { getPaperWidth, setPaperWidth, type PaperWidth } from "@/lib/printer-settings";
import { cn } from "@/lib/utils";

/** Pesan untuk kode error dari ProductLookupService (lihat spec Fase 2 bagian 4.5). */
function lookupErrorMessage(error: unknown, code: string): string {
  if (!(error instanceof ApiError)) return "Terjadi kesalahan.";
  switch (error.code) {
    case "BARCODE_NOT_FOUND":
      return `Barcode ${code} tidak terdaftar.`;
    case "PRODUCT_NOT_FOUND":
      return "Produk tidak ditemukan.";
    case "PRODUCT_INACTIVE":
      return "Produk ini sudah tidak dijual (nonaktif).";
    case "PRICE_NOT_SET":
      return "Harga produk ini di gerai ini belum diisi. Hubungi kepala toko.";
    case "NETWORK_ERROR":
      return "Tidak bisa terhubung ke server.";
    default:
      return error.message;
  }
}

/** Bunyi pendek saat scan gagal, supaya kasir sadar tanpa harus melihat layar. */
function beepError() {
  try {
    const ctx = new AudioContext();
    const osc = ctx.createOscillator();
    const gain = ctx.createGain();
    osc.type = "square";
    osc.frequency.value = 220;
    gain.gain.value = 0.05;
    osc.connect(gain).connect(ctx.destination);
    osc.start();
    osc.stop(ctx.currentTime + 0.25);
    osc.onended = () => void ctx.close();
  } catch {
    // Browser tanpa Web Audio: cukup notifikasi visual.
  }
}

/** "3*8996001600146" berarti 3 buah barang dengan barcode itu. */
function parseScan(raw: string): { code: string; qty: number } {
  const match = raw.match(/^(\d{1,4})\s*[*xX]\s*(\S+)$/);
  if (match) return { qty: Math.max(1, Number.parseInt(match[1], 10)), code: match[2] };
  return { qty: 1, code: raw };
}

/** Alasan cepat saat membatalkan transaksi; tombol angka 1–3 di dialog. */
const CANCEL_REASONS: { value: CartCancelReason; label: string }[] = [
  { value: "customer_cancelled", label: "Pelanggan batal" },
  { value: "insufficient_money", label: "Uang kurang" },
  { value: "input_error", label: "Salah input" },
];

/** Barang terakhir yang masuk lewat scan/cari, ditampilkan di atas keranjang. */
interface LastScan {
  /** Naik setiap scan, supaya sorotan diputar ulang walau barangnya sama. */
  seq: number;
  productId: number;
  name: string;
  unitPrice: number;
  addedQty: number;
}

/** Jam buka shift dalam zona waktu browser (PC kasir ada di gerai). */
function formatTime(iso: string): string {
  return new Intl.DateTimeFormat("id-ID", { hour: "2-digit", minute: "2-digit" }).format(new Date(iso));
}

export default function KasirPage() {
  const { user } = useAuth();
  const isCashier = user?.role === "cashier";

  if (user && !isCashier) {
    return (
      <div className="flex h-full flex-col">
        <header className="flex h-14 shrink-0 items-center gap-2 border-b px-4">
          <SidebarTrigger className="-ml-1" />
          <Separator orientation="vertical" className="mr-1 data-vertical:h-4 data-vertical:self-center" />
          <h1 className="font-semibold">Kasir</h1>
          <div className="ml-auto">
            <ThemeToggle />
          </div>
        </header>
        <div className="grid flex-1 place-items-center p-6">
          <div className="max-w-sm rounded-xl border bg-card p-6 text-center">
            <LockIcon className="mx-auto mb-3 size-8 text-muted-foreground" />
            <p className="font-medium">Penjualan hanya bisa dilakukan dengan akun kasir.</p>
            <p className="mt-1 text-sm text-muted-foreground">Masuk dengan akun kasir untuk membuka shift dan berjualan.</p>
          </div>
        </div>
      </div>
    );
  }

  return <CashierScreen />;
}

function CashierScreen() {
  const { user } = useAuth();
  const userId = user?.id ?? 0;
  const { outlet, missing } = useOutlet();
  const shifts = useShift(true);
  const shift = shifts.shift;
  const [checkout, setCheckout] = useState<PendingCheckout | null>(() => loadPending(userId));
  // Transaksi tertunda (belum dikonfirmasi server) mengunci keranjang sampai dikirim ulang atau dibatalkan.
  const canSell = shift !== null && !shift.stale && checkout === null;
  const removals = useRemovalQueue(userId);
  const held = useHeldCarts(userId);
  // Setiap hapus baris atau kurangi qty dicatat diam-diam (lihat docs/features/sales-kasir.md).
  const cart = useCart(checkout?.cart, (reductions) => {
    if (!shift) return;
    removals.record(
      shift.id,
      reductions.map((r) => ({ product_id: r.productId, qty: r.qty, kind: r.kind })),
    );
  });
  const addToCart = cart.add;
  const scanRef = useRef<HTMLInputElement>(null);
  const [scan, setScan] = useState("");
  const [pending, setPending] = useState(0);
  const [searchOpen, setSearchOpen] = useState(false);
  const [payOpen, setPayOpen] = useState(false);
  const [cancelOpen, setCancelOpen] = useState(false);
  const [cancelReason, setCancelReason] = useState<CartCancelReason | null>(null);
  const [holdOpen, setHoldOpen] = useState(false);
  const [heldOpen, setHeldOpen] = useState(false);
  const [closeShiftOpen, setCloseShiftOpen] = useState(false);
  const [discardOpen, setDiscardOpen] = useState(false);
  const [salesOpen, setSalesOpen] = useState(false);
  const [paperWidth, setPaperWidthState] = useState<PaperWidth>(() => getPaperWidth());
  const [resending, setResending] = useState(false);
  const [lastScan, setLastScan] = useState<LastScan | null>(null);
  // Disembunyikan kalau barangnya sudah tidak ada di keranjang (dihapus, dibayar, ditahan, dibatalkan).
  const lastScanItem = lastScan ? cart.items.find((item) => item.productId === lastScan.productId) : undefined;
  const heldFull = held.carts.length >= MAX_HELD;

  const needsShift = !shifts.loading && shift === null && !shifts.error;
  const anyDialogOpen =
    searchOpen || payOpen || cancelOpen || closeShiftOpen || discardOpen || salesOpen || holdOpen || heldOpen || needsShift;
  const canHold = cart.items.length > 0 && canSell && held.carts.length < MAX_HELD;
  const outletId = outlet?.id;

  const focusScan = useCallback(() => {
    requestAnimationFrame(() => scanRef.current?.focus());
  }, []);

  const lookupAndAdd = useCallback(
    async (query: { barcode?: string; product_id?: number }, qty: number, label: string) => {
      if (!outletId) {
        toast.error("Gerai belum siap. Tunggu sebentar lalu coba lagi.");
        return;
      }
      setPending((n) => n + 1);
      try {
        const { data } = await api.lookup({ ...query, outlet_id: outletId });
        addToCart(data, qty);
        setLastScan((prev) => ({
          seq: (prev?.seq ?? 0) + 1,
          productId: data.product_id,
          name: data.name,
          unitPrice: data.price - (data.promo?.discount_amount ?? 0),
          addedQty: qty,
        }));
      } catch (error) {
        beepError();
        toast.error(lookupErrorMessage(error, label));
      } finally {
        setPending((n) => n - 1);
      }
    },
    [outletId, addToCart],
  );

  /**
   * Simpan checkout tertunda dulu, baru kirim. UUID yang sama dipakai untuk
   * setiap percobaan ulang; dihapus hanya kalau server sudah menjawab
   * (sukses atau ditolak 4xx).
   */
  async function sendCheckout(payments: SalePayment[]): Promise<Sale> {
    // Checkout tertunda dikirim ulang apa adanya (pembayaran tidak boleh berubah dengan UUID yang sama).
    const next: PendingCheckout = checkout ?? {
      clientUuid: crypto.randomUUID(),
      userId,
      shiftId: shift?.id ?? 0,
      items: cart.items.map((item) => ({ product_id: item.productId, qty: item.qty, barcode: item.barcode })),
      payments,
      cart: cart.items,
      createdAt: new Date().toISOString(),
    };
    savePending(next);
    setCheckout(next);
    try {
      const { data } = await api.createSale(toSaleBody(next));
      clearPending(userId);
      setCheckout(null);
      return data;
    } catch (error) {
      if (isDefinitiveRejection(error)) {
        clearPending(userId);
        setCheckout(null);
      }
      throw error;
    }
  }

  /** Catat seluruh isi keranjang sebagai dibatalkan (satu batch = satu pembatalan). */
  function recordCancel(shiftId: number, items: CartItem[], reason: CartCancelReason | null) {
    const batchUuid = crypto.randomUUID();
    removals.record(
      shiftId,
      items.map((item) => ({
        product_id: item.productId,
        qty: item.qty,
        kind: "cart_cancelled" as const,
        batch_uuid: batchUuid,
        ...(reason ? { reason } : {}),
      })),
    );
  }

  function openCancel() {
    setCancelReason(null);
    setCancelOpen(true);
  }

  function confirmCancel() {
    if (shift) recordCancel(shift.id, cart.items, cancelReason);
    cart.clear();
    setCancelOpen(false);
  }

  function holdCart(note: string) {
    if (!shift || cart.items.length === 0) return;
    held.hold(shift.id, cart.items, note);
    cart.clear();
    setHoldOpen(false);
    toast.success("Transaksi ditahan. Tekan F8 untuk melanjutkan.");
  }

  function resumeHeld(target: HeldCart) {
    if (!shift || !canSell) return;
    // Keranjang yang sedang terisi ikut ditahan, jadi tidak ada yang hilang.
    if (cart.items.length > 0) held.hold(shift.id, cart.items, "");
    held.take(target.id);
    cart.load(target.items);
    setLastScan(null);
    setHeldOpen(false);
  }

  function discardHeld(target: HeldCart) {
    recordCancel(target.shiftId, target.items, "hold_discarded");
    held.take(target.id);
  }

  function printSale(sale: Sale, reprint: boolean) {
    printReceipt(sale, { reprint });
  }

  async function resendPending() {
    if (!checkout) return;
    setResending(true);
    try {
      const sale = await sendCheckout(checkout.payments);
      printSale(sale, false);
      cart.clear();
      toast.success(`Transaksi ${sale.receipt_no} tersimpan.`);
    } catch (error) {
      toast.error(isDefinitiveRejection(error) ? error.message : "Tidak bisa terhubung ke server. Coba lagi.");
    } finally {
      setResending(false);
    }
  }

  function onScanSubmit(event: React.FormEvent) {
    event.preventDefault();
    const raw = scan.trim();
    if (!raw) return;
    // Kosongkan input segera supaya scan berikutnya tidak tertumpuk.
    setScan("");
    const { code, qty } = parseScan(raw);
    void lookupAndAdd({ barcode: code }, qty, code);
  }

  /**
   * Navigasi keranjang dari kolom scan, supaya fokus tetap di kolom scan dan
   * scanner selalu bisa dipakai:
   * - ↑ / ↓ pindah baris terpilih
   * - Delete hapus baris terpilih
   * - + / − ubah jumlah baris terpilih (hanya saat kolom scan kosong, supaya
   *   tidak bentrok dengan kode yang sedang diketik)
   */
  function onScanKeyDown(event: React.KeyboardEvent<HTMLInputElement>) {
    const hasSelection = cart.selectedItem !== null;
    switch (event.key) {
      case "ArrowUp":
      case "ArrowDown":
        event.preventDefault();
        cart.moveSelection(event.key === "ArrowUp" ? -1 : 1);
        return;
      case "Delete":
        if (scan === "" && hasSelection) {
          event.preventDefault();
          cart.removeSelected();
        }
        return;
      case "+":
      case "-":
        if (scan === "" && hasSelection) {
          event.preventDefault();
          cart.adjustSelectedQty(event.key === "+" ? 1 : -1);
        }
        return;
    }
  }

  // Pintasan keyboard. Kolom scan otomatis fokus lagi setiap dialog tertutup.
  useEffect(() => {
    function onKeyDown(event: KeyboardEvent) {
      if (anyDialogOpen) return;
      if (event.key === "F2") {
        event.preventDefault();
        setSearchOpen(true);
      } else if (event.key === "F9") {
        event.preventDefault();
        if (cart.items.length > 0 && canSell) setPayOpen(true);
      } else if (event.key === "F4") {
        event.preventDefault();
        if (canHold) setHoldOpen(true);
        else if (cart.items.length > 0 && canSell && heldFull) {
          toast.error(`Sudah ada ${MAX_HELD} transaksi ditahan. Lanjutkan atau buang dulu (F8).`);
        }
      } else if (event.key === "F8") {
        event.preventDefault();
        if (shift) setHeldOpen(true);
      } else if (event.key === "Escape") {
        if (cart.items.length > 0 && canSell) {
          setCancelReason(null);
          setCancelOpen(true);
        }
      }
    }
    window.addEventListener("keydown", onKeyDown);
    return () => window.removeEventListener("keydown", onKeyDown);
  }, [anyDialogOpen, cart.items.length, canSell, canHold, heldFull, shift]);

  useEffect(() => {
    if (!anyDialogOpen) focusScan();
  }, [anyDialogOpen, focusScan]);

  return (
    <div className="flex h-full flex-col">
      <header className="flex h-14 shrink-0 items-center gap-2 border-b px-4">
        <SidebarTrigger className="-ml-1" />
        <Separator orientation="vertical" className="mr-1 data-vertical:h-4 data-vertical:self-center" />
        <h1 className="font-semibold">Kasir</h1>
        {outlet && <Badge variant="secondary">{outlet.code}</Badge>}
        <div className="ml-auto flex items-center gap-2">
          {shift && (
            <span className="hidden items-center gap-1 text-sm text-muted-foreground sm:flex">
              <ClockIcon className="size-4" />
              Shift dibuka {formatTime(shift.opened_at)}
            </span>
          )}
          <DropdownMenu>
            <DropdownMenuTrigger render={<Button variant="outline" size="sm" aria-label="Menu kasir" />}>
              <MenuIcon />
              Menu
            </DropdownMenuTrigger>
            <DropdownMenuContent align="end" className="min-w-48">
              <DropdownMenuItem disabled={!shift} onClick={() => setSalesOpen(true)}>
                Transaksi shift ini
              </DropdownMenuItem>
              <DropdownMenuItem
                disabled={!shift || cart.items.length > 0 || checkout !== null || held.carts.length > 0}
                onClick={() => setCloseShiftOpen(true)}
              >
                Tutup shift
              </DropdownMenuItem>
              {held.carts.length > 0 && (
                <p className="px-2 pb-1.5 text-xs text-muted-foreground">
                  Lanjutkan atau buang transaksi yang ditahan sebelum tutup shift.
                </p>
              )}
              <DropdownMenuSeparator />
              <DropdownMenuRadioGroup
                value={String(paperWidth)}
                onValueChange={(value) => {
                  const width: PaperWidth = value === "58" ? 58 : 80;
                  setPaperWidth(width);
                  setPaperWidthState(width);
                }}
              >
                <DropdownMenuRadioItem value="80">Kertas 80 mm</DropdownMenuRadioItem>
                <DropdownMenuRadioItem value="58">Kertas 58 mm</DropdownMenuRadioItem>
              </DropdownMenuRadioGroup>
            </DropdownMenuContent>
          </DropdownMenu>
          <ThemeToggle />
        </div>
      </header>

      {shift?.stale && (
        <div className="flex items-center gap-3 border-b bg-destructive/10 px-4 py-2 text-sm text-destructive">
          Shift ini dibuka di hari sebelumnya. Tutup shift dulu, lalu buka shift baru.
          <Button
            size="sm"
            variant="destructive"
            className="ml-auto"
            disabled={checkout !== null || held.carts.length > 0}
            title={
              checkout
                ? "Kirim ulang atau batalkan transaksi tertunda dulu."
                : held.carts.length > 0
                  ? "Buang transaksi yang ditahan dulu (F8)."
                  : undefined
            }
            onClick={() => setCloseShiftOpen(true)}
          >
            Tutup shift
          </Button>
        </div>
      )}
      {checkout && !payOpen && (
        <div className="flex flex-wrap items-center gap-3 border-b bg-amber-500/10 px-4 py-2 text-sm text-amber-800 dark:text-amber-200">
          Transaksi sebelumnya belum terkonfirmasi server. Kirim ulang supaya tidak tercatat dua kali.
          <div className="ml-auto flex gap-2">
            <Button size="sm" variant="outline" disabled={resending} onClick={() => setDiscardOpen(true)}>
              Batalkan
            </Button>
            <Button size="sm" disabled={resending} onClick={() => void resendPending()}>
              {resending && <Loader2Icon className="animate-spin" />}
              Kirim ulang
            </Button>
          </div>
        </div>
      )}
      {shifts.error && (
        <div className="flex items-center gap-3 border-b bg-destructive/10 px-4 py-2 text-sm text-destructive">
          {shifts.error}
          <Button size="sm" variant="outline" className="ml-auto" onClick={() => void shifts.refresh()}>
            Coba lagi
          </Button>
        </div>
      )}

      {missing && (
        <div className="border-b bg-destructive/10 px-4 py-2 text-sm text-destructive">
          Belum ada gerai aktif. Admin perlu membuat atau mengaktifkan gerai terlebih dahulu.
        </div>
      )}

      <div className="grid min-h-0 flex-1 gap-4 overflow-y-auto p-4 md:grid-cols-[minmax(0,1fr)_260px] md:overflow-hidden xl:grid-cols-[minmax(0,1fr)_340px]">
        {/* Kiri: scan + keranjang */}
        <section className="flex min-h-[320px] min-w-0 flex-col gap-3">
          <form onSubmit={onScanSubmit} className="flex gap-2">
            <div className="relative flex-1">
              <ScanBarcodeIcon className="pointer-events-none absolute top-1/2 left-3 size-5 -translate-y-1/2 text-muted-foreground" />
              <Input
                ref={scanRef}
                autoFocus
                autoComplete="off"
                aria-label="Scan barcode"
                placeholder="Scan barcode atau ketik kode lalu Enter (contoh: 3*8996001600146)"
                className="h-12 pl-11 text-base"
                value={scan}
                onChange={(e) => setScan(e.target.value)}
                onKeyDown={onScanKeyDown}
                disabled={!outletId || !canSell}
              />
              {pending > 0 && (
                <Loader2Icon className="absolute top-1/2 right-3 size-5 -translate-y-1/2 animate-spin text-muted-foreground" />
              )}
            </div>
            <Button type="button" variant="outline" className="h-12 px-4" disabled={!canSell} onClick={() => setSearchOpen(true)}>
              <SearchIcon />
              Cari
              <Kbd>F2</Kbd>
            </Button>
          </form>

          {lastScan && lastScanItem && (
            <div
              key={lastScan.seq}
              role="status"
              className="flex animate-in items-center gap-3 rounded-lg border border-primary/30 bg-primary/10 px-3 py-2 duration-300 fade-in slide-in-from-top-1"
            >
              <CheckIcon className="size-5 shrink-0 text-primary" />
              <div className="min-w-0 flex-1 truncate text-base font-medium">{lastScan.name}</div>
              <div className="shrink-0 text-sm text-muted-foreground tabular-nums">
                +{formatNumber(lastScan.addedQty)} × {formatRupiah(lastScan.unitPrice)}
              </div>
              <div className="shrink-0 text-sm tabular-nums">
                di keranjang <span className="text-base font-semibold">×{formatNumber(lastScanItem.qty)}</span>
              </div>
            </div>
          )}

          <div
            className={cn(
              "min-h-0 flex-1 overflow-auto rounded-xl border bg-card",
              checkout && "pointer-events-none opacity-60",
            )}
          >
            <CartTable
              items={cart.items}
              selectedId={cart.selectedId}
              onSelect={(productId, refocus) => {
                cart.select(productId);
                if (refocus) focusScan();
              }}
              onQtyChange={cart.setQty}
              onRemove={cart.remove}
            />
          </div>
        </section>

        {/* Kanan: ringkasan + bayar */}
        <aside className="flex flex-col gap-3">
          <div className="rounded-xl border border-t-[3px] border-t-highlight bg-card p-4">
            <div className="text-sm text-muted-foreground">Total belanja</div>
            <div className="mt-1 text-3xl font-bold tracking-tight tabular-nums xl:text-4xl">{formatRupiah(cart.total)}</div>
            <Separator className="my-4" />
            <dl className="grid gap-2 text-sm">
              <div className="flex justify-between">
                <dt className="text-muted-foreground">Subtotal</dt>
                <dd className="tabular-nums">{formatRupiah(cart.subtotal)}</dd>
              </div>
              <div className="flex justify-between">
                <dt className="text-muted-foreground">Diskon promo</dt>
                {cart.discount > 0 ? (
                  <dd className="font-medium text-primary tabular-nums">−{formatRupiah(cart.discount)}</dd>
                ) : (
                  <dd className="text-muted-foreground">—</dd>
                )}
              </div>
            </dl>
            <Separator className="my-4" />
            <div className="text-xs text-muted-foreground">
              {formatNumber(cart.items.length)} jenis · {formatNumber(cart.itemCount)} barang
            </div>
          </div>

          <Button
            size="lg"
            className="h-14 text-base"
            disabled={cart.items.length === 0 || !canSell}
            onClick={() => setPayOpen(true)}
          >
            <BanknoteIcon className="size-5" />
            Bayar
            <Kbd className="ml-1 bg-primary-foreground/15 text-primary-foreground">F9</Kbd>
          </Button>
          <div className="grid grid-cols-2 gap-2">
            <Button variant="outline" className="h-10" disabled={!canHold} onClick={() => setHoldOpen(true)}>
              <PauseIcon />
              Tahan
              <Kbd className="ml-1">F4</Kbd>
            </Button>
            <Button variant="outline" className="h-10" disabled={!shift} onClick={() => setHeldOpen(true)}>
              <ListRestartIcon />
              Ditahan
              {held.carts.length > 0 && (
                <Badge className="h-5 min-w-5 px-1 tabular-nums">{held.carts.length}</Badge>
              )}
              <Kbd className="ml-1">F8</Kbd>
            </Button>
          </div>
          {heldFull && cart.items.length > 0 && (
            <p className="-mt-1 text-xs text-muted-foreground">
              Tahan penuh ({MAX_HELD}). Lanjutkan atau buang transaksi yang ditahan dulu (F8).
            </p>
          )}
          <Button
            variant="outline"
            className="h-10"
            disabled={cart.items.length === 0 || checkout !== null}
            onClick={openCancel}
          >
            <XIcon />
            Batalkan transaksi
            <Kbd className="ml-1">Esc</Kbd>
          </Button>

          <div className="mt-auto hidden rounded-xl border border-dashed p-3 text-xs text-muted-foreground lg:block">
            <div className="mb-1 font-medium text-foreground">Pintasan</div>
            <div className="grid gap-1">
              <span>
                <Kbd>F2</Kbd> cari produk manual
              </span>
              <span>
                <Kbd>F9</Kbd> bayar
              </span>
              <span>
                <Kbd>F4</Kbd> tahan transaksi · <Kbd>F8</Kbd> daftar ditahan
              </span>
              <span>
                <Kbd>Esc</Kbd> batalkan transaksi
              </span>
              <span>
                <Kbd>3*kode</Kbd> scan dengan jumlah 3
              </span>
              <span>
                <Kbd>↑</Kbd> <Kbd>↓</Kbd> pilih barang di keranjang
              </span>
              <span>
                <Kbd>Del</Kbd> hapus barang terpilih
              </span>
              <span>
                <Kbd>+</Kbd> <Kbd>−</Kbd> ubah jumlah barang terpilih
              </span>
            </div>
          </div>
        </aside>
      </div>

      <OpenShiftDialog open={needsShift} onOpenShift={shifts.open} />

      <CloseShiftDialog
        open={closeShiftOpen}
        onOpenChange={setCloseShiftOpen}
        onCloseShift={shifts.close}
        onDone={shifts.clear}
      />

      <ProductSearchDialog
        open={searchOpen}
        onOpenChange={setSearchOpen}
        outletId={outletId}
        onSelect={(product) => {
          setSearchOpen(false);
          void lookupAndAdd({ product_id: product.id }, 1, product.name);
        }}
      />

      <PaymentDialog
        open={payOpen}
        onOpenChange={setPayOpen}
        total={cart.total}
        itemCount={cart.itemCount}
        lockedPayment={checkout?.payments[0] ?? null}
        onSubmit={sendCheckout}
        onPaid={(sale) => {
          cart.clear();
          printSale(sale, false);
        }}
        onReprint={(sale) => printSale(sale, true)}
        onFinished={focusScan}
      />

      <HoldCartDialog
        open={holdOpen}
        onOpenChange={setHoldOpen}
        itemCount={cart.itemCount}
        total={cart.total}
        onHold={holdCart}
      />

      <HeldCartsDialog
        open={heldOpen}
        onOpenChange={setHeldOpen}
        carts={held.carts}
        cartInUse={cart.items.length > 0}
        canResume={canSell}
        onResume={resumeHeld}
        onDiscard={discardHeld}
      />

      <SalesListDialog
        open={salesOpen}
        onOpenChange={setSalesOpen}
        onReprint={(sale) => printSale(sale, true)}
        onVoided={(sale) => printSale(sale, false)}
      />

      <Dialog open={discardOpen} onOpenChange={setDiscardOpen}>
        <DialogContent className="sm:max-w-sm">
          <DialogHeader>
            <DialogTitle>Yakin transaksi ini tidak tersimpan?</DialogTitle>
            <DialogDescription>
              Periksa dulu daftar transaksi shift. Kalau ternyata sudah tersimpan dan Anda membayar ulang, transaksi
              akan tercatat dua kali.
            </DialogDescription>
          </DialogHeader>
          <DialogFooter>
            <Button variant="outline" onClick={() => setDiscardOpen(false)}>
              Tidak
            </Button>
            <Button
              variant="destructive"
              onClick={() => {
                clearPending(userId);
                setCheckout(null);
                setDiscardOpen(false);
              }}
            >
              Ya, lanjutkan tanpa kirim
            </Button>
          </DialogFooter>
        </DialogContent>
      </Dialog>

      <Dialog open={cancelOpen} onOpenChange={setCancelOpen}>
        <DialogContent
          className="sm:max-w-sm"
          onKeyDown={(event) => {
            const index = Number.parseInt(event.key, 10) - 1;
            if (index >= 0 && index < CANCEL_REASONS.length) {
              event.preventDefault();
              const value = CANCEL_REASONS[index].value;
              setCancelReason((current) => (current === value ? null : value));
            }
          }}
        >
          <DialogHeader>
            <DialogTitle>Batalkan transaksi?</DialogTitle>
            <DialogDescription>
              {formatNumber(cart.itemCount)} barang senilai {formatRupiah(cart.total)} akan dihapus dari keranjang.
            </DialogDescription>
          </DialogHeader>
          <div className="grid gap-2">
            <p className="text-sm text-muted-foreground">Alasan (opsional)</p>
            <div className="grid grid-cols-3 gap-2" role="radiogroup" aria-label="Alasan batal">
              {CANCEL_REASONS.map((reason, index) => (
                <Button
                  key={reason.value}
                  type="button"
                  role="radio"
                  aria-checked={cancelReason === reason.value}
                  variant={cancelReason === reason.value ? "default" : "outline"}
                  className="h-auto flex-col gap-1 py-2 text-xs whitespace-normal"
                  onClick={() => setCancelReason((current) => (current === reason.value ? null : reason.value))}
                >
                  <Kbd>{index + 1}</Kbd>
                  {reason.label}
                </Button>
              ))}
            </div>
          </div>
          <DialogFooter>
            <Button variant="outline" onClick={() => setCancelOpen(false)}>
              Tidak
            </Button>
            <Button
              variant="destructive"
              autoFocus
              onClick={confirmCancel}
            >
              Ya, batalkan
            </Button>
          </DialogFooter>
        </DialogContent>
      </Dialog>
    </div>
  );
}
