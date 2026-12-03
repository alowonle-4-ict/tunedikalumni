import Link from "next/link";
import { asc, eq, ne, sql } from "drizzle-orm";
import { getDb, schema } from "@/db";
import { requireRole } from "@/lib/auth";
import { fmtDate, fmtDateTime, naira, todayLagos } from "@/lib/format";
import { guarantorsOf, LOAN_STATUS, repaymentsOf } from "@/lib/loans";
import { uploadUrl } from "@/lib/uploads";
import { Flash } from "@/components/Flash";
import { PostForm } from "@/components/PostForm";
import { SubmitButton } from "@/components/forms";
import { loanAdminAction, loanRepaymentReview } from "../../loan-actions";

export const metadata = { title: "Loans" };

const FILTERS = ["", "pending_guarantors", "pending_admin", "approved", "active", "completed", "rejected"];
const METHOD = { paystack: "Online", offline: "Bank Transfer", admin: "Admin" } as const;

export default async function AdminLoansPage({ searchParams }: { searchParams: Promise<{ status?: string }> }) {
  await requireRole("admin");
  const sp = await searchParams;
  const status = FILTERS.includes(sp.status ?? "") ? (sp.status ?? "") : "";
  const backUrl = status ? `/admin/loans?status=${status}` : "/admin/loans";
  const db = await getDb();
  const L = schema.loans;
  const U = schema.users;
  const R = schema.loanRepayments;
  const [loans, pending, stats] = await Promise.all([
    db
      .select({ loan: L, f: U.firstName, l: U.lastName, email: U.email, phone: U.phone })
      .from(L)
      .innerJoin(U, eq(U.id, L.userId))
      .where(status ? eq(L.status, status as "active") : ne(L.status, "pending_guarantors"))
      .orderBy(sql`case ${L.status} when 'pending_admin' then 1 when 'approved' then 2 when 'active' then 3 when 'pending_guarantors' then 4 when 'completed' then 5 else 6 end`, sql`${L.createdAt} desc`),
    db
      .select({ r: R, amount: L.amount, repaid: L.totalRepaid, f: U.firstName, l: U.lastName })
      .from(R)
      .innerJoin(L, eq(L.id, R.loanId))
      .innerJoin(U, eq(U.id, L.userId))
      .where(sql`${R.status} = 'pending' and ${R.method} = 'offline'`)
      .orderBy(asc(R.createdAt)),
    db.execute(sql`
      select count(*) filter (where status = 'pending_admin')::int as awaiting,
             count(*) filter (where status = 'active')::int as active,
             coalesce(sum(amount) filter (where status in ('active','completed')), 0)::text as disbursed,
             coalesce(sum(total_repaid) filter (where status in ('active','completed')), 0)::text as repaid
      from loans`),
  ]);
  const s = (Array.isArray(stats) ? stats : (stats as { rows: unknown[] }).rows)[0] as { awaiting: number; active: number; disbursed: string; repaid: string };
  const ids = loans.map((x) => x.loan.id);
  const [guarantors, repayments] = await Promise.all([guarantorsOf(ids), repaymentsOf(ids)]);

  return (
    <>
      <div className="mb-4">
        <h4 className="fw-bold mb-1"><i className="bi bi-bank me-2 text-primary" />Loans</h4>
        <p className="text-muted small mb-0">Approve, disburse and track member loans.</p>
      </div>
      <Flash />
      <div className="row g-3 mb-4">
        {[
          ["Awaiting Approval", String(s.awaiting), "info"],
          ["Active Loans", String(s.active), "success"],
          ["Total Disbursed", naira(s.disbursed), "primary"],
          ["Total Repaid", naira(s.repaid), "secondary"],
        ].map(([label, v, c]) => (
          <div key={label} className="col-6 col-md-3">
            <div className="card shadow-sm"><div className="card-body py-3"><div className={`fs-5 fw-bold text-${c}`}>{v}</div><div className="small text-muted">{label}</div></div></div>
          </div>
        ))}
      </div>

      {pending.length > 0 && (
        <div className="card border-warning shadow-sm mb-4">
          <div className="card-header bg-warning-subtle fw-semibold"><i className="bi bi-receipt me-2" />Bank-Transfer Repayments to Verify <span className="badge bg-danger ms-1">{pending.length}</span></div>
          <div className="list-group list-group-flush">
            {pending.map(({ r, f, l, amount, repaid }) => (
              <div key={r.id} className="list-group-item">
                <div className="d-flex justify-content-between flex-wrap gap-2">
                  <div>
                    <div className="fw-semibold">{f} {l} — {naira(r.principalAmount)} <span className="text-muted small">(+ {naira(r.transactionFee)} fee)</span></div>
                    <div className="small text-muted">
                      Loan {naira(amount)}, repaid {naira(repaid)} · submitted {fmtDateTime(r.createdAt)}
                      {r.notes && <> · &ldquo;{r.notes}&rdquo;</>}
                    </div>
                    {r.receiptFile && <a href={uploadUrl("loan_receipts", r.receiptFile) ?? "#"} target="_blank" rel="noopener" className="small"><i className="bi bi-paperclip me-1" />View receipt</a>}
                  </div>
                  <div className="d-flex gap-2 align-items-start flex-wrap">
                    <PostForm action={loanRepaymentReview} confirm={`Confirm ${naira(r.principalAmount)} from ${f} ${l}?`}>
                      <input type="hidden" name="repay_id" value={r.id} />
                      <input type="hidden" name="decision" value="verify" />
                      <input type="hidden" name="back" value={backUrl} />
                      <button className="btn btn-sm btn-success"><i className="bi bi-check-lg me-1" />Verify</button>
                    </PostForm>
                    <PostForm action={loanRepaymentReview} confirm="Reject this receipt?" className="d-flex gap-1">
                      <input type="hidden" name="repay_id" value={r.id} />
                      <input type="hidden" name="decision" value="reject" />
                      <input type="hidden" name="back" value={backUrl} />
                      <input type="text" name="reject_note" className="form-control form-control-sm" placeholder="Reason" style={{ width: 140 }} />
                      <button className="btn btn-sm btn-outline-danger"><i className="bi bi-x-lg" /></button>
                    </PostForm>
                  </div>
                </div>
              </div>
            ))}
          </div>
        </div>
      )}

      <div className="d-flex flex-wrap gap-2 mb-3">
        {FILTERS.map((f) => (
          <Link key={f} href={f ? `/admin/loans?status=${f}` : "/admin/loans"} className={`btn btn-sm ${status === f ? "btn-primary" : "btn-outline-secondary"}`}>
            {f ? LOAN_STATUS[f].label : "All (except awaiting guarantors)"}
          </Link>
        ))}
      </div>

      {loans.length === 0 ? (
        <div className="card shadow-sm"><div className="card-body text-center text-muted py-5">No loans to show.</div></div>
      ) : (
        loans.map(({ loan, f, l, email, phone }) => {
          const st = LOAN_STATUS[loan.status];
          const balance = Math.max(0, Number(loan.amount) - Number(loan.totalRepaid));
          const pct = Number(loan.amount) > 0 ? Math.min(100, Math.round((Number(loan.totalRepaid) / Number(loan.amount)) * 100)) : 0;
          const gs = guarantors.filter((g) => g.loanId === loan.id);
          const reps = repayments.filter((r) => r.loanId === loan.id);
          return (
            <details key={loan.id} className="card shadow-sm mb-3" open={loan.status === "pending_admin" || loan.status === "approved"}>
              <summary className="card-header bg-white py-3 d-flex justify-content-between align-items-center flex-wrap gap-2" style={{ cursor: "pointer", listStyle: "none" }}>
                <div>
                  <span className="fw-bold">{f} {l}</span> <span className="text-muted small">#{loan.id}</span>
                  <div className="small text-muted">{naira(loan.amount)} · {loan.repaymentPeriod} months · applied {fmtDate(loan.createdAt)}</div>
                </div>
                <div className="text-end">
                  <span className={`badge ${st.badge}`}>{st.label}</span>
                  {(loan.status === "active" || loan.status === "completed") && (
                    <div className={`small ${loan.status === "completed" ? "text-success fw-semibold" : "text-muted"}`}>{loan.status === "completed" ? "Cleared" : `${naira(balance)} left`}</div>
                  )}
                </div>
              </summary>
              <div className="card-body">
                <div className="row g-3 small">
                  <div className="col-md-6">
                    <table className="table table-sm mb-0">
                      <tbody>
                        <tr><th className="text-muted fw-normal">Purpose</th><td>{loan.purpose}</td></tr>
                        <tr><th className="text-muted fw-normal">Monthly</th><td>{naira(loan.monthlyAmount)}</td></tr>
                        <tr><th className="text-muted fw-normal">Bank</th><td>{loan.bankName} · <span className="font-monospace">{loan.accountNumber}</span><br />{loan.accountName}</td></tr>
                        <tr><th className="text-muted fw-normal">Contact</th><td>{email ?? "—"}<br />{phone ?? ""}</td></tr>
                        {loan.consecutiveMissed > 0 && <tr><th className="text-muted fw-normal">Missed months</th><td className="text-danger fw-semibold">{loan.consecutiveMissed}</td></tr>}
                        {loan.adminNotes && <tr><th className="text-muted fw-normal">Notes</th><td>{loan.adminNotes}</td></tr>}
                      </tbody>
                    </table>
                  </div>
                  <div className="col-md-6">
                    <div className="fw-semibold mb-1">Guarantors</div>
                    {gs.map((g) => (
                      <div key={g.userId} className="mb-1">
                        <span className={`badge fw-normal p-2 ${g.status === "accepted" ? "bg-success" : g.status === "rejected" ? "bg-danger" : "bg-warning text-dark"}`}>{g.firstName} {g.lastName} · {g.status}</span>
                        {g.rejectReason && <span className="text-muted ms-1">“{g.rejectReason}”</span>}
                      </div>
                    ))}
                    {(loan.status === "active" || loan.status === "completed") && (
                      <div className="mt-3">
                        <div className="d-flex justify-content-between"><span>Repaid {naira(loan.totalRepaid)}</span><span>{pct}%</span></div>
                        <div className="progress" style={{ height: 6 }}><div className={`progress-bar ${loan.status === "completed" ? "bg-success" : "bg-primary"}`} style={{ width: `${pct}%` }} /></div>
                      </div>
                    )}
                  </div>
                </div>

                {reps.length > 0 && (
                  <div className="table-responsive mt-3">
                    <table className="table table-sm small mb-0">
                      <thead className="table-light"><tr><th>Date</th><th>Principal</th><th>Total</th><th>Method</th><th>Status</th><th>Notes</th></tr></thead>
                      <tbody>
                        {reps.map((r) => (
                          <tr key={r.id} className={r.status === "pending" ? "table-warning" : ""}>
                            <td>{fmtDate(r.paymentDate)}</td>
                            <td>{naira(r.principalAmount)}</td>
                            <td>{naira(r.totalPaid)}</td>
                            <td>{METHOD[r.method]}{r.receiptFile && <a href={uploadUrl("loan_receipts", r.receiptFile) ?? "#"} target="_blank" rel="noopener" className="ms-1"><i className="bi bi-paperclip" /></a>}</td>
                            <td>{r.status === "pending" ? <span className="badge bg-danger">Pending</span> : <span className="badge bg-success">Confirmed</span>}</td>
                            <td className="text-muted">{r.notes ?? ""}</td>
                          </tr>
                        ))}
                      </tbody>
                    </table>
                  </div>
                )}

                <div className="mt-3 pt-3 border-top">
                  {(loan.status === "pending_admin" || loan.status === "approved") && (
                    <PostForm action={loanAdminAction} className="row g-2 align-items-center">
                      <input type="hidden" name="loan_id" value={loan.id} />
                      <input type="hidden" name="back" value={backUrl} />
                      <div className="col-md-6"><input type="text" name="admin_notes" className="form-control form-control-sm" placeholder="Notes (sent to member if rejected)" maxLength={2000} /></div>
                      <div className="col-md-6 d-flex gap-2">
                        {loan.status === "pending_admin" ? (
                          <button name="action" value="approve" className="btn btn-sm btn-success"><i className="bi bi-check-lg me-1" />Approve</button>
                        ) : (
                          <button name="action" value="disburse" className="btn btn-sm btn-primary"><i className="bi bi-cash-stack me-1" />Mark as Disbursed</button>
                        )}
                        <button name="action" value="reject" className="btn btn-sm btn-outline-danger"><i className="bi bi-x-lg me-1" />Reject</button>
                      </div>
                    </PostForm>
                  )}
                  {loan.status === "active" && (
                    <PostForm action={loanAdminAction} className="row g-2 align-items-end">
                      <input type="hidden" name="loan_id" value={loan.id} />
                      <input type="hidden" name="action" value="add_repayment" />
                      <input type="hidden" name="back" value={backUrl} />
                      <div className="col-sm-3"><label className="form-label small mb-1">Principal (₦)</label><input type="number" name="principal_amount" className="form-control form-control-sm" min={1} step="0.01" max={balance} required defaultValue={Math.min(Number(loan.monthlyAmount), balance)} /></div>
                      <div className="col-sm-3"><label className="form-label small mb-1">Date paid</label><input type="date" name="payment_date" className="form-control form-control-sm" defaultValue={todayLagos()} /></div>
                      <div className="col-sm-4"><label className="form-label small mb-1">Notes</label><input type="text" name="repay_notes" className="form-control form-control-sm" maxLength={1000} /></div>
                      <div className="col-sm-2"><SubmitButton icon="bi-plus-lg" className="btn btn-sm btn-success w-100">Record</SubmitButton></div>
                      <div className="col-12 form-text">Records a payment received outside the site. A ₦150 fee is added to the total, as with member payments.</div>
                    </PostForm>
                  )}
                </div>
              </div>
            </details>
          );
        })
      )}
    </>
  );
}
