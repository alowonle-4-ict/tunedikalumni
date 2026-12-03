import Link from "next/link";
import { notFound } from "next/navigation";
import { asc, eq } from "drizzle-orm";
import { getDb, schema } from "@/db";
import { requireRole } from "@/lib/auth";
import { fmtDate, todayLagos } from "@/lib/format";
import { uploadUrl } from "@/lib/uploads";
import { getSetting } from "@/lib/settings";
import { COMMITTEE_STATUS, committeeDuration, committeeMembersOf, committeeReportsOf } from "@/lib/community";
import { Flash } from "@/components/Flash";
import { PostForm } from "@/components/PostForm";
import { SubmitButton } from "@/components/forms";
import { committeeViewAction } from "../../../community-actions";

export const metadata = { title: "Committee" };

export default async function AdminCommitteeView({ params }: { params: Promise<{ id: string }> }) {
  await requireRole("admin");
  const id = Number((await params).id) || 0;
  const db = await getDb();
  const [c] = await db.select().from(schema.committees).where(eq(schema.committees.id, id)).limit(1);
  if (!c) notFound();
  const U = schema.users;
  const [members, reports, allPeople, allowUnpaid] = await Promise.all([
    committeeMembersOf(id),
    committeeReportsOf(id),
    db
      .select({ id: U.id, firstName: U.firstName, lastName: U.lastName, email: U.email, phone: U.phone, mstatus: schema.memberships.status })
      .from(U)
      .leftJoin(schema.memberships, eq(schema.memberships.userId, U.id))
      .where(eq(U.isActive, true))
      .orderBy(asc(U.firstName), asc(U.lastName)),
    getSetting("allow_unpaid_committee_assign", "0"),
  ]);
  // Only members with an active membership can be added, unless Settings allow unpaid members (admins join via Sync).
  const people = allPeople.filter((p) => allowUnpaid === "1" || p.mstatus === "active");
  const inCommittee = new Set(members.map((m) => m.userId));
  const meta = COMMITTEE_STATUS[c.status];

  return (
    <>
      <Link href="/admin/committees" className="text-decoration-none text-muted small"><i className="bi bi-arrow-left me-1" />All Committees</Link>
      <div className="d-flex align-items-center justify-content-between flex-wrap gap-2 mt-2 mb-4">
        <div>
          <h4 className="fw-bold mb-1">{c.name}</h4>
          <span className={`badge bg-${meta.badge}`}><i className={`bi ${meta.icon} me-1`} />{meta.label}</span>
          <span className="text-muted small ms-2">{fmtDate(c.startDate)}{c.endDate ? ` — ${fmtDate(c.endDate)}` : ""} · {committeeDuration(c.startDate, c.status !== "active" && c.endDate ? c.endDate : null)}</span>
        </div>
        <div className="d-flex gap-2">
          <Link href={`/committees/${id}`} className="btn btn-sm btn-outline-secondary"><i className="bi bi-eye me-1" />Member View</Link>
          <PostForm action={committeeViewAction} className="d-flex gap-1">
            <input type="hidden" name="committee_id" value={id} />
            <input type="hidden" name="action" value="change_status" />
            <select name="status" defaultValue={c.status} className="form-select form-select-sm" style={{ width: 130 }}>
              <option value="active">Active</option>
              <option value="completed">Completed</option>
              <option value="dissolved">Dissolved</option>
            </select>
            <button className="btn btn-sm btn-primary">Set</button>
          </PostForm>
        </div>
      </div>
      <Flash />
      <div className="row g-4">
        <div className="col-lg-8">
          <div className="card shadow-sm mb-4">
            <div className="card-header bg-white py-3 fw-semibold"><i className="bi bi-people-fill me-2" />Members <span className="badge bg-primary ms-1">{members.length}</span></div>
            {members.length === 0 ? (
              <div className="card-body text-center text-muted py-4">No members assigned.</div>
            ) : (
              <div className="table-responsive">
                <table className="table table-hover align-middle mb-0 small">
                  <thead className="table-light">
                    <tr><th>Name</th><th>Contact</th><th>Role</th><th>Joined</th><th /></tr>
                  </thead>
                  <tbody>
                    {members.map((m) => (
                      <tr key={m.id}>
                        <td>
                          <div className="fw-semibold">{m.firstName} {m.lastName}</div>
                          <div className="text-muted" style={{ fontSize: ".72rem" }}>{m.membershipId ?? "No membership ID"}</div>
                        </td>
                        <td>
                          <div>{m.email}</div>
                          <div className="text-muted">{m.phone ?? ""}</div>
                        </td>
                        <td><span className={`badge bg-${m.role === "chair" ? "warning text-dark" : "secondary"}`}>{m.role === "chair" ? "Chair" : "Member"}</span></td>
                        <td className="text-nowrap">{fmtDate(m.joinedAt)}</td>
                        <td className="text-nowrap text-end">
                          {m.role !== "chair" && (
                            <PostForm action={committeeViewAction} className="d-inline">
                              <input type="hidden" name="committee_id" value={id} />
                              <input type="hidden" name="action" value="set_chair" />
                              <input type="hidden" name="member_id" value={m.id} />
                              <button className="btn btn-sm btn-outline-warning me-1" title="Make chair"><i className="bi bi-person-badge" /></button>
                            </PostForm>
                          )}
                          <PostForm action={committeeViewAction} confirm={`Remove ${m.firstName} ${m.lastName} from this committee?`} className="d-inline">
                            <input type="hidden" name="committee_id" value={id} />
                            <input type="hidden" name="action" value="remove_member" />
                            <input type="hidden" name="member_id" value={m.id} />
                            <button className="btn btn-sm btn-outline-danger" title="Remove"><i className="bi bi-person-dash" /></button>
                          </PostForm>
                        </td>
                      </tr>
                    ))}
                  </tbody>
                </table>
              </div>
            )}
          </div>

          <div className="card shadow-sm">
            <div className="card-header bg-white py-3 fw-semibold"><i className="bi bi-file-earmark-pdf-fill text-danger me-2" />Reports <span className="badge bg-danger ms-1">{reports.length}</span></div>
            {reports.length === 0 ? (
              <div className="card-body text-center text-muted py-4 small">No reports uploaded yet. The committee chair uploads reports from the member view.</div>
            ) : (
              <div className="list-group list-group-flush">
                {reports.map((r) => (
                  <div key={r.id} className="list-group-item d-flex justify-content-between align-items-center gap-2">
                    <div>
                      <div className="fw-semibold small">{r.title}</div>
                      <div className="text-muted" style={{ fontSize: ".72rem" }}>{r.originalName} · {r.firstName} {r.lastName} · {fmtDate(r.uploadedAt)}</div>
                    </div>
                    <div className="d-flex gap-1">
                      <a href={uploadUrl("committee_reports", r.filename) ?? "#"} target="_blank" rel="noopener" className="btn btn-sm btn-outline-secondary"><i className="bi bi-box-arrow-up-right" /></a>
                      <PostForm action={committeeViewAction} confirm="Delete this report?">
                        <input type="hidden" name="committee_id" value={id} />
                        <input type="hidden" name="action" value="delete_report" />
                        <input type="hidden" name="report_id" value={r.id} />
                        <button className="btn btn-sm btn-outline-danger"><i className="bi bi-trash" /></button>
                      </PostForm>
                    </div>
                  </div>
                ))}
              </div>
            )}
          </div>
        </div>

        <div className="col-lg-4">
          <div className="card shadow-sm mb-4">
            <div className="card-header bg-white py-3 fw-semibold"><i className="bi bi-person-plus me-2" />Add Member</div>
            <div className="card-body">
              <PostForm action={committeeViewAction}>
                <input type="hidden" name="committee_id" value={id} />
                <input type="hidden" name="action" value="add_member" />
                <div className="mb-2">
                  <select name="user_id" className="form-select form-select-sm" required defaultValue="">
                    <option value="" disabled>Select a member…</option>
                    {people.filter((p) => !inCommittee.has(p.id)).map((p) => (
                      <option key={p.id} value={p.id}>{p.firstName} {p.lastName} — {p.email ?? p.phone ?? "no contact"}</option>
                    ))}
                  </select>
                </div>
                <div className="row g-2 mb-3">
                  <div className="col-6">
                    <select name="member_role" className="form-select form-select-sm" defaultValue="member">
                      <option value="member">Member</option>
                      <option value="chair">Chair</option>
                    </select>
                  </div>
                  <div className="col-6">
                    <input type="date" name="joined_at" className="form-control form-control-sm" defaultValue={todayLagos()} />
                  </div>
                </div>
                <SubmitButton icon="bi-person-plus" className="btn btn-sm btn-primary w-100">Assign</SubmitButton>
              </PostForm>
            </div>
          </div>

          <div className="card shadow-sm">
            <div className="card-header bg-white py-3 fw-semibold"><i className="bi bi-pencil me-2" />Edit Details</div>
            <div className="card-body">
              <PostForm action={committeeViewAction}>
                <input type="hidden" name="committee_id" value={id} />
                <input type="hidden" name="action" value="edit" />
                <div className="mb-2">
                  <label className="form-label small fw-semibold">Name</label>
                  <input type="text" name="name" className="form-control form-control-sm" defaultValue={c.name} maxLength={255} required />
                </div>
                <div className="mb-2">
                  <label className="form-label small fw-semibold">Purpose</label>
                  <textarea name="purpose" className="form-control form-control-sm" rows={4} defaultValue={c.purpose ?? ""} />
                </div>
                <div className="row g-2 mb-3">
                  <div className="col-6">
                    <label className="form-label small fw-semibold">Start</label>
                    <input type="date" name="start_date" className="form-control form-control-sm" defaultValue={c.startDate} required />
                  </div>
                  <div className="col-6">
                    <label className="form-label small fw-semibold">End</label>
                    <input type="date" name="end_date" className="form-control form-control-sm" defaultValue={c.endDate ?? ""} />
                  </div>
                </div>
                <SubmitButton icon="bi-check2" className="btn btn-sm btn-outline-primary w-100">Save Changes</SubmitButton>
              </PostForm>
            </div>
          </div>
        </div>
      </div>
    </>
  );
}
