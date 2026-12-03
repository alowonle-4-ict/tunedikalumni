import { requireRole } from "@/lib/auth";
import { fmtWall } from "@/lib/format";
import { candidatesFor, ELECTION_STATE, electionState, listPositions } from "@/lib/elections";
import { Flash } from "@/components/Flash";
import { PostForm } from "@/components/PostForm";
import { notifyWinner } from "../../nec-actions";

export const metadata = { title: "Election Results — NEC" };

export default async function ResultsPage() {
  const user = await requireRole("nec_member", "admin");
  const positions = await listPositions();
  const cands = await candidatesFor(positions.map((p) => p.id));

  return (
    <>
      <div className="d-flex align-items-center justify-content-between flex-wrap gap-2 mb-4">
        <h4 className="fw-bold mb-0"><i className="bi bi-bar-chart-fill me-2" />Election Results</h4>
        {user.role === "admin" && (
          <a href="/admin/export?type=elections" className="btn btn-sm btn-outline-success"><i className="bi bi-file-earmark-excel me-1" />Export</a>
        )}
      </div>
      <Flash />
      {positions.length === 0 ? (
        <div className="card"><div className="card-body text-center py-5 text-muted"><i className="bi bi-inbox fs-1" /><p className="mt-3 mb-0">No positions created yet.</p></div></div>
      ) : (
        <div className="row g-4">
          {positions.map((p) => {
            const state = electionState(p);
            const m = ELECTION_STATE[state];
            const list = cands.filter((c) => c.positionId === p.id);
            const total = list.reduce((a, c) => a + c.votes, 0);
            const tie = list.length > 1 && list[0].votes === list[1].votes && list[0].votes > 0;
            return (
              <div key={p.id} className="col-lg-6">
                <div className="card shadow-sm h-100">
                  <div className="card-header bg-white py-3 d-flex justify-content-between align-items-center">
                    <div>
                      <h6 className="fw-bold mb-0">{p.title}</h6>
                      <div className="small text-muted">Voting {fmtWall(p.votingStart, true)} — {fmtWall(p.votingEnd, true)}</div>
                    </div>
                    <span className={`badge bg-${m.badge}`}>{m.label}</span>
                  </div>
                  <div className="card-body">
                    {list.length === 0 ? (
                      <p className="text-muted small mb-0">No approved candidates.</p>
                    ) : (
                      list.map((c, i) => {
                        const pct = total ? Math.round((c.votes / total) * 1000) / 10 : 0;
                        const winner = i === 0 && state === "ended" && c.votes > 0 && !tie;
                        return (
                          <div key={c.id} className="mb-2">
                            <div className="d-flex justify-content-between small">
                              <span>{winner && <i className="bi bi-trophy-fill text-warning me-1" />}{c.firstName} {c.lastName} <span className="text-muted">{c.membershipId ?? ""}</span></span>
                              <span className="fw-semibold">{c.votes} ({pct}%)</span>
                            </div>
                            <div className="progress" style={{ height: 8 }}><div className={`progress-bar ${winner ? "bg-success" : ""}`} style={{ width: `${pct}%` }} /></div>
                          </div>
                        );
                      })
                    )}
                    <div className="small text-muted mt-2">Total votes: {total}{tie && state === "ended" ? " · tie for first place" : ""}</div>
                    {state === "ended" &&
                      (p.winnerNotified ? (
                        <div className="badge bg-success mt-2"><i className="bi bi-check2 me-1" />Results finalised</div>
                      ) : (
                        <PostForm action={notifyWinner} confirm="Finalise these results and notify the winner?" className="mt-2">
                          <input type="hidden" name="position_id" value={p.id} />
                          <button className="btn btn-sm btn-primary"><i className="bi bi-envelope me-1" />Finalise &amp; Notify Winner</button>
                        </PostForm>
                      ))}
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
