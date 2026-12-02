import Link from "next/link";
import { and, count, desc, eq, sql, type SQL } from "drizzle-orm";
import { getDb, schema } from "@/db";
import { DUES_LABELS } from "@/lib/membership";
import { uploadUrl } from "@/lib/uploads";
import { fmtDate, naira, ucfirst } from "@/lib/format";
import { Flash } from "@/components/Flash";
import { reviewPaymentAction } from "@/app/(panel)/actions";
import { ApproveButton, RejectButton } from "./ReviewButtons";

const STATUSES = ["pending", "success", "rejected", "failed"] as const;

/**
 * Payments list with approve/reject (admin/payments.php and financial/payments.php).
 * Admin sees every payment with status + method filters; the finance panel sees
 * bank-transfer receipts only, pending first.
 */
export async function PaymentsReview({ panel, filter, method }: { panel: "admin" | "financial"; filter?: string; method?: string }) {
  const db = await getDb();
  const P = schema.payments;
  const U = schema.users;
  const offlineOnly = panel === "financial";
  const status = panel === "financial" ? (filter ?? "pending") : (filter ?? "");
  const where: SQL[] = [];
  if (offlineOnly) where.push(eq(P.method, "offline"));
  if ((STATUSES as readonly string[]).includes(status)) where.push(eq(P.status, status as (typeof STATUSES)[number]));
  if (!offlineOnly && (method === "paystack" || method === "offline")) where.push(eq(P.method, method));
  const [rows, [{ n: pendingCount }]] = await Promise.all([
    db
      .select({ p: P, firstName: U.firstName, lastName: U.lastName, email: U.email, approverFirst: sql<string | null>`a.first_name`, approverLast: sql<string | null>`a.last_name` })
      .from(P)
      .innerJoin(U, eq(U.id, P.userId))
      .leftJoin(sql`users a`, sql`a.id = ${P.approvedBy}`)
      .where(where.length ? and(...where) : undefined)
      .orderBy(desc(P.createdAt))
      .limit(500),
    db.select({ n: count() }).from(P).where(and(eq(P.status, "pending"), eq(P.method, "offline"))),
  ]);
  const base = `/${panel}/payments`;
  const backUrl = `${base}?${new URLSearchParams({ ...(status && { filter: status }), ...(method && !offlineOnly && { method }) })}`;

  return (
    <>
      <div className="d-flex align-items-center justify-content-between flex-wrap gap-2 mb-4">
        <h4 className="fw-bold mb-0">
          <i className="bi bi-cash-stack me-2" />
          {panel === "admin" ? "Payments" : "Payment Verification"}
          {pendingCount > 0 && <span className="badge bg-warning text-dark ms-2">{pendingCount} pending</span>}
        </h4>
      </div>
      <Flash />

      <div className="card mb-4">
        <div className="card-body">
          <form method="get" className="row g-2 align-items-end">
            <div className="col-sm-4 col-md-3">
              <label className="form-label small fw-semibold">Status</label>
              <select name="filter" className="form-select form-select-sm" defaultValue={status}>
                {panel === "admin" && <option value="">All Statuses</option>}
                {panel === "financial" && <option value="all">All Statuses</option>}
                {STATUSES.map((s) => (
                  <option key={s} value={s}>{ucfirst(s)}</option>
                ))}
              </select>
            </div>
            {!offlineOnly && (
              <div className="col-sm-4 col-md-3">
                <label className="form-label small fw-semibold">Method</label>
                <select name="method" className="form-select form-select-sm" defaultValue={method ?? ""}>
                  <option value="">All Methods</option>
                  <option value="paystack">Paystack</option>
                  <option value="offline">Offline</option>
                </select>
              </div>
            )}
            <div className="col-auto">
              <button type="submit" className="btn btn-primary btn-sm">Filter</button>{" "}
              <Link href={base} className="btn btn-outline-secondary btn-sm">Reset</Link>
            </div>
          </form>
        </div>
      </div>

      <div className="card">
        <div className="card-body p-0">
          <div className="table-responsive">
            <table className="table table-custom mb-0">
              <thead>
                <tr><th>Member</th><th>Amount</th><th>Type</th><th>Method</th><th>Reference</th><th>Receipt</th><th>Status</th><th>Date</th><th>Actions</th></tr>
              </thead>
              <tbody>
                {rows.length === 0 ? (
                  <tr><td colSpan={9} className="text-center text-muted py-4">No payments found.</td></tr>
                ) : (
                  rows.map(({ p, firstName, lastName, email, approverFirst, approverLast }) => {
                    const file = uploadUrl("receipts", p.receiptFile);
                    const isPdf = /\.pdf($|\?)/i.test(p.receiptFile ?? "");
                    return (
                      <tr key={p.id}>
                        <td>
                          <div className="fw-semibold small">{firstName} {lastName}</div>
                          <div className="text-muted" style={{ fontSize: ".75rem" }}>{email}</div>
                        </td>
                        <td className="fw-semibold">{naira(p.amount)}</td>
                        <td>
                          {p.paymentType === "registration" ? (
                            <span className="badge bg-info text-dark">Registration</span>
                          ) : (
                            <span className="badge bg-primary">Dues{p.duesPeriod ? ` · ${DUES_LABELS[p.duesPeriod]}` : ""}</span>
                          )}
                        </td>
                        <td><span className="badge bg-light text-dark text-capitalize">{p.method}</span></td>
                        <td><code style={{ fontSize: ".72rem" }}>{p.reference}</code></td>
                        <td>
                          {p.status === "success" ? (
                            <a href={`/receipt/${p.id}`} target="_blank" className="btn btn-sm btn-outline-primary" title="Receipt"><i className="bi bi-receipt" /></a>
                          ) : file ? (
                            isPdf ? (
                              <a href={file} target="_blank" className="btn btn-sm btn-outline-secondary"><i className="bi bi-file-earmark-pdf" /></a>
                            ) : (
                              <a href={file} target="_blank">
                                {/* eslint-disable-next-line @next/next/no-img-element */}
                                <img src={file} className="receipt-thumb" alt="Receipt" />
                              </a>
                            )
                          ) : (
                            <span className="text-muted small">—</span>
                          )}
                        </td>
                        <td>
                          <span className={`status-badge badge-${p.status}`}>{ucfirst(p.status)}</span>
                          {p.approvedBy && approverFirst && (
                            <div className="text-muted" style={{ fontSize: ".7rem" }}>by {approverFirst} {approverLast}</div>
                          )}
                        </td>
                        <td className="text-muted small">{fmtDate(p.createdAt)}</td>
                        <td className="text-nowrap">
                          {p.status === "pending" && p.method === "offline" ? (
                            <>
                              <ApproveButton action={reviewPaymentAction} paymentId={p.id} back={backUrl} scope={offlineOnly ? "offline" : ""} />
                              <RejectButton action={reviewPaymentAction} paymentId={p.id} back={backUrl} scope={offlineOnly ? "offline" : ""} name={`${firstName} ${lastName}`} />
                            </>
                          ) : (
                            <span className="text-muted small">—</span>
                          )}
                        </td>
                      </tr>
                    );
                  })
                )}
              </tbody>
            </table>
          </div>
        </div>
      </div>
      {rows.length === 500 && <p className="text-muted small mt-2">Showing the latest 500 payments. Use the filters or Reports to export everything.</p>}
    </>
  );
}
