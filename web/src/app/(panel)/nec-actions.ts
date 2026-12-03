"use server";

import { redirect } from "next/navigation";
import { and, count, eq } from "drizzle-orm";
import { getDb, schema } from "@/db";
import { requireRole } from "@/lib/auth";
import { setFlash } from "@/lib/flash";
import { parseWall } from "@/lib/format";
import { candidatesFor, electionState, getPosition, isActiveMember } from "@/lib/elections";
import { sendElectionWinnerEmail } from "@/lib/mailer";
import { pushNotification } from "@/lib/membership";
import { auditLog } from "@/lib/security";

const str = (fd: FormData, k: string) => String(fd.get(k) ?? "").trim();
const num = (fd: FormData, k: string) => Number(fd.get(k) ?? 0) || 0;
const nec = () => requireRole("nec_member", "admin");

function readDates(fd: FormData): { errors: string[]; d?: { applicationStart: Date; applicationEnd: Date; votingStart: Date; votingEnd: Date } } {
  const as = parseWall(str(fd, "application_start"));
  const ae = parseWall(str(fd, "application_end"));
  const vs = parseWall(str(fd, "voting_start"));
  const ve = parseWall(str(fd, "voting_end"));
  const errors: string[] = [];
  if (!as || !ae || !vs || !ve) return { errors: ["All date fields are required."] };
  if (as >= ae) errors.push("Application end must be after start.");
  if (ae > vs) errors.push("Voting start must be after application end.");
  if (vs >= ve) errors.push("Voting end must be after voting start.");
  return { errors, d: { applicationStart: as, applicationEnd: ae, votingStart: vs, votingEnd: ve } };
}

/** Create / edit / delete positions and publish candidates (nec/positions.php). */
export async function positionAction(fd: FormData): Promise<void> {
  const user = await nec();
  const action = str(fd, "action");
  const id = num(fd, "position_id");
  const db = await getDb();
  const P = schema.electionPositions;
  const title = str(fd, "title").slice(0, 255);

  if (action === "create" || action === "edit") {
    const { errors, d } = readDates(fd);
    if (!title) errors.unshift("Position title is required.");
    if (errors.length || !d) {
      await setFlash("danger", errors.join(" "));
    } else if (action === "create") {
      await db.insert(P).values({ title, description: str(fd, "description") || null, ...d, createdBy: user.id });
      await auditLog("election_position_created", `Created election position: ${title}`, user.id);
      await setFlash("success", `Position "${title}" created.`);
    } else if (id) {
      await db.update(P).set({ title, description: str(fd, "description") || null, ...d }).where(eq(P.id, id));
      await setFlash("success", "Position updated.");
    }
  }
  if (action === "delete" && id) {
    const [p] = await db.delete(P).where(eq(P.id, id)).returning({ title: P.title });
    if (p) {
      await auditLog("election_position_deleted", `Deleted election position: ${p.title}`, user.id);
      await setFlash("success", `Position "${p.title}" deleted.`);
    }
  }
  if (action === "publish_candidates" && id) {
    const A = schema.electionApplications;
    const [{ n }] = await db.select({ n: count() }).from(A).where(and(eq(A.positionId, id), eq(A.status, "approved")));
    if (n < 2) await setFlash("danger", "You need at least 2 approved candidates before publishing.");
    else {
      await db.update(P).set({ candidatesPublished: true }).where(eq(P.id, id));
      await auditLog("election_candidates_published", `Published candidates for position #${id}`, user.id);
      await setFlash("success", "Candidates published. Members can now see the candidate list.");
    }
  }
  redirect("/nec/positions");
}

/** Approve or reject a candidate application (nec/applications.php). */
export async function reviewApplication(fd: FormData): Promise<void> {
  const user = await nec();
  const appId = num(fd, "application_id");
  const decision = str(fd, "decision");
  const filter = num(fd, "filter_position");
  const backTo = filter ? `/nec/applications?position=${filter}` : "/nec/applications";
  if (!appId || (decision !== "approve" && decision !== "reject")) redirect(backTo);
  const db = await getDb();
  const A = schema.electionApplications;
  const [app] = await db.select().from(A).where(eq(A.id, appId)).limit(1);
  if (!app) {
    await setFlash("danger", "Application not found.");
    redirect(backTo);
  }
  // Only active members can be approved (PHP approved first and then reverted).
  if (decision === "approve" && !(await isActiveMember(app.userId))) {
    await setFlash("danger", "Applicant is not an active member, so the application cannot be approved.");
    redirect(backTo);
  }
  const status = decision === "approve" ? "approved" : "rejected";
  const notes = str(fd, "reviewer_notes").slice(0, 2000) || null;
  await db.update(A).set({ status, reviewerNotes: notes, reviewedBy: user.id, reviewedAt: new Date() }).where(eq(A.id, appId));
  const pos = await getPosition(app.positionId);
  await pushNotification(app.userId, status === "approved" ? "Candidacy Approved" : "Candidacy Not Approved", `Your application for ${pos?.title ?? "the position"} was ${status}.${notes ? ` Note: ${notes}` : ""}`, "/elections", status === "approved" ? "success" : "warning");
  await auditLog(`election_application_${status}`, `Application #${appId} ${status}`, user.id);
  await setFlash("success", `Application #${appId} has been ${status}.`);
  redirect(backTo);
}

/** Finalise an ended election and email the winner (nec/results.php). */
export async function notifyWinner(fd: FormData): Promise<void> {
  const user = await nec();
  const posId = num(fd, "position_id");
  const db = await getDb();
  const P = schema.electionPositions;
  const pos = await getPosition(posId);
  if (!pos || electionState(pos) !== "ended" || pos.winnerNotified) {
    await setFlash("warning", "Cannot notify winner: position not ended or already notified.");
    redirect("/nec/results");
  }
  const claimed = await db.update(P).set({ winnerNotified: true }).where(and(eq(P.id, posId), eq(P.winnerNotified, false))).returning({ id: P.id });
  if (claimed.length) {
    const results = await candidatesFor([posId]);
    const top = results[0];
    const tie = results.length > 1 && results[1].votes === top?.votes;
    let emailed = false;
    if (top && top.votes > 0 && !tie) {
      emailed = await sendElectionWinnerEmail({ email: top.email, firstName: top.firstName, lastName: top.lastName }, pos.title);
      await pushNotification(top.userId, "Congratulations!", `You have been elected as ${pos.title}.`, "/elections", "success");
    }
    await auditLog("election_finalised", `Finalised results for ${pos.title}${top && !tie ? ` — winner ${top.firstName} ${top.lastName}` : ""}`, user.id);
    await setFlash(
      tie ? "warning" : "success",
      tie ? "Results finalised. The top candidates are tied, so no winner was notified." : !top || top.votes === 0 ? "Results finalised (no votes were cast)." : `Results finalised. ${top.firstName} ${top.lastName} has been notified${emailed ? " by email" : " in the app (email not configured)"}.`,
    );
  }
  redirect("/nec/results");
}
