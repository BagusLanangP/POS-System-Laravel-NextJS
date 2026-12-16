const dateTime = new Intl.DateTimeFormat("id-ID", {
  day: "numeric",
  month: "short",
  year: "numeric",
  hour: "2-digit",
  minute: "2-digit",
  second: "2-digit",
});

export function formatDateTime(iso: string): string {
  return dateTime.format(new Date(iso));
}

/** Nilai payload ditampilkan sebagai teks biasa (tidak pernah sebagai HTML). */
export function formatValue(value: unknown): string {
  if (value === null || value === undefined) return "—";
  if (typeof value === "string") return value;
  if (typeof value === "number" || typeof value === "boolean") return String(value);
  return JSON.stringify(value);
}

export function actorName(actor: { name: string; username: string } | null, action: string): string {
  if (actor) return actor.name;
  return action === "auth.login_failed" ? "(tidak dikenal)" : "Sistem";
}

export function subjectText(type: string | null, id: number | null): string {
  return type ? `${type} #${id ?? "?"}` : "—";
}
