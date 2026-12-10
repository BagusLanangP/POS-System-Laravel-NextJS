import type { Role } from "@/lib/api";

export function canManageStock(role: Role | undefined): boolean {
  return role === "admin" || role === "store_head";
}
