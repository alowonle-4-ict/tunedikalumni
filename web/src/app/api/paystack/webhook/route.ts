import { verifyWebhookSignature } from "@/lib/paystack";
import { confirmPaystackPayment } from "@/lib/payments";
import { confirmDonation } from "@/lib/donations";

/**
 * Paystack webhook (new): activates the membership even if the member closes the
 * browser before returning to the site. Set this URL in the Paystack dashboard:
 *   https://<your-domain>/api/paystack/webhook
 * Handles membership payments (TUN-…) and donations (DON-…); loan repayments come in phase 5.
 */
export async function POST(req: Request) {
  const raw = await req.text();
  if (!(await verifyWebhookSignature(raw, req.headers.get("x-paystack-signature")))) {
    return new Response("Invalid signature", { status: 401 });
  }
  const event = JSON.parse(raw) as { event?: string; data?: { reference?: string } };
  if (event.event === "charge.success" && event.data?.reference?.startsWith("TUN-")) {
    const r = await confirmPaystackPayment(event.data.reference);
    console.log(`[paystack webhook] ${event.data.reference}: ${r.status}`);
  }
  if (event.event === "charge.success" && event.data?.reference?.startsWith("DON-")) {
    const r = await confirmDonation(event.data.reference, true);
    console.log(`[paystack webhook] ${event.data.reference}: ${r.status}`);
  }
  return new Response("ok");
}
