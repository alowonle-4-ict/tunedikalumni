import { NextResponse } from "next/server";
import { getCurrentUser } from "@/lib/auth";
import { setFlash } from "@/lib/flash";
import { confirmPaystackPayment } from "@/lib/payments";

/** Paystack sends the member back here after paying (replaces pages/payment_verify.php). */
export async function GET(req: Request) {
  const to = (p: string) => NextResponse.redirect(new URL(p, req.url));
  const user = await getCurrentUser();
  if (!user) return to("/login?next=required");

  const url = new URL(req.url);
  const reference = (url.searchParams.get("reference") || url.searchParams.get("trxref") || "").trim();
  if (!reference) {
    await setFlash("danger", "Invalid payment reference.");
    return to("/payment");
  }

  const r = await confirmPaystackPayment(reference, user.id);
  switch (r.status) {
    case "activated":
      await setFlash("success", `Payment successful! Your membership is now active. Membership ID: ${r.membershipId}`);
      return to("/dashboard");
    case "already":
      await setFlash("info", "This payment was already verified. Your membership is active.");
      return to("/dashboard");
    case "not_found":
      await setFlash("danger", "Payment record not found.");
      return to("/dashboard");
    default:
      await setFlash("danger", `Payment verification failed: ${r.error}`);
      return to("/payment");
  }
}
