import Link from "next/link";
import { and, count, desc, eq, sum } from "drizzle-orm";
import { getDb, schema } from "@/db";
import { requireRole } from "@/lib/auth";
import { fmtDate, naira, ucfirst } from "@/lib/format";
import { Flash } from "@/components/Flash";

export const metadata = { title: "Finance Dashboard" };

export default async function FinanceDashboard() {
  await requireRole("financial_secretary", "admin");
  const db = await getDb();
  const P = schema.payments;
  const [[{ s: collected }], [{ n: pending }], [{ n: online }], [{ n: offline }], recent] = await Promise.all([
    db.select({ s: sum(P.amount) }).from(P).where(eq(P.status, "success")),
    db.select({ n: count() }).from(P).where(and(eq(P.status, "pending"), eq(P.method, "offline"))),
    db.select({ n: count() }).from(P).where(and(eq(P.status, "success"), eq(P.method, "paystack"))),
    db.select({ n: count() }).from(P).where(and(eq(P.status, "success"), eq(P.method, "offline"))),
    db.select({ p: P, f: schema.users.firstName, l: schema.users.lastName }).from(P).innerJoin(schema.users, eq(schema.users.id, P.userId)).orderBy(desc(P.createdAt)).limit(10),
  ]);
  const cards = [
    { cls: "success", icon: "green bi-currency-exchange", label: "Total Collected", value: naira(collected ?? 0), small: true },
    { cls: "accent", icon: "orange bi-hourglass-split", label: "Pending Approvals", value: String(pending) },
    { cls: "", icon: "blue bi-credit-card", label: "Online (Paystack)", value: String(online) },
    { cls: "danger", icon: "red bi-bank", label: "Offline (Bank)", value: String(offline) },
  ];
  return (
    <>
      <h4 className="fw-bold mb-4"><i className="bi bi-speedometer2 me-2" />Finance Dashboard</h4>
      <Flash />
      {pending > 0 && (
        <div className="alert alert-warning d-flex align-items-center gap-2 mb-4">
          <i className="bi bi-exclamation-triangle-fill" />
          <strong>{pending} receipt(s)</strong> awaiting verification.
          <Link href="/financial/payments?filter=pending" className="alert-link ms-1">Review →</Link>
        </div>
      )}
      <div className="row g-3 mb-4">
        {cards.map((c) => {
          const [color, bi] = c.icon.split(" ");
          return (
            <div className="col-sm-6 col-xl-3" key={c.label}>
              <div className={`stat-card ${c.cls}`}>
                <div className={`stat-icon ${color}`}><i className={`bi ${bi}`} /></div>
                <div>
                  <div className="stat-label">{c.label}</div>
                  <div className="stat-value" style={c.small ? { fontSize: "1.3rem" } : undefined}>{c.value}</div>
                </div>
              </div>
            </div>
          );
        })}
      </div>
      <div className="card">
        <div className="card-header bg-white d-flex align-items-center justify-content-between py-3">
          <h6 className="fw-bold mb-0"><i className="bi bi-cash-stack me-2" />Recent Payments</h6>
          <Link href="/financial/payments?filter=all" className="btn btn-sm btn-outline-primary">View All</Link>
        </div>
        <div className="card-body p-0">
          <div className="table-responsive">
            <table className="table table-custom mb-0">
              <thead><tr><th>Member</th><th>Amount</th><th>Method</th><th>Status</th><th>Date</th></tr></thead>
              <tbody>
                {recent.length === 0 ? (
                  <tr><td colSpan={5} className="text-center text-muted py-4">No payments yet.</td></tr>
                ) : (
                  recent.map(({ p, f, l }) => (
                    <tr key={p.id}>
                      <td className="fw-semibold small">{f} {l}</td>
                      <td className="fw-semibold">{naira(p.amount)}</td>
                      <td><span className="badge bg-light text-dark text-capitalize">{p.method}</span></td>
                      <td><span className={`status-badge badge-${p.status}`}>{ucfirst(p.status)}</span></td>
                      <td className="text-muted small">{fmtDate(p.createdAt)}</td>
                    </tr>
                  ))
                )}
              </tbody>
            </table>
          </div>
        </div>
      </div>
    </>
  );
}
