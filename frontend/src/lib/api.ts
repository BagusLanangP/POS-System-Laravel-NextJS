// Klien API ke Laravel. Semua respons berbentuk { data, meta, message },
// dan error membawa { error: { code, errors? } }.

const TOKEN_KEY = "pos.token";

export type Role = "admin" | "store_head" | "supervisor" | "cashier";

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
}

export interface LookupResult {
  product_id: number;
  sku: string;
  name: string;
  unit: string;
  barcode: string | null;
  outlet_id: number;
  price: number;
  promo: null;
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
};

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
  me: () => request<User>("GET", "/auth/me"),
  logout: () => request<null>("POST", "/auth/logout"),
  outlets: () => request<Outlet[]>("GET", "/outlets", { query: { per_page: 100 } }),
  lookup: (query: { barcode?: string; product_id?: number; outlet_id?: number }) =>
    request<LookupResult>("GET", "/products/lookup", { query }),
  currentShift: () => request<Shift | null>("GET", "/shifts/current"),
  openShift: (openingCash: number) => request<Shift>("POST", "/shifts", { body: { opening_cash: openingCash } }),
  closeShift: (id: number, countedCash: number, closingNote?: string) =>
    request<Shift>("POST", `/shifts/${id}/close`, {
      body: { counted_cash: countedCash, closing_note: closingNote || null },
    }),
  createSale: (body: CreateSaleBody) => request<Sale>("POST", "/sales", { body }),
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
  dailyOutletReport: (outletId: number, date?: string) =>
    request<OutletReport>("GET", "/reports/daily-outlet", { query: { outlet_id: outletId, date } }),
  dailyCashierReport: (outletId: number, date?: string) =>
    request<CashierReport>("GET", "/reports/daily-cashier", { query: { outlet_id: outletId, date } }),
  createProduct: (body: CreateProductBody) => request<Product>("POST", "/products", { body }),
  updateProduct: (id: number, body: UpdateProductBody) => request<Product>("PATCH", `/products/${id}`, { body }),
  addBarcode: (productId: number, barcode: string, isPrimary: boolean) =>
    request<ProductBarcode>("POST", `/products/${productId}/barcodes`, { body: { barcode, is_primary: isPrimary } }),
  makePrimaryBarcode: (id: number) => request<ProductBarcode>("PATCH", `/barcodes/${id}`, { body: { is_primary: true } }),
  deleteBarcode: (id: number) => request<null>("DELETE", `/barcodes/${id}`),
  setPrice: (outletId: number, productId: number, price: number) =>
    request<unknown>("PUT", `/outlets/${outletId}/prices`, { body: { prices: [{ product_id: productId, price }] } }),
};
