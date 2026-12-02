import Link from "next/link";
import { requireRole } from "@/lib/auth";
import { fmtDate } from "@/lib/format";
import { COMMITTEE_STATUS, committeeDuration, listCommittees } from "@/lib/community";
import { Flash } from "@/components/Flash";
import { ActionForm } from "@/components/ActionForm";
import { PostForm } from "@/components/PostForm";
import { SubmitButton } from "@/components/forms";
import { committeesListAction, createCommittee } from "../../community-actions";

export const metadata = { title: "Committees" };

export default async function AdminCommitteesPage({ searchParams }: { searchParams: Promise<{ status?: string }> }) {
  await requireRole("admin");
  const sp = await searchParams;
  const status = sp.status && sp.status in COMMITTEE_STATUS ? sp.status : "";
  const [all, committees] = await Promise.all([listCommittees(), status ? listCommittees({ status }) : null]);
  const rows = committees ?? all;
  const stat = (s: string) => all.filter((c) => c.status === s).length;

  return (
    <>
      <div className="d-flex align-items-center justify-content-between flex-wrap gap-2 mb-4">
        <h4 className="fw-bold mb-0"><i className="bi bi-people-fill me-2" />Committees</h4>
        <PostForm action={committeesListAction} confirm="Enrol all Admin users into every active committee they are not already in?">
          <input type="hidden" name="action" value="sync_admins" />
          <button className="btn btn-outline-secondary btn-sm"><i className="bi bi-arrow-repeat me-1" />Sync Admins to All</button>
        </PostForm>
      </div>
      <Flash />
      <div className="row g-3 mb-4">
        {[
          ["", "Total", all.length, "primary"],
          ["active", "Active", stat("active"), "success"],
          ["completed", "Completed", stat("completed"), "info"],
          ["dissolved", "Dissolved", stat("dissolved"), "danger"],
        ].map(([key, label, n, color]) => (
          <div key={label} className="col-6 col-md-3">
            <Link href={key ? `/admin/committees?status=${key}` : "/admin/committees"} className={`card shadow-sm text-decoration-none ${status === key ? `border-${color}` : ""}`}>
              <div className="card-body py-3">
                <div className={`fs-4 fw-bold text-${color}`}>{n}</div>
                <div className="small text-muted">{label}</div>
              </div>
            </Link>
          </div>
        ))}
      </div>
      <div className="row g-4">
        <div className="col-lg-4">
          <div className="card shadow-sm">
            <div className="card-header bg-white fw-semibold py-3"><i className="bi bi-plus-circle me-2" />New Committee</div>
            <div className="card-body">
              <ActionForm action={createCommittee}>
                <div className="mb-3">
                  <label className="form-label fw-semibold">Name <span className="text-danger">*</span></label>
                  <input type="text" name="name" className="form-control" maxLength={255} required />
                </div>
                <div className="mb-3">
                  <label className="form-label fw-semibold">Purpose / Mandate</label>
                  <textarea name="purpose" className="form-control" rows={4} />
                </div>
                <div className="row g-2 mb-3">
                  <div className="col-6">
                    <label className="form-label small fw-semibold">Start date <span className="text-danger">*</span></label>
                    <input type="date" name="start_date" className="form-control form-control-sm" required />
                  </div>
                  <div className="col-6">
                    <label className="form-label small fw-semibold">End date</label>
                    <input type="date" name="end_date" className="form-control form-control-sm" />
                  </div>
                </div>
                <div className="form-text mb-3">All active admins are added to a new committee automatically.</div>
                <SubmitButton icon="bi-plus-lg" className="btn btn-primary">Create Committee</SubmitButton>
              </ActionForm>
            </div>
          </div>
        </div>
        <div className="col-lg-8">
          <div className="card shadow-sm">
            {rows.length === 0 ? (
              <div className="card-body text-center text-muted py-5">No committees{status ? ` with status "${status}"` : ""}.</div>
            ) : (
              <div className="table-responsive">
                <table className="table table-hover align-middle mb-0 small">
                  <thead className="table-light">
                    <tr>
                      <th>Committee</th>
                      <th>Chair</th>
                      <th>Members</th>
                      <th>Period</th>
                      <th>Status</th>
                      <th />
                    </tr>
                  </thead>
                  <tbody>
                    {rows.map((c) => {
                      const meta = COMMITTEE_STATUS[c.status];
                      return (
                        <tr key={c.id}>
                          <td>
                            <Link href={`/admin/committees/${c.id}`} className="fw-semibold text-decoration-none">{c.name}</Link>
                            <div className="text-muted" style={{ fontSize: ".72rem" }}>{c.report_count} report{c.report_count === 1 ? "" : "s"}</div>
                          </td>
                          <td>{c.chair_name ?? <span className="text-muted">—</span>}</td>
                          <td>{c.member_count}</td>
                          <td className="text-nowrap">
                            {fmtDate(c.start_date)}
                            <div className="text-muted" style={{ fontSize: ".72rem" }}>{committeeDuration(c.start_date, c.status !== "active" && c.end_date ? c.end_date : null)}</div>
                          </td>
                          <td><span className={`badge bg-${meta.badge}`}>{meta.label}</span></td>
                          <td className="text-nowrap">
                            <Link href={`/admin/committees/${c.id}`} className="btn btn-sm btn-outline-primary me-1" title="Manage"><i className="bi bi-gear" /></Link>
                            {c.member_count === 0 && (
                              <PostForm action={committeesListAction} confirm="Delete this committee?" className="d-inline">
                                <input type="hidden" name="action" value="delete" />
                                <input type="hidden" name="committee_id" value={c.id} />
                                <button className="btn btn-sm btn-outline-danger" title="Delete"><i className="bi bi-trash" /></button>
                              </PostForm>
                            )}
                          </td>
                        </tr>
                      );
                    })}
                  </tbody>
                </table>
              </div>
            )}
          </div>
        </div>
      </div>
    </>
  );
}
