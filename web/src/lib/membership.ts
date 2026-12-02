import "server-only";
import { and, count, desc, eq, ne } from "drizzle-orm";
import { getDb, schema } from "@/db";
import type { User } from "@/db/schema";
import { getSetting, updateSetting } from "./settings";
import { generateMembershipId } from "./location";
import { todayLagos } from "./format";

export const DUES_PERIODS = ["monthly", "quarterly", "biannual", "annually"] as const;
export type DuesPeriod = (typeof DUES_PERIODS)[number];

export const DUES_LABELS: Record<DuesPeriod, string> = {
  monthly: "Monthly",
  quarterly: "Quarterly",
  biannual: "Biannual",
  annually: "Annually",
};

export function duesPeriodMonths(p: string): number {
  return { monthly: 1, quarterly: 3, biannual: 6, annually: 12 }[p] ?? 12;
}

export function asDuesPeriod(p: unknown): DuesPeriod {
  return DUES_PERIODS.includes(p as DuesPeriod) ? (p as DuesPeriod) : "annually";
}

/** Same defaults the PHP ensureDuesSchema() wrote on first use. */
export async function feeSettings() {
  let registrationFee = await getSetting("registration_fee");
  if (registrationFee === "") {
    registrationFee = await getSetting("membership_fee", "5000");
    await updateSetting("registration_fee", registrationFee);
  }
  let monthly = await getSetting("dues_monthly");
  if (monthly === "") {
    monthly = "1000";
    await updateSetting("dues_monthly", monthly);
  }
  const m = Number(monthly);
  const periodAmounts = Object.fromEntries(DUES_PERIODS.map((p) => [p, m * duesPeriodMonths(p)])) as Record<DuesPeriod, number>;
  return { registrationFee: Number(registrationFee), periodAmounts };
}

export async function getMembership(userId: number) {
  const db = await getDb();
  const [m] = await db.select().from(schema.memberships).where(eq(schema.memberships.userId, userId)).limit(1);
  return m ?? null;
}

export async function getLatestPayment(userId: number) {
  const db = await getDb();
  const [p] = await db
    .select()
    .from(schema.payments)
    .where(eq(schema.payments.userId, userId))
    .orderBy(desc(schema.payments.createdAt))
    .limit(1);
  return p ?? null;
}

export async function hasPaidRegistration(userId: number): Promise<boolean> {
  const db = await getDb();
  const [r] = await db
    .select({ n: count() })
    .from(schema.payments)
    .where(
      and(
        eq(schema.payments.userId, userId),
        eq(schema.payments.paymentType, "registration"),
        eq(schema.payments.status, "success"),
      ),
    );
  return (r?.n ?? 0) > 0;
}

function addMonths(ymd: string, months: number): string {
  const [y, m, d] = ymd.split("-").map(Number);
  const dt = new Date(Date.UTC(y, m - 1 + months, d));
  // PHP strtotime("+N months") overflows into the next month for short months (Jan 31 + 1 month = Mar 3); match it.
  return dt.toISOString().slice(0, 10);
}

/**
 * Port of PHP activateMembership(): starts (or restarts) the membership today
 * for the paid period, creating the membership ID on first activation.
 */
export async function activateMembership(user: Pick<User, "id" | "state" | "country">, period: string) {
  const db = await getDb();
  const start = todayLagos();
  const expiry = addMonths(start, duesPeriodMonths(period));
  const existing = await getMembership(user.id);
  if (existing) {
    await db
      .update(schema.memberships)
      .set({ status: "active", membershipStartDate: start, membershipExpiryDate: expiry })
      .where(eq(schema.memberships.userId, user.id));
  } else {
    const ids = await generateMembershipId(user.state ?? "", user.country);
    await db.insert(schema.memberships).values({
      userId: user.id,
      membershipId: ids.membershipId,
      locationCode: ids.locationCode,
      serialNumber: ids.serialNumber,
      status: "active",
      membershipStartDate: start,
      membershipExpiryDate: expiry,
    });
  }
  return getMembership(user.id);
}

/** Registration fee = first month; dues = the period paid for. */
export async function finalizePaymentSuccess(payment: typeof schema.payments.$inferSelect) {
  const db = await getDb();
  const [user] = await db.select().from(schema.users).where(eq(schema.users.id, payment.userId)).limit(1);
  if (!user) return null;
  const period = payment.paymentType === "registration" ? "monthly" : (payment.duesPeriod ?? "annually");
  return activateMembership(user, period);
}

/**
 * Marks a pending payment successful exactly once. Returns the payment row when
 * this call made the change, or null if another request (callback vs webhook) already did.
 */
export async function markPaymentSuccess(paymentId: number, changes: Partial<typeof schema.payments.$inferInsert>) {
  const db = await getDb();
  const [row] = await db
    .update(schema.payments)
    .set({ ...changes, status: "success" })
    .where(and(eq(schema.payments.id, paymentId), ne(schema.payments.status, "success")))
    .returning();
  return row ?? null;
}

export function profileCompleteness(u: User): { pct: number; missing: string[] } {
  const fields: [keyof User, string][] = [
    ["firstName", "First name"],
    ["lastName", "Last name"],
    ["email", "Email address"],
    ["phone", "Phone number"],
    ["state", "State / Location"],
    ["department", "Department / Faculty"],
    ["graduationYear", "Graduation year"],
    ["profilePicture", "Profile photo"],
    ["matricNumber", "Matriculation number"],
  ];
  const missing = fields.filter(([k]) => !u[k]).map(([, label]) => label);
  return { pct: Math.round(((fields.length - missing.length) / fields.length) * 100), missing };
}

export async function pushNotification(userId: number, title: string, message = "", link = "", type = "info") {
  const db = await getDb();
  await db.insert(schema.notifications).values({ userId, title, message, link: link || null, type });
}
