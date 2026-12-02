import "server-only";
import { headers } from "next/headers";
import { and, count, eq, gte, lt, sql } from "drizzle-orm";
import { getDb, schema } from "@/db";

/** Client IP as Vercel reports it. */
export async function clientIp(): Promise<string> {
  const h = await headers();
  return (h.get("x-forwarded-for")?.split(",")[0] || h.get("x-real-ip") || "unknown").trim();
}

// ── Rate limiting: ≥5 attempts in 15 minutes = blocked (same rule as PHP) ──
export async function recordAttempt(identifier: string): Promise<void> {
  const db = await getDb();
  await db.insert(schema.loginAttempts).values({ identifier });
}

export async function isRateLimited(identifier: string, max = 5, minutes = 15): Promise<boolean> {
  const db = await getDb();
  const since = new Date(Date.now() - minutes * 60_000);
  const [row] = await db
    .select({ n: count() })
    .from(schema.loginAttempts)
    .where(and(eq(schema.loginAttempts.identifier, identifier), gte(schema.loginAttempts.attemptedAt, since)));
  return (row?.n ?? 0) >= max;
}

export async function clearOldAttempts(olderThanMinutes = 60): Promise<void> {
  const db = await getDb();
  await db
    .delete(schema.loginAttempts)
    .where(lt(schema.loginAttempts.attemptedAt, new Date(Date.now() - olderThanMinutes * 60_000)));
}

// ── Audit log ──
export async function auditLog(action: string, description = "", userId: number | null = null): Promise<void> {
  const db = await getDb();
  const ip = await clientIp();
  await db.insert(schema.auditLog).values({
    userId,
    action,
    description,
    ipAddress: ip === "unknown" ? null : ip.slice(0, 45),
  });
}

// ── Membership expiry (run on login, as in PHP) ──
export async function checkAndExpireMembership(userId: number): Promise<void> {
  const db = await getDb();
  await db
    .update(schema.memberships)
    .set({ status: "expired" })
    .where(
      and(
        eq(schema.memberships.userId, userId),
        eq(schema.memberships.status, "active"),
        lt(schema.memberships.membershipExpiryDate, sql`CURRENT_DATE`),
      ),
    );
}
