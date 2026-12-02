import { desc, eq } from "drizzle-orm";
import { getDb, schema } from "@/db";
import { requireRole } from "@/lib/auth";
import { fmtDateTime, fmtWall, wallNow } from "@/lib/format";
import { Flash } from "@/components/Flash";
import { ActionForm } from "@/components/ActionForm";
import { PostForm } from "@/components/PostForm";
import { SubmitButton } from "@/components/forms";
import { createAnnouncement, deleteAnnouncement } from "../../community-actions";

export const metadata = { title: "Announcements" };

const BADGE = { urgent: "danger", important: "warning text-dark", normal: "secondary" } as const;

export default async function AdminAnnouncementsPage() {
  await requireRole("admin");
  const db = await getDb();
  const A = schema.announcements;
  const U = schema.users;
  const rows = await db.select({ a: A, firstName: U.firstName, lastName: U.lastName }).from(A).innerJoin(U, eq(U.id, A.createdBy)).orderBy(desc(A.createdAt));
  const now = wallNow();

  return (
    <>
      <div className="mb-4">
        <h4 className="fw-bold mb-1"><i className="bi bi-megaphone-fill me-2 text-warning" />Announcements</h4>
        <p className="text-muted small mb-0">Notices shown to every logged-in member.</p>
      </div>
      <Flash />
      <div className="row g-4">
        <div className="col-lg-5">
          <div className="card shadow-sm">
            <div className="card-header bg-white fw-semibold py-3"><i className="bi bi-plus-circle me-2" />New Announcement</div>
            <div className="card-body">
              <ActionForm action={createAnnouncement}>
                <div className="mb-3">
                  <label className="form-label fw-semibold">Title <span className="text-danger">*</span></label>
                  <input type="text" name="title" className="form-control" maxLength={255} required />
                </div>
                <div className="mb-3">
                  <label className="form-label fw-semibold">Body <span className="text-danger">*</span></label>
                  <textarea name="body" className="form-control" rows={5} required />
                </div>
                <div className="mb-3">
                  <label className="form-label fw-semibold">Priority</label>
                  <select name="priority" className="form-select" defaultValue="normal">
                    <option value="normal">Normal</option>
                    <option value="important">Important</option>
                    <option value="urgent">Urgent</option>
                  </select>
                </div>
                <div className="row g-2 mb-3">
                  <div className="col-sm-6">
                    <label className="form-label small fw-semibold">Publish at <span className="text-muted fw-normal">(optional)</span></label>
                    <input type="datetime-local" name="published_at" className="form-control form-control-sm" />
                  </div>
                  <div className="col-sm-6">
                    <label className="form-label small fw-semibold">Expires at <span className="text-muted fw-normal">(optional)</span></label>
                    <input type="datetime-local" name="expires_at" className="form-control form-control-sm" />
                  </div>
                  <div className="form-text">Lagos time. Leave blank to publish now and never expire.</div>
                </div>
                <SubmitButton icon="bi-send" className="btn btn-primary">Publish</SubmitButton>
              </ActionForm>
            </div>
          </div>
        </div>
        <div className="col-lg-7">
          <div className="card shadow-sm">
            <div className="card-header bg-white fw-semibold py-3">
              All Announcements <span className="badge bg-secondary ms-1">{rows.length}</span>
            </div>
            {rows.length === 0 ? (
              <div className="card-body text-center text-muted py-5">No announcements yet.</div>
            ) : (
              <div className="list-group list-group-flush">
                {rows.map(({ a, firstName, lastName }) => {
                  const scheduled = !!a.publishedAt && a.publishedAt > now;
                  const expired = !!a.expiresAt && a.expiresAt <= now;
                  return (
                    <div key={a.id} className="list-group-item py-3">
                      <div className="d-flex justify-content-between gap-2">
                        <div className="flex-grow-1" style={{ minWidth: 0 }}>
                          <div className="fw-semibold">
                            {a.title} <span className={`badge bg-${BADGE[a.priority]} ms-1`}>{a.priority}</span>
                            {scheduled && <span className="badge bg-info text-dark ms-1">Scheduled</span>}
                            {expired && <span className="badge bg-light text-muted border ms-1">Expired</span>}
                          </div>
                          <div className="small text-muted text-truncate">{a.body}</div>
                          <div className="small text-muted mt-1">
                            {firstName} {lastName} · {fmtDateTime(a.createdAt)}
                            {a.publishedAt && ` · Publishes ${fmtWall(a.publishedAt, true)}`}
                            {a.expiresAt && ` · Expires ${fmtWall(a.expiresAt, true)}`}
                          </div>
                        </div>
                        <PostForm action={deleteAnnouncement} confirm="Delete this announcement?">
                          <input type="hidden" name="announcement_id" value={a.id} />
                          <button className="btn btn-sm btn-outline-danger" title="Delete"><i className="bi bi-trash" /></button>
                        </PostForm>
                      </div>
                    </div>
                  );
                })}
              </div>
            )}
          </div>
        </div>
      </div>
    </>
  );
}
