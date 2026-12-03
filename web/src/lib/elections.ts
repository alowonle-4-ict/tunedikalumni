import "server-only";
import { and, eq, inArray, sql } from "drizzle-orm";
import { getDb, schema } from "@/db";
import { wallNow } from "./format";
import { rowsOf } from "./staff";

/** Elections helpers (port of includes/election_functions.php). Position dates are Lagos wall-clock times. */

export type ElectionState = "upcoming" | "applications_open" | "under_review" | "candidates_announced" | "voting_open" | "ended";

export const ELECTION_STATE: Record<ElectionState, { label: string; badge: string; icon: string }> = {
  upcoming: { label: "Upcoming", badge: "secondary", icon: "bi-clock" },
  applications_open: { label: "Apply Now", badge: "primary", icon: "bi-pencil-square" },
  under_review: { label: "Under Review", badge: "warning", icon: "bi-hourglass-split" },
  candidates_announced: { label: "Voting Soon", badge: "info", icon: "bi-megaphone-fill" },
  voting_open: { label: "Vote Now", badge: "success", icon: "bi-ballot-fill" },
  ended: { label: "Election Ended", badge: "dark", icon: "bi-flag-fill" },
};

type PositionDates = { applicationStart: Date; applicationEnd: Date; votingStart: Date; votingEnd: Date; candidatesPublished: boolean };

export function electionState(p: PositionDates, now = wallNow()): ElectionState {
  if (now < p.applicationStart) return "upcoming";
  if (now <= p.applicationEnd) return "applications_open";
  if (!p.candidatesPublished) return "under_review";
  if (now < p.votingStart) return "candidates_announced";
  if (now <= p.votingEnd) return "voting_open";
  return "ended";
}

export type PositionRow = typeof schema.electionPositions.$inferSelect & { totalApplicants: number; approvedCandidates: number; totalVotes: number };

export async function listPositions(): Promise<PositionRow[]> {
  const db = await getDb();
  const P = schema.electionPositions;
  const rows = await db
    .select({
      p: P,
      totalApplicants: sql<number>`(select count(*) from election_applications a where a.position_id = "election_positions"."id")::int`,
      approvedCandidates: sql<number>`(select count(*) from election_applications a where a.position_id = "election_positions"."id" and a.status = 'approved')::int`,
      totalVotes: sql<number>`(select count(*) from election_votes v where v.position_id = "election_positions"."id")::int`,
    })
    .from(P)
    .orderBy(sql`${P.votingStart} desc`);
  return rows.map((r) => ({ ...r.p, totalApplicants: r.totalApplicants, approvedCandidates: r.approvedCandidates, totalVotes: r.totalVotes }));
}

export async function getPosition(id: number) {
  const db = await getDb();
  const [p] = await db.select().from(schema.electionPositions).where(eq(schema.electionPositions.id, id)).limit(1);
  return p ?? null;
}

/** Approved candidates with vote counts, most votes first (getPositionResults / getApprovedCandidates). */
export async function candidatesFor(positionIds: number[]) {
  if (!positionIds.length) return [];
  const db = await getDb();
  const A = schema.electionApplications;
  const U = schema.users;
  const rows = await db
    .select({
      id: A.id,
      positionId: A.positionId,
      userId: A.userId,
      manifesto: A.manifesto,
      firstName: U.firstName,
      lastName: U.lastName,
      email: U.email,
      state: U.state,
      department: U.department,
      graduationYear: U.graduationYear,
      membershipId: schema.memberships.membershipId,
      votes: sql<number>`(select count(*) from election_votes v where v.application_id = "election_applications"."id")::int`,
    })
    .from(A)
    .innerJoin(U, eq(U.id, A.userId))
    .leftJoin(schema.memberships, eq(schema.memberships.userId, A.userId))
    .where(and(inArray(A.positionId, positionIds), eq(A.status, "approved")))
    .orderBy(U.firstName, U.lastName);
  return rows.sort((a, b) => b.votes - a.votes);
}

export async function isActiveMember(userId: number): Promise<boolean> {
  const db = await getDb();
  const [m] = await db.select({ id: schema.memberships.id }).from(schema.memberships).where(and(eq(schema.memberships.userId, userId), eq(schema.memberships.status, "active"))).limit(1);
  return !!m;
}

/** Nominees for a position ranked by nominations received. */
export async function nominationResults(positionId: number) {
  const db = await getDb();
  return rowsOf<{ nominee_id: number; first_name: string; last_name: string; nomination_count: number }>(
    await db.execute(sql`
      select en.nominee_id, u.first_name, u.last_name, count(*)::int as nomination_count
      from election_nominations en join users u on u.id = en.nominee_id
      where en.position_id = ${positionId}
      group by en.nominee_id, u.first_name, u.last_name
      order by nomination_count desc, u.first_name asc`),
  );
}
