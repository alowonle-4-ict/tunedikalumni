import Link from "next/link";
import { and, desc, eq, ilike, isNotNull, isNull, or, type SQL } from "drizzle-orm";
import { getDb, schema } from "@/db";
import type { Role } from "@/db/schema";
import { requireRole } from "@/lib/auth";
import { DUES_LABELS, DUES_PERIODS, feeSettings } from "@/lib/membership";
import { unactivatedRegistrationUserIds } from "@/lib/staff";
import { avatarUrl } from "@/lib/uploads";
import { fmtDate, naira, ucfirst } from "@/lib/format";
import { Flash } from "@/components/Flash";
import { ConfirmButtonForm } from "@/components/ActionForm";
import { bulkUserAction, fixUnactivatedRegistrations, userAction } from "../../actions";
import { BulkBar, RowCheckbox, SelectAll, UserActions } from "./UserControls";

export const metadata = { title: "Manage Users" };

const ROLE_COLORS: Record<Role, string> = { admin: "danger", financial_secretary: "warning text-dark", nec_member: "info text-dark", member: "secondary" };

export default async function UsersPage({ searchParams }: { searchParams: Promise<{ q?: string; role?: string; status?: string }> }) {
  const admin = await requireRole("admin");
  const sp = await searchParams;
  const q = (sp.q ?? "").trim();
  const role = sp.role ?? "";
  const status = sp.status ?? "";
  const U = schema.users;
  const M = schema.memberships;
  const where: SQL[] = [];
  if (q) where.push(or(ilike(U.firstName, `%${q}%`), ilike(U.lastName, `%${q}%`), ilike(U.email, `%${q}%`), ilike(U.phone, `%${q}%`))!);
  if (["member", "financial_secretary", "admin", "nec_member"].includes(role)) where.push(eq(U.role, role as Role));
  if (status === "suspended") where.push(and(eq(U.isActive, false), isNotNull(U.suspensionReason))!);
  else if (status === "disabled") where.push(and(eq(U.isActive, false), isNull(U.suspensionReason))!);
  else if (status === "active") where.push(eq(U.isActive, true));
  const db = await getDb();
  const [users, unactivated, fees] = await Promise.all([
    db.select({ u: U, mid: M.membershipId, memStatus: M.status }).from(U).leftJoin(M, eq(M.userId, U.id)).where(where.length ? and(...where) : undefined).orderBy(desc(U.createdAt)),
    unactivatedRegistrationUserIds(),
    feeSettings(),
  ]);
  const back = `/admin/users?${new URLSearchParams({ ...(q && { q }), ...(role && { role }), ...(status && { status }) })}`;

  return (
    <>
      <div className="d-flex align-items-center justify-content-between flex-wrap gap-2 mb-4">
        <h4 className="fw-bold mb-0"><i className="bi bi-people-fill me-2" />Users ({users.length})</h4>
        <div className="d-flex gap-2">
          {unactivated.length > 0 && (
            <ConfirmButtonForm
              action={fixUnactivatedRegistrations}
              confirm={`Activate membership for ${unactivated.length} member(s) who already paid their registration fee but were never activated?`}
              className="btn btn-warning btn-sm"
            >
              <i className="bi bi-wrench-adjustable me-1" />Fix Unactivated Registrations ({unactivated.length})
            </ConfirmButtonForm>
          )}
          <a href="/admin/export?type=members&format=csv" className="btn btn-outline-success btn-sm"><i className="bi bi-download me-1" />Export CSV</a>
        </div>
      </div>
      <Flash />

      <div className="card mb-4">
        <div className="card-body">
          <form method="get" className="row g-2 align-items-end">
            <div className="col-12 col-sm-6 col-md-4">
              <label className="form-label small fw-semibold">Search</label>
              <input type="text" name="q" className="form-control form-control-sm" placeholder="Name, email or phone..." defaultValue={q} />
            </div>
            <div className="col-12 col-sm-4 col-md-2">
              <label className="form-label small fw-semibold">Role</label>
              <select name="role" className="form-select form-select-sm" defaultValue={role}>
                <option value="">All Roles</option>
                <option value="member">Member</option>
                <option value="financial_secretary">Financial Secretary</option>
                <option value="nec_member">NEC Member</option>
                <option value="admin">Admin</option>
              </select>
            </div>
            <div className="col-12 col-sm-4 col-md-2">
              <label className="form-label small fw-semibold">Account Status</label>
              <select name="status" className="form-select form-select-sm" defaultValue={status}>
                <option value="">All Statuses</option>
                <option value="active">Active</option>
                <option value="suspended">Suspended</option>
                <option value="disabled">Disabled</option>
              </select>
            </div>
            <div className="col-auto">
              <button type="submit" className="btn btn-primary btn-sm">Filter</button>{" "}
              <Link href="/admin/users" className="btn btn-outline-secondary btn-sm">Reset</Link>
            </div>
          </form>
        </div>
      </div>

      <BulkBar
        action={bulkUserAction}
        back={back}
        periods={DUES_PERIODS.map((p) => ({ value: p, label: `${DUES_LABELS[p]} (${naira(fees.periodAmounts[p])})` }))}
      />

      <div className="card">
        <div className="card-body p-0">
          <div className="table-responsive">
            <table className="table table-custom mb-0">
              <thead>
                <tr>
                  <th><SelectAll /></th>
                  <th>#</th><th>Name</th><th>Email</th><th>Location</th><th>Membership ID</th><th>Mem. Status</th><th>Account</th><th>Role</th><th>Joined</th><th>Actions</th>
                </tr>
              </thead>
              <tbody>
                {users.length === 0 && <tr><td colSpan={11} className="text-center text-muted py-4">No users found.</td></tr>}
                {users.map(({ u, mid, memStatus }, i) => {
                  const suspended = !u.isActive && !!u.suspensionReason;
                  return (
                    <tr key={u.id} className={suspended ? "table-danger" : !u.isActive ? "table-secondary" : ""}>
                      <td>{u.id !== admin.id && <RowCheckbox id={u.id} />}</td>
                      <td className="text-muted small">{i + 1}</td>
                      <td>
                        <div className="d-flex align-items-center gap-2">
                          {/* eslint-disable-next-line @next/next/no-img-element */}
                          <img src={avatarUrl(u)} alt="" style={{ width: 32, height: 32, objectFit: "cover", borderRadius: "50%", flexShrink: 0 }} />
                          <div>
                            <div className="fw-semibold small">{u.firstName} {u.lastName}</div>
                            <div className="text-muted" style={{ fontSize: ".72rem" }}>{u.phone}</div>
                            {u.matricNumber && <div className="text-muted" style={{ fontSize: ".72rem" }}><i className="bi bi-hash" />{u.matricNumber}</div>}
                          </div>
                        </div>
                      </td>
                      <td className="small">{u.email ?? <span className="text-muted">—</span>}</td>
                      <td className="small">{u.country === "Nigeria" ? (u.state ?? "") : u.country}</td>
                      <td>{mid ? <code className="small">{mid}</code> : <span className="text-muted small">—</span>}</td>
                      <td>{memStatus ? <span className={`status-badge badge-${memStatus}`}>{ucfirst(memStatus)}</span> : <span className="text-muted small">No membership</span>}</td>
                      <td>
                        {suspended ? (
                          <>
                            <span className="badge bg-danger"><i className="bi bi-slash-circle me-1" />Suspended</span>
                            <div className="text-danger small mt-1" style={{ maxWidth: 160, fontSize: ".7rem" }} title={u.suspensionReason ?? ""}>
                              {(u.suspensionReason ?? "").slice(0, 60)}{(u.suspensionReason ?? "").length > 60 ? "…" : ""}
                            </div>
                            {u.suspendedAt && <div className="text-muted" style={{ fontSize: ".68rem" }}>{fmtDate(u.suspendedAt)}</div>}
                          </>
                        ) : !u.isActive ? (
                          <span className="badge bg-secondary">Disabled</span>
                        ) : (
                          <span className="badge bg-success">Active</span>
                        )}
                        {u.twoFaEnabled && (
                          <div className="mt-1"><span className="badge bg-info text-dark" style={{ fontSize: ".65rem" }}><i className="bi bi-shield-lock-fill me-1" />2FA On</span></div>
                        )}
                      </td>
                      <td><span className={`badge bg-${ROLE_COLORS[u.role]} text-capitalize`}>{u.role.replace("_", " ")}</span></td>
                      <td className="text-muted small">{fmtDate(u.createdAt)}</td>
                      <td>
                        {u.id !== admin.id ? (
                          <UserActions
                            action={userAction}
                            back={back}
                            user={{ id: u.id, name: `${u.firstName} ${u.lastName}`, role: u.role, isActive: u.isActive, suspended, twoFa: u.twoFaEnabled }}
                          />
                        ) : (
                          <span className="text-muted small">You</span>
                        )}
                      </td>
                    </tr>
                  );
                })}
              </tbody>
            </table>
          </div>
        </div>
      </div>
    </>
  );
}
