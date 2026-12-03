import Link from "next/link";
import { eq, sql } from "drizzle-orm";
import { getDb, schema } from "@/db";
import { requireUser } from "@/lib/auth";
import { fmtWall } from "@/lib/format";
import { candidatesFor, ELECTION_STATE, electionState, isActiveMember, listPositions } from "@/lib/elections";
import { getSettings } from "@/lib/settings";
import { Flash } from "@/components/Flash";
import { SubmitButton } from "@/components/forms";
import { applyForPosition } from "../election-actions";
import { CandidateList } from "./ElectionClient";

export const metadata = { title: "Elections" };

const short = (d: Date) => d.toLocaleDateString("en-GB", { day: "2-digit", month: "short", timeZone: "UTC" });

export default async function ElectionsPage() {
  const user = await requireUser();
  const db = await getDb();
  const [positions, member, settings] = await Promise.all([listPositions(), isActiveMember(user.id), getSettings()]);
  const allowApply = settings.allow_unpaid_election_apply === "1";
  const allowVote = settings.allow_unpaid_vote === "1";
  const allowNominations = settings.allow_member_nominations === "1";
  const canApply = member || allowApply;
  const canVote = member || allowVote;
  let membershipMsg = "";
  if (!member) {
    if (allowApply && allowVote) membershipMsg = "Your membership is not active, but you are permitted to apply for positions and vote in elections.";
    else if (allowApply) membershipMsg = "Your membership is not active. You can apply for positions but cannot vote in elections.";
    else if (allowVote) membershipMsg = "Your membership is not active. You can vote in elections but cannot apply for positions.";
    else membershipMsg = "Your membership is not active. You cannot apply or vote in elections.";
  }

  const states = new Map(positions.map((p) => [p.id, electionState(p)]));
  const shown = positions.filter((p) => ["candidates_announced", "voting_open", "ended"].includes(states.get(p.id)!)).map((p) => p.id);
  const [cands, myApps, myVotes, myNoms, nomCounts] = await Promise.all([
    candidatesFor(shown),
    db.select().from(schema.electionApplications).where(eq(schema.electionApplications.userId, user.id)),
    db.select({ positionId: schema.electionVotes.positionId }).from(schema.electionVotes).where(eq(schema.electionVotes.voterId, user.id)),
    allowNominations
      ? db
          .select({ positionId: schema.electionNominations.positionId, f: schema.users.firstName, l: schema.users.lastName })
          .from(schema.electionNominations)
          .innerJoin(schema.users, eq(schema.users.id, schema.electionNominations.nomineeId))
          .where(eq(schema.electionNominations.nominatorId, user.id))
      : Promise.resolve([]),
    allowNominations
      ? db.select({ positionId: schema.electionNominations.positionId, n: sql<number>`count(*)::int` }).from(schema.electionNominations).groupBy(schema.electionNominations.positionId)
      : Promise.resolve([]),
  ]);
  const hasActiveApp = myApps.some((a) => a.status === "pending" || a.status === "approved");
  const voted = new Set(myVotes.map((v) => v.positionId));

  return (
    <>
      <div className="mb-4">
        <h2 className="fw-bold mb-1"><i className="bi bi-ballot-fill me-2 text-primary" />Elections</h2>
        <p className="text-muted small mb-0">View open positions, submit your candidacy, and vote for your preferred candidates.</p>
      </div>
      <Flash />
      {membershipMsg && (
        <div className="alert alert-warning d-flex align-items-center gap-2 mb-4">
          <i className="bi bi-exclamation-triangle-fill fs-5" />
          <div>
            {membershipMsg} <Link href="/payment" className="alert-link ms-1">Renew membership →</Link>
          </div>
        </div>
      )}
      {positions.length === 0 ? (
        <div className="card shadow-sm">
          <div className="card-body text-center py-5 text-muted">
            <i className="bi bi-calendar-x fs-1" />
            <p className="mt-3 mb-0">No elections have been announced yet. Check back later.</p>
          </div>
        </div>
      ) : (
        <div className="row g-4">
          {positions.map((pos) => {
            const state = states.get(pos.id)!;
            const meta = ELECTION_STATE[state];
            const myApp = myApps.find((a) => a.positionId === pos.id);
            const list = cands.filter((c) => c.positionId === pos.id);
            const early = state === "upcoming" || state === "applications_open";
            const myNom = myNoms.find((n) => n.positionId === pos.id);
            const nomCount = nomCounts.find((n) => n.positionId === pos.id)?.n ?? 0;
            return (
              <div key={pos.id} className="col-lg-6">
                <div className="card shadow-sm h-100">
                  <div className="card-header bg-white py-3">
                    <div className="d-flex justify-content-between align-items-start gap-2">
                      <h5 className="fw-bold mb-0 small">{pos.title}</h5>
                      <span className={`badge bg-${meta.badge} text-nowrap`}><i className={`bi ${meta.icon} me-1`} />{meta.label}</span>
                    </div>
                    {pos.description && <p className="text-muted small mt-2 mb-0">{pos.description}</p>}
                  </div>
                  <div className="card-body">
                    <div className="row g-2 mb-3 text-center">
                      {early && (
                        <div className="col-6">
                          <div className="bg-light rounded p-2">
                            <div className="text-muted" style={{ fontSize: ".7rem", textTransform: "uppercase", fontWeight: 600 }}>Applications</div>
                            <div className="small fw-semibold">{short(pos.applicationStart)} — {fmtWall(pos.applicationEnd)}</div>
                          </div>
                        </div>
                      )}
                      <div className={early ? "col-6" : "col-12"}>
                        <div className="bg-light rounded p-2">
                          <div className="text-muted" style={{ fontSize: ".7rem", textTransform: "uppercase", fontWeight: 600 }}>Voting</div>
                          <div className="small fw-semibold">{short(pos.votingStart)} — {fmtWall(pos.votingEnd)}</div>
                        </div>
                      </div>
                    </div>
                    <div className="d-flex text-center mb-3">
                      <div className="flex-fill"><div className="fs-5 fw-bold text-success">{pos.approvedCandidates}</div><div className="text-muted" style={{ fontSize: ".75rem" }}>Candidate(s)</div></div>
                      <div className="flex-fill"><div className="fs-5 fw-bold text-dark">{pos.totalVotes.toLocaleString()}</div><div className="text-muted" style={{ fontSize: ".75rem" }}>Vote(s)</div></div>
                    </div>
                    {myApp && (
                      <div className={`alert alert-${myApp.status === "approved" ? "success" : myApp.status === "rejected" ? "danger" : "info"} py-2 mb-3 small`}>
                        <i className="bi bi-person-check me-1" />
                        Your application is <strong>{myApp.status}</strong>.
                        {myApp.reviewerNotes && <div className="mt-1 text-muted">{myApp.reviewerNotes}</div>}
                      </div>
                    )}
                    {list.length > 0 && (
                      <CandidateList
                        positionId={pos.id}
                        candidates={list.map((c) => ({ id: c.id, name: `${c.firstName} ${c.lastName}`, manifesto: c.manifesto, votes: c.votes }))}
                        showVotes={state === "voting_open" || state === "ended"}
                        canVote={state === "voting_open" && canVote}
                        voted={voted.has(pos.id)}
                      />
                    )}
                  </div>
                  <div className="card-footer bg-white border-top-0">
                    {state === "applications_open" && canApply && !myApp ? (
                      hasActiveApp ? (
                        <span className="text-muted small"><i className="bi bi-info-circle me-1" />You already have an active application for another position.</span>
                      ) : (
                        <details>
                          <summary className="btn btn-primary btn-sm w-100"><i className="bi bi-pencil-square me-1" />Apply for This Position</summary>
                          <form action={applyForPosition} className="mt-3">
                            <input type="hidden" name="position_id" value={pos.id} />
                            <label className="form-label fw-semibold small">Your Manifesto / Campaign Statement</label>
                            <textarea name="manifesto" className="form-control mb-2" rows={6} required maxLength={10000} placeholder="Tell members why you're the right person for this position, your plans, and what you hope to achieve..." />
                            <div className="alert alert-info py-2 small">
                              <i className="bi bi-info-circle me-1" />
                              You can only hold one active application at a time. Applications are reviewed by the NEC before candidates are announced.
                            </div>
                            <SubmitButton icon="bi-send" className="btn btn-primary btn-sm">Submit Application</SubmitButton>
                          </form>
                        </details>
                      )
                    ) : state === "applications_open" && !canApply ? (
                      <Link href="/payment" className="btn btn-warning btn-sm w-100"><i className="bi bi-credit-card me-1" />Activate Membership to Apply</Link>
                    ) : state === "voting_open" && canVote && !voted.has(pos.id) ? (
                      <div className="text-muted small text-center"><i className="bi bi-hand-index me-1" />Select a candidate above and click Vote</div>
                    ) : state === "voting_open" && !canVote ? (
                      <Link href="/payment" className="btn btn-warning btn-sm w-100"><i className="bi bi-credit-card me-1" />Activate Membership to Vote</Link>
                    ) : state === "ended" ? (
                      <div className="text-muted small text-center"><i className="bi bi-flag-fill me-1" />This election has ended.</div>
                    ) : null}
                    {allowNominations && (
                      <>
                        {state === "applications_open" && (
                          <div className="mt-2 pt-2 border-top">
                            {myNom ? (
                              <div className="small text-muted">
                                <i className="bi bi-person-heart text-primary me-1" />You nominated <strong>{myNom.f} {myNom.l}</strong> — <Link href={`/elections/nominate/${pos.id}`} className="small">Change</Link>
                              </div>
                            ) : (
                              <Link href={`/elections/nominate/${pos.id}`} className="btn btn-outline-secondary btn-sm w-100"><i className="bi bi-person-heart me-1" />Nominate a Member</Link>
                            )}
                          </div>
                        )}
                        {(nomCount > 0 || state === "applications_open") && (
                          <div className="text-center mt-2">
                            <Link href={`/elections/nominations?position=${pos.id}`} className="btn btn-link btn-sm text-muted p-0" style={{ fontSize: ".8rem" }}>
                              <i className="bi bi-bar-chart me-1" />View Nominations {nomCount > 0 ? `(${nomCount})` : ""}
                            </Link>
                          </div>
                        )}
                      </>
                    )}
                  </div>
                </div>
              </div>
            );
          })}
        </div>
      )}
    </>
  );
}
