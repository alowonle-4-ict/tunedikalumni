import Link from "next/link";
import { and, count, desc, eq, gt, isNull, lte, or, sql } from "drizzle-orm";
import { getDb, schema } from "@/db";
import { requireUser } from "@/lib/auth";
import { fmtDateTime, fmtWall, wallNow } from "@/lib/format";

export const metadata = { title: "Announcements" };

const PER_PAGE = 10;
const PRIORITY = {
  urgent: { badge: "danger", icon: "bi-exclamation-octagon-fill", border: "border-start border-danger border-4" },
  important: { badge: "warning", icon: "bi-exclamation-triangle-fill", border: "border-start border-warning border-4" },
  normal: { badge: "secondary", icon: "bi-info-circle-fill", border: "" },
} as const;

export default async function AnnouncementsPage({ searchParams }: { searchParams: Promise<{ page?: string }> }) {
  await requireUser();
  const page = Math.max(1, Number((await searchParams).page ?? 1) || 1);
  const A = schema.announcements;
  const U = schema.users;
  const now = wallNow();
  const visible = and(or(isNull(A.publishedAt), lte(A.publishedAt, now)), or(isNull(A.expiresAt), gt(A.expiresAt, now)));
  const db = await getDb();
  const [[{ n: total }], rows] = await Promise.all([
    db.select({ n: count() }).from(A).where(visible),
    db
      .select({ a: A, firstName: U.firstName, lastName: U.lastName })
      .from(A)
      .innerJoin(U, eq(U.id, A.createdBy))
      .where(visible)
      .orderBy(sql`case ${A.priority} when 'urgent' then 1 when 'important' then 2 else 3 end`, desc(A.createdAt))
      .limit(PER_PAGE)
      .offset((page - 1) * PER_PAGE),
  ]);
  const pages = Math.max(1, Math.ceil(total / PER_PAGE));

  return (
    <>
      <div className="mb-4">
        <h2 className="fw-bold mb-1"><i className="bi bi-megaphone-fill me-2 text-warning" />Announcements</h2>
        <p className="text-muted small mb-0">Official notices from the association</p>
      </div>
      {rows.length === 0 ? (
        <div className="card shadow-sm">
          <div className="card-body text-center py-5 text-muted">
            <i className="bi bi-megaphone fs-1" />
            <p className="mt-3 mb-0">No announcements at this time.</p>
          </div>
        </div>
      ) : (
        <div className="d-flex flex-column gap-3">
          {rows.map(({ a, firstName, lastName }) => {
            const p = PRIORITY[a.priority];
            return (
              <div key={a.id} className={`card shadow-sm ${p.border}`}>
                <div className="card-body">
                  <div className="d-flex justify-content-between align-items-start gap-2 mb-2">
                    <h5 className="fw-bold mb-0">{a.title}</h5>
                    <span className={`badge bg-${p.badge} text-nowrap`}>
                      <i className={`bi ${p.icon} me-1`} />
                      {a.priority[0].toUpperCase() + a.priority.slice(1)}
                    </span>
                  </div>
                  <p className="mb-3" style={{ whiteSpace: "pre-wrap" }}>{a.body}</p>
                  <div className="text-muted small d-flex flex-wrap gap-3">
                    <span><i className="bi bi-person me-1" />{firstName} {lastName}</span>
                    <span><i className="bi bi-clock me-1" />{fmtDateTime(a.createdAt)}</span>
                    {a.expiresAt && <span><i className="bi bi-hourglass-split me-1" />Expires {fmtWall(a.expiresAt)}</span>}
                  </div>
                </div>
              </div>
            );
          })}
        </div>
      )}
      {pages > 1 && (
        <nav className="mt-4">
          <ul className="pagination justify-content-center">
            {Array.from({ length: pages }, (_, i) => i + 1).map((p) => (
              <li key={p} className={`page-item ${p === page ? "active" : ""}`}>
                <Link className="page-link" href={`/announcements?page=${p}`}>{p}</Link>
              </li>
            ))}
          </ul>
        </nav>
      )}
    </>
  );
}
