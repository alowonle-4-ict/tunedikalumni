"use server";

import { randomBytes } from "node:crypto";
import { redirect } from "next/navigation";
import { and, eq, ne } from "drizzle-orm";
import { getDb, schema } from "@/db";
import {
  attemptLogin,
  completeLogin,
  getCurrentUser,
  getUserById,
  hashPassword,
  homeFor,
} from "@/lib/auth";
import { verifyTotp } from "@/lib/totp";
import { readPending2fa } from "@/lib/session";
import { auditLog, clientIp, isRateLimited, recordAttempt } from "@/lib/security";
import { getSecret, getSetting } from "@/lib/settings";
import { setFlash } from "@/lib/flash";
import { sendPasswordResetEmail, sendVerificationEmail, sendWelcomeEmail } from "@/lib/mailer";
import { regenerateMembershipIdIfPlaceholder } from "@/lib/location";
import { findResetToken } from "@/lib/tokens";

export type FormState = { errors?: string[]; emailNotVerified?: boolean; success?: string; values?: Record<string, string> };

const str = (fd: FormData, k: string) => String(fd.get(k) ?? "").trim();
const isEmail = (s: string) => /^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(s);
const token = () => randomBytes(32).toString("hex");

// ── Login ────────────────────────────────────────────────────────
export async function loginAction(_: FormState, fd: FormData): Promise<FormState> {
  const login = str(fd, "email");
  const password = String(fd.get("password") ?? "");
  if (!login || !password) return { errors: ["Please enter your email and password."], values: { email: login } };
  const r = await attemptLogin(login, password);
  if (!r.ok) {
    if (r.emailNotVerified) return { emailNotVerified: true, values: { email: login } };
    return { errors: [r.error], values: { email: login } };
  }
  redirect(r.redirectTo);
}

// ── 2FA (authenticator app) ──────────────────────────────────────
export async function verify2faAction(_: FormState, fd: FormData): Promise<FormState> {
  const uid = await readPending2fa();
  if (!uid) redirect("/login");
  const user = await getUserById(uid);
  if (!user || !user.isActive || !user.totpSecret) redirect("/login");
  if (await isRateLimited(`2fa_${uid}`)) return { errors: ["Too many attempts. Please wait 15 minutes and try again."] };
  if (!verifyTotp(user.totpSecret, str(fd, "code"))) {
    await recordAttempt(`2fa_${uid}`);
    return { errors: ["Invalid code. Check your authenticator app and try again."] };
  }
  redirect(await completeLogin(user, "login_2fa", "2FA login completed (authenticator app)"));
}

// ── Forgot / reset password ──────────────────────────────────────
export async function forgotPasswordAction(_: FormState, fd: FormData): Promise<FormState> {
  const email = str(fd, "email");
  if (!isEmail(email)) return { errors: ["Please enter a valid email address."], values: { email } };

  const ip = await clientIp();
  if (!(await isRateLimited(`reset_${ip}`))) {
    await recordAttempt(`reset_${ip}`);
    const db = await getDb();
    const [user] = await db
      .select()
      .from(schema.users)
      .where(and(eq(schema.users.email, email), eq(schema.users.isActive, true), eq(schema.users.isDemo, false)))
      .limit(1);
    if (user) {
      await db.update(schema.passwordResets).set({ used: true }).where(eq(schema.passwordResets.email, email));
      const t = token();
      await db.insert(schema.passwordResets).values({ email, token: t, expiresAt: new Date(Date.now() + 3600_000) });
      await sendPasswordResetEmail(user, t);
    }
  }
  // Same answer whether or not the email exists (prevents account discovery).
  return { success: "If that email is registered, you will receive a password reset link shortly." };
}

export async function resetPasswordAction(_: FormState, fd: FormData): Promise<FormState> {
  const t = str(fd, "token");
  const pw = String(fd.get("password") ?? "");
  const pw2 = String(fd.get("password_confirm") ?? "");
  if (pw.length < 8) return { errors: ["Password must be at least 8 characters."] };
  if (pw !== pw2) return { errors: ["Passwords do not match."] };
  const row = await findResetToken(t);
  if (!row) return { errors: ["Reset failed. The link may have already been used."] };
  const db = await getDb();
  await db
    .update(schema.users)
    .set({ password: await hashPassword(pw), passwordChangedAt: new Date() })
    .where(eq(schema.users.id, row.userId));
  await db.update(schema.passwordResets).set({ used: true }).where(eq(schema.passwordResets.token, t));
  await auditLog("password_reset", "Password reset via email token", row.userId);
  await setFlash("success", "Password updated successfully. Please log in with your new password.");
  redirect("/login");
}

// ── Registration ─────────────────────────────────────────────────
async function verifyRecaptcha(tokenValue: string, ip: string): Promise<string | null> {
  const site = await getSecret("recaptcha_site_key");
  const secret = await getSecret("recaptcha_secret_key");
  if (!site || !secret) return null; // not enabled
  if (!tokenValue) return "Please complete the CAPTCHA.";
  try {
    const res = await fetch("https://www.google.com/recaptcha/api/siteverify", {
      method: "POST",
      body: new URLSearchParams({ secret, response: tokenValue, remoteip: ip }),
    });
    const data = (await res.json()) as { success?: boolean };
    return data.success ? null : "CAPTCHA verification failed. Please try again.";
  } catch {
    return "Could not verify the CAPTCHA. Please try again.";
  }
}

export async function registerAction(_: FormState, fd: FormData): Promise<FormState> {
  const ip = await clientIp();

  // Honeypot: bots fill every field. Pretend success so they learn nothing.
  if (str(fd, "website")) {
    await auditLog("bot_registration_blocked", `Honeypot field filled from IP ${ip}`);
    await setFlash("success", "Registration successful! Please log in to continue.");
    redirect("/login");
  }

  const rawCountry = str(fd, "country") || "Nigeria";
  const v = {
    first_name: str(fd, "first_name"),
    last_name: str(fd, "last_name"),
    email: str(fd, "email"),
    phone: str(fd, "phone"),
    country: rawCountry === "Other" ? str(fd, "country_custom") || "Other" : rawCountry,
    country_select: rawCountry,
    country_custom: str(fd, "country_custom"),
    state: str(fd, "state"),
    department: str(fd, "department"),
    graduation_year: str(fd, "graduation_year"),
  };
  const password = String(fd.get("password") ?? "");
  const password2 = String(fd.get("password_confirm") ?? "");

  const errors: string[] = [];
  if (await isRateLimited(`reg_${ip}`)) errors.push("Too many registration attempts from your connection. Please wait 15 minutes and try again.");
  const captchaError = await verifyRecaptcha(str(fd, "g-recaptcha-response"), ip);
  if (captchaError) errors.push(captchaError);
  if (!v.first_name) errors.push("First name is required.");
  if (!v.last_name) errors.push("Last name is required.");
  if (!isEmail(v.email)) errors.push("Valid email address is required.");
  if (!v.phone) errors.push("Phone number is required.");
  if (password.length < 8) errors.push("Password must be at least 8 characters.");
  if (password !== password2) errors.push("Passwords do not match.");
  if (v.country === "Nigeria" && !v.state) errors.push("Please select your state.");
  if (!fd.get("terms_accepted")) errors.push("You must accept the Terms & Conditions to register.");
  if (errors.length) return { errors, values: v };

  await recordAttempt(`reg_${ip}`);
  const db = await getDb();
  const [existing] = await db.select({ id: schema.users.id }).from(schema.users).where(eq(schema.users.email, v.email)).limit(1);
  if (existing) return { errors: ["An account with that email already exists."], values: v };

  const requireVerification = (await getSetting("require_email_verification", "0")) === "1";
  const [user] = await db
    .insert(schema.users)
    .values({
      firstName: v.first_name,
      lastName: v.last_name,
      email: v.email,
      phone: v.phone,
      password: await hashPassword(password),
      state: v.state,
      country: v.country,
      department: v.department,
      graduationYear: v.graduation_year ? Number(v.graduation_year) : null,
      termsAccepted: true,
      emailVerified: !requireVerification,
    })
    .returning();

  if (requireVerification) {
    const t = token();
    await db
      .insert(schema.emailVerifications)
      .values({ userId: user.id, token: t, expiresAt: new Date(Date.now() + 24 * 3600_000) })
      .onConflictDoUpdate({
        target: schema.emailVerifications.userId,
        set: { token: t, expiresAt: new Date(Date.now() + 24 * 3600_000) },
      });
    await sendVerificationEmail(user, t);
    await setFlash("info", "Registration successful! Please check your email and click the verification link to activate your account.");
  } else {
    await sendWelcomeEmail(user);
    await setFlash("success", "Registration successful! Please log in to continue.");
  }
  redirect("/login");
}

// ── First-login setup (bulk-imported accounts) ───────────────────
export async function firstLoginSetupAction(_: FormState, fd: FormData): Promise<FormState> {
  const user = await getCurrentUser();
  if (!user) redirect("/login");
  if (!user.mustChangePassword) redirect("/dashboard");

  const rawCountry = str(fd, "country") || "Nigeria";
  const v = {
    email: str(fd, "email"),
    country: rawCountry === "Other" ? str(fd, "country_custom") || "Other" : rawCountry,
    country_select: rawCountry,
    country_custom: str(fd, "country_custom"),
    state: str(fd, "state"),
    department: str(fd, "department"),
    graduation_year: str(fd, "graduation_year"),
  };
  const password = String(fd.get("password") ?? "");
  const password2 = String(fd.get("password_confirm") ?? "");

  const errors: string[] = [];
  const db = await getDb();
  if (!isEmail(v.email)) {
    errors.push("A valid email address is required.");
  } else {
    const [taken] = await db
      .select({ id: schema.users.id })
      .from(schema.users)
      .where(and(eq(schema.users.email, v.email), ne(schema.users.id, user.id)))
      .limit(1);
    if (taken) errors.push("That email address is already in use by another account.");
  }
  if (password.length < 8) errors.push("New password must be at least 8 characters.");
  else if (password === "12345678") errors.push("Please choose a new password — you cannot keep the default password.");
  if (password !== password2) errors.push("Passwords do not match.");
  if (errors.length) return { errors, values: v };

  await db
    .update(schema.users)
    .set({
      email: v.email,
      password: await hashPassword(password),
      passwordChangedAt: new Date(),
      mustChangePassword: false,
      state: v.state || null,
      country: v.country,
      department: v.department || null,
      graduationYear: v.graduation_year ? Number(v.graduation_year) : null,
    })
    .where(eq(schema.users.id, user.id));
  await regenerateMembershipIdIfPlaceholder(user.id, v.state, v.country);

  // Password changed, so issue a fresh session (old ones stop working).
  const fresh = await getUserById(user.id);
  await completeLogin(fresh!, "first_login_setup", "Completed first-login account setup");
  await setFlash("success", "Your account is set up. Welcome!");
  redirect(homeFor(user.role));
}
