import Link from "next/link";
import { desc, eq } from "drizzle-orm";
import { getDb, schema } from "@/db";
import { requireRole } from "@/lib/auth";
import { fmtDateTime } from "@/lib/format";
import { listPositions } from "@/lib/elections";
import { Flash } from "@/components/Flash";
import { PostForm } from "@/components/PostForm";
import { reviewApplication } from "../../nec-actions";

export const metadata = { title: "Applications — NEC" };

const BADGE = { pending: "warning text-dark", approved: "success", rejected: "danger" } as const;

export default async function ApplicationsPage({ searchParams }: { searchParams: Promise<{ position?: string }> }) {
  await requireRole("nec_member", "admin");
  const filter = Number((await searchParams).position ?? 0) || 0;
  const db = await getDb();
  const A = schema.electionApplications;
  const U = schema.users;
  const M = schema.memberships;
  const P = schema.electionPositions;
  const q = db
    .select({ a: A, pos: P.title, f: U.firstName, l: U.lastName, email: U.email, phone: U.phone, state: U.state, mid: M.membershipId, mstatus: M.status })
    .from(A)
    .innerJoin(U, eq(U.id, A.userId))
    .innerJoin(P, eq(P.id, A.positionId))
    .leftJoin(M, eq(M.userId, A.userId))
    .orderBy(desc(A.createdAt));
  const [apps, positions] = await Promise.all([filter ? q.where(eq(A.positionId, filter)) : q, listPositions()]);

  return (
    <>
      <div className="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-4">
        <h4 className="fw-bold mb-0"><i className="bi bi-person-check-fill me-2" />Applications</h4>
        <div className="d-flex gap-1 flex-wrap">
          <Link href="/nec/applications" className={`btn btn-sm ${!filter ? "btn-primary" : "btn-outline-secondary"}`}>All</Link>
          {positions.map((p) => (
            <Link key={p.id} href={`/nec/applications?position=${p.id}`} className={`btn btn-sm ${filter === p.id ? "btn-primary" : "btn-outline-secondary"}`}>{p.title}</Link>
          ))}
        </div>
      </div>
      <Flash />
      {apps.length === 0 ? (
        <div className="card shadow-sm"><div className="card-body text-center text-muted py-5">No applications yet.</div></div>
      ) : (
        apps.map(({ a, pos, f, l, email, phone, state, mid, mstatus }) => (
          <div key={a.id} className="card shadow-sm mb-3">
            <div className="card-body">
              <div className="d-flex justify-content-between flex-wrap gap-2">
                <div>
                  <div className="fw-bold">{f} {l} <span className={`badge bg-${BADGE[a.status]} ms-1`}>{a.status}</span></div>
                  <div className="small text-muted">
                    For <strong>{pos}</strong> · {mid ?? "no membership ID"} · membership {mstatus ?? "none"}
                    {mstatus !== "active" && <span className="text-danger ms-1">(not active)</span>}
                  </div>
                  <div className="small text-muted">{email ?? ""} {phone ?? ""} {state ? `· ${state}` : ""} · applied {fmtDateTime(a.createdAt)}</div>
                </div>
              </div>
              <details className="mt-2">
                <summary className="small text-primary" style={{ cursor: "pointer" }}>Manifesto</summary>
                <div className="bg-light rounded p-2 mt-1 small" style={{ whiteSpace: "pre-wrap" }}>{a.manifesto || "(No manifesto provided)"}</div>
              </details>
              {a.reviewerNotes && <div className="small mt-2"><span className="text-muted">Reviewer notes:</span> {a.reviewerNotes}</div>}
              <PostForm action={reviewApplication} className="row g-2 mt-2 align-items-center">
                <input type="hidden" name="application_id" value={a.id} />
                <input type="hidden" name="filter_position" value={filter} />
                <div className="col-md-7"><input type="text" name="reviewer_notes" className="form-control form-control-sm" maxLength={2000} placeholder="Notes for the applicant (optional)" /></div>
                <div className="col-md-5 d-flex gap-2">
                  {a.status !== "approved" && <button name="decision" value="approve" className="btn btn-sm btn-success"><i className="bi bi-check-lg me-1" />Approve</button>}
                  {a.status !== "rejected" && <button name="decision" value="reject" className="btn btn-sm btn-outline-danger"><i className="bi bi-x-lg me-1" />Reject</button>}
                </div>
              </PostForm>
            </div>
          </div>
        ))
      )}
    </>
  );
}
