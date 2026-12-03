import Link from "next/link";
import { redirect } from "next/navigation";
import { and, eq } from "drizzle-orm";
import { getDb, schema } from "@/db";
import { requireUser } from "@/lib/auth";
import { fmtDate, naira } from "@/lib/format";
import { guarantorsOf, LOAN_STATUS } from "@/lib/loans";
import { PostForm } from "@/components/PostForm";
import { SubmitButton } from "@/components/forms";
import { respondToGuarantee } from "../../../loan-actions";

export const metadata = { title: "Guarantee Request" };

export default async function GuaranteePage({ params }: { params: Promise<{ id: string }> }) {
  const user = await requireUser();
  const loanId = Number((await params).id) || 0;
  const db = await getDb();
  const L = schema.loans;
  const G = schema.loanGuarantors;
  const U = schema.users;
  const [row] = await db
    .select({ g: G, loan: L, f: U.firstName, l: U.lastName, email: U.email, mid: schema.memberships.membershipId })
    .from(G)
    .innerJoin(L, eq(L.id, G.loanId))
    .innerJoin(U, eq(U.id, L.userId))
    .leftJoin(schema.memberships, eq(schema.memberships.userId, L.userId))
    .where(and(eq(G.loanId, loanId), eq(G.guarantorUserId, user.id)))
    .limit(1);
  if (!row) redirect("/my-loans");
  const { g, loan } = row;
  const others = (await guarantorsOf([loanId])).filter((x) => x.userId !== user.id);
  const open = g.status === "pending" && loan.status === "pending_guarantors";

  return (
    <div style={{ maxWidth: 720 }}>
      <Link href="/my-loans" className="text-decoration-none text-muted small"><i className="bi bi-arrow-left me-1" />My Loans</Link>
      <h4 className="fw-bold mt-2 mb-4"><i className="bi bi-person-raised-hand me-2 text-warning" />Loan Guarantee Request</h4>
      <div className="card shadow-sm mb-4">
        <div className="card-body">
          <p className="mb-3">
            <strong>{row.f} {row.l}</strong> {row.mid && <span className="text-muted">({row.mid})</span>} has asked you to guarantee this loan.
          </p>
          <table className="table table-sm small mb-0">
            <tbody>
              <tr><th className="text-muted fw-normal w-50">Amount</th><td className="fw-bold">{naira(loan.amount)}</td></tr>
              <tr><th className="text-muted fw-normal">Purpose</th><td>{loan.purpose}</td></tr>
              <tr><th className="text-muted fw-normal">Repayment period</th><td>{loan.repaymentPeriod} months</td></tr>
              <tr><th className="text-muted fw-normal">Monthly repayment</th><td>{naira(loan.monthlyAmount)}</td></tr>
              <tr><th className="text-muted fw-normal">Applied</th><td>{fmtDate(loan.createdAt)}</td></tr>
              <tr><th className="text-muted fw-normal">Loan status</th><td><span className={`badge ${LOAN_STATUS[loan.status].badge}`}>{LOAN_STATUS[loan.status].label}</span></td></tr>
              <tr><th className="text-muted fw-normal">Other guarantor</th><td>{others.map((o) => `${o.firstName} ${o.lastName} (${o.status})`).join(", ") || "—"}</td></tr>
            </tbody>
          </table>
        </div>
      </div>
      {open ? (
        <div className="card shadow-sm">
          <div className="card-body">
            <div className="alert alert-warning small">
              <i className="bi bi-exclamation-triangle me-1" />
              By accepting, you agree to stand as guarantor until this loan is fully repaid. While it is running you cannot apply for a loan or guarantee another one.
            </div>
            <div className="row g-3">
              <div className="col-md-5">
                <PostForm action={respondToGuarantee} confirm="Accept to guarantee this loan?">
                  <input type="hidden" name="loan_id" value={loanId} />
                  <input type="hidden" name="action" value="accept" />
                  <SubmitButton icon="bi-check-circle" className="btn btn-success w-100">Accept</SubmitButton>
                </PostForm>
              </div>
              <div className="col-md-7">
                <PostForm action={respondToGuarantee} confirm="Decline this request? The loan application will be rejected.">
                  <input type="hidden" name="loan_id" value={loanId} />
                  <input type="hidden" name="action" value="reject" />
                  <input type="text" name="reject_reason" className="form-control form-control-sm mb-2" maxLength={1000} placeholder="Reason (optional)" />
                  <SubmitButton icon="bi-x-circle" className="btn btn-outline-danger w-100">Decline</SubmitButton>
                </PostForm>
              </div>
            </div>
          </div>
        </div>
      ) : (
        <div className="alert alert-secondary">
          You {g.status === "pending" ? "can no longer respond to" : `have ${g.status}`} this request.
          {g.rejectReason && <div className="small mt-1">Reason: {g.rejectReason}</div>}
        </div>
      )}
    </div>
  );
}
