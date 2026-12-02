/** Display helpers shared by server and client components (no server-only imports). */

export function naira(n: number | string | null | undefined): string {
  const v = Number(n ?? 0);
  return "₦" + v.toLocaleString("en-NG", { minimumFractionDigits: 2, maximumFractionDigits: 2 });
}

const LAGOS = "Africa/Lagos";

/** PHP formatDate() default 'd M Y' → "05 Mar 2026". Accepts Date or YYYY-MM-DD. */
export function fmtDate(d: Date | string | null | undefined): string {
  if (!d) return "—";
  const date = typeof d === "string" ? new Date(d.length === 10 ? `${d}T12:00:00Z` : d) : d;
  return date.toLocaleDateString("en-GB", { day: "2-digit", month: "short", year: "numeric", timeZone: LAGOS });
}

export function fmtDateTime(d: Date | string | null | undefined): string {
  if (!d) return "—";
  const date = typeof d === "string" ? new Date(d) : d;
  return `${fmtDate(date)} ${date.toLocaleTimeString("en-GB", { hour: "2-digit", minute: "2-digit", timeZone: LAGOS })}`;
}

/** "Mar 2026" */
export function fmtMonthYear(d: string | null | undefined): string {
  if (!d) return "—";
  return new Date(`${d}T12:00:00Z`).toLocaleDateString("en-GB", { month: "short", year: "numeric", timeZone: LAGOS });
}

/** Today's date in Lagos as YYYY-MM-DD. */
export function todayLagos(): string {
  return new Date().toLocaleDateString("en-CA", { timeZone: LAGOS });
}

/** Whole days from today (Lagos) until a YYYY-MM-DD date; negative once past. */
export function daysUntil(dateStr: string | null | undefined): number {
  if (!dateStr) return 0;
  const today = new Date(`${todayLagos()}T00:00:00Z`).getTime();
  const target = new Date(`${dateStr}T00:00:00Z`).getTime();
  return Math.round((target - today) / 86_400_000);
}

export function ucfirst(s: string): string {
  return s ? s[0].toUpperCase() + s.slice(1) : s;
}
