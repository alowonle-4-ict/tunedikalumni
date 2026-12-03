import Link from "next/link";
import { and, desc, eq, ne } from "drizzle-orm";
import { getDb, schema } from "@/db";
import { requireUser } from "@/lib/auth";
import { fmtDate, naira } from "@/lib/format";
import { activeLoanOf, busyGuarantorIds, guarantorsOf, LOAN_FEE, LOAN_STATUS, repaymentsOf } from "@/lib/loans";
import { getMembership } from "@/lib/membership";
import { paystackEnabled } from "@/lib/paystack";
import { getSettings } from "@/lib/settings";
import { uploadUrl } from "@/lib/uploads";
import { Flash } from "@/components/Flash";
import { RepayPanel } from "./LoanForms";

export const metadata = { title: "My Loans" };

const METHOD = { paystack: "Online", offline: "Bank Transfer", admin: "Admin" } as const;

export default async function MyLoansPage() {
  const user = await requireUser();
  const db = await getDb();
  const L = schema.loans;
  const G = schema.loanGuarantors;
  const U = schema.users;
  const M = schema.memberships;
  const [myLoans, requests, guaranteeing, membership, active, busy, settings, online] = await Promise.all([
    db.select().from(L).where(eq(L.userId, user.id)).orderBy(desc(L.createdAt)),
    db
      .select({ loanId: L.id, amount: L.amount, purpose: L.purpose, period: L.repaymentPeriod, monthly: L.monthlyAmount, f: U.firstName, l: U.lastName, mid: M.membershipId })
      .from(G)
      .innerJoin(L, eq(L.id, G.loanId))
      .innerJoin(U, eq(U.id, L.userId))
      .leftJoin(M, eq(M.userId, L.userId))
      .where(and(eq(G.guarantorUserId, user.id), eq(G.status, "pending"), eq(L.status, "pending_guarantors")))
      .orderBy(desc(G.createdAt)),
    db
      .select({ loan: L, f: U.firstName, l: U.lastName, mid: M.membershipId })
      .from(G)
      .innerJoin(L, eq(L.id, G.loanId))
      .innerJoin(U, eq(U.id, L.userId))
      .leftJoin(M, eq(M.userId, L.userId))
      .where(and(eq(G.guarantorUserId, user.id), eq(G.status, "accepted"), ne(L.status, "rejected")))
      .orderBy(desc(L.createdAt)),
    getMembership(user.id),
    activeLoanOf(user.id),
    busyGuarantorIds(),
    getSettings(),
    paystackEnabled(),
  ]);
  const ids = myLoans.map((l) => l.id);
  const [guarantors, repayments] = await Promise.all([guarantorsOf(ids), repaymentsOf(ids)]);
  const canApply = !user.isDemo && !active && !busy.has(user.id) && membership?.status === "active";
  const bank = { name: settings.bank_name ?? "", number: settings.account_number ?? "", account: settings.account_name ?? "" };

  return (
    <>
      <div className="d-flex align-items-center justify-content-between flex-wrap gap-3 mb-4">
        <div>
          <h2 className="fw-bold mb-1"><i className="bi bi-bank me-2 text-primary" />My Loans</h2>
          <p className="text-muted small mb-0">Manage your loan applications and repayments.</p>
        </div>
        {canApply && (
          <Link href="/my-loans/apply" className="btn btn-primary fw-semibold"><i className="bi bi-plus-circle me-2" />Apply for Loan</Link>
        )}
      </div>
      <Flash />

      {requests.length > 0 && (
        <div className="card border-warning shadow-sm mb-4">
          <div className="card-header bg-warning-subtle fw-semibold"><i className="bi bi-person-raised-hand me-2" />Guarantor Requests</div>
          <div className="list-group list-group-flush">
            {requests.map((r) => (
              <div key={r.loanId} className="list-group-item d-flex justify-content-between align-items-center gap-2 flex-wrap">
                <div>
                  <div className="fw-semibold">{r.f} {r.l} {r.mid && <span className="text-muted small">({r.mid})</span>}</div>
                  <div className="small text-muted">{naira(r.amount)} over {r.period} months · {naira(r.monthly)}/month</div>
                </div>
                <Link href={`/my-loans/guarantee/${r.loanId}`} className="btn btn-sm btn-warning">Review &amp; Respond</Link>
              </div>
            ))}
          </div>
        </div>
      )}

      {myLoans.length === 0 ? (
        <div className="card shadow-sm mb-4">
          <div className="card-body text-center py-5 text-muted">
            <i className="bi bi-bank fs-1" />
            <p className="mt-3 mb-1">You have no loan applications.</p>
            {canApply ? (
              <Link href="/my-loans/apply">Apply now →</Link>
            ) : membership?.status !== "active" ? (
              <p className="small mb-0">Only active members can apply for a loan.</p>
            ) : null}
          </div>
        </div>
      ) : (
        myLoans.map((loan) => {
          const st = LOAN_STATUS[loan.status];
          const balance = Math.max(0, Number(loan.amount) - Number(loan.totalRepaid));
          const pct = Number(loan.amount) > 0 ? Math.min(100, Math.round((Number(loan.totalRepaid) / Number(loan.amount)) * 100)) : 0;
          const gs = guarantors.filter((g) => g.loanId === loan.id);
          const reps = repayments.filter((r) => r.loanId === loan.id);
          return (
            <div key={loan.id} className="card shadow-sm mb-4">
              <div className="card-header bg-white py-3 d-flex justify-content-between align-items-center flex-wrap gap-2">
                <div>
                  <span className="fw-bold fs-5">{naira(loan.amount)}</span>
                  <span className="text-muted small ms-2">{loan.repaymentPeriod} months · {naira(loan.monthlyAmount)}/month</span>
                </div>
                <span className={`badge ${st.badge}`}>{st.label}</span>
              </div>
              <div className="card-body">
                <p className="small mb-2"><span className="text-muted">Purpose:</span> {loan.purpose}</p>
                <p className="small text-muted mb-3">Applied {fmtDate(loan.createdAt)}{loan.disbursedAt ? ` · Disbursed ${fmtDate(loan.disbursedAt)}` : ""}</p>
                {(loan.status === "active" || loan.status === "completed") && (
                  <div className="mb-3">
                    <div className="d-flex justify-content-between small mb-1">
                      <span>Repaid: <strong>{naira(loan.totalRepaid)}</strong></span>
                      <span>Balance: <strong className={balance > 0 ? "text-danger" : "text-success"}>{naira(balance)}</strong></span>
                    </div>
                    <div className="progress" style={{ height: 8 }}>
                      <div className={`progress-bar ${loan.status === "completed" ? "bg-success" : "bg-primary"}`} style={{ width: `${pct}%` }} />
                    </div>
                    <div className="small text-muted mt-1">{pct}% repaid</div>
                  </div>
                )}
                {loan.adminNotes && <div className="alert alert-light border small py-2">{loan.adminNotes}</div>}
                <div className="small mb-3">
                  <span className="text-muted me-2">Guarantors:</span>
                  {gs.map((g) => (
                    <span key={g.userId} className={`badge me-1 ${g.status === "accepted" ? "bg-success" : g.status === "rejected" ? "bg-danger" : "bg-warning text-dark"}`}>
                      {g.firstName} {g.lastName} · {g.status}
                    </span>
                  ))}
                </div>
                {reps.length > 0 && (
                  <div className="table-responsive mb-3">
                    <table className="table table-sm small mb-0">
                      <thead className="table-light"><tr><th>Date</th><th>Principal</th><th>Total</th><th>Method</th><th>Status</th></tr></thead>
                      <tbody>
                        {reps.map((r) => (
                          <tr key={r.id}>
                            <td>{fmtDate(r.paymentDate)}</td>
                            <td>{naira(r.principalAmount)}</td>
                            <td>{naira(r.totalPaid)}</td>
                            <td>
                              {METHOD[r.method]}
                              {r.receiptFile && <a href={uploadUrl("loan_receipts", r.receiptFile) ?? "#"} target="_blank" rel="noopener" className="ms-1"><i className="bi bi-paperclip" /></a>}
                            </td>
                            <td><span className={`badge ${r.status === "confirmed" ? "bg-success" : "bg-warning text-dark"}`}>{r.status === "confirmed" ? "Confirmed" : "Pending"}</span></td>
                          </tr>
                        ))}
                      </tbody>
                    </table>
                  </div>
                )}
                {loan.status === "active" && balance > 0 && (
                  <details>
                    <summary className="btn btn-success btn-sm mb-2"><i className="bi bi-cash me-1" />Make a Repayment</summary>
                    <RepayPanel loanId={loan.id} balance={balance} monthly={Number(loan.monthlyAmount)} fee={LOAN_FEE} online={online && !!user.email} bank={bank} />
                  </details>
                )}
              </div>
            </div>
          );
        })
      )}

      {guaranteeing.length > 0 && (
        <div className="card shadow-sm">
          <div className="card-header bg-white fw-semibold py-3"><i className="bi bi-shield-check me-2" />Loans I&apos;m Guaranteeing</div>
          <div className="list-group list-group-flush">
            {guaranteeing.map(({ loan, f, l, mid }) => {
              const balance = Math.max(0, Number(loan.amount) - Number(loan.totalRepaid));
              return (
                <div key={loan.id} className="list-group-item d-flex justify-content-between align-items-center flex-wrap gap-2">
                  <div>
                    <div className="fw-semibold">{f} {l} {mid && <span className="text-muted small">({mid})</span>}</div>
                    <div className="small text-muted">
                      {naira(loan.amount)} · balance {naira(balance)}
                      {loan.consecutiveMissed >= 2 && <span className="text-danger ms-2"><i className="bi bi-exclamation-triangle" /> {loan.consecutiveMissed} months missed</span>}
                    </div>
                  </div>
                  <span className={`badge ${LOAN_STATUS[loan.status].badge}`}>{LOAN_STATUS[loan.status].label}</span>
                </div>
              );
            })}
          </div>
        </div>
      )}
    </>
  );
}
