/**
 * Form memakai tanggal saja; server menyimpan rentang [mulai, selesai).
 * "Sampai 17 Des" berarti selesai tanggal 18 pukul 00:00, jam browser (PC ada di gerai).
 */

export function startOfDay(date: string): string {
  return new Date(`${date}T00:00:00`).toISOString();
}

export function endOfDay(date: string): string {
  const next = new Date(`${date}T00:00:00`);
  next.setDate(next.getDate() + 1);
  return next.toISOString();
}

/** Nilai untuk <input type="date">. */
export function toDateInput(value: Date): string {
  const pad = (n: number) => String(n).padStart(2, "0");
  return `${value.getFullYear()}-${pad(value.getMonth() + 1)}-${pad(value.getDate())}`;
}

/** Hari terakhir promo berlaku. */
export function lastDay(endsAt: string): Date {
  return new Date(new Date(endsAt).getTime() - 1);
}

const dayFormat = new Intl.DateTimeFormat("id-ID", { day: "numeric", month: "short", year: "numeric" });

export function formatPeriod(startsAt: string, endsAt: string): string {
  const start = dayFormat.format(new Date(startsAt));
  const end = dayFormat.format(lastDay(endsAt));
  return start === end ? start : `${start} – ${end}`;
}
