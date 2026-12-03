import "server-only";
import { and, eq, lt, sql } from "drizzle-orm";
import { getDb, schema } from "@/db";
import { todayLagos } from "./format";
import { checkMissedRepayments } from "./loans";
import { createTransport, sendExpiryWarningEmail } from "./mailer";
import { auditLog } from "./security";
import { getSetting, updateSetting } from "./settings";

/**
 * Daily job (cron/expiry_reminders.php → sendExpiryReminders): expires lapsed memberships,
 * emails members whose membership ends in 7 or 30 days, and checks loans for missed months.
 * Runs at most once per Lagos day.
 */
export async function runDailyJobs(): Promise<{ skipped: boolean; expired: number; sent: number; loanAlerts: number }> {
  const today = todayLagos();
  if ((await getSetting("last_expiry_reminder_run", "")) === today) return { skipped: true, expired: 0, sent: 0, loanAlerts: 0 };
  // Mark the day first so an overlapping run does not send twice.
  await updateSetting("last_expiry_reminder_run", today);

  const db = await getDb();
  const M = schema.memberships;
  const expired = await db.update(M).set({ status: "expired" }).where(and(eq(M.status, "active"), lt(M.membershipExpiryDate, today))).returning({ id: M.id });

  let sent = 0;
  const transport = await createTransport(true);
  if (transport) {
    for (const days of [7, 30]) {
      const rows = await db
        .select({ email: schema.users.email, firstName: schema.users.firstName, lastName: schema.users.lastName, expiry: M.membershipExpiryDate })
        .from(schema.users)
        .innerJoin(M, eq(M.userId, schema.users.id))
        .where(and(eq(M.status, "active"), eq(schema.users.isActive, true), sql`${M.membershipExpiryDate} = ${today}::date + ${days}::int`));
      for (const r of rows) if (r.email && r.expiry && (await sendExpiryWarningEmail(r, r.expiry, days, transport))) sent++;
    }
    transport.close();
  } else {
    console.warn("[daily] SMTP not configured; expiry reminder emails skipped");
  }
  const loanAlerts = await checkMissedRepayments();
  if (sent > 0) await auditLog("expiry_reminders", `Sent ${sent} expiry reminder email(s)`);
  return { skipped: false, expired: expired.length, sent, loanAlerts };
}
