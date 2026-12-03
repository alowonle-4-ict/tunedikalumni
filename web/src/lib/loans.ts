import "server-only";
import { and, desc, eq, inArray, notInArray, sql } from "drizzle-orm";
import { getDb, schema } from "@/db";
import { pushNotification } from "./membership";
import { paystackVerify } from "./paystack";
import { auditLog } from "./security";
import { naira, todayLagos } from "./format";
import { rowsOf } from "./staff";

/** Loans helpers (port of the LOAN HELPERS block in includes/functions.php). */

export const LOAN_FEE = 150; // ₦ added to every repayment, as in PHP
export const LOAN_STATUS: Record<string, { label: string; badge: string }> = {
  pending_guarantors: { label: "Awaiting Guarantors", badge: "bg-warning text-dark" },
  pending_admin: { label: "Pending Admin Approval", badge: "bg-info text-dark" },
  approved: { label: "Approved", badge: "bg-primary" },
  rejected: { label: "Rejected", badge: "bg-danger" },
  active: { label: "Active (Repaying)", badge: "bg-success" },
  completed: { label: "Completed", badge: "bg-secondary" },
};

const L = schema.loans;
const G = schema.loanGuarantors;
const R = schema.loanRepayments;

/** The user's loan that is still in progress (any status except rejected/completed). */
export async function activeLoanOf(userId: number) {
  const db = await getDb();
  const [loan] = await db.select().from(L).where(and(eq(L.userId, userId), notInArray(L.status, ["rejected", "completed"]))).orderBy(desc(L.createdAt)).limit(1);
  return loan ?? null;
}

/** User ids currently guaranteeing a loan that is still running (they can't apply or guarantee again). */
export async function busyGuarantorIds(): Promise<Set<number>> {
  const db = await getDb();
  const rows = await db
    .selectDistinct({ id: G.guarantorUserId })
    .from(G)
    .innerJoin(L, eq(L.id, G.loanId))
    .where(and(eq(G.status, "accepted"), notInArray(L.status, ["rejected", "completed"])));
  return new Set(rows.map((r) => r.id));
}

export async function isActiveGuarantor(userId: number): Promise<boolean> {
  return (await busyGuarantorIds()).has(userId);
}

export async function guarantorsOf(loanIds: number[]) {
  if (!loanIds.length) return [];
  const db = await getDb();
  const U = schema.users;
  return db
    .select({ loanId: G.loanId, userId: G.guarantorUserId, status: G.status, rejectReason: G.rejectReason, respondedAt: G.respondedAt, firstName: U.firstName, lastName: U.lastName, email: U.email })
    .from(G)
    .innerJoin(U, eq(U.id, G.guarantorUserId))
    .where(inArray(G.loanId, loanIds));
}

export async function repaymentsOf(loanIds: number[]) {
  if (!loanIds.length) return [];
  const db = await getDb();
  return db.select().from(R).where(inArray(R.loanId, loanIds)).orderBy(desc(R.paymentDate), desc(R.createdAt));
}

/**
 * Adds a confirmed principal amount to a loan in one statement (no lost updates when two
 * confirmations race), completes it when fully repaid and tells the guarantors.
 */
export async function applyRepayment(loanId: number, principal: number, paymentDate: string): Promise<"active" | "completed" | null> {
  const db = await getDb();
  const res = await db.execute(sql`
    update loans set
      total_repaid = least(amount, total_repaid + ${principal}),
      status = case when total_repaid + ${principal} >= amount then 'completed'::loan_status else 'active'::loan_status end,
      last_repayment_date = ${paymentDate}::date,
      consecutive_missed = 0,
      updated_at = now()
    where id = ${loanId} and status = 'active'
    returning status, user_id`);
  const row = rowsOf<{ status: "active" | "completed"; user_id: number }>(res)[0];
  if (!row) return null;
  if (row.status === "completed") {
    const [b] = await db.select({ f: schema.users.firstName, l: schema.users.lastName }).from(schema.users).where(eq(schema.users.id, row.user_id));
    for (const g of await guarantorsOf([loanId])) {
      await pushNotification(g.userId, "Loan Fully Repaid", `${b?.f ?? ""} ${b?.l ?? ""} has fully repaid their loan that you guaranteed. You are now free to apply for loans.`, "/my-loans", "success");
    }
    await auditLog("loan_completed", `Loan #${loanId} fully repaid`, row.user_id);
  }
  return row.status;
}

export type RepayConfirm = { status: "confirmed"; amount: number } | { status: "already" } | { status: "not_found" } | { status: "failed"; error: string };

/**
 * Confirms a Paystack loan repayment (pages/loan_repay_verify.php), from the browser callback
 * or the webhook. The pending row is claimed atomically so the balance only moves once, and
 * the amount Paystack collected must cover principal + fee.
 */
export async function confirmOnlineRepayment(reference: string, userId?: number): Promise<RepayConfirm> {
  const db = await getDb();
  const [rep] = await db
    .select({ r: R, borrower: L.userId })
    .from(R)
    .innerJoin(L, eq(L.id, R.loanId))
    .where(and(eq(R.reference, reference), eq(R.method, "paystack")))
    .limit(1);
  if (!rep || (userId && rep.borrower !== userId)) return { status: "not_found" };
  if (rep.r.status === "confirmed") return { status: "already" };

  const v = await paystackVerify(reference);
  if (!v.ok) {
    await db.update(R).set({ notes: `Paystack verification failed: ${v.error}` }).where(and(eq(R.id, rep.r.id), eq(R.status, "pending")));
    return { status: "failed", error: v.error };
  }
  if (v.amount + 0.001 < Number(rep.r.totalPaid)) {
    await db.update(R).set({ notes: `Underpaid: Paystack collected ${naira(v.amount)} of ${naira(rep.r.totalPaid)}` }).where(eq(R.id, rep.r.id));
    return { status: "failed", error: "The amount paid is less than the amount due. Please contact admin." };
  }
  const claimed = await db
    .update(R)
    .set({ status: "confirmed", verifiedBy: rep.borrower, verifiedAt: new Date(), paymentDate: todayLagos() })
    .where(and(eq(R.id, rep.r.id), eq(R.status, "pending")))
    .returning({ id: R.id });
  if (!claimed.length) return { status: "already" };
  await applyRepayment(rep.r.loanId, Number(rep.r.principalAmount), todayLagos());
  await auditLog("loan_repayment_online", `Online repayment of ${naira(rep.r.principalAmount)} for loan #${rep.r.loanId}`, rep.borrower);
  return { status: "confirmed", amount: Number(rep.r.totalPaid) };
}

/**
 * Daily: counts whole months since the last repayment (or disbursement) on each active loan
 * and alerts the guarantors when a borrower reaches 2+ missed months — only when the count
 * goes up, so they are not alerted every day. (PHP had checkLoanMissedPayments but never ran it.)
 */
export async function checkMissedRepayments(): Promise<number> {
  const db = await getDb();
  const today = todayLagos();
  const loans = await db
    .select({ id: L.id, last: L.lastRepaymentDate, disbursed: L.disbursedAt, approved: L.approvedAt, created: L.createdAt, missed: L.consecutiveMissed, f: schema.users.firstName, l: schema.users.lastName })
    .from(L)
    .innerJoin(schema.users, eq(schema.users.id, L.userId))
    .where(eq(L.status, "active"));
  let alerted = 0;
  for (const loan of loans) {
    const fromDate = loan.last ?? (loan.disbursed ?? loan.approved ?? loan.created).toLocaleDateString("en-CA", { timeZone: "Africa/Lagos" });
    const [y1, m1, d1] = fromDate.split("-").map(Number);
    const [y2, m2, d2] = today.split("-").map(Number);
    const months = Math.max(0, (y2 - y1) * 12 + (m2 - m1) - (d2 < d1 ? 1 : 0));
    if (months === loan.missed) continue;
    await db.update(L).set({ consecutiveMissed: months }).where(eq(L.id, loan.id));
    if (months >= 2 && months > loan.missed) {
      for (const g of (await guarantorsOf([loan.id])).filter((x) => x.status === "accepted")) {
        await pushNotification(g.userId, "Loan Repayment Alert", `${loan.f} ${loan.l} has missed ${months} consecutive month(s) of repayment on a loan you guaranteed.`, "/my-loans", "danger");
        alerted++;
      }
    }
  }
  return alerted;
}
