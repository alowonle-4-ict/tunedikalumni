import { timingSafeEqual } from "node:crypto";
import { runDailyJobs } from "@/lib/reminders";
import { getSecret } from "@/lib/settings";

export const maxDuration = 300;

const same = (a: string, b: string) => a.length === b.length && timingSafeEqual(Buffer.from(a), Buffer.from(b));

/**
 * Daily jobs, called by Vercel Cron (vercel.json) — replaces the cPanel cron that hit
 * cron/expiry_reminders.php. Vercel sends "Authorization: Bearer <CRON_SECRET>" when the
 * CRON_SECRET environment variable is set; the old ?key=<cron key> link also works.
 */
export async function GET(req: Request) {
  const secret = await getSecret("cron_key");
  const auth = req.headers.get("authorization") ?? "";
  const key = new URL(req.url).searchParams.get("key") ?? "";
  const ok = secret ? same(auth, `Bearer ${secret}`) || same(key, secret) : (req.headers.get("user-agent") ?? "").startsWith("vercel-cron/");
  // Without a secret only Vercel's scheduler is let through. The job is harmless to repeat
  // (it runs at most once a day), but set CRON_SECRET in Vercel to lock it down fully.
  if (!ok) return new Response("Forbidden", { status: 403 });
  const r = await runDailyJobs();
  return Response.json(r);
}
