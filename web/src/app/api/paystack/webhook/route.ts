import { verifyWebhookSignature } from "@/lib/paystack";
import { confirmPaystackPayment } from "@/lib/payments";
import { confirmDonation } from "@/lib/donations";
import { confirmOnlineRepayment } from "@/lib/loans";

/**
 * Paystack webhook (new): activates the membership even if the member closes the
 * browser before returning to the site. Set this URL in the Paystack dashboard:
 *   https://<your-domain>/api/paystack/webhook
 * Handles membership payments (TUN-…), donations (DON-…) and loan repayments (LRP-…, plus
 * older loan repayments that the PHP site also gave TUN- references).
 */
export async function POST(req: Request) {
  const raw = await req.text();
  if (!(await verifyWebhookSignature(raw, req.headers.get("x-paystack-signature")))) {
    return new Response("Invalid signature", { status: 401 });
  }
  const event = JSON.parse(raw) as { event?: string; data?: { reference?: string } };
  if (event.event === "charge.success" && event.data?.reference?.startsWith("TUN-")) {
    let r: { status: string } = await confirmPaystackPayment(event.data.reference);
    if (r.status === "not_found") r = await confirmOnlineRepayment(event.data.reference);
    console.log(`[paystack webhook] ${event.data.reference}: ${r.status}`);
  }
  if (event.event === "charge.success" && event.data?.reference?.startsWith("LRP-")) {
    const r = await confirmOnlineRepayment(event.data.reference);
    console.log(`[paystack webhook] ${event.data.reference}: ${r.status}`);
  }
  if (event.event === "charge.success" && event.data?.reference?.startsWith("DON-")) {
    const r = await confirmDonation(event.data.reference, true);
    console.log(`[paystack webhook] ${event.data.reference}: ${r.status}`);
  }
  return new Response("ok");
}
