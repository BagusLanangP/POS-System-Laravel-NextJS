"use client";

import { useCallback, useEffect, useRef, useState } from "react";
import {
  BanknoteIcon,
  ClockIcon,
  Loader2Icon,
  LockIcon,
  MenuIcon,
  PauseIcon,
  ScanBarcodeIcon,
  SearchIcon,
  HashIcon,
  ListRestartIcon,
  ReceiptTextIcon,
  Trash2Icon,
  WalletIcon,
  XIcon,
  type LucideIcon,
} from "lucide-react";
import { toast } from "sonner";
import { CartTable } from "@/components/kasir/cart-table";
import { CashDialog } from "@/components/kasir/cash-dialog";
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
import { SidebarTrigger, useSidebar } from "@/components/ui/sidebar";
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

interface ToolButtonProps {
  icon: LucideIcon;
  label: string;
  shortcut: string;
  onClick: () => void;
  disabled?: boolean;
  /** Angka kecil di pojok (misalnya jumlah transaksi ditahan); disembunyikan kalau 0. */
  badge?: number;
}

/** Tombol aksi ringkas di bawah keranjang: ikon, nama pendek, dan tombol keyboard. */
function ToolButton({ icon: Icon, label, shortcut, onClick, disabled, badge }: ToolButtonProps) {
  return (
    <Button
      variant="outline"
      className="relative h-9 gap-1.5 rounded-md bg-card px-2.5 text-sm font-normal text-foreground"
      disabled={disabled}
      onClick={onClick}
    >
      <Icon className="size-4" />
      {label}
      <Kbd className="px-1.5 text-foreground">{shortcut}</Kbd>
      {badge ? (
        <Badge className="absolute -top-2 -right-2 h-5 min-w-5 px-1 tabular-nums">{badge}</Badge>
      ) : null}
    </Button>
  );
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
        <header className="flex h-14 shrink-0 items-center gap-2 border-b bg-card px-4">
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
  const [cashOpen, setCashOpen] = useState(false);
  // Dialog Kas dibuka dari layar tutup shift: kembali ke sana setelah selesai.
  const [cashFromClose, setCashFromClose] = useState(false);
  const [salesOpen, setSalesOpen] = useState(false);
  const [paperWidth, setPaperWidthState] = useState<PaperWidth>(() => getPaperWidth());
  const [resending, setResending] = useState(false);
  const heldFull = held.carts.length >= MAX_HELD;

  const needsShift = !shifts.loading && shift === null && !shifts.error;
  const anyDialogOpen =
    searchOpen || payOpen || cancelOpen || closeShiftOpen || discardOpen || salesOpen || holdOpen || heldOpen || cashOpen || needsShift;
  const canRecordCash = shift !== null && !shift.stale;
  const canHold = cart.items.length > 0 && canSell && held.carts.length < MAX_HELD;
  const outletId = outlet?.id;

  // Layar kasir butuh lebar penuh: menu samping ditutup sekali saat halaman dibuka.
  // Kasir tetap bisa membukanya lagi lewat tombol menu di header.
  const { setOpen: setSidebarOpen } = useSidebar();
  const sidebarCollapsed = useRef(false);
  useEffect(() => {
    if (sidebarCollapsed.current) return;
    sidebarCollapsed.current = true;
    setSidebarOpen(false);
  }, [setSidebarOpen]);

  const focusScan = useCallback(() => {
    requestAnimationFrame(() => scanRef.current?.focus());
  }, []);

  /** Pindah ke kotak jumlah barang terpilih; angka langsung terpilih, Enter kembali ke kolom scan. */
  const selectedId = cart.selectedItem?.productId;
  const focusSelectedQty = useCallback(() => {
    if (selectedId === undefined || !canSell) return;
    document.querySelector<HTMLInputElement>(`[data-qty-input="${selectedId}"]`)?.focus();
  }, [selectedId, canSell]);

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
      } else if (event.key === "F3") {
        event.preventDefault();
        focusSelectedQty();
      } else if (event.altKey && event.code === "KeyK") {
        event.preventDefault();
        if (canRecordCash) setCashOpen(true);
      } else if (event.key === "F10") {
        event.preventDefault();
        if (shift) setSalesOpen(true);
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
  }, [anyDialogOpen, cart.items.length, canSell, canHold, heldFull, shift, canRecordCash, focusSelectedQty]);

  useEffect(() => {
    // Kolom scan nonaktif sampai gerai dan shift termuat; fokus baru bisa diberikan setelah itu.
    if (!anyDialogOpen && outletId && canSell) focusScan();
  }, [anyDialogOpen, outletId, canSell, focusScan]);

  return (
    <div className="flex h-full flex-col">
      <header className="flex h-14 shrink-0 items-center gap-2 border-b bg-card px-4">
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

      {/*
        Tata letak penuh selebar layar: scan + total di atas, keranjang di tengah,
        tombol aksi ringkas di bawah (ikon, nama pendek, tombol keyboard).
      */}
      <div className="flex min-h-0 flex-1 flex-col gap-3 overflow-y-auto p-4 md:overflow-hidden">
        <div className="flex flex-col gap-3 lg:flex-row lg:items-stretch">
          <form onSubmit={onScanSubmit} className="flex flex-1 items-center gap-2">
            <div className="relative flex-1">
              <ScanBarcodeIcon className="pointer-events-none absolute top-1/2 left-3 size-5 -translate-y-1/2 text-muted-foreground" />
              <Input
                ref={scanRef}
                autoFocus
                autoComplete="off"
                aria-label="Scan barcode"
                placeholder="Scan barcode atau ketik kode lalu Enter (contoh: 3*8996001600146)"
                className="h-12 rounded-md pl-11 text-lg md:text-lg"
                value={scan}
                onChange={(e) => setScan(e.target.value)}
                onKeyDown={onScanKeyDown}
                disabled={!outletId || !canSell}
              />
              {pending > 0 && (
                <Loader2Icon className="absolute top-1/2 right-3 size-5 -translate-y-1/2 animate-spin text-muted-foreground" />
              )}
            </div>
          </form>

          {/* Bingkai hijau senada dengan judul tabel. */}
          <div className="flex items-center justify-between gap-6 rounded-md border-2 border-green-800 bg-card px-4 py-1 lg:min-w-[380px]">
            <div className="text-sm text-muted-foreground">
              <div>Total belanja</div>
              <div className="text-xs">
                {formatNumber(cart.items.length)} jenis · {formatNumber(cart.itemCount)} barang
              </div>
              {cart.discount > 0 && (
                <div className="text-xs font-semibold text-green-800 dark:text-green-300 tabular-nums">Hemat {formatRupiah(cart.discount)}</div>
              )}
            </div>
            <div className="text-4xl font-bold tracking-tight tabular-nums">{formatRupiah(cart.total)}</div>
          </div>
        </div>

        <div
          className={cn(
            "min-h-[240px] flex-1 overflow-auto rounded-md border bg-card",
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

        <div className="flex flex-wrap items-center gap-1.5">
          <ToolButton icon={SearchIcon} label="Cari" shortcut="F2" disabled={!canSell} onClick={() => setSearchOpen(true)} />
          <ToolButton
            icon={Trash2Icon}
            label="Hapus"
            shortcut="Del"
            disabled={!cart.selectedItem || !canSell}
            onClick={() => {
              cart.removeSelected();
              focusScan();
            }}
          />
          <ToolButton
            icon={HashIcon}
            label="Qty"
            shortcut="F3"
            disabled={!cart.selectedItem || !canSell}
            onClick={focusSelectedQty}
          />
          <ToolButton
            icon={PauseIcon}
            label="Tahan"
            shortcut="F4"
            disabled={cart.items.length === 0 || !canSell}
            onClick={() => {
              if (heldFull) toast.error(`Sudah ada ${MAX_HELD} transaksi ditahan. Lanjutkan atau buang dulu (F8).`);
              else setHoldOpen(true);
            }}
          />
          <ToolButton
            icon={ListRestartIcon}
            label="Ditahan"
            shortcut="F8"
            badge={held.carts.length}
            disabled={!shift}
            onClick={() => setHeldOpen(true)}
          />
          <ToolButton
            icon={XIcon}
            label="Batal"
            shortcut="Esc"
            disabled={cart.items.length === 0 || checkout !== null}
            onClick={openCancel}
          />
          <ToolButton
            icon={WalletIcon}
            label="Kas"
            shortcut="Alt+K"
            disabled={!canRecordCash}
            onClick={() => setCashOpen(true)}
          />
          <ToolButton
            icon={ReceiptTextIcon}
            label="Struk"
            shortcut="F10"
            disabled={!shift}
            onClick={() => setSalesOpen(true)}
          />
          <Button
            size="lg"
            className="ml-auto h-11 min-w-40 rounded-md px-6 text-lg font-semibold"
            disabled={cart.items.length === 0 || !canSell}
            onClick={() => setPayOpen(true)}
          >
            <BanknoteIcon className="size-5" />
            Bayar
            <Kbd className="ml-1 bg-primary-foreground/20 px-1.5 font-semibold text-primary-foreground">F9</Kbd>
          </Button>
        </div>
      </div>

      <OpenShiftDialog open={needsShift} onOpenShift={shifts.open} />

      <CloseShiftDialog
        open={closeShiftOpen}
        onOpenChange={setCloseShiftOpen}
        onCloseShift={shifts.close}
        onDone={shifts.clear}
        shiftId={shift?.id ?? null}
        onRecordCash={
          canRecordCash
            ? () => {
                setCloseShiftOpen(false);
                setCashFromClose(true);
                setCashOpen(true);
              }
            : undefined
        }
      />

      <CashDialog
        open={cashOpen}
        onOpenChange={(open) => {
          setCashOpen(open);
          if (!open && cashFromClose) {
            setCashFromClose(false);
            setCloseShiftOpen(true);
          }
        }}
        shiftId={shift?.id ?? null}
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
