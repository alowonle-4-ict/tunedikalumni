"use server";

import { redirect } from "next/navigation";
import { and, eq } from "drizzle-orm";
import { getDb, schema } from "@/db";
import { requireRole } from "@/lib/auth";
import { setFlash } from "@/lib/flash";
import { naira, todayLagos } from "@/lib/format";
import { applyRepayment, LOAN_FEE } from "@/lib/loans";
import { pushNotification } from "@/lib/membership";
import { auditLog } from "@/lib/security";
import { deleteUpload } from "@/lib/storage";

const str = (fd: FormData, k: string) => String(fd.get(k) ?? "").trim();
const num = (fd: FormData, k: string) => Number(fd.get(k) ?? 0) || 0;
const back = (fd: FormData) => (/^\/admin\/loans(\?status=[a-z_]*)?$/.test(str(fd, "back")) ? str(fd, "back") : "/admin/loans");

/** Approve / disburse / reject a loan, or record a repayment for it (admin/loans.php). */
export async function loanAdminAction(fd: FormData): Promise<void> {
  const admin = await requireRole("admin");
  const action = str(fd, "action");
  const loanId = num(fd, "loan_id");
  const notes = str(fd, "admin_notes").slice(0, 2000);
  const db = await getDb();
  const L = schema.loans;
  const [loan] = await db.select().from(L).where(eq(L.id, loanId)).limit(1);
  if (!loan) {
    await setFlash("danger", "Loan not found.");
    redirect(back(fd));
  }
  const amt = naira(loan.amount);
  // Each change only applies if the loan is still in the expected state (a second click does nothing).
  const move = async (from: typeof loan.status, set: Partial<typeof L.$inferInsert>) =>
    (await db.update(L).set(set).where(and(eq(L.id, loanId), eq(L.status, from))).returning({ id: L.id })).length > 0;

  if (action === "approve") {
    if (await move("pending_admin", { status: "approved", approvedBy: admin.id, approvedAt: new Date(), adminNotes: notes || null })) {
      await pushNotification(loan.userId, "Loan Approved", `Your loan application of ${amt} has been approved by the admin.`, "/my-loans", "success");
      await auditLog("loan_approve", `Approved loan #${loanId} for user #${loan.userId}`, admin.id);
      await setFlash("success", "Loan approved. Member has been notified.");
    } else await setFlash("warning", "This loan is not awaiting approval.");
  } else if (action === "disburse") {
    if (await move("approved", { status: "active", disbursedAt: new Date(), adminNotes: notes || loan.adminNotes })) {
      await pushNotification(loan.userId, "Loan Disbursed", `Your loan of ${amt} has been disbursed. Please begin repayment as per your schedule.`, "/my-loans", "info");
      await auditLog("loan_disburse", `Marked loan #${loanId} as disbursed`, admin.id);
      await setFlash("success", "Loan marked as disbursed. Member can now record repayments.");
    } else await setFlash("warning", "This loan is not approved yet or was already disbursed.");
  } else if (action === "reject") {
    if (loan.status === "pending_admin" || loan.status === "approved" || loan.status === "pending_guarantors") {
      await db.update(L).set({ status: "rejected", approvedBy: admin.id, approvedAt: new Date(), adminNotes: notes || null }).where(eq(L.id, loanId));
      await pushNotification(loan.userId, "Loan Application Rejected", `Your loan application of ${amt} was not approved.${notes ? ` Reason: ${notes}` : ""}`, "/my-loans", "danger");
      await auditLog("loan_reject", `Rejected loan #${loanId}`, admin.id);
      await setFlash("warning", "Loan application rejected. Member has been notified.");
    } else await setFlash("warning", "Only loans that have not been disbursed can be rejected.");
  } else if (action === "add_repayment") {
    const principal = Math.round((Number(str(fd, "principal_amount").replace(/,/g, "")) || 0) * 100) / 100;
    const date = /^\d{4}-\d{2}-\d{2}$/.test(str(fd, "payment_date")) ? str(fd, "payment_date") : todayLagos();
    if (principal <= 0 || loan.status !== "active") {
      await setFlash("danger", "Enter an amount; repayments can only be recorded on active loans.");
    } else {
      await db.insert(schema.loanRepayments).values({ loanId, principalAmount: String(principal), transactionFee: String(LOAN_FEE), totalPaid: String(principal + LOAN_FEE), paymentDate: date, notes: str(fd, "repay_notes").slice(0, 1000) || null, method: "admin", status: "confirmed", recordedBy: admin.id, verifiedBy: admin.id, verifiedAt: new Date() });
      const s = await applyRepayment(loanId, principal, date);
      await auditLog("loan_repayment_admin", `Recorded repayment of ${naira(principal)} for loan #${loanId}`, admin.id);
      await setFlash("success", s === "completed" ? "Repayment recorded. The loan is now fully repaid." : "Repayment recorded successfully.");
    }
  }
  redirect(back(fd));
}

/** Verify or reject a member's bank-transfer repayment receipt. */
export async function loanRepaymentReview(fd: FormData): Promise<void> {
  const admin = await requireRole("admin");
  const repayId = num(fd, "repay_id");
  const db = await getDb();
  const R = schema.loanRepayments;
  const [rep] = await db
    .select({ r: R, userId: schema.loans.userId })
    .from(R)
    .innerJoin(schema.loans, eq(schema.loans.id, R.loanId))
    .where(and(eq(R.id, repayId), eq(R.status, "pending"), eq(R.method, "offline")))
    .limit(1);
  if (!rep) {
    await setFlash("warning", "Repayment not found or already handled.");
    redirect(back(fd));
  }
  if (str(fd, "decision") === "verify") {
    const claimed = await db.update(R).set({ status: "confirmed", verifiedBy: admin.id, verifiedAt: new Date() }).where(and(eq(R.id, repayId), eq(R.status, "pending"))).returning({ id: R.id });
    if (claimed.length) {
      await applyRepayment(rep.r.loanId, Number(rep.r.principalAmount), todayLagos());
      await pushNotification(rep.userId, "Repayment Confirmed", `Your offline loan repayment of ${naira(rep.r.principalAmount)} has been verified and confirmed by admin.`, "/my-loans", "success");
      await auditLog("loan_repayment_verify", `Verified offline repayment #${repayId}`, admin.id);
      await setFlash("success", "Offline repayment verified and confirmed.");
    }
  } else {
    const note = str(fd, "reject_note").slice(0, 500);
    // As in PHP the rejected row is removed (the status column has no "rejected" value); its receipt goes too.
    await db.delete(R).where(and(eq(R.id, repayId), eq(R.status, "pending")));
    await deleteUpload(rep.r.receiptFile);
    await pushNotification(rep.userId, "Repayment Receipt Rejected", `Your offline loan repayment receipt was rejected.${note ? ` Reason: ${note}` : ""} Please resubmit with a valid receipt.`, "/my-loans", "danger");
    await auditLog("loan_repayment_reject", `Rejected offline repayment #${repayId}`, admin.id);
    await setFlash("warning", "Offline repayment receipt rejected. Member has been notified.");
  }
  redirect(back(fd));
}
