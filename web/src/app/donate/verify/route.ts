import { NextResponse } from "next/server";
import { setFlash } from "@/lib/flash";
import { confirmDonation } from "@/lib/donations";

/** Paystack returns donors here after paying (pages/donate_verify.php). No login needed. */
export async function GET(req: Request) {
  const to = (p: string) => NextResponse.redirect(new URL(p, req.url));
  const url = new URL(req.url);
  const reference = (url.searchParams.get("reference") || url.searchParams.get("trxref") || "").trim();
  if (!reference.startsWith("DON-")) return to("/");

  const r = await confirmDonation(reference);
  switch (r.status) {
    case "not_found":
      return to("/");
    case "already":
      await setFlash("info", "This donation was already recorded. Thank you!");
      return to(`/donate?ref=${r.slug}&donated=1`);
    case "success":
      return to(`/donate?ref=${r.slug}&donated=1`);
    default:
      await setFlash("danger", `Payment could not be verified: ${r.error}. Please contact us if money was deducted from your account.`);
      return to(`/donate?ref=${r.slug}`);
  }
}
