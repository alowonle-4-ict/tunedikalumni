import "server-only";
import { and, eq, gt } from "drizzle-orm";
import { getDb, schema } from "@/db";

/** A valid, unused, unexpired password-reset token -> its user, or null. */
export async function findResetToken(t: string) {
  if (!t) return null;
  const db = await getDb();
  const [row] = await db
    .select({ userId: schema.users.id, firstName: schema.users.firstName })
    .from(schema.passwordResets)
    .innerJoin(schema.users, eq(schema.users.email, schema.passwordResets.email))
    .where(
      and(
        eq(schema.passwordResets.token, t),
        eq(schema.passwordResets.used, false),
        gt(schema.passwordResets.expiresAt, new Date()),
      ),
    )
    .limit(1);
  return row ?? null;
}
