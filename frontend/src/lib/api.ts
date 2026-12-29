// Klien API ke Laravel. Semua respons berbentuk { data, meta, message },
// dan error membawa { error: { code, errors? } }.

const TOKEN_KEY = "pos.token";

export type Role = "owner" | "admin" | "store_head" | "supervisor" | "cashier";

export interface Outlet {
  id: number;
  code: string;
  name: string;
  is_active: boolean;
}

export interface User {
  id: number;
  name: string;
  username: string;
  role: Role;
  outlet_id: number | null;
  outlet: Outlet | null;
  /** Hanya ada di respons daftar/ubah user (kelola user). */
  has_pin?: boolean;
  /** ID kasir untuk login cepat. Hanya kasir yang punya. */
  login_code?: string | null;
  has_login_pin?: boolean;
  is_active?: boolean;
}

export interface CreateUserBody {
  name: string;
  username: string;
  password: string;
  role: Role;
  outlet_id: number | null;
  pin?: string;
  login_code?: string;
  login_pin?: string;
}

export interface UpdateUserBody {
  name?: string;
  username?: string;
  password?: string;
  role?: Role;
  outlet_id?: number | null;
  pin?: string;
  /** null mencabut login PIN kasir. */
  login_code?: string | null;
  login_pin?: string;
  is_active?: boolean;
}

export interface LookupResult {
  product_id: number;
  sku: string;
  name: string;
  unit: string;
  barcode: string | null;
  outlet_id: number;
  price: number;
  /** null kalau tidak ada diskon. discount_amount dan final_price per unit. */
  promo: { id: number; type: PromoType; value: number; discount_amount: number; final_price: number } | null;
}

export type PromoType = "percent" | "nominal";
export type PromoStatus = "running" | "upcoming" | "ended" | "inactive";

export interface Promo {
  id: number;
  product: { id: number; sku: string; name: string };
  /** null = semua gerai. */
  outlet: { id: number; code: string; name: string } | null;
  type: PromoType;
  value: number;
  starts_at: string;
  ends_at: string;
  is_active: boolean;
  status: PromoStatus;
}

export interface PromoBody {
  product_id: number;
  outlet_id: number | null;
  type: PromoType;
  value: number;
  starts_at: string;
  ends_at: string;
}

export interface ProductListItem {
  id: number;
  sku: string;
  name: string;
  unit: string;
  is_active: boolean;
  price?: number | null;
}

export type Unit = "pcs" | "box" | "pack" | "kg";
export const UNITS: Unit[] = ["pcs", "box", "pack", "kg"];

export interface Category {
  id: number;
  name: string;
  parent_id: number | null;
  /** Batas stok sementara untuk barang yang belum punya cukup riwayat penjualan. */
  stock_minimum: number | null;
  /** Hanya ada di respons daftar kategori. */
  children_count?: number;
  products_count?: number;
}

export interface ProductBarcode {
  id: number;
  product_id: number;
  barcode: string;
  is_primary: boolean;
}

export interface Product {
  id: number;
  sku: string;
  name: string;
  unit: Unit;
  is_active: boolean;
  category: Category | null;
  barcodes: ProductBarcode[];
  /** Harga di gerai yang diminta lewat outlet_id (null = belum ada harga). */
  price?: number | null;
}

export interface ProductQuery {
  search?: string;
  category_id?: number;
  is_active?: 0 | 1;
  outlet_id?: number;
  page?: number;
  per_page?: number;
}

export interface CreateProductBody {
  sku: string;
  name: string;
  category_id: number;
  unit: Unit;
  barcodes: { barcode: string; is_primary: boolean }[];
}

export type UpdateProductBody = Partial<{ name: string; category_id: number; unit: Unit; is_active: boolean }>;

export interface SalesMetrics {
  sales_count: number;
  gross_total: number;
  discount_total: number;
  net_total: number;
  average_per_sale: number;
  /** Uang tunai diterima dikurangi kembalian. */
  cash_net: number;
  qris_total: number;
  edc_total: number;
  void_count: number;
  void_total: number;
}

interface ReportHeader {
  outlet: { id: number; code: string; name: string };
  date: string;
}

export type OutletReport = ReportHeader & SalesMetrics;

export type CashierReportRow = SalesMetrics & {
  cashier: { id: number; name: string; username: string };
  shift_count: number;
  open_shift_count: number;
  /** null = belum ada shift yang ditutup, jadi selisih belum diketahui. */
  cash_difference: number | null;
  /** Baris yang dihapus atau qty yang dikurangi dari keranjang sebelum dibayar. */
  removal_count: number;
  /** Keranjang yang dibatalkan seluruhnya. */
  cancel_count: number;
  /** Nilai semua barang yang dihapus/dibatalkan (harga gerai dikurangi promo). */
  removal_total: number;
  /** Kas masuk/keluar di luar penjualan (tanpa yang dibatalkan). */
  movement_in: number;
  movement_out: number;
  movement_cancelled_count: number;
};

export type CashDirection = "in" | "out";

export interface CashCategory {
  id: number;
  name: string;
  direction: CashDirection;
  is_active: boolean;
}

export interface CashMovement {
  id: number;
  shift_id: number;
  direction: CashDirection;
  category: { id: number; name: string };
  /** Hanya di laporan. */
  cashier?: { id: number; name: string; username: string };
  amount: number;
  note: string;
  created_at: string;
  cancelled_at: string | null;
  cancel_reason: string | null;
}

export type CartRemovalKind = "line_removed" | "qty_reduced" | "cart_cancelled";
export type CartCancelReason = "customer_cancelled" | "insufficient_money" | "input_error" | "hold_discarded";

/** Satu kejadian pengurangan keranjang yang dikirim layar kasir. Harga dihitung server. */
export interface CartRemovalEvent {
  client_uuid: string;
  product_id: number;
  qty: number;
  kind: CartRemovalKind;
  occurred_at: string;
  batch_uuid?: string;
  reason?: CartCancelReason;
}

export interface CartRemovalRow {
  id: number;
  occurred_at: string;
  shift_id: number;
  cashier: { id: number; name: string; username: string } | null;
  product: { id: number; sku: string; name: string } | null;
  kind: CartRemovalKind;
  batch_uuid: string | null;
  reason: CartCancelReason | null;
  qty: number;
  unit_price: number;
  unit_discount: number;
  line_value: number;
}

export type CartRemovalReport = ReportHeader & { items: CartRemovalRow[] };

export type CashierReport = ReportHeader & { cashiers: CashierReportRow[] };

export interface Shift {
  id: number;
  outlet_id: number;
  cashier: { id: number; name: string };
  opened_at: string;
  closed_at: string | null;
  opening_cash: number;
  /** Tidak dikirim ke kasir selama shift masih terbuka (hitung buta). */
  expected_cash?: number;
  counted_cash: number | null;
  difference?: number | null;
  status: "open" | "closed";
  closing_note: string | null;
  /** Shift dibuka di hari sebelumnya: harus ditutup dulu sebelum jualan. */
  stale: boolean;
}

export interface ShiftSummary {
  sales_count: number;
  void_count: number;
  removal_count: number;
  cancel_count: number;
  removal_total: number;
  other_cash_in: number;
  other_cash_out: number;
}

export type PaymentMethod = "cash" | "qris" | "edc";

export interface SaleItem {
  product_id: number;
  product_name: string;
  barcode: string | null;
  qty: number;
  unit_price: number;
  discount_amount: number;
  line_total: number;
}

export interface SalePayment {
  method: PaymentMethod;
  amount: number;
  reference_no: string | null;
}

export interface Sale {
  id: number;
  receipt_no: string;
  business_date: string;
  created_at: string;
  status: "completed" | "voided";
  shift_id: number;
  outlet: { code: string; name: string; address: string | null; phone: string | null; timezone: string };
  cashier: { id: number; name: string };
  /** Hanya ada di detail (bukan di daftar). */
  items?: SaleItem[];
  subtotal: number;
  discount_total: number;
  grand_total: number;
  paid_total: number;
  change_amount: number;
  payments?: SalePayment[];
  /** Terisi hanya kalau status voided. */
  void: SaleVoid | null;
}

export interface SaleVoid {
  voided_at: string;
  reason: string;
  voided_by: { id: number; name: string };
  approved_by: { id: number; name: string };
}

export interface VoidSaleBody {
  reason: string;
  supervisor_username: string;
  supervisor_pin: string;
}

export interface CreateSaleBody {
  client_uuid: string;
  items: { product_id: number; qty: number; barcode: string | null }[];
  payments: SalePayment[];
}

export interface PageMeta {
  current_page: number;
  per_page: number;
  total: number;
  last_page: number;
}

export type StockMovementType = "sale" | "void" | "adjustment" | "initial" | "receive";

export type StockStatus = "negative" | "out" | "empty" | "critical" | "idle" | "safe";
export type StockSort = "name" | "urgent" | "qty" | "last_counted";

export interface StockQuery {
  search?: string;
  category_id?: number;
  status?: StockStatus | "attention";
  sort?: StockSort;
  page?: number;
  per_page?: number;
}

export interface StockBalance {
  product_id: number;
  sku: string;
  name: string;
  unit: Unit;
  qty: number;
  is_negative: boolean;
  /** Kolom monitoring hanya ada di daftar stok. */
  status?: StockStatus;
  /** Null = belum 14 hari riwayat, atau tidak ada penjualan. */
  daily_sales?: number | null;
  days_left?: number | null;
  min_qty?: number | null;
  last_counted_at?: string | null;
  has_movements?: boolean;
  avg_cost?: number;
  stock_value?: number;
}

export interface StockMovement {
  id: number;
  product: { id: number; sku: string; name: string };
  type: StockMovementType;
  qty_change: number;
  unit_cost?: number | null;
  reference_type: string | null;
  reference_id: number | null;
  note: string | null;
  created_by: { id: number; name: string };
  created_at: string;
}

export interface Supplier {
  id: number;
  name: string;
  phone: string | null;
  address: string | null;
  note: string | null;
  is_active: boolean;
}

export interface SupplierBody {
  name: string;
  phone: string | null;
  address: string | null;
  note: string | null;
}

export interface StockReceipt {
  id: number;
  /** null = tanpa supplier, atau penerimaan lama yang hanya punya nama. */
  supplier_id: number | null;
  supplier_name: string | null;
  document_no: string | null;
  note: string | null;
  item_count: number;
  total_cost?: number;
  created_by: { id: number; name: string };
  created_at: string;
  items?: { product_id: number; sku: string; name: string; qty: number; unit_cost?: number; line_cost?: number }[];
}

export interface StockOpname {
  id: number;
  reason: string;
  item_count: number;
  total_value_difference?: number;
  created_by: { id: number; name: string };
  created_at: string;
  items?: {
    product_id: number;
    sku: string;
    name: string;
    system_qty: number;
    counted_qty: number;
    difference: number;
    status: "match" | "over" | "short";
    unit_cost?: number;
    value_difference?: number;
  }[];
}

export interface AuditLogEntry {
  id: number;
  created_at: string;
  /** null = sistem (backup) atau percobaan login tanpa akun. */
  actor: { id: number; name: string; username: string } | null;
  action: string;
  label: string;
  group: string;
  subject_type: string | null;
  subject_id: number | null;
  ip: string | null;
  payload: Record<string, unknown> | null;
}

export interface AuditAction {
  code: string;
  label: string;
  group: string;
}

export interface AuditLogQuery {
  /** YYYY-MM-DD, menurut zona waktu toko. Kosong = 30 hari terakhir. */
  from?: string;
  to?: string;
  user_id?: number;
  group?: string;
  q?: string;
  page?: number;
  per_page?: number;
}

export interface AuditPurgePreview {
  count: number;
  oldest_at: string | null;
  newest_at: string | null;
  min_days: number;
  /** Tanggal batas terbaru yang masih boleh dibersihkan (YYYY-MM-DD). */
  latest_allowed_before: string;
}

export interface AuditPurgeResult {
  deleted: number;
  archive_file: string;
  archive_sha256: string;
}

export type StockListMeta = PageMeta & { total_stock_value?: number; status_counts: Record<StockStatus, number> };

export class ApiError extends Error {
  constructor(
    message: string,
    public status: number,
    public code: string,
    public errors?: Record<string, string[]>,
  ) {
    super(message);
  }
}

export function getToken(): string | null {
  try {
    return localStorage.getItem(TOKEN_KEY);
  } catch {
    return null;
  }
}

export function setToken(token: string | null): void {
  try {
    if (token) localStorage.setItem(TOKEN_KEY, token);
    else localStorage.removeItem(TOKEN_KEY);
  } catch {
    // Penyimpanan diblokir browser: user harus login ulang setelah refresh.
  }
}

type Query = Record<string, string | number | boolean | null | undefined>;

async function request<T>(
  method: string,
  path: string,
  options: { query?: Query; body?: unknown } = {},
): Promise<{ data: T; meta: PageMeta | null; message: string }> {
  const params = new URLSearchParams();
  for (const [key, value] of Object.entries(options.query ?? {})) {
    if (value !== null && value !== undefined && value !== "") {
      params.set(key, String(value));
    }
  }
  const qs = params.toString();

  const headers: Record<string, string> = { Accept: "application/json" };
  const token = getToken();
  if (token) headers.Authorization = `Bearer ${token}`;
  if (options.body !== undefined) headers["Content-Type"] = "application/json";

  let response: Response;
  try {
    response = await fetch(`/api/v1${path}${qs ? `?${qs}` : ""}`, {
      method,
      headers,
      body: options.body === undefined ? undefined : JSON.stringify(options.body),
    });
  } catch {
    throw new ApiError("Tidak bisa terhubung ke server.", 0, "NETWORK_ERROR");
  }

  const json = await response.json().catch(() => null);

  if (!response.ok) {
    if (response.status === 401 && token) {
      setToken(null);
      window.dispatchEvent(new Event("pos:unauthenticated"));
    }
    throw new ApiError(
      json?.message ?? "Terjadi kesalahan.",
      response.status,
      json?.error?.code ?? "HTTP_ERROR",
      json?.error?.errors,
    );
  }

  return json;
}

export const api = {
  login: (username: string, password: string) =>
    request<{ token: string; user: User }>("POST", "/auth/login", {
      body: { username, password },
    }),
  loginWithPin: (loginCode: string, pin: string) =>
    request<{ token: string; user: User }>("POST", "/auth/login-pin", {
      body: { login_code: loginCode, pin },
    }),
  me: () => request<User>("GET", "/auth/me"),
  logout: () => request<null>("POST", "/auth/logout"),
  outlets: () => request<Outlet[]>("GET", "/outlets", { query: { per_page: 100 } }),
  users: (query: { page?: number; per_page?: number } = {}) => request<User[]>("GET", "/users", { query }),
  createUser: (body: CreateUserBody) => request<User>("POST", "/users", { body }),
  updateUser: (id: number, body: UpdateUserBody) => request<User>("PATCH", `/users/${id}`, { body }),
  lookup: (query: { barcode?: string; product_id?: number; outlet_id?: number }) =>
    request<LookupResult>("GET", "/products/lookup", { query }),
  currentShift: () => request<Shift | null>("GET", "/shifts/current"),
  openShift: (openingCash: number) => request<Shift>("POST", "/shifts", { body: { opening_cash: openingCash } }),
  closeShift: (id: number, countedCash: number, closingNote?: string) =>
    request<Shift>("POST", `/shifts/${id}/close`, {
      body: { counted_cash: countedCash, closing_note: closingNote || null },
    }),
  cashCategories: () => request<CashCategory[]>("GET", "/cash-categories"),
  createCashCategory: (body: { name: string; direction: CashDirection }) =>
    request<CashCategory>("POST", "/cash-categories", { body }),
  updateCashCategory: (id: number, body: { name?: string; is_active?: boolean }) =>
    request<CashCategory>("PATCH", `/cash-categories/${id}`, { body }),
  cashMovements: (shiftId: number) => request<CashMovement[]>("GET", `/shifts/${shiftId}/cash-movements`),
  recordCashMovement: (
    shiftId: number,
    body: { client_uuid: string; category_id: number; amount: number; note: string },
  ) => request<CashMovement>("POST", `/shifts/${shiftId}/cash-movements`, { body }),
  cancelCashMovement: (id: number, reason: string) =>
    request<CashMovement>("POST", `/cash-movements/${id}/cancel`, { body: { reason } }),
  cashMovementsReport: (outletId: number, date: string | undefined, cashierId: number) =>
    request<ReportHeader & { items: CashMovement[] }>("GET", "/reports/cash-movements", {
      query: { outlet_id: outletId, date, cashier_id: cashierId },
    }),
  createSale: (body: CreateSaleBody) => request<Sale>("POST", "/sales", { body }),
  recordCartRemovals: (shiftId: number, events: CartRemovalEvent[]) =>
    request<{ recorded: number }>("POST", "/cart-removals", { body: { shift_id: shiftId, events } }),
  sales: (query: { shift_id?: number; page?: number; per_page?: number } = {}) =>
    request<Sale[]>("GET", "/sales", { query }),
  sale: (id: number) => request<Sale>("GET", `/sales/${id}`),
  voidSale: (id: number, body: VoidSaleBody) => request<Sale>("POST", `/sales/${id}/void`, { body }),
  searchProducts: (search: string, outletId?: number) =>
    request<ProductListItem[]>("GET", "/products", {
      query: { search, is_active: 1, per_page: 20, outlet_id: outletId },
    }),
  products: (query: ProductQuery) => request<Product[]>("GET", "/products", { query: { ...query } }),
  product: (id: number) => request<Product>("GET", `/products/${id}`),
  categories: () => request<Category[]>("GET", "/categories"),
  promos: (query: { search?: string; status?: PromoStatus | ""; page?: number }) =>
    request<Promo[]>("GET", "/promos", { query }),
  createPromo: (body: PromoBody) => request<Promo>("POST", "/promos", { body }),
  updatePromo: (id: number, body: Partial<Omit<PromoBody, "product_id" | "outlet_id"> & { is_active: boolean }>) =>
    request<Promo>("PATCH", `/promos/${id}`, { body }),
  createCategory: (body: { name: string; parent_id: number | null; stock_minimum: number | null }) => request<Category>("POST", "/categories", { body }),
  updateCategory: (id: number, body: { name: string; parent_id: number | null; stock_minimum: number | null }) =>
    request<Category>("PATCH", `/categories/${id}`, { body }),
  deleteCategory: (id: number) => request<null>("DELETE", `/categories/${id}`),
  dailyOutletReport: (outletId: number, date?: string) =>
    request<OutletReport>("GET", "/reports/daily-outlet", { query: { outlet_id: outletId, date } }),
  dailyCashierReport: (outletId: number, date?: string) =>
    request<CashierReport>("GET", "/reports/daily-cashier", { query: { outlet_id: outletId, date } }),
  cartRemovalsReport: (outletId: number, date: string | undefined, cashierId: number) =>
    request<CartRemovalReport>("GET", "/reports/cart-removals", {
      query: { outlet_id: outletId, date, cashier_id: cashierId },
    }),
  shiftSummary: (shiftId: number) => request<ShiftSummary>("GET", `/shifts/${shiftId}/summary`),
  auditLogs: (query: AuditLogQuery) => request<AuditLogEntry[]>("GET", "/audit-logs", { query: { ...query } }),
  auditActions: () => request<AuditAction[]>("GET", "/audit-logs/actions"),
  auditPurgeable: (before: string) => request<AuditPurgePreview>("GET", "/audit-logs/purgeable", { query: { before } }),
  purgeAuditLogs: (before: string, pin: string) =>
    request<AuditPurgeResult>("POST", "/audit-logs/purge", { body: { before, pin } }),
  createProduct: (body: CreateProductBody) => request<Product>("POST", "/products", { body }),
  updateProduct: (id: number, body: UpdateProductBody) => request<Product>("PATCH", `/products/${id}`, { body }),
  addBarcode: (productId: number, barcode: string, isPrimary: boolean) =>
    request<ProductBarcode>("POST", `/products/${productId}/barcodes`, { body: { barcode, is_primary: isPrimary } }),
  makePrimaryBarcode: (id: number) => request<ProductBarcode>("PATCH", `/barcodes/${id}`, { body: { is_primary: true } }),
  deleteBarcode: (id: number) => request<null>("DELETE", `/barcodes/${id}`),
  setPrice: (outletId: number, productId: number, price: number) =>
    request<unknown>("PUT", `/outlets/${outletId}/prices`, { body: { prices: [{ product_id: productId, price }] } }),
  stock: (outletId: number, q: StockQuery) =>
    request<StockBalance[]>("GET", `/outlets/${outletId}/stock`, { query: { ...q } }) as Promise<{ data: StockBalance[]; meta: StockListMeta | null; message: string }>,
  setStockMinimum: (outletId: number, productId: number, minQty: number) =>
    request<unknown>("PUT", `/outlets/${outletId}/stock/minimums/${productId}`, { body: { min_qty: minQty } }),
  removeStockMinimum: (outletId: number, productId: number) =>
    request<null>("DELETE", `/outlets/${outletId}/stock/minimums/${productId}`),
  stockMovements: (outletId: number, q: { product_id?: number; page?: number; per_page?: number }) =>
    request<StockMovement[]>("GET", `/outlets/${outletId}/stock/movements`, { query: { ...q } }),
  initializeStock: (outletId: number, items: { product_id: number; qty: number; unit_cost?: number }[]) =>
    request<unknown>("POST", `/outlets/${outletId}/stock/initial`, { body: { items } }),
  suppliers: () => request<Supplier[]>("GET", "/suppliers"),
  createSupplier: (body: SupplierBody) => request<Supplier>("POST", "/suppliers", { body }),
  updateSupplier: (id: number, body: Partial<SupplierBody & { is_active: boolean }>) =>
    request<Supplier>("PATCH", `/suppliers/${id}`, { body }),
  stockReceipts: (outletId: number, q: { page?: number; per_page?: number }) =>
    request<StockReceipt[]>("GET", `/outlets/${outletId}/stock/receipts`, { query: { ...q } }),
  stockReceipt: (outletId: number, id: number) =>
    request<StockReceipt>("GET", `/outlets/${outletId}/stock/receipts/${id}`),
  createStockReceipt: (
    outletId: number,
    body: {
      supplier_id?: number;
      document_no?: string;
      note?: string;
      items: { product_id: number; qty: number; unit_cost: number }[];
    },
  ) => request<StockReceipt>("POST", `/outlets/${outletId}/stock/receipts`, { body }),
  stockOpnames: (outletId: number, q: { page?: number; per_page?: number }) =>
    request<StockOpname[]>("GET", `/outlets/${outletId}/stock/opnames`, { query: { ...q } }),
  stockOpname: (outletId: number, id: number) => request<StockOpname>("GET", `/outlets/${outletId}/stock/opnames/${id}`),
  createStockOpname: (outletId: number, body: { reason: string; items: { product_id: number; counted_qty: number }[] }) =>
    request<StockOpname>("POST", `/outlets/${outletId}/stock/opnames`, { body }),
};

/** Unduh log aktivitas sebagai CSV (butuh header Authorization, jadi tidak bisa lewat link biasa). */
export async function downloadAuditCsv(query: AuditLogQuery): Promise<void> {
  const params = new URLSearchParams();
  for (const [key, value] of Object.entries(query)) {
    if (key === "page" || key === "per_page") continue;
    if (value !== null && value !== undefined && value !== "") params.set(key, String(value));
  }
  const qs = params.toString();

  const headers: Record<string, string> = { Accept: "text/csv" };
  const token = getToken();
  if (token) headers.Authorization = `Bearer ${token}`;

  let response: Response;
  try {
    response = await fetch(`/api/v1/audit-logs/export${qs ? `?${qs}` : ""}`, { headers });
  } catch {
    throw new ApiError("Tidak bisa terhubung ke server.", 0, "NETWORK_ERROR");
  }

  if (!response.ok) {
    const json = await response.json().catch(() => null);
    throw new ApiError(json?.message ?? "Gagal mengunduh log.", response.status, json?.error?.code ?? "HTTP_ERROR");
  }

  const blob = await response.blob();
  const match = /filename="?([^";]+)"?/.exec(response.headers.get("Content-Disposition") ?? "");
  const url = URL.createObjectURL(blob);
  const link = document.createElement("a");
  link.href = url;
  link.download = match?.[1] ?? "log-aktivitas.csv";
  document.body.appendChild(link);
  link.click();
  link.remove();
  URL.revokeObjectURL(url);
}
