import "server-only";
import { cache } from "react";
import { getDb, schema } from "@/db";
import { sql } from "drizzle-orm";

/** All rows of the `settings` table, loaded once per request (like PHP's settingsCache). */
export const getSettings = cache(async (): Promise<Record<string, string>> => {
  const db = await getDb();
  const rows = await db
    .select({ k: schema.settings.settingKey, v: schema.settings.settingValue })
    .from(schema.settings);
  return Object.fromEntries(rows.map((r) => [r.k, r.v ?? ""]));
});

export async function getSetting(key: string, fallback = ""): Promise<string> {
  const all = await getSettings();
  const v = all[key];
  return v === undefined || v === "" ? fallback : v;
}

export async function updateSetting(key: string, value: string): Promise<void> {
  const db = await getDb();
  await db
    .insert(schema.settings)
    .values({ settingKey: key, settingValue: value })
    .onConflictDoUpdate({
      target: schema.settings.settingKey,
      set: { settingValue: value, updatedAt: sql`now()` },
    });
}

/**
 * Secrets live in Vercel environment variables, never in GitHub. During the
 * migration the old `settings` row is used as a fallback so nothing breaks.
 */
const SECRET_ENV: Record<string, string> = {
  smtp_host: "SMTP_HOST",
  smtp_port: "SMTP_PORT",
  smtp_username: "SMTP_USERNAME",
  smtp_password: "SMTP_PASSWORD",
  smtp_encryption: "SMTP_ENCRYPTION",
  smtp_from_email: "SMTP_FROM_EMAIL",
  smtp_from_name: "SMTP_FROM_NAME",
  paystack_public_key: "PAYSTACK_PUBLIC_KEY",
  paystack_secret_key: "PAYSTACK_SECRET_KEY",
  recaptcha_site_key: "RECAPTCHA_SITE_KEY",
  recaptcha_secret_key: "RECAPTCHA_SECRET_KEY",
  cron_key: "CRON_SECRET",
};

export async function getSecret(key: string, fallback = ""): Promise<string> {
  const envName = SECRET_ENV[key];
  const fromEnv = envName ? process.env[envName] : undefined;
  if (fromEnv) return fromEnv;
  return getSetting(key, fallback);
}

/** Public site URL for email links: APP_URL, else Vercel's production domain, else localhost. */
export function appUrl(): string {
  if (process.env.APP_URL) return process.env.APP_URL.replace(/\/$/, "");
  if (process.env.VERCEL_PROJECT_PRODUCTION_URL) return `https://${process.env.VERCEL_PROJECT_PRODUCTION_URL}`;
  return "http://localhost:3000";
}
