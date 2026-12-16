import type { Role } from "@/lib/api";

/** Admin atau owner: global (tanpa gerai) dan mengelola data master. Owner mewarisi hak admin. */
export function isAdminLevel(role: Role | undefined): boolean {
  return role === "admin" || role === "owner";
}

export function isOwner(role: Role | undefined): boolean {
  return role === "owner";
}

export function canManageStock(role: Role | undefined): boolean {
  return isAdminLevel(role) || role === "store_head";
}

/** Log aktivitas: admin dan owner boleh melihat dan mengunduh; hanya owner yang membersihkan. */
export function canViewAuditLog(role: Role | undefined): boolean {
  return isAdminLevel(role);
}
