import Link from "next/link";
import { redirect } from "next/navigation";
import { requireUser } from "@/lib/auth";
import { ELECTION_STATE, electionState, listPositions, nominationResults } from "@/lib/elections";
import { getSetting } from "@/lib/settings";
import { Flash } from "@/components/Flash";

export const metadata = { title: "Nomination Results" };

export default async function NominationResultsPage({ searchParams }: { searchParams: Promise<{ position?: string }> }) {
  await requireUser();
  if ((await getSetting("allow_member_nominations", "0")) !== "1") redirect("/elections");
  const filter = Number((await searchParams).position ?? 0) || 0;
  const positions = (await listPositions()).filter((p) => !filter || p.id === filter);
  const results = await Promise.all(positions.map((p) => nominationResults(p.id)));

  return (
    <>
      <Link href="/elections" className="text-decoration-none text-muted small"><i className="bi bi-arrow-left me-1" />Back to Elections</Link>
      <h2 className="fw-bold mt-2 mb-1"><i className="bi bi-bar-chart-fill me-2 text-primary" />Nomination Results</h2>
      <p className="text-muted mb-4">Members&apos; nominations ranked by the number of votes of confidence received.</p>
      <Flash />
      {positions.length === 0 ? (
        <div className="card shadow-sm"><div className="card-body text-center text-muted py-5">No positions found.</div></div>
      ) : (
        <div className="row g-4">
          {positions.map((p, i) => {
            const rows = results[i];
            const total = rows.reduce((a, r) => a + r.nomination_count, 0);
            const state = electionState(p);
            return (
              <div key={p.id} className="col-lg-6">
                <div className="card shadow-sm h-100">
                  <div className="card-header bg-white py-3 d-flex justify-content-between align-items-center">
                    <h6 className="fw-bold mb-0">{p.title}</h6>
                    <span className={`badge bg-${ELECTION_STATE[state].badge}`}>{ELECTION_STATE[state].label}</span>
                  </div>
                  <div className="card-body">
                    {rows.length === 0 ? (
                      <p className="text-muted small mb-0">No nominations yet.</p>
                    ) : (
                      rows.map((r, idx) => {
                        const pct = total ? Math.round((r.nomination_count / total) * 100) : 0;
                        return (
                          <div key={r.nominee_id} className="mb-2">
                            <div className="d-flex justify-content-between small">
                              <span>{idx === 0 && <i className="bi bi-trophy-fill text-warning me-1" />}{r.first_name} {r.last_name}</span>
                              <span className="fw-semibold">{r.nomination_count} ({pct}%)</span>
                            </div>
                            <div className="progress" style={{ height: 6 }}><div className="progress-bar" style={{ width: `${pct}%` }} /></div>
                          </div>
                        );
                      })
                    )}
                    {state === "applications_open" && (
                      <Link href={`/elections/nominate/${p.id}`} className="btn btn-outline-primary btn-sm mt-3"><i className="bi bi-person-heart me-1" />Nominate</Link>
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
