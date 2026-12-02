import "server-only";
import { eq, sql } from "drizzle-orm";
import { getDb, schema } from "@/db";
import { paystackVerify } from "./paystack";
import { finalizePaymentSuccess, markPaymentSuccess, pushNotification } from "./membership";
import { sendPaymentConfirmationEmail } from "./mailer";
import { auditLog } from "./security";
import { naira } from "./format";

export type ConfirmResult =
  | { status: "activated"; membershipId: string }
  | { status: "already" }
  | { status: "failed"; error: string }
  | { status: "not_found" };

/**
 * Verifies a Paystack dues payment and activates the membership. Used by both the
 * browser callback and the webhook; whichever arrives first does the work, the other
 * sees "already". Unlike the PHP version it also rejects an underpaid transaction.
 */
export async function confirmPaystackPayment(reference: string, userId?: number): Promise<ConfirmResult> {
  const db = await getDb();
  const [payment] = await db.select().from(schema.payments).where(eq(schema.payments.reference, reference)).limit(1);
  if (!payment || (userId !== undefined && payment.userId !== userId)) return { status: "not_found" };
  if (payment.status === "success") return { status: "already" };

  const v = await paystackVerify(reference);
  if (!v.ok) {
    await db
      .update(schema.payments)
      .set({ status: "failed", notes: v.error })
      .where(sql`${schema.payments.id} = ${payment.id} AND ${schema.payments.status} <> 'success'`);
    return { status: "failed", error: v.error };
  }
  const expected = Number(payment.amount);
  if (v.amount + 0.001 < expected) {
    const note = `Paid ${naira(v.amount)} but ${naira(expected)} was due`;
    await db.update(schema.payments).set({ status: "failed", notes: note }).where(eq(schema.payments.id, payment.id));
    return { status: "failed", error: note };
  }

  const updated = await markPaymentSuccess(payment.id, { paystackReference: v.reference, amount: v.amount.toFixed(2) });
  if (!updated) return { status: "already" };

  const membership = await finalizePaymentSuccess(updated);
  const [user] = await db.select().from(schema.users).where(eq(schema.users.id, updated.userId)).limit(1);
  if (membership && user) {
    await sendPaymentConfirmationEmail(user, membership, v.amount);
    await pushNotification(user.id, "Payment successful", `Your membership ${membership.membershipId} is active.`, "/dashboard", "success");
  }
  await auditLog("payment_success", `Paystack payment ${reference} (${naira(v.amount)}) verified`, updated.userId);
  return { status: "activated", membershipId: membership?.membershipId ?? "" };
}
