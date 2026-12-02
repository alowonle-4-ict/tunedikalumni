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

/*
 * "Wall-clock" times. MySQL DATETIME columns (events, announcements, forum…) hold Lagos
 * local time with no zone; Drizzle hands them back as a Date whose UTC fields equal that
 * local time. These helpers keep that convention: build, compare and print in UTC.
 */
/** Current Lagos time as a wall-clock Date (Lagos is UTC+1 all year). */
export function wallNow(): Date {
  return new Date(Date.now() + 3_600_000);
}

/** Parse a datetime-local / date input ("2026-12-02T18:30" or "2026-12-02") as wall-clock time. */
export function parseWall(s: string | null | undefined): Date | null {
  if (!s) return null;
  const v = /^\d{4}-\d{2}-\d{2}$/.test(s) ? `${s}T00:00` : s;
  if (!/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}(:\d{2})?$/.test(v)) return null;
  const d = new Date(`${v.length === 16 ? `${v}:00` : v}Z`);
  return Number.isNaN(d.getTime()) ? null : d;
}

/** "05 Mar 2026" (and ", 14:30" with time) for a wall-clock Date. */
export function fmtWall(d: Date | null | undefined, withTime = false): string {
  if (!d) return "—";
  const date = d.toLocaleDateString("en-GB", { day: "2-digit", month: "short", year: "numeric", timeZone: "UTC" });
  return withTime ? `${date}, ${d.toLocaleTimeString("en-GB", { hour: "2-digit", minute: "2-digit", timeZone: "UTC" })}` : date;
}

/** Value for a datetime-local input. */
export function wallInput(d: Date | null | undefined): string {
  return d ? d.toISOString().slice(0, 16) : "";
}

/** PHP timeAgo() for a real (zoned) timestamp: "just now", "5 minutes ago", "3 days ago", else the date. */
export function timeAgo(d: Date | null | undefined): string {
  if (!d) return "";
  const s = Math.max(0, Math.floor((Date.now() - d.getTime()) / 1000));
  if (s < 60) return "just now";
  const unit = (n: number, w: string) => `${n} ${w}${n === 1 ? "" : "s"} ago`;
  if (s < 3600) return unit(Math.floor(s / 60), "minute");
  if (s < 86400) return unit(Math.floor(s / 3600), "hour");
  if (s < 604800) return unit(Math.floor(s / 86400), "day");
  return fmtDate(d);
}
