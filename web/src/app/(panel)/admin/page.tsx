import Link from "next/link";
import { and, count, desc, eq, gte, sum } from "drizzle-orm";
import { getDb, schema } from "@/db";
import { requireRole } from "@/lib/auth";
import { rowsOf } from "@/lib/staff";
import { sql } from "drizzle-orm";
import { fmtDate, naira, ucfirst } from "@/lib/format";
import { Flash } from "@/components/Flash";
import { NewMembersChart, RevenueChart, StatusChart } from "@/components/staff/Charts";

export const metadata = { title: "Admin Dashboard" };

export default async function AdminDashboard() {
  await requireRole("admin");
  const db = await getDb();
  const { users, memberships, payments, committees } = schema;
  const sixMonthsAgo = new Date(Date.now() - 183 * 86400_000);
  const monthly = (table: "payments" | "users", value: "sum(amount)" | "count(*)") =>
    db.execute<{ month: string; total: string }>(sql`
      SELECT to_char(date_trunc('month', created_at AT TIME ZONE 'Africa/Lagos'), 'Mon YYYY') AS month, ${sql.raw(value)} AS total
      FROM ${sql.raw(table)}
      WHERE created_at >= ${sixMonthsAgo} ${sql.raw(table === "payments" ? "AND status = 'success'" : "")}
      GROUP BY date_trunc('month', created_at AT TIME ZONE 'Africa/Lagos') ORDER BY date_trunc('month', created_at AT TIME ZONE 'Africa/Lagos')`);

  const [[{ n: totalUsers }], [{ n: active }], [{ n: expired }], [{ n: pending }], [{ s: revenue }], [{ n: activeCommittees }], recent, byLocation, rev, newMem] =
    await Promise.all([
      db.select({ n: count() }).from(users),
      db.select({ n: count() }).from(memberships).where(eq(memberships.status, "active")),
      db.select({ n: count() }).from(memberships).where(eq(memberships.status, "expired")),
      db.select({ n: count() }).from(payments).where(and(eq(payments.status, "pending"), eq(payments.method, "offline"))),
      db.select({ s: sum(payments.amount) }).from(payments).where(eq(payments.status, "success")),
      db.select({ n: count() }).from(committees).where(eq(committees.status, "active")),
      db
        .select({ p: payments, firstName: users.firstName, lastName: users.lastName, email: users.email })
        .from(payments)
        .innerJoin(users, eq(users.id, payments.userId))
        .orderBy(desc(payments.createdAt))
        .limit(10),
      db.select({ code: memberships.locationCode, total: count() }).from(memberships).groupBy(memberships.locationCode).orderBy(desc(count())).limit(10),
      monthly("payments", "sum(amount)"),
      monthly("users", "count(*)"),
    ]);
  void gte;
  const revRows = rowsOf<{ month: string; total: string }>(rev);
  const memRows = rowsOf<{ month: string; total: string }>(newMem);

  return (
    <>
      <Flash />
      <div className="row g-3 mb-3">
        <Stat cls="" icon="blue bi-people-fill" label="Total Users" value={totalUsers.toLocaleString()} />
        <Stat cls="success" icon="green bi-award-fill" label="Active Members" value={active.toLocaleString()} />
        <Stat cls="accent" icon="orange bi-hourglass-split" label="Pending Approvals" value={pending.toLocaleString()} />
        <Stat cls="danger" icon="red bi-currency-exchange" label="Total Revenue" value={naira(revenue ?? 0)} small />
        <Stat cls="" icon="blue bi-people" label="Active Committees" value={activeCommittees.toLocaleString()} />
        <Stat cls="danger" icon="red bi-x-circle" label="Expired Members" value={expired.toLocaleString()} />
      </div>

      <div className="d-flex gap-2 mb-4 flex-wrap">
        <a href="/admin/export?type=members&format=csv" className="btn btn-outline-primary btn-sm"><i className="bi bi-download me-1" />Export Members</a>
        <a href="/admin/export?type=payments&format=csv&from=2000-01-01" className="btn btn-outline-success btn-sm"><i className="bi bi-download me-1" />Export Payments</a>
        <Link href="/admin/broadcast" className="btn btn-outline-warning btn-sm"><i className="bi bi-megaphone me-1" />Broadcast</Link>
        <Link href="/admin/audit-log" className="btn btn-outline-secondary btn-sm"><i className="bi bi-journal-text me-1" />Audit Log</Link>
      </div>

      {pending > 0 && (
        <div className="alert alert-warning d-flex align-items-center gap-2 mb-4">
          <i className="bi bi-exclamation-triangle-fill fs-5" />
          <div>
            <strong>{pending} offline payment(s)</strong> are awaiting your approval.{" "}
            <Link href="/admin/payments?filter=pending" className="alert-link ms-1">Review now →</Link>
          </div>
        </div>
      )}

      <div className="row g-4">
        <div className="col-lg-8">
          <div className="card">
            <div className="card-header bg-white d-flex align-items-center justify-content-between py-3">
              <h6 className="fw-bold mb-0"><i className="bi bi-cash-stack me-2" />Recent Payments</h6>
              <Link href="/admin/payments" className="btn btn-sm btn-outline-primary">View All</Link>
            </div>
            <div className="card-body p-0">
              {recent.length ? (
                <div className="table-responsive">
                  <table className="table table-custom mb-0">
                    <thead><tr><th>Member</th><th>Amount</th><th>Method</th><th>Status</th><th>Date</th></tr></thead>
                    <tbody>
                      {recent.map(({ p, firstName, lastName, email }) => (
                        <tr key={p.id}>
                          <td>
                            <div className="fw-semibold small">{firstName} {lastName}</div>
                            <div className="text-muted" style={{ fontSize: ".75rem" }}>{email}</div>
                          </td>
                          <td className="fw-semibold">{naira(p.amount)}</td>
                          <td><span className="badge bg-light text-dark text-capitalize">{p.method}</span></td>
                          <td><span className={`status-badge badge-${p.status}`}>{ucfirst(p.status)}</span></td>
                          <td className="text-muted small">{fmtDate(p.createdAt)}</td>
                        </tr>
                      ))}
                    </tbody>
                  </table>
                </div>
              ) : (
                <div className="text-center py-4 text-muted"><i className="bi bi-inbox" /> No payments yet.</div>
              )}
            </div>
          </div>
        </div>
        <div className="col-lg-4">
          <div className="card h-100">
            <div className="card-header bg-white py-3"><h6 className="fw-bold mb-0"><i className="bi bi-geo-alt-fill me-2" />Members by Location</h6></div>
            <div className="card-body p-0">
              {byLocation.length ? (
                <ul className="list-group list-group-flush">
                  {byLocation.map((r) => (
                    <li key={r.code} className="list-group-item d-flex justify-content-between align-items-center px-4">
                      <span className="fw-semibold small font-monospace">{r.code}</span>
                      <span className="badge rounded-pill" style={{ background: "var(--primary)" }}>{r.total}</span>
                    </li>
                  ))}
                </ul>
              ) : (
                <div className="text-center py-4 text-muted small">No membership data yet.</div>
              )}
            </div>
          </div>
        </div>
      </div>

      <div className="row g-4 mt-2">
        <ChartCard title="Revenue — Last 6 Months" icon="bi-bar-chart-fill text-success">
          <RevenueChart labels={revRows.map((r) => r.month)} data={revRows.map((r) => Math.round(Number(r.total) * 100) / 100)} />
        </ChartCard>
        <ChartCard title="New Registrations — Last 6 Months" icon="bi-person-plus-fill text-primary">
          <NewMembersChart labels={memRows.map((r) => r.month)} data={memRows.map((r) => Number(r.total))} />
        </ChartCard>
        <ChartCard title="Membership Status" icon="bi-pie-chart-fill text-info" center>
          <StatusChart active={active} expired={expired} other={Math.max(0, totalUsers - active - expired)} />
        </ChartCard>
      </div>
    </>
  );
}

function Stat({ cls, icon, label, value, small }: { cls: string; icon: string; label: string; value: string; small?: boolean }) {
  const [color, bi] = icon.split(" ");
  return (
    <div className="col-sm-6 col-xl-3">
      <div className={`stat-card ${cls}`}>
        <div className={`stat-icon ${color}`}><i className={`bi ${bi}`} /></div>
        <div>
          <div className="stat-label">{label}</div>
          <div className="stat-value" style={small ? { fontSize: "1.3rem" } : undefined}>{value}</div>
        </div>
      </div>
    </div>
  );
}

function ChartCard({ title, icon, center, children }: { title: string; icon: string; center?: boolean; children: React.ReactNode }) {
  return (
    <div className="col-lg-6">
      <div className="card">
        <div className="card-header bg-white py-3"><h6 className="fw-bold mb-0"><i className={`bi ${icon} me-2`} />{title}</h6></div>
        <div className={`card-body ${center ? "d-flex justify-content-center" : ""}`}>{children}</div>
      </div>
    </div>
  );
}
