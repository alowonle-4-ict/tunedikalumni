import Link from "next/link";
import { eq } from "drizzle-orm";
import { getDb, schema } from "@/db";
import { requireUser } from "@/lib/auth";
import { fmtDate } from "@/lib/format";
import { COMMITTEE_STATUS, committeeDuration, isStaffRole, listCommittees } from "@/lib/community";
import { Flash } from "@/components/Flash";
import { PostForm } from "@/components/PostForm";
import { committeeChairAction } from "../community-actions";

export const metadata = { title: "Committees" };

export default async function CommitteesPage() {
  const user = await requireUser();
  const staff = isStaffRole(user.role);
  const committees = await listCommittees(staff ? {} : { onlyFor: user.id });
  const db = await getDb();
  const M = schema.committeeMembers;
  const chairOf = new Set((await db.select({ id: M.committeeId, role: M.role }).from(M).where(eq(M.userId, user.id))).filter((r) => r.role === "chair").map((r) => r.id));

  return (
    <>
      <div className="mb-4">
        <h2 className="fw-bold mb-1"><i className="bi bi-people-fill me-2 text-primary" />Committees</h2>
        <p className="text-muted small mb-0">{staff ? "All committees and their members." : "Committees you serve on."}</p>
      </div>
      <Flash />
      {committees.length === 0 ? (
        <div className="card shadow-sm">
          <div className="card-body text-center py-5 text-muted">
            <i className="bi bi-people fs-1" />
            <p className="mt-3 mb-0">{staff ? "No committees have been created yet." : "You are not on any committee yet."}</p>
          </div>
        </div>
      ) : (
        <div className="row g-4">
          {committees.map((c) => {
            const meta = COMMITTEE_STATUS[c.status];
            const duration = committeeDuration(c.start_date, c.status !== "active" && c.end_date ? c.end_date : null);
            const chair = chairOf.has(c.id);
            return (
              <div key={c.id} className="col-md-6 col-xl-4">
                <div className="card shadow-sm h-100">
                  <div className="card-header bg-white py-3 d-flex justify-content-between align-items-start gap-2">
                    <h6 className="fw-bold mb-0">{c.name}</h6>
                    <span className={`badge bg-${meta.badge} text-nowrap`}>
                      <i className={`bi ${meta.icon} me-1`} />
                      {meta.label}
                    </span>
                  </div>
                  <div className="card-body d-flex flex-column">
                    {c.purpose && <p className="small text-muted mb-3">{c.purpose.length > 140 ? `${c.purpose.slice(0, 140)}…` : c.purpose}</p>}
                    <div className="small d-flex flex-column gap-1 mb-3">
                      <span><i className="bi bi-person-badge me-2 text-warning" />Chair: {c.chair_name ?? <em className="text-muted">Not assigned</em>}</span>
                      <span><i className="bi bi-people me-2 text-primary" />{c.member_count} member{c.member_count === 1 ? "" : "s"}</span>
                      <span><i className="bi bi-calendar3 me-2 text-muted" />{fmtDate(c.start_date)}{c.end_date ? ` — ${fmtDate(c.end_date)}` : ""}</span>
                      <span><i className="bi bi-hourglass-split me-2 text-muted" />{duration}</span>
                    </div>
                    <div className="mt-auto d-flex gap-2 flex-wrap">
                      <Link href={`/committees/${c.id}`} className="btn btn-sm btn-outline-primary">
                        <i className="bi bi-eye me-1" />
                        View
                      </Link>
                      {chair && c.status === "active" && (
                        <>
                          <PostForm action={committeeChairAction} confirm="Mark this committee as completed?">
                            <input type="hidden" name="committee_id" value={c.id} />
                            <input type="hidden" name="action" value="complete" />
                            <button className="btn btn-sm btn-outline-info"><i className="bi bi-flag me-1" />Complete</button>
                          </PostForm>
                          <PostForm action={committeeChairAction} confirm="Dissolve this committee? Members will no longer see it.">
                            <input type="hidden" name="committee_id" value={c.id} />
                            <input type="hidden" name="action" value="dissolve" />
                            <button className="btn btn-sm btn-outline-danger"><i className="bi bi-x-circle me-1" />Dissolve</button>
                          </PostForm>
                        </>
                      )}
                    </div>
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
