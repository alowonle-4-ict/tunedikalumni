import { randomBytes } from "node:crypto";
import { NextResponse } from "next/server";
import { eq } from "drizzle-orm";
import { getDb, schema } from "@/db";
import { getUserById } from "@/lib/auth";
import { clearResendVerify, readResendVerify, setResendVerify } from "@/lib/session";
import { setFlash } from "@/lib/flash";
import { sendVerificationEmail, sendWelcomeEmail } from "@/lib/mailer";

/** /verify-email?token=…  confirms an address;  /verify-email?resend=1  sends a new link. */
export async function GET(req: Request) {
  const url = new URL(req.url);
  const toLogin = () => NextResponse.redirect(new URL("/login", req.url));
  const db = await getDb();

  if (url.searchParams.has("resend")) {
    const uid = await readResendVerify();
    if (!uid) {
      await setFlash("danger", "Session expired. Please try logging in again.");
      return toLogin();
    }
    const user = await getUserById(uid);
    if (!user || user.emailVerified) {
      await setFlash("info", "Your email is already verified. Please log in.");
      return toLogin();
    }
    const token = randomBytes(32).toString("hex");
    const expiresAt = new Date(Date.now() + 24 * 3600_000);
    await db
      .insert(schema.emailVerifications)
      .values({ userId: uid, token, expiresAt })
      .onConflictDoUpdate({ target: schema.emailVerifications.userId, set: { token, expiresAt } });
    await sendVerificationEmail(user, token);
    await setFlash("success", "Verification email resent. Please check your inbox.");
    return toLogin();
  }

  const token = (url.searchParams.get("token") ?? "").trim();
  if (!token) {
    await setFlash("danger", "Invalid verification link.");
    return toLogin();
  }

  const [row] = await db
    .select()
    .from(schema.emailVerifications)
    .where(eq(schema.emailVerifications.token, token))
    .limit(1);
  if (!row) {
    await setFlash("danger", "This verification link is invalid or has already been used.");
    return toLogin();
  }

  if (row.expiresAt.getTime() < Date.now()) {
    await db.delete(schema.emailVerifications).where(eq(schema.emailVerifications.token, token));
    await setResendVerify(row.userId);
    await setFlash("warning", "This verification link has expired. Use “Resend verification email” on the login page.");
    return NextResponse.redirect(new URL("/login?verify=expired", req.url));
  }

  await db.update(schema.users).set({ emailVerified: true }).where(eq(schema.users.id, row.userId));
  await db.delete(schema.emailVerifications).where(eq(schema.emailVerifications.token, token));
  await clearResendVerify();
  const user = await getUserById(row.userId);
  if (user) await sendWelcomeEmail(user);
  await setFlash("success", "Your email has been verified! You can now log in.");
  return toLogin();
}
