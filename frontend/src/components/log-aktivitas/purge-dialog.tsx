"use client";

import { useState } from "react";
import { Loader2Icon } from "lucide-react";
import { toast } from "sonner";
import { toDateInput } from "@/components/promo/promo-dates";
import { Button } from "@/components/ui/button";
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from "@/components/ui/dialog";
import { Input } from "@/components/ui/input";
import { Label } from "@/components/ui/label";
import { api, ApiError, type AuditPurgePreview } from "@/lib/api";
import { formatNumber } from "@/lib/format";
import { formatDateTime } from "./log-format";

interface PurgeDialogProps {
  open: boolean;
  onOpenChange: (open: boolean) => void;
  onPurged: () => void;
}

/** Tanggal bawaan: 30 hari lalu (umur minimal; server memastikan batas sebenarnya). */
function defaultBefore(): string {
  const date = new Date();
  date.setDate(date.getDate() - 30);
  return toDateInput(date);
}

export function PurgeDialog({ open, onOpenChange, onPurged }: PurgeDialogProps) {
  const [before, setBefore] = useState(defaultBefore);
  const [pin, setPin] = useState("");
  const [preview, setPreview] = useState<AuditPurgePreview | null>(null);
  const [previewError, setPreviewError] = useState<string | null>(null);
  const [loadingPreview, setLoadingPreview] = useState(false);
  const [error, setError] = useState<string | null>(null);
  const [busy, setBusy] = useState(false);

  // Dialog dibuka: reset isian dan ambil pratinjau untuk tanggal bawaan.
  const [wasOpen, setWasOpen] = useState(false);
  if (open !== wasOpen) {
    setWasOpen(open);
    if (open) {
      const initial = defaultBefore();
      setBefore(initial);
      setPin("");
      setError(null);
      setPreview(null);
      void loadPreview(initial);
    }
  }

  async function loadPreview(date: string) {
    setLoadingPreview(true);
    setPreviewError(null);
    try {
      const { data } = await api.auditPurgeable(date);
      setPreview(data);
    } catch (e) {
      setPreview(null);
      setPreviewError(e instanceof Error ? e.message : "Gagal memuat pratinjau.");
    } finally {
      setLoadingPreview(false);
    }
  }

  function changeBefore(date: string) {
    setBefore(date);
    setError(null);
    if (date) void loadPreview(date);
  }

  async function submit() {
    if (!/^\d{4,6}$/.test(pin)) {
      setError("Masukkan PIN owner (4–6 angka).");
      return;
    }
    setBusy(true);
    setError(null);
    try {
      const { data } = await api.purgeAuditLogs(before, pin);
      toast.success(`${formatNumber(data.deleted)} log dibersihkan. Arsip CSV tersimpan di server.`);
      onPurged();
      onOpenChange(false);
    } catch (e) {
      setError(e instanceof ApiError ? e.message : "Gagal membersihkan log.");
      setPin("");
    } finally {
      setBusy(false);
    }
  }

  return (
    <Dialog open={open} onOpenChange={(next) => !busy && onOpenChange(next)}>
      <DialogContent className="sm:max-w-md">
        <DialogHeader>
          <DialogTitle>Bersihkan log lama</DialogTitle>
          <DialogDescription>
            Log sebelum tanggal yang dipilih dihapus permanen. Sebelumnya sistem membuat arsip CSV di server.
            Log yang lebih baru dari {preview?.min_days ?? 30} hari tidak bisa dihapus.
          </DialogDescription>
        </DialogHeader>

        <div className="flex flex-col gap-4">
          <div className="flex flex-col gap-1.5">
            <Label htmlFor="purge-before">Hapus log sebelum tanggal</Label>
            <Input
              id="purge-before"
              type="date"
              disabled={busy}
              max={preview?.latest_allowed_before}
              value={before}
              onChange={(e) => changeBefore(e.target.value)}
            />
            <p className="min-h-5 text-xs text-muted-foreground" aria-live="polite">
              {loadingPreview ? (
                "Menghitung…"
              ) : previewError ? (
                <span className="text-destructive">{previewError}</span>
              ) : preview ? (
                preview.count === 0 ? (
                  "Tidak ada log yang akan dihapus."
                ) : (
                  <>
                    Akan menghapus <strong>{formatNumber(preview.count)}</strong> log
                    {preview.oldest_at && preview.newest_at
                      ? ` (${formatDateTime(preview.oldest_at)} – ${formatDateTime(preview.newest_at)})`
                      : ""}
                    .
                  </>
                )
              ) : null}
            </p>
          </div>

          <div className="flex flex-col gap-1.5">
            <Label htmlFor="purge-pin">PIN owner</Label>
            <Input
              id="purge-pin"
              type="password"
              inputMode="numeric"
              autoComplete="off"
              maxLength={6}
              disabled={busy}
              value={pin}
              aria-invalid={error ? true : undefined}
              onChange={(e) => {
                setPin(e.target.value.replace(/\D/g, ""));
                setError(null);
              }}
              onKeyDown={(e) => {
                if (e.key === "Enter") void submit();
              }}
            />
            {error && <p className="text-xs text-destructive">{error}</p>}
          </div>
        </div>

        <DialogFooter>
          <Button variant="outline" disabled={busy} onClick={() => onOpenChange(false)}>
            Batal
          </Button>
          <Button
            variant="destructive"
            disabled={busy || loadingPreview || !preview || preview.count === 0 || previewError !== null}
            onClick={() => void submit()}
          >
            {busy && <Loader2Icon className="animate-spin" />}
            Bersihkan
          </Button>
        </DialogFooter>
      </DialogContent>
    </Dialog>
  );
}
