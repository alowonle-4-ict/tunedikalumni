"use server";

import { randomBytes } from "node:crypto";
import { redirect } from "next/navigation";
import { eq } from "drizzle-orm";
import { getDb, schema } from "@/db";
import { listCampaigns, campaignFigures } from "@/lib/community";
import { paystackEnabled, paystackInitialize } from "@/lib/paystack";
import { appUrl } from "@/lib/settings";
import { clientIp, isRateLimited, recordAttempt } from "@/lib/security";

export type DonateState = { error?: string; values?: Record<string, string> };

/** Starts a Paystack donation (POST branch of pages/donate.php). No login needed. */
export async function startDonation(_s: DonateState, fd: FormData): Promise<DonateState> {
  const get = (k: string) => String(fd.get(k) ?? "").trim();
  const values = { donor_name: get("donor_name"), donor_email: get("donor_email"), message: get("message") };
  const slug = get("slug");
  const [campaign] = await listCampaigns({ slug, statuses: ["active", "closed"] });
  if (!campaign || !campaignFigures(campaign).canDonate) return { error: "This campaign is not accepting donations.", values };
  if (!(await paystackEnabled())) return { error: "Online payment is not currently available.", values };

  const amount = Math.round(Number(get("amount")) * 100) / 100;
  if (!values.donor_name) return { error: "Please enter your name.", values };
  if (!/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(values.donor_email)) return { error: "Please enter a valid email address.", values };
  if (!(amount >= 100)) return { error: "Minimum donation amount is ₦100.", values };
  if (amount > 50_000_000) return { error: "Please contact the association for donations above ₦50,000,000.", values };

  // Each attempt creates a pending row, so limit how fast one visitor can start them.
  const ip = `donate:${await clientIp()}`;
  if (await isRateLimited(ip, 10, 15)) return { error: "Too many attempts. Please wait a few minutes and try again.", values };
  await recordAttempt(ip);

  const reference = `DON-${randomBytes(8).toString("hex").toUpperCase()}-${Math.floor(Date.now() / 1000)}`;
  const db = await getDb();
  const DP = schema.donationPayments;
  await db.insert(DP).values({
    campaignId: campaign.id,
    donorName: values.donor_name.slice(0, 255),
    donorEmail: values.donor_email.slice(0, 255),
    amount: String(amount),
    reference,
    method: "paystack",
    status: "pending",
    message: values.message.slice(0, 2000) || null,
    isAnonymous: fd.get("is_anonymous") === "on",
  });
  const init = await paystackInitialize(values.donor_email, amount, reference, `${appUrl()}/donate/verify?reference=${encodeURIComponent(reference)}`);
  if (!init.ok) {
    await db.delete(DP).where(eq(DP.reference, reference));
    return { error: init.error, values };
  }
  redirect(init.authorizationUrl);
}
