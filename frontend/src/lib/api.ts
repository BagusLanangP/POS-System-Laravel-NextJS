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
  searchProducts: (search: string, outletId?: number) =>
    request<ProductListItem[]>("GET", "/products", {
      query: { search, is_active: 1, per_page: 20, outlet_id: outletId },
    }),
};
