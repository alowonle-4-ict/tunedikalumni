import { desc, eq, sql } from "drizzle-orm";
import { getDb, schema } from "@/db";
import { requireRole } from "@/lib/auth";
import { fmtWall } from "@/lib/format";
import { Flash } from "@/components/Flash";
import { ActionForm, FileWithPreview } from "@/components/ActionForm";
import { PostForm } from "@/components/PostForm";
import { SubmitButton } from "@/components/forms";
import { createEvent, eventAction } from "../../community-actions";

export const metadata = { title: "Events" };

const BADGE = { upcoming: "primary", ongoing: "success", past: "secondary", cancelled: "danger" } as const;

export default async function AdminEventsPage() {
  await requireRole("admin");
  const db = await getDb();
  const E = schema.events;
  const U = schema.users;
  const rows = await db
    .select({ e: E, firstName: U.firstName, lastName: U.lastName, rsvps: sql<number>`(select count(*) from event_rsvps r where r.event_id = "events"."id")::int` })
    .from(E)
    .innerJoin(U, eq(U.id, E.createdBy))
    .orderBy(desc(E.eventDate));

  return (
    <>
      <div className="mb-4">
        <h4 className="fw-bold mb-1"><i className="bi bi-calendar-event-fill me-2 text-danger" />Events</h4>
        <p className="text-muted small mb-0">Create events and track RSVPs.</p>
      </div>
      <Flash />
      <div className="row g-4">
        <div className="col-lg-5">
          <div className="card shadow-sm">
            <div className="card-header bg-white fw-semibold py-3"><i className="bi bi-plus-circle me-2" />New Event</div>
            <div className="card-body">
              <ActionForm action={createEvent}>
                <div className="mb-3">
                  <label className="form-label fw-semibold">Title <span className="text-danger">*</span></label>
                  <input type="text" name="title" className="form-control" maxLength={255} required />
                </div>
                <div className="mb-3">
                  <label className="form-label fw-semibold">Description</label>
                  <textarea name="description" className="form-control" rows={4} />
                </div>
                <div className="mb-3">
                  <label className="form-label fw-semibold">Location</label>
                  <input type="text" name="location" className="form-control" maxLength={500} />
                </div>
                <div className="row g-2 mb-3">
                  <div className="col-sm-6">
                    <label className="form-label small fw-semibold">Starts <span className="text-danger">*</span></label>
                    <input type="datetime-local" name="event_date" className="form-control form-control-sm" required />
                  </div>
                  <div className="col-sm-6">
                    <label className="form-label small fw-semibold">Ends</label>
                    <input type="datetime-local" name="end_date" className="form-control form-control-sm" />
                  </div>
                </div>
                <div className="mb-3">
                  <label className="form-label fw-semibold">Image <span className="text-muted fw-normal">(optional)</span></label>
                  <FileWithPreview name="image" accept="image/jpeg,image/png,image/gif,image/webp" maxMB={4} />
                </div>
                <div className="row g-2 align-items-end mb-3">
                  <div className="col-6">
                    <div className="form-check">
                      <input className="form-check-input" type="checkbox" name="is_rsvp" id="is_rsvp" />
                      <label className="form-check-label" htmlFor="is_rsvp">Accept RSVPs</label>
                    </div>
                  </div>
                  <div className="col-6">
                    <label className="form-label small">Max RSVPs (blank = no limit)</label>
                    <input type="number" name="max_rsvp" min={1} className="form-control form-control-sm" />
                  </div>
                </div>
                <SubmitButton icon="bi-calendar-plus" className="btn btn-primary">Create Event</SubmitButton>
              </ActionForm>
            </div>
          </div>
        </div>
        <div className="col-lg-7">
          <div className="card shadow-sm">
            <div className="card-header bg-white fw-semibold py-3">
              All Events <span className="badge bg-secondary ms-1">{rows.length}</span>
            </div>
            {rows.length === 0 ? (
              <div className="card-body text-center text-muted py-5">No events yet.</div>
            ) : (
              <div className="table-responsive">
                <table className="table table-hover align-middle mb-0 small">
                  <thead className="table-light">
                    <tr>
                      <th>Event</th>
                      <th>Date</th>
                      <th>RSVP</th>
                      <th>Status</th>
                      <th />
                    </tr>
                  </thead>
                  <tbody>
                    {rows.map(({ e, rsvps, firstName, lastName }) => (
                      <tr key={e.id}>
                        <td>
                          <div className="fw-semibold">{e.title}</div>
                          <div className="text-muted" style={{ fontSize: ".75rem" }}>
                            {e.location ?? "—"} · by {firstName} {lastName}
                          </div>
                        </td>
                        <td className="text-nowrap">{fmtWall(e.eventDate, true)}</td>
                        <td>{e.isRsvp ? `${rsvps}${e.maxRsvp ? ` / ${e.maxRsvp}` : ""}` : "—"}</td>
                        <td>
                          <PostForm action={eventAction} className="d-flex gap-1">
                            <input type="hidden" name="action" value="change_status" />
                            <input type="hidden" name="event_id" value={e.id} />
                            <select name="status" defaultValue={e.status} className={`form-select form-select-sm border-${BADGE[e.status]}`} style={{ width: 112 }}>
                              <option value="upcoming">Upcoming</option>
                              <option value="ongoing">Ongoing</option>
                              <option value="past">Past</option>
                              <option value="cancelled">Cancelled</option>
                            </select>
                            <button className="btn btn-sm btn-outline-primary" title="Update status"><i className="bi bi-check2" /></button>
                          </PostForm>
                        </td>
                        <td>
                          <PostForm action={eventAction} confirm="Delete this event and its RSVPs?">
                            <input type="hidden" name="action" value="delete" />
                            <input type="hidden" name="event_id" value={e.id} />
                            <button className="btn btn-sm btn-outline-danger" title="Delete"><i className="bi bi-trash" /></button>
                          </PostForm>
                        </td>
                      </tr>
                    ))}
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
