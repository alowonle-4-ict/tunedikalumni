import "server-only";
import { createHmac, randomBytes, timingSafeEqual } from "node:crypto";
import { getSecret, getSetting } from "./settings";

// PAYSTACK_API_BASE lets local tests point at a fake Paystack server (see scripts/mock-paystack.mjs).
const API = process.env.PAYSTACK_API_BASE || "https://api.paystack.co";

/** Same shape as PHP generateReference(): TUN-<16 hex>-<unix time> */
export function generateReference(): string {
  return `TUN-${randomBytes(8).toString("hex").toUpperCase()}-${Math.floor(Date.now() / 1000)}`;
}

export async function paystackEnabled(): Promise<boolean> {
  const pub = await getSecret("paystack_public_key");
  const secret = await getSecret("paystack_secret_key");
  return pub !== "" && secret !== "" && (await getSetting("enable_paystack_payment", "1")) === "1";
}

type InitResult = { ok: true; authorizationUrl: string; reference: string } | { ok: false; error: string };

export async function paystackInitialize(email: string, amountNaira: number, reference: string, callbackUrl: string): Promise<InitResult> {
  const key = await getSecret("paystack_secret_key");
  if (!key) return { ok: false, error: "Paystack secret key is not configured." };
  try {
    const res = await fetch(`${API}/transaction/initialize`, {
      method: "POST",
      headers: { Authorization: `Bearer ${key}`, "Content-Type": "application/json", "Cache-Control": "no-cache" },
      body: JSON.stringify({ email, amount: Math.round(amountNaira * 100), reference, callback_url: callbackUrl, currency: "NGN" }),
      cache: "no-store",
    });
    const body = (await res.json()) as { status?: boolean; message?: string; data?: { authorization_url: string; reference: string } };
    if (!res.ok || !body.status || !body.data) return { ok: false, error: body.message ?? "Paystack initialization failed." };
    return { ok: true, authorizationUrl: body.data.authorization_url, reference: body.data.reference };
  } catch (e) {
    return { ok: false, error: `Network error: ${e instanceof Error ? e.message : String(e)}` };
  }
}

type VerifyResult =
  | { ok: true; amount: number; email: string; reference: string }
  | { ok: false; error: string };

export async function paystackVerify(reference: string): Promise<VerifyResult> {
  const key = await getSecret("paystack_secret_key");
  if (!key) return { ok: false, error: "Paystack secret key is not configured." };
  try {
    const res = await fetch(`${API}/transaction/verify/${encodeURIComponent(reference)}`, {
      headers: { Authorization: `Bearer ${key}`, "Cache-Control": "no-cache" },
      cache: "no-store",
    });
    const body = (await res.json()) as {
      status?: boolean;
      message?: string;
      data?: { status: string; amount: number; reference: string; customer?: { email?: string } };
    };
    if (!res.ok || !body.status || !body.data) return { ok: false, error: body.message ?? "Verification failed." };
    if (body.data.status !== "success") return { ok: false, error: `Transaction status: ${body.data.status}` };
    return { ok: true, amount: body.data.amount / 100, email: body.data.customer?.email ?? "", reference: body.data.reference };
  } catch (e) {
    return { ok: false, error: `Network error: ${e instanceof Error ? e.message : String(e)}` };
  }
}

/** Paystack signs webhook bodies with HMAC-SHA512 of the secret key. */
export async function verifyWebhookSignature(rawBody: string, signature: string | null): Promise<boolean> {
  const key = await getSecret("paystack_secret_key");
  if (!key || !signature) return false;
  const expected = createHmac("sha512", key).update(rawBody).digest("hex");
  const a = Buffer.from(expected);
  const b = Buffer.from(signature);
  return a.length === b.length && timingSafeEqual(a, b);
}
