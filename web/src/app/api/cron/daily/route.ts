import { timingSafeEqual } from "node:crypto";
import { runDailyJobs } from "@/lib/reminders";
import { getSetting } from "@/lib/settings";

export const maxDuration = 300;

const same = (a: string, b: string) => a.length === b.length && timingSafeEqual(Buffer.from(a), Buffer.from(b));

/**
 * Daily jobs, called by Vercel Cron (vercel.json) — replaces the cPanel cron that hit
 * cron/expiry_reminders.php.
 *  - CRON_SECRET set in Vercel: Vercel sends "Authorization: Bearer <CRON_SECRET>", and only that is accepted.
 *  - not set: Vercel's scheduler (user agent vercel-cron/…) is let through. The job is harmless to
 *    repeat (it runs at most once a day), but setting CRON_SECRET locks it down fully.
 * The old "?key=<cron key from Settings>" link keeps working in both cases.
 */
export async function GET(req: Request) {
  const envSecret = process.env.CRON_SECRET ?? "";
  const settingKey = await getSetting("cron_key", "");
  const auth = req.headers.get("authorization") ?? "";
  const key = new URL(req.url).searchParams.get("key") ?? "";
  const ok =
    (envSecret && same(auth, `Bearer ${envSecret}`)) ||
    (!!key && ((envSecret && same(key, envSecret)) || (settingKey && same(key, settingKey)))) ||
    (!envSecret && (req.headers.get("user-agent") ?? "").startsWith("vercel-cron/"));
  if (!ok) return new Response("Forbidden", { status: 403 });
  return Response.json(await runDailyJobs());
}
