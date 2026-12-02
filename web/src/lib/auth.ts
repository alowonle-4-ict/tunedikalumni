import "server-only";
import { cache } from "react";
import { redirect } from "next/navigation";
import bcrypt from "bcryptjs";
import { and, eq } from "drizzle-orm";
import { getDb, schema } from "@/db";
import type { Role, User } from "@/db/schema";
import { clearPending2fa, createSession, readSession, setPending2fa, setResendVerify } from "./session";
import { auditLog, checkAndExpireMembership, clientIp, isRateLimited, recordAttempt } from "./security";
import { getSetting } from "./settings";
import { setFlash } from "./flash";

export const ROLE_LABELS: Record<Role, string> = {
  admin: "Administrator",
  financial_secretary: "Financial Secretary",
  nec_member: "NEC Member",
  member: "Member",
};

/** Where each role lands after logging in (same as the PHP site). */
export function homeFor(role: string): string {
  if (role === "admin") return "/admin";
  if (role === "financial_secretary") return "/financial";
  return "/dashboard";
}

/** PHP's password_hash() writes $2y$ bcrypt hashes; bcryptjs reads them as $2b$ (identical algorithm). */
export async function verifyPassword(password: string, hash: string): Promise<boolean> {
  if (!hash) return false;
  return bcrypt.compare(password, hash.replace(/^\$2y\$/, "$2b$"));
}

export async function hashPassword(password: string): Promise<string> {
  return bcrypt.hash(password, 12);
}

export async function getUserById(id: number): Promise<User | null> {
  const db = await getDb();
  const [u] = await db.select().from(schema.users).where(eq(schema.users.id, id)).limit(1);
  return u ?? null;
}

/**
 * The logged-in user for this request, or null. Mirrors PHP requireLogin():
 * a session older than the user's last password change is no longer valid,
 * and inactive/suspended accounts are treated as logged out.
 */
export const getCurrentUser = cache(async (): Promise<User | null> => {
  const s = await readSession();
  if (!s) return null;
  const user = await getUserById(s.uid);
  if (!user || !user.isActive) return null;
  if (user.passwordChangedAt && Math.floor(user.passwordChangedAt.getTime() / 1000) > s.loggedInAt) return null;
  return user;
});

export async function requireUser(opts: { allowSetup?: boolean } = {}): Promise<User> {
  const user = await getCurrentUser();
  if (!user) redirect("/login?next=required");
  if (user.mustChangePassword && !opts.allowSetup) redirect("/first-login-setup");
  return user;
}

export async function requireRole(...roles: Role[]): Promise<User> {
  const user = await requireUser();
  if (!roles.includes(user.role)) redirect("/dashboard?denied=1");
  return user;
}

export type LoginResult =
  | { ok: true; redirectTo: string }
  | { ok: false; error: string; emailNotVerified?: boolean };

/** Port of PHP attemptLogin(): email, or phone for bulk-imported accounts still pending setup. */
export async function attemptLogin(loginRaw: string, password: string): Promise<LoginResult> {
  const login = loginRaw.trim();
  const ip = await clientIp();
  if ((await isRateLimited(login)) || (await isRateLimited(ip))) {
    return { ok: false, error: "Too many login attempts. Please wait 15 minutes before trying again." };
  }

  const db = await getDb();
  let [user] = await db.select().from(schema.users).where(eq(schema.users.email, login)).limit(1);
  if (!user) {
    [user] = await db
      .select()
      .from(schema.users)
      .where(and(eq(schema.users.phone, login), eq(schema.users.mustChangePassword, true)))
      .limit(1);
  }

  if (!user || !(await verifyPassword(password, user.password))) {
    await recordAttempt(login);
    await recordAttempt(ip);
    return { ok: false, error: "Invalid email/phone or password." };
  }

  if (!user.isActive) {
    return {
      ok: false,
      error: user.suspensionReason
        ? "Your account has been suspended. Please contact the administrator."
        : "Your account is inactive. Please contact the administrator.",
    };
  }

  if ((await getSetting("require_email_verification", "0")) === "1" && !user.emailVerified) {
    await setResendVerify(user.id);
    return { ok: false, error: "email_not_verified", emailNotVerified: true };
  }

  if (user.twoFaEnabled) {
    await setPending2fa(user.id);
    return { ok: true, redirectTo: "/verify-2fa" };
  }

  return { ok: true, redirectTo: await completeLogin(user, "login", "User logged in") };
}

/** Creates the session and returns where to send the user. */
export async function completeLogin(user: User, action: string, message: string): Promise<string> {
  await clearPending2fa();
  await createSession({ uid: user.id, role: user.role, name: user.firstName });
  await auditLog(action, message, user.id);
  if (user.mustChangePassword) return "/first-login-setup";
  await checkAndExpireMembership(user.id);
  // Phase 5: daily expiry reminders move to Vercel Cron instead of running on admin login.
  return homeFor(user.role);
}

/** For users flagged for 2FA who never set up an authenticator app (email 2FA was retired on the PHP site). */
export async function finishLegacy2fa(user: User): Promise<string> {
  const db = await getDb();
  await db.update(schema.users).set({ twoFaEnabled: false }).where(eq(schema.users.id, user.id));
  await setFlash(
    "info",
    "Email-based 2FA has been retired. You have been logged in — set up an authenticator app from your dashboard to re-enable 2FA.",
  );
  return completeLogin(user, "login", "2FA auto-disabled (email 2FA retired)");
}
