"use client";

import { Sheet, SheetContent, SheetDescription, SheetHeader, SheetTitle } from "@/components/ui/sheet";
import type { AuditLogEntry } from "@/lib/api";
import { actorName, formatDateTime, formatValue, subjectText } from "./log-format";

interface LogDetailSheetProps {
  entry: AuditLogEntry | null;
  onOpenChange: (open: boolean) => void;
}

function isRecord(value: unknown): value is Record<string, unknown> {
  return typeof value === "object" && value !== null && !Array.isArray(value);
}

export function LogDetailSheet({ entry, onOpenChange }: LogDetailSheetProps) {
  const payload = entry?.payload ?? null;
  const oldValues = payload && isRecord(payload.old) ? payload.old : null;
  const newValues = payload && isRecord(payload.new) ? payload.new : null;
  const isChange = oldValues !== null && newValues !== null;
  const otherEntries = payload ? Object.entries(payload).filter(([key]) => !(isChange && (key === "old" || key === "new"))) : [];

  return (
    <Sheet open={entry !== null} onOpenChange={onOpenChange}>
      <SheetContent className="w-full gap-0 sm:max-w-md">
        <SheetHeader className="border-b">
          <SheetTitle>{entry?.label ?? "Detail"}</SheetTitle>
          <SheetDescription>{entry?.action}</SheetDescription>
        </SheetHeader>
        {entry && (
          <div className="flex flex-1 flex-col gap-5 overflow-y-auto p-4 text-sm">
            <dl className="grid grid-cols-[7rem_1fr] gap-x-3 gap-y-2">
              <dt className="text-muted-foreground">Waktu</dt>
              <dd>{formatDateTime(entry.created_at)}</dd>
              <dt className="text-muted-foreground">Pelaku</dt>
              <dd>
                {actorName(entry.actor, entry.action)}
                {entry.actor && <span className="text-muted-foreground"> ({entry.actor.username})</span>}
              </dd>
              <dt className="text-muted-foreground">Objek</dt>
              <dd>{subjectText(entry.subject_type, entry.subject_id)}</dd>
              <dt className="text-muted-foreground">Alamat IP</dt>
              <dd>{entry.ip ?? "—"}</dd>
              <dt className="text-muted-foreground">Kelompok</dt>
              <dd>{entry.group}</dd>
            </dl>

            {isChange && (
              <section>
                <h2 className="mb-2 font-medium">Perubahan</h2>
                <div className="overflow-hidden rounded-lg border bg-card">
                  <table className="w-full text-left text-sm">
                    <thead className="bg-muted/50 text-xs text-muted-foreground">
                      <tr>
                        <th className="px-2 py-1.5 font-medium">Field</th>
                        <th className="px-2 py-1.5 font-medium">Lama</th>
                        <th className="px-2 py-1.5 font-medium">Baru</th>
                      </tr>
                    </thead>
                    <tbody>
                      {Object.keys({ ...oldValues, ...newValues }).map((field) => (
                        <tr key={field} className="border-t">
                          <td className="px-2 py-1.5 font-medium">{field}</td>
                          <td className="px-2 py-1.5 break-all text-muted-foreground">{formatValue(oldValues[field])}</td>
                          <td className="px-2 py-1.5 break-all">{formatValue(newValues[field])}</td>
                        </tr>
                      ))}
                    </tbody>
                  </table>
                </div>
              </section>
            )}

            {otherEntries.length > 0 && (
              <section>
                <h2 className="mb-2 font-medium">Rincian</h2>
                <dl className="grid grid-cols-[7rem_1fr] gap-x-3 gap-y-2">
                  {otherEntries.map(([key, value]) => (
                    <div key={key} className="contents">
                      <dt className="break-all text-muted-foreground">{key}</dt>
                      <dd className="break-all">{formatValue(value)}</dd>
                    </div>
                  ))}
                </dl>
              </section>
            )}

            {!payload && <p className="text-muted-foreground">Tidak ada rincian tambahan.</p>}
          </div>
        )}
      </SheetContent>
    </Sheet>
  );
}
