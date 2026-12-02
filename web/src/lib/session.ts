import "server-only";
import { cookies } from "next/headers";
import { createHash } from "node:crypto";
import { SignJWT, jwtVerify } from "jose";

/**
 * Signed, httpOnly cookies replace PHP's $_SESSION.
 *  - tunedik_session: a fully logged-in user (uid, role, name, logged-in time)
 *  - tunedik_2fa:     a user who passed the password step and still owes a TOTP code (10 min)
 *  - tunedik_verify:  user id allowed to request a new verification email (1 hour)
 */
const SESSION_COOKIE = "tunedik_session";
const PENDING_2FA_COOKIE = "tunedik_2fa";
const RESEND_VERIFY_COOKIE = "tunedik_verify";
const SESSION_DAYS = 7;

/**
 * Cookie-signing key. Uses SESSION_SECRET when set; otherwise derives one from
 * the (secret, server-only) DATABASE_URL so a fresh Vercel project works without
 * extra setup. Changing either value logs everyone out, which is harmless.
 */
function key(): Uint8Array {
  const secret = process.env.SESSION_SECRET;
  if (secret && secret.length >= 32) return new TextEncoder().encode(secret);
  const db = process.env.DATABASE_URL;
  if (!db) throw new Error("Set SESSION_SECRET (32+ random characters) or DATABASE_URL");
  return new Uint8Array(createHash("sha256").update(`tunedik-session-v1:${db}`).digest());
}

async function sign(payload: Record<string, unknown>, maxAgeSeconds: number): Promise<string> {
  return new SignJWT(payload)
    .setProtectedHeader({ alg: "HS256" })
    .setIssuedAt()
    .setExpirationTime(Math.floor(Date.now() / 1000) + maxAgeSeconds)
    .sign(key());
}

async function verify<T>(token: string | undefined): Promise<T | null> {
  if (!token) return null;
  try {
    const { payload } = await jwtVerify(token, key(), { algorithms: ["HS256"] });
    return payload as T;
  } catch {
    return null;
  }
}

const cookieBase = {
  httpOnly: true,
  sameSite: "lax" as const,
  secure: process.env.NODE_ENV === "production",
  path: "/",
};

export type SessionData = { uid: number; role: string; name: string; loggedInAt: number };

export async function createSession(data: Omit<SessionData, "loggedInAt">): Promise<void> {
  const maxAge = SESSION_DAYS * 24 * 3600;
  const token = await sign({ ...data, loggedInAt: Math.floor(Date.now() / 1000) }, maxAge);
  (await cookies()).set(SESSION_COOKIE, token, { ...cookieBase, maxAge });
}

export async function readSession(): Promise<SessionData | null> {
  return verify<SessionData>((await cookies()).get(SESSION_COOKIE)?.value);
}

export async function destroySession(): Promise<void> {
  const jar = await cookies();
  jar.delete(SESSION_COOKIE);
  jar.delete(PENDING_2FA_COOKIE);
}

export async function setPending2fa(uid: number): Promise<void> {
  const maxAge = 10 * 60;
  (await cookies()).set(PENDING_2FA_COOKIE, await sign({ uid }, maxAge), { ...cookieBase, maxAge });
}

export async function readPending2fa(): Promise<number | null> {
  const p = await verify<{ uid: number }>((await cookies()).get(PENDING_2FA_COOKIE)?.value);
  return p?.uid ?? null;
}

export async function clearPending2fa(): Promise<void> {
  (await cookies()).delete(PENDING_2FA_COOKIE);
}

/** Tamper-proof token carrying a small value through a form (e.g. a pending 2FA secret). */
export async function signValue(purpose: string, value: string, maxAgeSeconds = 1800): Promise<string> {
  return sign({ p: purpose, v: value }, maxAgeSeconds);
}

export async function verifySignedValue(purpose: string, token: string): Promise<string | null> {
  const p = await verify<{ p: string; v: string }>(token);
  return p && p.p === purpose ? p.v : null;
}

export async function setResendVerify(uid: number): Promise<void> {
  const maxAge = 3600;
  (await cookies()).set(RESEND_VERIFY_COOKIE, await sign({ uid }, maxAge), { ...cookieBase, maxAge });
}

export async function readResendVerify(): Promise<number | null> {
  const p = await verify<{ uid: number }>((await cookies()).get(RESEND_VERIFY_COOKIE)?.value);
  return p?.uid ?? null;
}

export async function clearResendVerify(): Promise<void> {
  (await cookies()).delete(RESEND_VERIFY_COOKIE);
}
