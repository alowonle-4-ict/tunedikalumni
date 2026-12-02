import "server-only";
import { randomBytes } from "node:crypto";
import { and, eq, inArray, lt, notInArray, or, sql } from "drizzle-orm";
import { getDb, schema } from "@/db";
import type { User } from "@/db/schema";
import { activateMembership, asDuesPeriod, feeSettings, finalizePaymentSuccess } from "./membership";
import { sendPaymentApprovedEmail, sendPaymentRejectedEmail } from "./mailer";
import { deleteUpload } from "./storage";
import { updateSetting } from "./settings";

/** Approve or reject a pending offline payment (admin/payments.php + financial/payments.php). */
export async function reviewPayment(paymentId: number, approve: boolean, notes: string, approver: User, offlinePendingOnly: boolean) {
  const db = await getDb();
  const conds = [eq(schema.payments.id, paymentId)];
  if (offlinePendingOnly) conds.push(eq(schema.payments.method, "offline"), eq(schema.payments.status, "pending"));
  const [payment] = await db.select().from(schema.payments).where(and(...conds)).limit(1);
  if (!payment) return null;
  const [member] = await db.select().from(schema.users).where(eq(schema.users.id, payment.userId)).limit(1);
  const name = member ? `${member.firstName} ${member.lastName}` : "Member";

  if (approve) {
    // Only a payment that isn't already successful can be approved (no double activation).
    const [updated] = await db
      .update(schema.payments)
      .set({ status: "success", approvedBy: approver.id, approvedAt: new Date(), notes })
      .where(and(eq(schema.payments.id, paymentId), sql`${schema.payments.status} <> 'success'`))
      .returning();
    if (!updated) return { ok: false as const, name, message: "This payment was already approved." };
    const membership = await finalizePaymentSuccess(updated);
    const emailed = member && membership ? await sendPaymentApprovedEmail(member, membership) : false;
    return { ok: true as const, approved: true, name, membershipId: membership?.membershipId ?? "N/A", emailed };
  }
  await db
    .update(schema.payments)
    .set({ status: "rejected", approvedBy: approver.id, approvedAt: new Date(), notes })
    .where(eq(schema.payments.id, paymentId));
  const emailed = member ? await sendPaymentRejectedEmail(member, notes) : false;
  return { ok: true as const, approved: false, name, emailed };
}

const MANUAL_METHODS = ["bank_transfer", "cash", "cheque", "manual"] as const;

/** Record an already-confirmed payment and activate/renew the membership (clear_payment.php). */
export async function manualClearance(input: {
  userId: number;
  paymentType: string;
  duesPeriod: string;
  amount: number;
  method: string;
  reference: string;
  notes: string;
  approver: User;
}) {
  const db = await getDb();
  const [member] = await db.select().from(schema.users).where(eq(schema.users.id, input.userId)).limit(1);
  if (!member || !(input.amount > 0)) return null;
  const paymentType = input.paymentType === "registration" ? "registration" : "dues";
  const period = asDuesPeriod(input.duesPeriod);
  const method = (MANUAL_METHODS as readonly string[]).includes(input.method) ? (input.method as (typeof MANUAL_METHODS)[number]) : "manual";
  const reference = input.reference || `MANUAL-${randomBytes(4).toString("hex").toUpperCase()}-${Math.floor(Date.now() / 1000)}`;
  const [payment] = await db
    .insert(schema.payments)
    .values({
      userId: member.id,
      amount: input.amount.toFixed(2),
      method,
      paymentType,
      duesPeriod: paymentType === "dues" ? period : null,
      status: "success",
      reference,
      notes: input.notes,
      approvedBy: input.approver.id,
      approvedAt: new Date(),
    })
    .returning();
  const membership = await finalizePaymentSuccess(payment);
  const emailed = membership ? await sendPaymentApprovedEmail(member, membership) : false;
  return { name: `${member.firstName} ${member.lastName}`, membershipId: membership?.membershipId ?? "N/A", emailed };
}

/** Admin "Mark as Paid" for several members at once. */
export async function bulkMarkPaid(ids: number[], paymentTypeRaw: string, periodRaw: string, approver: User) {
  const db = await getDb();
  const fees = await feeSettings();
  const paymentType = paymentTypeRaw === "registration" ? "registration" : "dues";
  const period = asDuesPeriod(periodRaw);
  const amount = paymentType === "registration" ? fees.registrationFee : fees.periodAmounts[period];
  let marked = 0;
  for (const uid of ids) {
    const [payment] = await db
      .insert(schema.payments)
      .values({
        userId: uid,
        amount: amount.toFixed(2),
        method: "manual",
        paymentType,
        duesPeriod: paymentType === "dues" ? period : null,
        status: "success",
        reference: `ADMINMARK-${randomBytes(4).toString("hex").toUpperCase()}-${uid}`,
        notes: "Bulk marked as paid by admin",
        approvedBy: approver.id,
        approvedAt: new Date(),
      })
      .returning();
    await finalizePaymentSuccess(payment);
    marked++;
  }
  return { marked, paymentType, period };
}

/** Members who paid the registration fee before it activated membership (one-time backfill). */
export async function unactivatedRegistrationUserIds(): Promise<number[]> {
  const db = await getDb();
  const rows = await db.execute<{ user_id: number }>(sql`
    SELECT DISTINCT p.user_id FROM payments p
    LEFT JOIN memberships m ON m.user_id = p.user_id
    WHERE p.payment_type = 'registration' AND p.status = 'success' AND m.id IS NULL`);
  return rowsOf<{ user_id: number }>(rows).map((r) => Number(r.user_id));
}

export async function backfillRegistrationActivations(): Promise<number> {
  const db = await getDb();
  let fixed = 0;
  for (const uid of await unactivatedRegistrationUserIds()) {
    const [u] = await db.select().from(schema.users).where(eq(schema.users.id, uid)).limit(1);
    if (u) {
      await activateMembership(u, "monthly");
      fixed++;
    }
  }
  return fixed;
}

/** Why a user can't be deleted (an open loan or an active guarantee), or null. */
export async function deleteBlocker(uid: number): Promise<string | null> {
  const db = await getDb();
  const open = ["rejected", "completed"] as const;
  const [loan] = await db
    .select({ id: schema.loans.id })
    .from(schema.loans)
    .where(and(eq(schema.loans.userId, uid), notInArray(schema.loans.status, [...open])))
    .limit(1);
  if (loan) return "this user has an active or pending loan";
  const [g] = await db
    .select({ id: schema.loanGuarantors.id })
    .from(schema.loanGuarantors)
    .innerJoin(schema.loans, eq(schema.loans.id, schema.loanGuarantors.loanId))
    .where(and(eq(schema.loanGuarantors.guarantorUserId, uid), eq(schema.loanGuarantors.status, "accepted"), notInArray(schema.loans.status, [...open])))
    .limit(1);
  if (g) return "this user is an active loan guarantor";
  return null;
}

/**
 * Permanently delete a user (port of cascadeDeleteUserData). Most related rows go via
 * ON DELETE CASCADE; the rest (no foreign key) are cleaned up here first.
 */
export async function deleteUserCompletely(uid: number): Promise<boolean> {
  const db = await getDb();
  const [u] = await db.select().from(schema.users).where(eq(schema.users.id, uid)).limit(1);
  if (!u) return false;
  await db.transaction(async (tx) => {
    if (u.email) {
      await tx.delete(schema.loginAttempts).where(eq(schema.loginAttempts.identifier, u.email));
      await tx.delete(schema.passwordResets).where(eq(schema.passwordResets.email, u.email));
    }
    await tx.delete(schema.electionNominations).where(or(eq(schema.electionNominations.nominatorId, uid), eq(schema.electionNominations.nomineeId, uid)));
    await tx.update(schema.auditLog).set({ userId: null }).where(eq(schema.auditLog.userId, uid));
    await tx.delete(schema.users).where(eq(schema.users.id, uid));
  });
  await deleteUpload(u.profilePicture);
  await deleteUpload(u.signatureFile);
  return true;
}

export async function broadcastNotification(title: string, message: string, link: string, type: string, audience: string): Promise<number> {
  const db = await getDb();
  const role = audience === "all" ? "member" : audience;
  const ids = await db
    .select({ id: schema.users.id })
    .from(schema.users)
    .where(and(eq(schema.users.isActive, true), eq(schema.users.role, role as User["role"])));
  if (!ids.length) return 0;
  for (let i = 0; i < ids.length; i += 500) {
    await db.insert(schema.notifications).values(ids.slice(i, i + 500).map((r) => ({ userId: r.id, type, title, message, link: link || null })));
  }
  return ids.length;
}

/** Delete member accounts older than `days` that never made a successful payment (reports "Run cleanup"). */
export async function cleanupStalePendingUsers(days = 7): Promise<number> {
  const db = await getDb();
  await updateSetting("_cleanup_last_run", String(Math.floor(Date.now() / 1000)));
  const stale = await db
    .select({ id: schema.users.id })
    .from(schema.users)
    .where(
      and(
        eq(schema.users.role, "member"),
        lt(schema.users.createdAt, new Date(Date.now() - days * 86400_000)),
        sql`NOT EXISTS (SELECT 1 FROM payments p WHERE p.user_id = ${schema.users.id} AND p.status = 'success')`,
      ),
    );
  if (!stale.length) return 0;
  await db.delete(schema.users).where(inArray(schema.users.id, stale.map((s) => s.id)));
  return stale.length;
}

/** drizzle's execute() returns rows directly (pglite) or as { rows } (neon); normalise. */
export function rowsOf<T>(r: unknown): T[] {
  return (Array.isArray(r) ? r : ((r as { rows?: T[] }).rows ?? [])) as T[];
}
