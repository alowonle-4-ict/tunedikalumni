import Link from "next/link";
import { asc, desc, eq, ilike, or, sql } from "drizzle-orm";
import { getDb, schema } from "@/db";
import { DUES_LABELS, DUES_PERIODS, feeSettings, getMembership } from "@/lib/membership";
import { fmtDate, fmtDateTime, naira, ucfirst } from "@/lib/format";
import { Flash } from "@/components/Flash";
import { manualClearanceAction } from "@/app/(panel)/actions";
import { ClearanceForm } from "./ClearanceForm";

const BADGE: Record<string, string> = { active: "success", expired: "danger", none: "secondary", pending: "warning" };

/** Manual payment clearance tool (admin/clear_payment.php, identical in financial/). */
export async function ClearPayment({ panel, search, userId }: { panel: "admin" | "financial"; search: string; userId: number }) {
  const db = await getDb();
  const U = schema.users;
  const M = schema.memberships;
  const base = `/${panel}/clear-payment`;
  const like = `%${search}%`;
  const members = search
    ? await db
        .select({
          id: U.id,
          firstName: U.firstName,
          lastName: U.lastName,
          email: U.email,
          membershipId: M.membershipId,
          memStatus: M.status,
          lastStatus: sql<string | null>`(SELECT p.status FROM payments p WHERE p.user_id = ${U.id} ORDER BY p.created_at DESC LIMIT 1)`,
        })
        .from(U)
        .leftJoin(M, eq(M.userId, U.id))
        .where(sql`${U.role} = 'member' AND (${or(ilike(U.firstName, like), ilike(U.lastName, like), ilike(U.email, like), ilike(sql`${U.firstName} || ' ' || ${U.lastName}`, like), ilike(M.membershipId, like))})`)
        .orderBy(asc(U.firstName), asc(U.lastName))
        .limit(30)
    : [];

  let selected: { user: typeof U.$inferSelect; membership: Awaited<ReturnType<typeof getMembership>>; recent: (typeof schema.payments.$inferSelect)[] } | null = null;
  if (userId > 0) {
    const [u] = await db.select().from(U).where(eq(U.id, userId)).limit(1);
    if (u && u.role === "member") {
      selected = {
        user: u,
        membership: await getMembership(u.id),
        recent: await db.select().from(schema.payments).where(eq(schema.payments.userId, u.id)).orderBy(desc(schema.payments.createdAt)).limit(10),
      };
    }
  }
  const fees = await feeSettings();

  return (
    <>
      <div className="d-flex align-items-center justify-content-between flex-wrap gap-2 mb-4">
        <h4 className="fw-bold mb-0"><i className="bi bi-shield-check me-2 text-success" />Manual Payment Clearance</h4>
      </div>
      <Flash />
      <div className="alert alert-info d-flex gap-2 align-items-start mb-4">
        <i className="bi bi-info-circle-fill fs-5 mt-1 flex-shrink-0" />
        <div className="small">
          Use this tool when a member&apos;s payment has been <strong>confirmed in the alumni bank account</strong> but the system has not automatically updated
          their membership — for example, a failed Paystack payment notification, a bank teller deposit, or a manually confirmed offline transfer. This will
          immediately activate or renew the member&apos;s membership.
        </div>
      </div>

      <div className="card mb-4">
        <div className="card-header bg-white py-3"><h6 className="fw-bold mb-0"><i className="bi bi-search me-2" />Step 1 — Find Member</h6></div>
        <div className="card-body">
          <form method="get" className="row g-2 align-items-end">
            <div className="col-sm-8 col-md-6">
              <label className="form-label small fw-semibold">Search by Name, Email, or Membership ID</label>
              <input type="text" name="search" className="form-control" placeholder="e.g. John Doe, john@mail.com, 08/TUN/LAG/0001" defaultValue={search} autoFocus />
            </div>
            <div className="col-auto">
              <button type="submit" className="btn btn-primary"><i className="bi bi-search me-1" />Search</button>
              {search && <Link href={base} className="btn btn-outline-secondary ms-1">Clear</Link>}
            </div>
          </form>
        </div>
      </div>

      {search && members.length > 0 && (
        <div className="card mb-4">
          <div className="card-header bg-white py-3"><h6 className="fw-bold mb-0">Search Results ({members.length})</h6></div>
          <div className="card-body p-0">
            <div className="table-responsive">
              <table className="table table-custom mb-0">
                <thead><tr><th>Member</th><th>Membership ID</th><th>Status</th><th>Last Payment</th><th>Action</th></tr></thead>
                <tbody>
                  {members.map((m) => {
                    const s = m.memStatus ?? "none";
                    return (
                      <tr key={m.id} className={m.id === userId ? "table-warning" : ""}>
                        <td>
                          <div className="fw-semibold small">{m.firstName} {m.lastName}</div>
                          <div className="text-muted" style={{ fontSize: ".75rem" }}>{m.email ?? "—"}</div>
                        </td>
                        <td>{m.membershipId ? <code className="small">{m.membershipId}</code> : <span className="text-muted small">Not assigned</span>}</td>
                        <td><span className={`badge bg-${BADGE[s] ?? "secondary"}`}>{s === "none" ? "No Membership" : ucfirst(s)}</span></td>
                        <td>{m.lastStatus ? <span className={`status-badge badge-${m.lastStatus}`}>{ucfirst(m.lastStatus)}</span> : <span className="text-muted small">None</span>}</td>
                        <td>
                          <Link href={`${base}?${new URLSearchParams({ search, user_id: String(m.id) })}`} className="btn btn-sm btn-outline-primary">
                            <i className="bi bi-pencil-square me-1" />Select
                          </Link>
                        </td>
                      </tr>
                    );
                  })}
                </tbody>
              </table>
            </div>
          </div>
        </div>
      )}
      {search && members.length === 0 && (
        <div className="alert alert-warning"><i className="bi bi-exclamation-triangle me-2" />No members found matching &quot;<strong>{search}</strong>&quot;.</div>
      )}

      {selected && (
        <div className="card border-primary">
          <div className="card-header bg-primary text-white py-3">
            <h6 className="fw-bold mb-0"><i className="bi bi-person-check-fill me-2" />Step 2 — Clear Payment for {selected.user.firstName} {selected.user.lastName}</h6>
          </div>
          <div className="card-body">
            <div className="row g-3 mb-4">
              <Info label="EMAIL" value={selected.user.email ?? "—"} />
              <Info label="MEMBERSHIP ID" value={selected.membership?.membershipId ?? "Not yet assigned"} mono />
              <div className="col-sm-6 col-lg-3">
                <div className="p-3 bg-light rounded">
                  <div className="small text-muted fw-semibold">CURRENT STATUS</div>
                  {(() => {
                    const s: string = selected.membership?.status ?? "none";
                    return <span className={`badge bg-${BADGE[s]} mt-1`}>{s === "none" ? "No Membership" : ucfirst(s as string)}</span>;
                  })()}
                </div>
              </div>
              <Info label="EXPIRY DATE" value={selected.membership ? fmtDate(selected.membership.membershipExpiryDate) : "—"} />
            </div>

            {selected.membership?.status === "active" && (
              <div className="alert alert-warning d-flex gap-2 mb-4">
                <i className="bi bi-exclamation-triangle-fill flex-shrink-0 mt-1" />
                <div className="small">
                  This member&apos;s membership is <strong>currently active</strong> (expires {fmtDate(selected.membership.membershipExpiryDate)}). Clearing a payment now will{" "}
                  <strong>reset</strong> their membership to start today for the selected period.
                </div>
              </div>
            )}

            {selected.recent.length > 0 && (
              <>
                <h6 className="fw-semibold mb-2 mt-3">Recent Payment History</h6>
                <div className="table-responsive mb-4">
                  <table className="table table-sm table-bordered mb-0" style={{ fontSize: ".82rem" }}>
                    <thead className="table-light"><tr><th>Date</th><th>Amount</th><th>Method</th><th>Reference</th><th>Status</th></tr></thead>
                    <tbody>
                      {selected.recent.map((rp) => (
                        <tr key={rp.id}>
                          <td>{fmtDateTime(rp.createdAt)}</td>
                          <td>{naira(rp.amount)}</td>
                          <td><span className="badge bg-light text-dark text-capitalize">{rp.method}</span></td>
                          <td><code style={{ fontSize: ".7rem" }}>{rp.reference ?? "—"}</code></td>
                          <td><span className={`status-badge badge-${rp.status}`}>{ucfirst(rp.status)}</span></td>
                        </tr>
                      ))}
                    </tbody>
                  </table>
                </div>
              </>
            )}

            <hr />
            <h6 className="fw-semibold mb-3"><i className="bi bi-pen-fill me-2 text-primary" />Enter Payment Details to Clear</h6>
            <ClearanceForm
              action={manualClearanceAction}
              userId={selected.user.id}
              back={base}
              registrationFee={fees.registrationFee}
              periods={DUES_PERIODS.map((p) => ({ value: p, label: DUES_LABELS[p], amount: fees.periodAmounts[p] }))}
              isActive={selected.membership?.status === "active"}
              cancelHref={search ? `${base}?search=${encodeURIComponent(search)}` : base}
            />
          </div>
        </div>
      )}
    </>
  );
}

function Info({ label, value, mono }: { label: string; value: string; mono?: boolean }) {
  return (
    <div className="col-sm-6 col-lg-3">
      <div className="p-3 bg-light rounded">
        <div className="small text-muted fw-semibold">{label}</div>
        <div className={`fw-bold small ${mono ? "font-monospace" : ""}`}>{value}</div>
      </div>
    </div>
  );
}
