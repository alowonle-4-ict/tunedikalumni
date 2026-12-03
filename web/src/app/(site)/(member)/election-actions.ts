"use server";

import { redirect } from "next/navigation";
import { and, eq, inArray } from "drizzle-orm";
import { getDb, schema } from "@/db";
import { requireUser } from "@/lib/auth";
import { setFlash } from "@/lib/flash";
import { candidatesFor, electionState, getPosition, isActiveMember } from "@/lib/elections";
import { getSetting } from "@/lib/settings";

const str = (fd: FormData, k: string) => String(fd.get(k) ?? "").trim();
const num = (fd: FormData, k: string) => Number(fd.get(k) ?? 0) || 0;

/** Stand for a position (pages/election_apply.php). */
export async function applyForPosition(fd: FormData): Promise<void> {
  const user = await requireUser();
  const posId = num(fd, "position_id");
  const manifesto = str(fd, "manifesto").slice(0, 10000);
  const fail = async (type: "danger" | "warning", msg: string) => {
    await setFlash(type, msg);
    redirect("/elections");
  };
  if (posId <= 0 || !manifesto) await fail("danger", "Invalid application. Please fill in your manifesto.");
  if ((await getSetting("allow_unpaid_election_apply", "0")) !== "1" && !(await isActiveMember(user.id))) await fail("danger", "Only active members can apply to stand for election.");
  const pos = await getPosition(posId);
  if (!pos || electionState(pos) !== "applications_open") await fail("danger", "Applications are not open for this position.");
  const db = await getDb();
  const A = schema.electionApplications;
  const mine = await db.select({ positionId: A.positionId, status: A.status }).from(A).where(eq(A.userId, user.id));
  if (mine.some((a) => a.positionId === posId)) await fail("warning", "You have already applied to this position.");
  if (mine.some((a) => a.status === "pending" || a.status === "approved")) await fail("warning", "You already have an active application for another position. You can only hold one at a time.");
  await db.insert(A).values({ userId: user.id, positionId: posId, manifesto, status: "pending" }).onConflictDoNothing();
  await setFlash("success", "Your application has been submitted and is pending NEC review.");
  redirect("/elections");
}

export type VoteResult = { ok: true; message: string; total: number; candidates: { id: number; votes: number }[] } | { ok: false; error: string };

/** Cast a vote (api/vote.php). One vote per member per position, enforced by a unique index. */
export async function castVote(positionId: number, applicationId: number): Promise<VoteResult> {
  const user = await requireUser();
  if (!(await isActiveMember(user.id)) && (await getSetting("allow_unpaid_vote", "0")) !== "1") return { ok: false, error: "Only active members can vote." };
  const pos = await getPosition(positionId);
  if (!pos) return { ok: false, error: "Position not found." };
  if (electionState(pos) !== "voting_open") return { ok: false, error: "Voting is not currently open for this position." };
  const db = await getDb();
  const A = schema.electionApplications;
  const [cand] = await db.select({ id: A.id }).from(A).where(and(eq(A.id, applicationId), eq(A.positionId, positionId), eq(A.status, "approved"))).limit(1);
  if (!cand) return { ok: false, error: "Invalid candidate selection." };
  const inserted = await db.insert(schema.electionVotes).values({ voterId: user.id, positionId, applicationId }).onConflictDoNothing().returning({ id: schema.electionVotes.id });
  if (!inserted.length) return { ok: false, error: "You have already voted for this position." };
  const results = await candidatesFor([positionId]);
  return { ok: true, message: "Your vote has been recorded. Thank you!", total: results.reduce((a, r) => a + r.votes, 0), candidates: results.map((r) => ({ id: r.id, votes: r.votes })) };
}

/** Nominate a member for a position (pages/nominate.php). One nomination per member per position; can be changed. */
export async function nominateMember(fd: FormData): Promise<void> {
  const user = await requireUser();
  const posId = num(fd, "position_id");
  const nomineeId = num(fd, "nominee_id");
  if ((await getSetting("allow_member_nominations", "0")) !== "1") {
    await setFlash("danger", "Member nominations are not currently enabled.");
    redirect("/elections");
  }
  const pos = await getPosition(posId);
  if (!pos || electionState(pos) !== "applications_open") {
    await setFlash("danger", "Nominations are not open for this position.");
    redirect("/elections");
  }
  const db = await getDb();
  const U = schema.users;
  const [nominee] = nomineeId && nomineeId !== user.id ? await db.select({ id: U.id }).from(U).where(and(eq(U.id, nomineeId), eq(U.isActive, true), inArray(U.role, ["member"]))).limit(1) : [];
  if (!nominee) {
    await setFlash("danger", "Please select a valid member to nominate (you cannot nominate yourself).");
    redirect(`/elections/nominate/${posId}`);
  }
  const N = schema.electionNominations;
  const message = str(fd, "message").slice(0, 2000) || null;
  await db
    .insert(N)
    .values({ positionId: posId, nominatorId: user.id, nomineeId, message })
    .onConflictDoUpdate({ target: [N.positionId, N.nominatorId], set: { nomineeId, message } });
  await setFlash("success", "Your nomination has been recorded successfully.");
  redirect(`/elections/nominations?position=${posId}`);
}
