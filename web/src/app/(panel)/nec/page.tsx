import Link from "next/link";
import { count, eq } from "drizzle-orm";
import { getDb, schema } from "@/db";
import { requireRole } from "@/lib/auth";
import { fmtWall } from "@/lib/format";
import { ELECTION_STATE, electionState, listPositions } from "@/lib/elections";

export const metadata = { title: "NEC Dashboard" };

export default async function NecDashboard() {
  await requireRole("nec_member", "admin");
  const db = await getDb();
  const [positions, [{ n: pendingApps }]] = await Promise.all([
    listPositions(),
    db.select({ n: count() }).from(schema.electionApplications).where(eq(schema.electionApplications.status, "pending")),
  ]);
  const states = positions.map((p) => electionState(p));
  const votingOpen = states.filter((s) => s === "voting_open").length;
  const totalVotes = positions.reduce((a, p) => a + p.totalVotes, 0);
  const stats: [string, string, string, string][] = [
    ["", "blue bi-list-columns-reverse", "Total Positions", String(positions.length)],
    ["accent", "orange bi-person-raised-hand", "Pending Applications", pendingApps.toLocaleString()],
    ["success", "green bi-ballot-fill", "Voting Open", String(votingOpen)],
    ["danger", "red bi-hand-index-fill", "Total Votes Cast", totalVotes.toLocaleString()],
  ];

  return (
    <>
      <h4 className="fw-bold mb-4"><i className="bi bi-speedometer2 me-2" />NEC Dashboard</h4>
      <div className="row g-3 mb-4">
        {stats.map(([cls, icon, label, value]) => {
          const [color, bi] = icon.split(" ");
          return (
            <div key={label} className="col-sm-6 col-xl-3">
              <div className={`stat-card ${cls}`}>
                <div className={`stat-icon ${color}`}><i className={`bi ${bi}`} /></div>
                <div>
                  <div className="stat-label">{label}</div>
                  <div className="stat-value">{value}</div>
                </div>
              </div>
            </div>
          );
        })}
      </div>
      <div className="card shadow-sm">
        <div className="card-header bg-white py-3 d-flex justify-content-between align-items-center">
          <h6 className="fw-bold mb-0">Positions</h6>
          <Link href="/nec/positions" className="btn btn-sm btn-primary"><i className="bi bi-plus-lg me-1" />Manage</Link>
        </div>
        {positions.length === 0 ? (
          <div className="card-body text-center text-muted py-5">No positions created yet.</div>
        ) : (
          <div className="table-responsive">
            <table className="table table-hover align-middle mb-0 small">
              <thead className="table-light"><tr><th>Position</th><th>State</th><th>Applicants</th><th>Candidates</th><th>Votes</th><th>Voting</th></tr></thead>
              <tbody>
                {positions.map((p, i) => {
                  const m = ELECTION_STATE[states[i]];
                  return (
                    <tr key={p.id}>
                      <td className="fw-semibold">{p.title}</td>
                      <td><span className={`badge bg-${m.badge}`}><i className={`bi ${m.icon} me-1`} />{m.label}</span></td>
                      <td><Link href={`/nec/applications?position=${p.id}`}>{p.totalApplicants}</Link></td>
                      <td>{p.approvedCandidates}</td>
                      <td>{p.totalVotes}</td>
                      <td className="text-nowrap">{fmtWall(p.votingStart, true)} — {fmtWall(p.votingEnd, true)}</td>
                    </tr>
                  );
                })}
              </tbody>
            </table>
          </div>
        )}
      </div>
    </>
  );
}
