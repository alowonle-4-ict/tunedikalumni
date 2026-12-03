"use server";

import { randomBytes } from "node:crypto";
import { redirect } from "next/navigation";
import { and, eq, inArray } from "drizzle-orm";
import { getDb, schema } from "@/db";
import { requireUser } from "@/lib/auth";
import { setFlash } from "@/lib/flash";
import { naira, todayLagos } from "@/lib/format";
import { activeLoanOf, busyGuarantorIds, LOAN_FEE } from "@/lib/loans";
import { getMembership, pushNotification } from "@/lib/membership";
import { paystackEnabled, paystackInitialize } from "@/lib/paystack";
import { auditLog } from "@/lib/security";
import { appUrl } from "@/lib/settings";
import { MAX_UPLOAD_BYTES, RECEIPT_TYPES, saveUpload } from "@/lib/storage";

export type LoanState = { errors?: string[]; ok?: string; values?: Record<string, string> };
const str = (fd: FormData, k: string) => String(fd.get(k) ?? "").trim();
const num = (fd: FormData, k: string) => Number(fd.get(k) ?? 0) || 0;
const money = (fd: FormData, k: string) => Math.round((Number(str(fd, k).replace(/,/g, "")) || 0) * 100) / 100;

// ── Apply (pages/loan_apply.php) ─────────────────────────────────
export async function applyForLoan(_s: LoanState, fd: FormData): Promise<LoanState> {
  const user = await requireUser();
  const values = Object.fromEntries(["amount", "purpose", "bank_name", "account_number", "account_name", "repayment_period", "guarantor1", "guarantor2"].map((k) => [k, str(fd, k)]));
  if (user.isDemo) return { errors: ["Loan applications are disabled for the demo account."], values };
  if ((await getMembership(user.id))?.status !== "active") return { errors: ["Only active members can apply for a loan."], values };
  if (await activeLoanOf(user.id)) return { errors: ["You already have a loan in progress. Please check your loan status."], values };
  const busy = await busyGuarantorIds();
  if (busy.has(user.id)) return { errors: ["You cannot apply for a loan while you are actively guaranteeing another member's loan. Wait until their loan is fully repaid."], values };

  const amount = money(fd, "amount");
  const purpose = str(fd, "purpose");
  const bankName = str(fd, "bank_name");
  const accountNumber = str(fd, "account_number");
  const accountName = str(fd, "account_name");
  const period = Math.trunc(num(fd, "repayment_period"));
  const g1 = Math.trunc(num(fd, "guarantor1"));
  const g2 = Math.trunc(num(fd, "guarantor2"));
  const errors: string[] = [];
  if (amount < 1000) errors.push("Loan amount must be at least ₦1,000.");
  if (amount > 100_000_000) errors.push("Loan amount is too large.");
  if (!purpose) errors.push("Please state the purpose of the loan.");
  if (!bankName) errors.push("Please enter your bank name.");
  if (!/^\d{10}$/.test(accountNumber)) errors.push("Account number must be exactly 10 digits.");
  if (!accountName) errors.push("Please enter the account name.");
  if (period < 1 || period > 24) errors.push("Repayment period must be between 1 and 24 months.");
  if (!g1 || !g2) errors.push("Please select both guarantors.");
  else if (g1 === g2) errors.push("You must select two different guarantors.");
  if (g1 === user.id || g2 === user.id) errors.push("You cannot be your own guarantor.");

  const db = await getDb();
  const U = schema.users;
  const ids = [g1, g2].filter(Boolean);
  if (ids.length) {
    const active = await db
      .select({ id: U.id, f: U.firstName, l: U.lastName })
      .from(U)
      .innerJoin(schema.memberships, eq(schema.memberships.userId, U.id))
      .where(and(inArray(U.id, ids), eq(schema.memberships.status, "active")));
    if (active.length < new Set(ids).size) errors.push("One or both selected guarantors are not active members.");
    for (const g of active) if (busy.has(g.id)) errors.push(`${g.f} ${g.l} is already guaranteeing another active loan and cannot be selected.`);
  }
  if (errors.length) return { errors, values };

  const loanId = await db.transaction(async (tx) => {
    const [loan] = await tx
      .insert(schema.loans)
      .values({ userId: user.id, amount: String(amount), purpose, bankName: bankName.slice(0, 100), accountNumber, accountName: accountName.slice(0, 200), repaymentPeriod: period, monthlyAmount: String(Math.ceil(amount / period)), status: "pending_guarantors" })
      .returning({ id: schema.loans.id });
    await tx.insert(schema.loanGuarantors).values([g1, g2].map((g) => ({ loanId: loan.id, guarantorUserId: g })));
    return loan.id;
  });
  for (const g of [g1, g2]) {
    await pushNotification(g, "Loan Guarantor Request", `${user.firstName} ${user.lastName} has selected you as a guarantor for a loan of ${naira(amount)}. Please respond to the request.`, `/my-loans/guarantee/${loanId}`, "warning");
  }
  await auditLog("loan_apply", `Applied for loan of ${naira(amount)}`, user.id);
  await setFlash("success", "Loan application submitted. Your selected guarantors have been notified.");
  redirect("/my-loans");
}

// ── Guarantor response (pages/loan_guarantee.php) ────────────────
export async function respondToGuarantee(fd: FormData): Promise<void> {
  const user = await requireUser();
  const loanId = num(fd, "loan_id");
  const action = str(fd, "action");
  const reason = str(fd, "reject_reason").slice(0, 1000);
  const db = await getDb();
  const G = schema.loanGuarantors;
  const L = schema.loans;
  const [loan] = await db.select().from(L).where(eq(L.id, loanId)).limit(1);
  // Only a pending request on a loan still waiting for guarantors can be answered.
  const open = !!loan && loan.status === "pending_guarantors" && (action === "accept" || action === "reject");
  const done = open
    ? await db
        .update(G)
        .set(action === "accept" ? { status: "accepted", respondedAt: new Date() } : { status: "rejected", respondedAt: new Date(), rejectReason: reason || null })
        .where(and(eq(G.loanId, loanId), eq(G.guarantorUserId, user.id), eq(G.status, "pending")))
        .returning({ id: G.id })
    : [];
  if (!loan || !done.length) {
    await setFlash("danger", "This guarantee request is no longer open.");
    redirect("/my-loans");
  }
  const me = `${user.firstName} ${user.lastName}`;
  if (action === "accept") {
    const accepted = await db.select({ id: G.id }).from(G).where(and(eq(G.loanId, loanId), eq(G.status, "accepted")));
    if (accepted.length >= 2) {
      const moved = await db.update(L).set({ status: "pending_admin" }).where(and(eq(L.id, loanId), eq(L.status, "pending_guarantors"))).returning({ id: L.id });
      if (moved.length) {
        await pushNotification(loan.userId, "Loan Application Update", "Both guarantors have accepted. Your loan application is now under admin review.", "/my-loans", "success");
        const [b] = await db.select({ f: schema.users.firstName, l: schema.users.lastName }).from(schema.users).where(eq(schema.users.id, loan.userId));
        const admins = await db.select({ id: schema.users.id }).from(schema.users).where(eq(schema.users.role, "admin"));
        for (const a of admins) await pushNotification(a.id, "New Loan Awaiting Review", `${b?.f} ${b?.l} has a new loan application ready for admin review (both guarantors accepted).`, "/admin/loans", "info");
      }
    } else {
      await pushNotification(loan.userId, "Guarantor Accepted", `${me} has accepted to be your loan guarantor. Waiting for the other guarantor.`, "/my-loans", "info");
    }
    await auditLog("loan_guarantee_accept", `Accepted guarantor for loan #${loanId}`, user.id);
    await setFlash("success", "You have accepted to be a guarantor for this loan.");
  } else {
    await db.update(L).set({ status: "rejected", adminNotes: `Rejected by guarantor: ${reason || "No reason given"}` }).where(eq(L.id, loanId));
    await pushNotification(loan.userId, "Loan Application Declined", `${me} declined to be your loan guarantor${reason ? `: ${reason}` : "."} Your loan application has been rejected. You may re-apply with different guarantors.`, "/my-loans", "danger");
    await auditLog("loan_guarantee_reject", `Rejected guarantor for loan #${loanId}`, user.id);
    await setFlash("warning", "You have declined the guarantee request. The applicant has been notified.");
  }
  redirect("/my-loans");
}

// ── Repayments (pages/my_loans.php) ──────────────────────────────
async function ownActiveLoan(userId: number, loanId: number) {
  const db = await getDb();
  const [loan] = await db.select().from(schema.loans).where(and(eq(schema.loans.id, loanId), eq(schema.loans.userId, userId), eq(schema.loans.status, "active"))).limit(1);
  return loan ?? null;
}

export async function startLoanRepayment(_s: LoanState, fd: FormData): Promise<LoanState> {
  const user = await requireUser();
  const loan = await ownActiveLoan(user.id, num(fd, "loan_id"));
  const principal = money(fd, "principal_amount");
  if (!loan || principal < 1) return { errors: ["Invalid repayment request."] };
  const balance = Number(loan.amount) - Number(loan.totalRepaid);
  if (principal > balance + 0.001) return { errors: [`Amount is more than your balance of ${naira(balance)}.`] };
  if (!user.email) return { errors: ["Add an email address to your profile to pay online."] };
  if (!(await paystackEnabled())) return { errors: ["Online payment is not currently available. Please use bank transfer."] };
  const reference = `LRP-${randomBytes(8).toString("hex").toUpperCase()}-${Math.floor(Date.now() / 1000)}`;
  const total = principal + LOAN_FEE;
  const db = await getDb();
  await db.insert(schema.loanRepayments).values({ loanId: loan.id, principalAmount: String(principal), transactionFee: String(LOAN_FEE), totalPaid: String(total), paymentDate: todayLagos(), method: "paystack", reference, status: "pending" });
  const init = await paystackInitialize(user.email, total, reference, `${appUrl()}/my-loans/verify?reference=${encodeURIComponent(reference)}`);
  if (!init.ok) {
    await db.delete(schema.loanRepayments).where(eq(schema.loanRepayments.reference, reference));
    return { errors: [`Could not connect to Paystack: ${init.error}`] };
  }
  redirect(init.authorizationUrl);
}

export async function submitOfflineRepayment(_s: LoanState, fd: FormData): Promise<LoanState> {
  const user = await requireUser();
  const loan = await ownActiveLoan(user.id, num(fd, "loan_id"));
  const principal = money(fd, "principal_amount");
  if (!loan) return { errors: ["Invalid or inactive loan."] };
  if (principal < 1) return { errors: ["Amount must be at least ₦1."] };
  const balance = Number(loan.amount) - Number(loan.totalRepaid);
  if (principal > balance + 0.001) return { errors: [`Amount is more than your balance of ${naira(balance)}.`] };
  const up = await saveUpload("loan_receipts", fd.get("receipt") as File | null, { allowed: RECEIPT_TYPES, maxBytes: MAX_UPLOAD_BYTES, private: true, label: "JPG, PNG, GIF, PDF" });
  if (!up.ok) return { errors: [up.error === "No file selected." ? "Please attach a receipt." : up.error] };
  const db = await getDb();
  await db.insert(schema.loanRepayments).values({
    loanId: loan.id,
    principalAmount: String(principal),
    transactionFee: String(LOAN_FEE),
    totalPaid: String(principal + LOAN_FEE),
    paymentDate: todayLagos(),
    notes: str(fd, "notes").slice(0, 1000) || null,
    method: "offline",
    reference: `LRO-${randomBytes(8).toString("hex").toUpperCase()}-${Math.floor(Date.now() / 1000)}`,
    receiptFile: up.value,
    status: "pending",
  });
  await auditLog("loan_repayment_offline_submitted", `Submitted offline repayment of ${naira(principal)} for loan #${loan.id}`, user.id);
  await setFlash("success", "Receipt submitted. Your repayment will be confirmed by admin after verification.");
  redirect("/my-loans");
}
