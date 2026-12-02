import "server-only";
import { eq, sql } from "drizzle-orm";
import { getDb, schema } from "@/db";
import { auditLog } from "./security";
import { worldCountriesAndStates } from "./countries";

const lettersOnly3 = (s: string) => s.replace(/[^a-zA-Z]/g, "").slice(0, 3).toUpperCase();

/** 3-letter location code used in membership IDs (same lookup rules as PHP getLocationCode). */
export function getLocationCode(state: string, country: string): string {
  const all = worldCountriesAndStates;
  const c = country.trim().toLowerCase();
  const s = state.trim().toLowerCase();
  for (const [cName, states] of Object.entries(all)) {
    if (cName.toLowerCase() !== c) continue;
    for (const [sName, code] of Object.entries(states)) {
      if (sName.toLowerCase() === s) return code;
    }
    return lettersOnly3(state) || "OTH";
  }
  return lettersOnly3(country) || "OTH";
}

/**
 * Next serial for a location. A single atomic upsert means two sign-ups can
 * never get the same number (replaces PHP's SELECT ... FOR UPDATE).
 * Format: 08/TUN/XXX/0001
 */
export async function generateMembershipId(state: string, country: string) {
  const db = await getDb();
  const code = getLocationCode(state, country);
  const [row] = await db
    .insert(schema.membershipSerials)
    .values({ locationCode: code, lastSerial: 1 })
    .onConflictDoUpdate({
      target: schema.membershipSerials.locationCode,
      set: { lastSerial: sql`${schema.membershipSerials.lastSerial} + 1` },
    })
    .returning({ serial: schema.membershipSerials.lastSerial });
  return {
    membershipId: `08/TUN/${code}/${String(row.serial).padStart(4, "0")}`,
    locationCode: code,
    serialNumber: row.serial,
  };
}

/** Replace a placeholder 'OTH' membership ID once the member has given a real location. */
export async function regenerateMembershipIdIfPlaceholder(userId: number, state: string, country: string) {
  const db = await getDb();
  const [m] = await db
    .select({ id: schema.memberships.id, locationCode: schema.memberships.locationCode })
    .from(schema.memberships)
    .where(eq(schema.memberships.userId, userId));
  if (!m || m.locationCode !== "OTH") return;
  if (getLocationCode(state, country) === "OTH") return;
  const ids = await generateMembershipId(state, country);
  await db
    .update(schema.memberships)
    .set({ membershipId: ids.membershipId, locationCode: ids.locationCode, serialNumber: ids.serialNumber })
    .where(eq(schema.memberships.userId, userId));
  await auditLog("membership_id_regenerated", `Membership ID updated to ${ids.membershipId} after profile completion`, userId);
}
