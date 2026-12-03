import { asc, eq, ne, sql } from "drizzle-orm";
import { getDb, schema } from "@/db";
import { requireUser } from "@/lib/auth";
import { fmtWall } from "@/lib/format";
import { uploadUrl } from "@/lib/uploads";
import { Flash } from "@/components/Flash";
import { PostForm } from "@/components/PostForm";
import { SubmitButton } from "@/components/forms";
import { rsvpAction } from "../community-actions";

export const metadata = { title: "Events" };

const STATUS = {
  upcoming: { badge: "primary", icon: "bi-calendar-event" },
  ongoing: { badge: "success", icon: "bi-broadcast" },
  past: { badge: "secondary", icon: "bi-calendar-check" },
  cancelled: { badge: "danger", icon: "bi-x-circle" },
} as const;

export default async function EventsPage() {
  const user = await requireUser();
  const db = await getDb();
  const E = schema.events;
  const R = schema.eventRsvps;
  const [events, mine] = await Promise.all([
    db
      .select({ e: E, rsvpCount: sql<number>`(select count(*) from event_rsvps r where r.event_id = "events"."id")::int` })
      .from(E)
      .where(ne(E.status, "cancelled"))
      .orderBy(sql`case ${E.status} when 'ongoing' then 1 when 'upcoming' then 2 else 3 end`, asc(E.eventDate)),
    db.select({ eventId: R.eventId }).from(R).where(eq(R.userId, user.id)),
  ]);
  const myRsvps = new Set(mine.map((r) => r.eventId));

  return (
    <>
      <div className="mb-4">
        <h2 className="fw-bold mb-1"><i className="bi bi-calendar-event-fill me-2 text-danger" />Events</h2>
        <p className="text-muted small mb-0">Upcoming and past alumni events</p>
      </div>
      <Flash />
      {events.length === 0 ? (
        <div className="card shadow-sm">
          <div className="card-body text-center py-5 text-muted">
            <i className="bi bi-calendar-x fs-1" />
            <p className="mt-3 mb-0">No events scheduled yet.</p>
          </div>
        </div>
      ) : (
        <div className="row g-4">
          {events.map(({ e, rsvpCount }) => {
            const cfg = STATUS[e.status];
            const going = myRsvps.has(e.id);
            const full = !!e.maxRsvp && rsvpCount >= e.maxRsvp;
            const canRsvp = e.isRsvp && e.status === "upcoming";
            const img = uploadUrl("events", e.image);
            return (
              <div key={e.id} className="col-md-6 col-xl-4">
                <div className="card shadow-sm h-100">
                  {img && (
                    // eslint-disable-next-line @next/next/no-img-element
                    <img src={img} alt="" className="card-img-top" style={{ height: 160, objectFit: "cover" }} />
                  )}
                  <div className="card-body d-flex flex-column">
                    <div className="d-flex justify-content-between align-items-start mb-2">
                      <span className={`badge bg-${cfg.badge}`}>
                        <i className={`bi ${cfg.icon} me-1`} />
                        {e.status[0].toUpperCase() + e.status.slice(1)}
                      </span>
                      {canRsvp && (
                        <small className="text-muted">
                          {rsvpCount}
                          {e.maxRsvp ? ` / ${e.maxRsvp}` : ""} RSVP
                        </small>
                      )}
                    </div>
                    <h5 className="fw-bold">{e.title}</h5>
                    <div className="text-muted small mb-2">
                      <i className="bi bi-calendar3 me-1" />
                      {fmtWall(e.eventDate)}
                      {e.endDate ? ` — ${fmtWall(e.endDate)}` : ""}
                    </div>
                    {e.location && (
                      <div className="text-muted small mb-2">
                        <i className="bi bi-geo-alt me-1" />
                        {e.location}
                      </div>
                    )}
                    {e.description && (
                      <p className="text-muted small flex-grow-1" style={{ whiteSpace: "pre-wrap" }}>
                        {e.description.length > 160 ? `${e.description.slice(0, 160)}...` : e.description}
                      </p>
                    )}
                    {canRsvp ? (
                      <PostForm action={rsvpAction} className="mt-auto pt-2">
                        <input type="hidden" name="event_id" value={e.id} />
                        {going ? (
                          <SubmitButton icon="bi-x-circle" className="btn btn-outline-danger btn-sm w-100">Cancel RSVP</SubmitButton>
                        ) : full ? (
                          <button type="button" className="btn btn-secondary btn-sm w-100" disabled>Fully Booked</button>
                        ) : (
                          <SubmitButton icon="bi-check-circle" className="btn btn-primary btn-sm w-100">RSVP for this Event</SubmitButton>
                        )}
                      </PostForm>
                    ) : (
                      going &&
                      e.status !== "past" && (
                        <div className="mt-auto pt-2">
                          <span className="badge bg-success w-100 py-2">
                            <i className="bi bi-check-circle me-1" />
                            You are attending
                          </span>
                        </div>
                      )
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
