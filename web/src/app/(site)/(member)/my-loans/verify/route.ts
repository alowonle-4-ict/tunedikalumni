import { NextResponse } from "next/server";
import { getCurrentUser } from "@/lib/auth";
import { setFlash } from "@/lib/flash";
import { naira } from "@/lib/format";
import { confirmOnlineRepayment } from "@/lib/loans";

/** Paystack returns members here after a loan repayment (pages/loan_repay_verify.php). */
export async function GET(req: Request) {
  const to = (p: string) => NextResponse.redirect(new URL(p, req.url));
  const user = await getCurrentUser();
  if (!user) return to("/login?next=required");
  const url = new URL(req.url);
  const reference = (url.searchParams.get("reference") || url.searchParams.get("trxref") || "").trim();
  if (!reference) {
    await setFlash("danger", "Invalid payment reference.");
    return to("/my-loans");
  }
  const r = await confirmOnlineRepayment(reference, user.id);
  if (r.status === "confirmed") await setFlash("success", `Payment of ${naira(r.amount)} confirmed (including ₦150 fee). Thank you!`);
  else if (r.status === "already") await setFlash("info", "This repayment was already confirmed.");
  else if (r.status === "not_found") await setFlash("danger", "Repayment record not found or already processed.");
  else await setFlash("danger", `Payment verification failed: ${r.error}. Please contact admin if you were charged.`);
  return to("/my-loans");
}
