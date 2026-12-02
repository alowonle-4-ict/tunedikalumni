import Link from "next/link";
import { and, desc, eq, gte, lte, sql } from "drizzle-orm";
import { getDb, schema } from "@/db";
import { requireRole } from "@/lib/auth";
import { periodSummary, reportRange } from "@/lib/reports";
import { rowsOf } from "@/lib/staff";
import { fmtDate, naira, ucfirst } from "@/lib/format";

export const metadata = { title: "Financial Reports" };

export default async function FinancialReport({ searchParams }: { searchParams: Promise<{ from?: string; to?: string }> }) {
  await requireRole("financial_secretary", "admin");
  const { from, to, start, end } = reportRange(await searchParams);
  const db = await getDb();
  const P = schema.payments;
  const [s, monthlyRaw, details] = await Promise.all([
    periodSummary(start, end),
    db.execute<{ month: string; revenue: string; txns: number }>(sql`
      SELECT to_char(created_at AT TIME ZONE 'Africa/Lagos', 'YYYY-MM') AS month,
             coalesce(sum(amount) FILTER (WHERE status = 'success'), 0) AS revenue,
             count(*) FILTER (WHERE status = 'success')::int AS txns
      FROM payments GROUP BY 1 ORDER BY 1 DESC LIMIT 12`),
    db
      .select({ p: P, f: schema.users.firstName, l: schema.users.lastName, email: schema.users.email, mid: schema.memberships.membershipId })
      .from(P)
      .innerJoin(schema.users, eq(schema.users.id, P.userId))
      .leftJoin(schema.memberships, eq(schema.memberships.userId, P.userId))
      .where(and(gte(P.createdAt, start), lte(P.createdAt, end)))
      .orderBy(desc(P.createdAt)),
  ]);
  const monthly = rowsOf<{ month: string; revenue: string; txns: number }>(monthlyRaw);
  const q = `from=${encodeURIComponent(from)}&to=${encodeURIComponent(to)}`;
  return (
    <>
      <div className="d-flex align-items-center justify-content-between flex-wrap gap-2 mb-4">
        <h4 className="fw-bold mb-0"><i className="bi bi-bar-chart-fill me-2" />Financial Reports</h4>
        <div className="d-flex gap-2 flex-wrap">
          <a href={`/financial/export?type=payments&${q}`} className="btn btn-success btn-sm"><i className="bi bi-file-earmark-excel me-1" />Export Payments</a>
          <a href="/financial/export?type=members" className="btn btn-outline-success btn-sm"><i className="bi bi-people me-1" />Export Members</a>
          <a href={`/financial/export?type=donations&${q}`} className="btn btn-outline-success btn-sm"><i className="bi bi-heart me-1" />Export Donations</a>
        </div>
      </div>
      <div className="card mb-4">
        <div className="card-body">
          <form method="get" className="row g-2 align-items-end">
            <div className="col-sm-4 col-md-3">
              <label className="form-label small fw-semibold">From Date</label>
              <input type="date" name="from" className="form-control form-control-sm" defaultValue={from} />
            </div>
            <div className="col-sm-4 col-md-3">
              <label className="form-label small fw-semibold">To Date</label>
              <input type="date" name="to" className="form-control form-control-sm" defaultValue={to} />
            </div>
            <div className="col-auto">
              <button type="submit" className="btn btn-primary btn-sm">Apply</button>{" "}
              <Link href="/financial/report" className="btn btn-outline-secondary btn-sm">Reset</Link>
            </div>
          </form>
        </div>
      </div>
      <div className="row g-3 mb-4">
        {[
          ["Total Revenue", naira(s.revenue), "success", "green bi-currency-exchange"],
          ["Online (Paystack)", naira(s.online), "", "blue bi-credit-card"],
          ["Offline / Manual", naira(s.offline), "accent", "orange bi-bank"],
          ["Pending / Rejected", `${s.pending} / ${s.rejected}`, "danger", "red bi-hourglass-split"],
        ].map(([label, value, cls, icon]) => {
          const [color, bi] = icon.split(" ");
          return (
            <div className="col-sm-6 col-lg-3" key={label}>
              <div className={`stat-card ${cls}`}>
                <div className={`stat-icon ${color}`}><i className={`bi ${bi}`} /></div>
                <div><div className="stat-label">{label}</div><div className="fw-bold">{value}</div></div>
              </div>
            </div>
          );
        })}
      </div>
      <div className="row g-4">
        <div className="col-lg-4">
          <div className="card h-100">
            <div className="card-header bg-white py-3"><h6 className="fw-bold mb-0">Monthly Breakdown (last 12 months)</h6></div>
            <div className="card-body p-0">
              <table className="table table-sm mb-0">
                <thead><tr><th>Month</th><th>Revenue</th><th>Txns</th></tr></thead>
                <tbody>
                  {monthly.map((m) => (
                    <tr key={m.month}><td>{m.month}</td><td>{naira(m.revenue)}</td><td>{m.txns}</td></tr>
                  ))}
                  {monthly.length === 0 && <tr><td colSpan={3} className="text-center text-muted py-3">No data yet.</td></tr>}
                </tbody>
              </table>
            </div>
          </div>
        </div>
        <div className="col-lg-8">
          <div className="card">
            <div className="card-header bg-white py-3"><h6 className="fw-bold mb-0">Transactions {from} to {to} ({details.length})</h6></div>
            <div className="card-body p-0">
              <div className="table-responsive">
                <table className="table table-custom mb-0">
                  <thead><tr><th>Member</th><th>Membership ID</th><th>Amount</th><th>Method</th><th>Status</th><th>Date</th></tr></thead>
                  <tbody>
                    {details.map(({ p, f, l, email, mid }) => (
                      <tr key={p.id}>
                        <td><div className="fw-semibold small">{f} {l}</div><div className="text-muted" style={{ fontSize: ".75rem" }}>{email}</div></td>
                        <td><code className="small">{mid ?? "—"}</code></td>
                        <td className="fw-semibold">{naira(p.amount)}</td>
                        <td><span className="badge bg-light text-dark text-capitalize">{p.method}</span></td>
                        <td><span className={`status-badge badge-${p.status}`}>{ucfirst(p.status)}</span></td>
                        <td className="text-muted small">{fmtDate(p.createdAt)}</td>
                      </tr>
                    ))}
                    {details.length === 0 && <tr><td colSpan={6} className="text-center text-muted py-4">No transactions in this period.</td></tr>}
                  </tbody>
                </table>
              </div>
            </div>
          </div>
        </div>
      </div>
    </>
  );
}
