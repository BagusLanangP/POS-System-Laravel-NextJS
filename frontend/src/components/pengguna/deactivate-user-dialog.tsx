"use client";

import { useState } from "react";
import { Loader2Icon } from "lucide-react";
import { toast } from "sonner";
import { Button } from "@/components/ui/button";
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from "@/components/ui/dialog";
import { api, type User } from "@/lib/api";

interface DeactivateUserDialogProps {
  /** null = dialog tertutup. */
  user: User | null;
  onOpenChange: (open: boolean) => void;
  onDone: () => void;
}

export function DeactivateUserDialog({ user, onOpenChange, onDone }: DeactivateUserDialogProps) {
  const [busy, setBusy] = useState(false);

  async function confirm() {
    if (!user) return;
    setBusy(true);
    try {
      await api.updateUser(user.id, { is_active: false });
      toast.success(`${user.name} dinonaktifkan.`);
      onDone();
      onOpenChange(false);
    } catch (e) {
      toast.error(e instanceof Error ? e.message : "Gagal menonaktifkan pengguna.");
    } finally {
      setBusy(false);
    }
  }

  return (
    <Dialog open={user !== null} onOpenChange={(open) => !busy && onOpenChange(open)}>
      <DialogContent>
        <DialogHeader>
          <DialogTitle>Nonaktifkan {user?.name}?</DialogTitle>
          <DialogDescription>
            Akun ini langsung keluar dari semua perangkat dan tidak bisa masuk lagi. Riwayat transaksi dan shift
            tetap tersimpan, dan akun bisa diaktifkan kembali kapan saja.
          </DialogDescription>
        </DialogHeader>
        <DialogFooter>
          <Button variant="outline" disabled={busy} onClick={() => onOpenChange(false)}>
            Batal
          </Button>
          <Button variant="destructive" disabled={busy} onClick={() => void confirm()}>
            {busy && <Loader2Icon className="animate-spin" />}
            Nonaktifkan
          </Button>
        </DialogFooter>
      </DialogContent>
    </Dialog>
  );
}
