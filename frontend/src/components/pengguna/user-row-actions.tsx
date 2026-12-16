"use client";

import { PencilIcon, UserCheckIcon, UserXIcon } from "lucide-react";
import { Button } from "@/components/ui/button";
import type { User } from "@/lib/api";

interface UserRowActionsProps {
  user: User;
  /** Akun yang sedang dipakai tidak boleh menonaktifkan dirinya sendiri. */
  isSelf: boolean;
  busy: boolean;
  onEdit: () => void;
  onDeactivate: () => void;
  onActivate: () => void;
}

/**
 * Pengguna tidak dihapus karena shift, penjualan, dan audit merujuk ke mereka
 * (docs/features/auth-roles.md). "Hapus" di sini berarti nonaktifkan.
 */
export function UserRowActions({ user, isSelf, busy, onEdit, onDeactivate, onActivate }: UserRowActionsProps) {
  const active = user.is_active !== false;

  return (
    <div className="flex justify-end gap-1">
      <Button variant="ghost" size="icon-sm" aria-label={`Ubah ${user.name}`} title="Ubah" onClick={onEdit}>
        <PencilIcon />
      </Button>
      {active ? (
        <Button
          variant="ghost"
          size="icon-sm"
          className="text-destructive hover:bg-destructive/10 hover:text-destructive"
          aria-label={`Nonaktifkan ${user.name}`}
          title={isSelf ? "Akun Anda sendiri tidak bisa dinonaktifkan" : "Nonaktifkan"}
          disabled={isSelf || busy}
          onClick={onDeactivate}
        >
          <UserXIcon />
        </Button>
      ) : (
        <Button
          variant="ghost"
          size="icon-sm"
          aria-label={`Aktifkan ${user.name}`}
          title="Aktifkan"
          disabled={busy}
          onClick={onActivate}
        >
          <UserCheckIcon />
        </Button>
      )}
    </div>
  );
}
