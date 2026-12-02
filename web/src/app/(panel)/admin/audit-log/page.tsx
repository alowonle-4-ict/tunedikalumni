import Link from "next/link";
import { count, desc, eq, ilike, or } from "drizzle-orm";
import { getDb, schema } from "@/db";
import { requireRole } from "@/lib/auth";
import { fmtDateTime } from "@/lib/format";

export const metadata = { title: "Audit Log" };

const PER_PAGE = 30;
const COLORS: Record<string, string> = {
  login: "success",
  login_2fa: "success",
  logout: "secondary",
  password_reset: "warning",
  user_delete: "danger",
  bulk_user_delete: "danger",
  bulk_reset: "danger",
  payment_approved: "success",
  payment_rejected: "warning",
  payment_success: "success",
  manual_clearance: "primary",
  user_suspended: "danger",
  role_changed: "info",
  broadcast_notification: "primary",
  bulk_email: "primary",
  settings_updated: "info",
};

export default async function AuditLogPage({ searchParams }: { searchParams: Promise<{ q?: string; page?: string }> }) {
  await requireRole("admin");
  const sp = await searchParams;
  const q = (sp.q ?? "").trim();
  const page = Math.max(1, Number(sp.page ?? 1) || 1);
  const db = await getDb();
  const A = schema.auditLog;
  const U = schema.users;
  const where = q ? or(ilike(A.action, `%${q}%`), ilike(A.description, `%${q}%`), ilike(U.firstName, `%${q}%`), ilike(U.lastName, `%${q}%`)) : undefined;
  const [[{ n: total }], logs] = await Promise.all([
    db.select({ n: count() }).from(A).leftJoin(U, eq(U.id, A.userId)).where(where),
    db.select({ a: A, f: U.firstName, l: U.lastName }).from(A).leftJoin(U, eq(U.id, A.userId)).where(where).orderBy(desc(A.createdAt)).limit(PER_PAGE).offset((page - 1) * PER_PAGE),
  ]);
  const pages = Math.max(1, Math.ceil(total / PER_PAGE));
  const link = (p: number) => `/admin/audit-log?${new URLSearchParams({ ...(q && { q }), page: String(p) })}`;
  return (
    <>
      <div className="d-flex align-items-center justify-content-between flex-wrap gap-2 mb-4">
        <h4 className="fw-bold mb-0"><i className="bi bi-journal-text me-2" />Audit Log <span className="text-muted fs-6">({total.toLocaleString()})</span></h4>
        <form method="get" className="d-flex gap-2">
          <input type="text" name="q" className="form-control form-control-sm" placeholder="Search action, description, user…" defaultValue={q} />
          <button className="btn btn-primary btn-sm" type="submit">Search</button>
          {q && <Link href="/admin/audit-log" className="btn btn-outline-secondary btn-sm">Clear</Link>}
        </form>
      </div>
      <div className="card">
        <div className="card-body p-0">
          <div className="table-responsive">
            <table className="table table-custom mb-0">
              <thead><tr><th>When</th><th>User</th><th>Action</th><th>Description</th><th>IP</th></tr></thead>
              <tbody>
                {logs.length === 0 && <tr><td colSpan={5} className="text-center text-muted py-4">No log entries.</td></tr>}
                {logs.map(({ a, f, l }) => (
                  <tr key={a.id}>
                    <td className="small text-nowrap">{fmtDateTime(a.createdAt)}</td>
                    <td className="small">{f ? `${f} ${l}` : <span className="text-muted">System / deleted user</span>}</td>
                    <td><span className={`badge bg-${COLORS[a.action] ?? "light text-dark"}`}>{a.action}</span></td>
                    <td className="small">{a.description}</td>
                    <td className="small text-muted font-monospace">{a.ipAddress ?? "—"}</td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
        </div>
      </div>
      {pages > 1 && (
        <nav className="mt-3">
          <ul className="pagination pagination-sm justify-content-center flex-wrap">
            <li className={`page-item ${page <= 1 ? "disabled" : ""}`}><Link className="page-link" href={link(page - 1)}>‹</Link></li>
            {Array.from({ length: pages }, (_, i) => i + 1)
              .filter((p) => p === 1 || p === pages || Math.abs(p - page) <= 2)
              .map((p) => (
                <li key={p} className={`page-item ${p === page ? "active" : ""}`}><Link className="page-link" href={link(p)}>{p}</Link></li>
              ))}
            <li className={`page-item ${page >= pages ? "disabled" : ""}`}><Link className="page-link" href={link(page + 1)}>›</Link></li>
          </ul>
        </nav>
      )}
    </>
  );
}
