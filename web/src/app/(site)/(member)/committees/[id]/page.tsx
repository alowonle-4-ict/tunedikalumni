import Link from "next/link";
import { redirect } from "next/navigation";
import { eq } from "drizzle-orm";
import { getDb, schema } from "@/db";
import { requireUser } from "@/lib/auth";
import { fmtDate } from "@/lib/format";
import { uploadUrl } from "@/lib/uploads";
import { COMMITTEE_STATUS, committeeDuration, committeeMembersOf, committeeReportsOf, isStaffRole } from "@/lib/community";
import { Flash } from "@/components/Flash";
import { PostForm } from "@/components/PostForm";
import { SubmitButton } from "@/components/forms";
import { FileWithPreview } from "@/components/ActionForm";
import { committeeChairAction, uploadCommitteeReport } from "../../community-actions";

export const metadata = { title: "Committee" };

export default async function CommitteeDetailPage({ params }: { params: Promise<{ id: string }> }) {
  const user = await requireUser();
  const id = Number((await params).id) || 0;
  const db = await getDb();
  const [committee] = await db.select().from(schema.committees).where(eq(schema.committees.id, id)).limit(1);
  // PHP flashed these messages; an unknown/forbidden committee just goes back to the list here.
  if (!committee) redirect("/committees");
  const staff = isStaffRole(user.role);
  const members = await committeeMembersOf(id);
  const me = members.find((m) => m.userId === user.id);
  if (!staff && (!me || committee.status === "dissolved")) redirect("/committees");
  const isChair = me?.role === "chair";
  const reports = await committeeReportsOf(id);
  const meta = COMMITTEE_STATUS[committee.status];
  const duration = committeeDuration(committee.startDate, committee.status !== "active" && committee.endDate ? committee.endDate : null);

  return (
    <>
      <Link href="/committees" className="text-decoration-none text-muted small">
        <i className="bi bi-arrow-left me-1" />
        All Committees
      </Link>
      <div className="d-flex align-items-center justify-content-between flex-wrap gap-3 mt-2 mb-4">
        <div>
          <h2 className="fw-bold mb-1">{committee.name}</h2>
          <span className={`badge bg-${meta.badge} fs-6`}>
            <i className={`bi ${meta.icon} me-1`} />
            {meta.label}
          </span>
        </div>
        {user.role === "admin" && (
          <Link href={`/admin/committees/${id}`} className="btn btn-sm btn-outline-secondary">
            <i className="bi bi-gear me-1" />
            Admin View
          </Link>
        )}
      </div>
      <Flash />
      <div className="row g-4">
        <div className="col-lg-8">
          {committee.purpose && (
            <div className="card shadow-sm mb-4">
              <div className="card-header bg-white py-3"><h6 className="fw-bold mb-0"><i className="bi bi-file-text me-2" />Mandate</h6></div>
              <div className="card-body"><p className="mb-0" style={{ whiteSpace: "pre-wrap" }}>{committee.purpose}</p></div>
            </div>
          )}

          <div className="card shadow-sm mb-4">
            <div className="card-header bg-white py-3 d-flex align-items-center justify-content-between">
              <h6 className="fw-bold mb-0">
                <i className="bi bi-file-earmark-pdf-fill text-danger me-2" />
                Committee Reports <span className="badge bg-danger ms-1">{reports.length}</span>
              </h6>
              {isChair && (
                <button className="btn btn-sm btn-danger" data-bs-toggle="collapse" data-bs-target="#uploadReport">
                  <i className="bi bi-upload me-1" />
                  Upload Report
                </button>
              )}
            </div>
            {isChair && (
              <div className="collapse border-bottom" id="uploadReport">
                <form action={uploadCommitteeReport} className="p-3 bg-light">
                  <input type="hidden" name="committee_id" value={id} />
                  <div className="mb-2">
                    <label className="form-label small fw-semibold">Report title <span className="text-danger">*</span></label>
                    <input type="text" name="report_title" className="form-control form-control-sm" maxLength={255} required placeholder="e.g. Q3 Progress Report" />
                  </div>
                  <div className="mb-2">
                    <label className="form-label small fw-semibold">File (PDF or image, max 4 MB) <span className="text-danger">*</span></label>
                    <FileWithPreview name="report_file" accept="application/pdf,image/jpeg,image/png,image/gif" maxMB={4} required className="form-control form-control-sm" />
                  </div>
                  <SubmitButton icon="bi-upload" className="btn btn-sm btn-danger">Upload</SubmitButton>
                </form>
              </div>
            )}
            {reports.length === 0 ? (
              <div className="card-body text-center py-4 text-muted">
                <i className="bi bi-file-earmark-x fs-2" />
                <p className="small mt-2 mb-0">No reports uploaded yet.</p>
              </div>
            ) : (
              <div className="list-group list-group-flush">
                {reports.map((r) => (
                  <div key={r.id} className="list-group-item py-3 d-flex align-items-center justify-content-between gap-2">
                    <div>
                      <div className="fw-semibold small"><i className="bi bi-file-earmark-pdf text-danger me-1" />{r.title}</div>
                      <div className="text-muted" style={{ fontSize: ".72rem" }}>Uploaded by {r.firstName} {r.lastName} · {fmtDate(r.uploadedAt)}</div>
                    </div>
                    <a href={uploadUrl("committee_reports", r.filename) ?? "#"} target="_blank" rel="noopener" className="btn btn-sm btn-outline-danger flex-shrink-0">
                      <i className="bi bi-download me-1" />
                      Open
                    </a>
                  </div>
                ))}
              </div>
            )}
          </div>

          <div className="card shadow-sm">
            <div className="card-header bg-white py-3">
              <h6 className="fw-bold mb-0"><i className="bi bi-people-fill me-2" />Members <span className="badge bg-primary ms-1">{members.length}</span></h6>
            </div>
            {members.length === 0 ? (
              <div className="card-body text-center py-4 text-muted"><i className="bi bi-person-x fs-2" /><p className="small mt-2 mb-0">No members assigned.</p></div>
            ) : (
              <div className="list-group list-group-flush">
                {members.map((m) => (
                  <div key={m.id} className="list-group-item py-3 d-flex align-items-center justify-content-between gap-2">
                    <div>
                      <div className="fw-semibold">
                        <i className={`bi ${m.role === "chair" ? "bi-person-badge-fill text-warning" : "bi-person text-muted"} me-1`} />
                        {m.firstName} {m.lastName}
                        {m.userId === user.id && <span className="badge bg-primary ms-1 small">You</span>}
                      </div>
                      <div className="text-muted small mt-1">{[m.department, m.graduationYear && `Class of ${m.graduationYear}`, m.state].filter(Boolean).join(" · ")}</div>
                    </div>
                    <div className="text-end flex-shrink-0">
                      <span className={`badge bg-${m.role === "chair" ? "warning text-dark" : "secondary"}`}>{m.role === "chair" ? "Chair" : "Member"}</span>
                      <div className="text-muted mt-1" style={{ fontSize: ".7rem" }}>Since {fmtDate(m.joinedAt)}</div>
                    </div>
                  </div>
                ))}
              </div>
            )}
          </div>
        </div>

        <div className="col-lg-4">
          <div className="card shadow-sm mb-3">
            <div className="card-header bg-white py-2"><h6 className="fw-bold mb-0 small">Summary</h6></div>
            <div className="card-body">
              {[
                ["Start Date", fmtDate(committee.startDate)],
                ["End Date", committee.endDate ? fmtDate(committee.endDate) : "Ongoing"],
                ["Duration", duration],
                ["Members", String(members.length)],
                ["Reports", String(reports.length)],
              ].map(([k, v]) => (
                <div key={k} className="d-flex justify-content-between small py-2 border-bottom">
                  <span className="text-muted">{k}</span>
                  <span className="fw-semibold">{v}</span>
                </div>
              ))}
            </div>
          </div>
          {isChair && committee.status === "active" && (
            <div className="card shadow-sm border-warning">
              <div className="card-header bg-warning-subtle py-2"><h6 className="fw-bold mb-0 small"><i className="bi bi-person-badge-fill me-1" />Chair Actions</h6></div>
              <div className="card-body d-grid gap-2">
                <PostForm action={committeeChairAction} confirm="Mark this committee as completed?">
                  <input type="hidden" name="committee_id" value={id} />
                  <input type="hidden" name="from" value="detail" />
                  <input type="hidden" name="action" value="complete" />
                  <button className="btn btn-sm btn-outline-info w-100"><i className="bi bi-flag me-1" />Mark as Completed</button>
                </PostForm>
                <PostForm action={committeeChairAction} confirm="Dissolve this committee? Members will no longer see it.">
                  <input type="hidden" name="committee_id" value={id} />
                  <input type="hidden" name="from" value="detail" />
                  <input type="hidden" name="action" value="dissolve" />
                  <button className="btn btn-sm btn-outline-danger w-100"><i className="bi bi-x-circle me-1" />Dissolve Committee</button>
                </PostForm>
              </div>
            </div>
          )}
        </div>
      </div>
    </>
  );
}
