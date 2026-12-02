import Link from "next/link";
import { count, desc, eq } from "drizzle-orm";
import { getDb, schema } from "@/db";
import { requireRole } from "@/lib/auth";
import { daysUntil, fmtDate, ucfirst } from "@/lib/format";

export const metadata = { title: "Memberships" };

const CFG = {
  active: { icon: "bi-check-circle-fill", label: "Active", card: "success", color: "green" },
  pending: { icon: "bi-clock-fill", label: "Pending", card: "accent", color: "orange" },
  expired: { icon: "bi-x-circle-fill", label: "Expired", card: "danger", color: "red" },
} as const;

export default async function MembershipsPage({ searchParams }: { searchParams: Promise<{ status?: string }> }) {
  await requireRole("admin");
  const status = (await searchParams).status ?? "";
  const db = await getDb();
  const M = schema.memberships;
  const U = schema.users;
  const valid = status in CFG ? (status as keyof typeof CFG) : null;
  const [rows, stats] = await Promise.all([
    db
      .select({ m: M, f: U.firstName, l: U.lastName, email: U.email, state: U.state, country: U.country, dept: U.department, year: U.graduationYear })
      .from(M)
      .innerJoin(U, eq(U.id, M.userId))
      .where(valid ? eq(M.status, valid) : undefined)
      .orderBy(desc(M.createdAt)),
    db.select({ status: M.status, n: count() }).from(M).groupBy(M.status),
  ]);
  const statOf = (k: string) => stats.find((s) => s.status === k)?.n ?? 0;
  return (
    <>
      <div className="d-flex align-items-center justify-content-between flex-wrap gap-2 mb-4">
        <h4 className="fw-bold mb-0"><i className="bi bi-award-fill me-2" />Memberships ({rows.length})</h4>
        {valid && <Link href="/admin/memberships" className="btn btn-outline-secondary btn-sm">Show all</Link>}
      </div>
      <div className="row g-3 mb-4">
        {(Object.keys(CFG) as (keyof typeof CFG)[]).map((k) => (
          <div className="col-sm-4" key={k}>
            <Link href={`?status=${k}`} className="text-decoration-none">
              <div className={`stat-card ${CFG[k].card}`}>
                <div className={`stat-icon ${CFG[k].color}`}><i className={`bi ${CFG[k].icon}`} /></div>
                <div><div className="stat-label">{CFG[k].label}</div><div className="stat-value">{statOf(k).toLocaleString()}</div></div>
              </div>
            </Link>
          </div>
        ))}
      </div>
      <div className="card">
        <div className="card-body p-0">
          <div className="table-responsive">
            <table className="table table-custom mb-0">
              <thead><tr><th>Membership ID</th><th>Member</th><th>Location</th><th>Department</th><th>Class</th><th>Status</th><th>Start</th><th>Expiry</th></tr></thead>
              <tbody>
                {rows.length === 0 && <tr><td colSpan={8} className="text-center text-muted py-4">No memberships found.</td></tr>}
                {rows.map(({ m, f, l, email, state, country, dept, year }) => (
                  <tr key={m.id}>
                    <td><code className="fw-bold small">{m.membershipId}</code></td>
                    <td><div className="fw-semibold small">{f} {l}</div><div className="text-muted" style={{ fontSize: ".75rem" }}>{email}</div></td>
                    <td className="small">{country === "Nigeria" ? (state ?? "") : country}</td>
                    <td className="small text-muted">{dept ?? "—"}</td>
                    <td className="small">{year ?? "—"}</td>
                    <td><span className={`status-badge badge-${m.status}`}>{ucfirst(m.status)}</span></td>
                    <td className="text-muted small">{fmtDate(m.membershipStartDate)}</td>
                    <td className="small">
                      {fmtDate(m.membershipExpiryDate)}
                      {m.status === "active" && <div className="text-muted" style={{ fontSize: ".7rem" }}>{Math.max(0, daysUntil(m.membershipExpiryDate))} days left</div>}
                    </td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
        </div>
      </div>
    </>
  );
}
