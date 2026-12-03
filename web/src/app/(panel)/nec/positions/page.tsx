import Link from "next/link";
import { requireRole } from "@/lib/auth";
import { fmtWall, wallInput } from "@/lib/format";
import { ELECTION_STATE, electionState, listPositions } from "@/lib/elections";
import { Flash } from "@/components/Flash";
import { PostForm } from "@/components/PostForm";
import { SubmitButton } from "@/components/forms";
import { positionAction } from "../../nec-actions";

export const metadata = { title: "Manage Positions" };

function DateFields({ v }: { v?: { applicationStart: Date; applicationEnd: Date; votingStart: Date; votingEnd: Date } }) {
  const f = (name: string, label: string, d?: Date) => (
    <div className="col-sm-6">
      <label className="form-label small fw-semibold">{label}</label>
      <input type="datetime-local" name={name} className="form-control form-control-sm" required defaultValue={wallInput(d)} />
    </div>
  );
  return (
    <div className="row g-2 mb-3">
      {f("application_start", "Applications open", v?.applicationStart)}
      {f("application_end", "Applications close", v?.applicationEnd)}
      {f("voting_start", "Voting opens", v?.votingStart)}
      {f("voting_end", "Voting closes", v?.votingEnd)}
      <div className="col-12 form-text">Lagos time. After applications close, review applicants and publish at least 2 candidates before voting opens.</div>
    </div>
  );
}

export default async function PositionsPage() {
  await requireRole("nec_member", "admin");
  const positions = await listPositions();

  return (
    <>
      <h4 className="fw-bold mb-4"><i className="bi bi-list-columns-reverse me-2" />Manage Positions</h4>
      <Flash />
      <div className="row g-4">
        <div className="col-lg-4">
          <div className="card shadow-sm">
            <div className="card-header bg-white fw-semibold py-3"><i className="bi bi-plus-circle me-2" />New Position</div>
            <div className="card-body">
              <PostForm action={positionAction}>
                <input type="hidden" name="action" value="create" />
                <div className="mb-2">
                  <label className="form-label small fw-semibold">Title <span className="text-danger">*</span></label>
                  <input type="text" name="title" className="form-control form-control-sm" maxLength={255} required placeholder="e.g. National President" />
                </div>
                <div className="mb-2">
                  <label className="form-label small fw-semibold">Description</label>
                  <textarea name="description" className="form-control form-control-sm" rows={3} placeholder="Briefly describe the role and responsibilities..." />
                </div>
                <DateFields />
                <SubmitButton icon="bi-plus-lg" className="btn btn-sm btn-primary">Create Position</SubmitButton>
              </PostForm>
            </div>
          </div>
        </div>
        <div className="col-lg-8">
          {positions.length === 0 ? (
            <div className="card shadow-sm"><div className="card-body text-center text-muted py-5">No positions yet.</div></div>
          ) : (
            positions.map((p) => {
              const state = electionState(p);
              const m = ELECTION_STATE[state];
              const canPublish = !p.candidatesPublished && (state === "under_review" || state === "applications_open");
              return (
                <div key={p.id} className="card shadow-sm mb-3">
                  <div className="card-body">
                    <div className="d-flex justify-content-between align-items-start flex-wrap gap-2">
                      <div>
                        <div className="fw-bold">{p.title} <span className={`badge bg-${m.badge} ms-1`}>{m.label}</span></div>
                        {p.description && <div className="small text-muted">{p.description}</div>}
                        <div className="small text-muted mt-1">
                          Applications {fmtWall(p.applicationStart, true)} — {fmtWall(p.applicationEnd, true)}<br />
                          Voting {fmtWall(p.votingStart, true)} — {fmtWall(p.votingEnd, true)}
                        </div>
                        <div className="small mt-1">
                          <Link href={`/nec/applications?position=${p.id}`}>{p.totalApplicants} applicant(s)</Link> · {p.approvedCandidates} approved · {p.totalVotes} vote(s)
                        </div>
                      </div>
                      <div className="d-flex gap-1 flex-wrap">
                        {canPublish && (
                          <PostForm action={positionAction} confirm="Publish the approved candidates? Members will see the list.">
                            <input type="hidden" name="action" value="publish_candidates" />
                            <input type="hidden" name="position_id" value={p.id} />
                            <button className="btn btn-sm btn-success" disabled={p.approvedCandidates < 2} title={p.approvedCandidates < 2 ? "Needs at least 2 approved candidates" : ""}>
                              <i className="bi bi-megaphone-fill me-1" />Publish Candidates
                            </button>
                          </PostForm>
                        )}
                        <PostForm action={positionAction} confirm={`Delete "${p.title}"? Its applications and votes are deleted too.`}>
                          <input type="hidden" name="action" value="delete" />
                          <input type="hidden" name="position_id" value={p.id} />
                          <button className="btn btn-sm btn-outline-danger" title="Delete"><i className="bi bi-trash" /></button>
                        </PostForm>
                      </div>
                    </div>
                    <details className="mt-2">
                      <summary className="small text-primary" style={{ cursor: "pointer" }}><i className="bi bi-pencil me-1" />Edit</summary>
                      <PostForm action={positionAction} className="mt-2">
                        <input type="hidden" name="action" value="edit" />
                        <input type="hidden" name="position_id" value={p.id} />
                        <input type="text" name="title" className="form-control form-control-sm mb-2" defaultValue={p.title} maxLength={255} required />
                        <textarea name="description" className="form-control form-control-sm mb-2" rows={2} defaultValue={p.description ?? ""} />
                        <DateFields v={p} />
                        <button className="btn btn-sm btn-outline-primary">Save</button>
                      </PostForm>
                    </details>
                  </div>
                </div>
              );
            })
          )}
        </div>
      </div>
    </>
  );
}
