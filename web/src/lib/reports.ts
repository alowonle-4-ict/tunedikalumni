import "server-only";
import { and, gte, lte } from "drizzle-orm";
import { getDb, schema } from "@/db";
import { todayLagos } from "./format";

export function reportRange(sp: { from?: string; to?: string }) {
  const today = todayLagos();
  const ok = (s?: string) => !!s && /^\d{4}-\d{2}-\d{2}$/.test(s);
  const from = ok(sp.from) ? sp.from! : `${today.slice(0, 8)}01`;
  const to = ok(sp.to) ? sp.to! : today;
  return { from, to, start: new Date(`${from}T00:00:00+01:00`), end: new Date(`${to}T23:59:59.999+01:00`) };
}

/** Totals for payments created in a date range (both report pages). */
export async function periodSummary(start: Date, end: Date) {
  const db = await getDb();
  const P = schema.payments;
  const rows = await db.select({ status: P.status, method: P.method, amount: P.amount }).from(P).where(and(gte(P.createdAt, start), lte(P.createdAt, end)));
  const ok = rows.filter((r) => r.status === "success");
  const sum = (xs: typeof rows) => xs.reduce((a, r) => a + Number(r.amount), 0);
  return {
    total: rows.length,
    revenue: sum(ok),
    online: sum(ok.filter((r) => r.method === "paystack")),
    offline: sum(ok.filter((r) => r.method !== "paystack")),
    pending: rows.filter((r) => r.status === "pending").length,
    rejected: rows.filter((r) => r.status === "rejected").length,
  };
}
