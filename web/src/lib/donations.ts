import "server-only";
import { and, eq, ne } from "drizzle-orm";
import { getDb, schema } from "@/db";
import { paystackVerify } from "./paystack";

export type DonationConfirm =
  | { status: "success"; slug: string }
  | { status: "already"; slug: string }
  | { status: "not_found" }
  | { status: "failed"; slug: string; error: string };

/**
 * Confirms a Paystack donation (pages/donate_verify.php). Safe to call twice — from the
 * browser callback and from the webhook — the row only moves to "success" once, and the
 * amount recorded is the amount Paystack actually collected.
 */
export async function confirmDonation(reference: string, fromWebhook = false): Promise<DonationConfirm> {
  const db = await getDb();
  const DP = schema.donationPayments;
  const [row] = await db
    .select({ id: DP.id, status: DP.status, slug: schema.donationCampaigns.slug })
    .from(DP)
    .innerJoin(schema.donationCampaigns, eq(schema.donationCampaigns.id, DP.campaignId))
    .where(eq(DP.reference, reference))
    .limit(1);
  if (!row) return { status: "not_found" };
  if (row.status === "success") return { status: "already", slug: row.slug };

  const v = await paystackVerify(reference);
  if (!v.ok) {
    // A webhook retry or an abandoned checkout should not wipe out a later success.
    if (!fromWebhook) await db.update(DP).set({ status: "failed" }).where(and(eq(DP.id, row.id), eq(DP.status, "pending")));
    return { status: "failed", slug: row.slug, error: v.error };
  }
  const updated = await db
    .update(DP)
    .set({ status: "success", amount: String(v.amount) })
    .where(and(eq(DP.id, row.id), ne(DP.status, "success")))
    .returning({ id: DP.id });
  return updated.length ? { status: "success", slug: row.slug } : { status: "already", slug: row.slug };
}
