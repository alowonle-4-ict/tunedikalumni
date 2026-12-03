"use client";

import { useActionState, useState } from "react";
import { ErrorList, SubmitButton } from "@/components/forms";
import { FileWithPreview } from "@/components/ActionForm";
import { naira } from "@/lib/format";
import { applyForLoan, startLoanRepayment, submitOfflineRepayment, type LoanState } from "../loan-actions";

type Bank = { name: string; number: string; account: string };

/** Online (Paystack) or bank-transfer repayment for an active loan. */
export function RepayPanel({ loanId, balance, monthly, fee, online, bank }: { loanId: number; balance: number; monthly: number; fee: number; online: boolean; bank: Bank }) {
  const [tab, setTab] = useState<"online" | "offline">(online ? "online" : "offline");
  const [amount, setAmount] = useState(String(Math.min(monthly, balance)));
  const [onState, onAction] = useActionState<LoanState, FormData>(startLoanRepayment, {});
  const [offState, offAction] = useActionState<LoanState, FormData>(submitOfflineRepayment, {});
  const p = Number(amount) || 0;
  const amountField = (
    <div className="mb-3">
      <label className="form-label fw-semibold small">Amount to Repay (₦)</label>
      <input type="number" name="principal_amount" className="form-control" min={1} max={balance} step="0.01" required value={amount} onChange={(e) => setAmount(e.target.value)} placeholder="Enter principal amount" />
      <div className="form-text">
        Balance {naira(balance)} · monthly {naira(monthly)} · a {naira(fee)} transaction fee is added{p > 0 ? `, total ${naira(p + fee)}` : ""}.
      </div>
    </div>
  );
  return (
    <div className="border rounded p-3 bg-light">
      <ul className="nav nav-pills nav-fill mb-3 small">
        {online && (
          <li className="nav-item">
            <button type="button" className={`nav-link ${tab === "online" ? "active" : ""}`} onClick={() => setTab("online")}><i className="bi bi-credit-card me-1" />Pay Online</button>
          </li>
        )}
        <li className="nav-item">
          <button type="button" className={`nav-link ${tab === "offline" ? "active" : ""}`} onClick={() => setTab("offline")}><i className="bi bi-bank me-1" />Bank Transfer</button>
        </li>
      </ul>
      {tab === "online" ? (
        <form action={onAction}>
          <ErrorList errors={onState.errors} />
          <input type="hidden" name="loan_id" value={loanId} />
          {amountField}
          <SubmitButton icon="bi-lock-fill" className="btn btn-success w-100">Pay {p > 0 ? naira(p + fee) : ""} with Paystack</SubmitButton>
        </form>
      ) : (
        <form action={offAction}>
          <ErrorList errors={offState.errors} />
          <input type="hidden" name="loan_id" value={loanId} />
          {amountField}
          <div className="alert alert-info small py-2">
            <div className="fw-semibold mb-1">Alumni Account — Transfer To:</div>
            {bank.number ? (
              <>
                <div>Bank: <strong>{bank.name}</strong></div>
                <div>Account Number: <strong>{bank.number}</strong></div>
                <div>Account Name: <strong>{bank.account}</strong></div>
              </>
            ) : (
              <div>Bank account details not configured. Contact admin.</div>
            )}
          </div>
          <div className="mb-3">
            <label className="form-label fw-semibold small">Upload Transfer Receipt</label>
            <FileWithPreview name="receipt" accept="image/jpeg,image/png,image/gif,application/pdf" maxMB={4} required />
            <div className="form-text">JPG, PNG or PDF. Max 4 MB.</div>
          </div>
          <div className="mb-3">
            <label className="form-label fw-semibold small">Notes (optional)</label>
            <input type="text" name="notes" className="form-control" maxLength={1000} placeholder="e.g. Transfer ref: 1234567890" />
          </div>
          <SubmitButton icon="bi-upload" className="btn btn-primary w-100">Submit Receipt</SubmitButton>
        </form>
      )}
    </div>
  );
}

/** Loan application form with live monthly repayment estimate (pages/loan_apply.php). */
export function ApplyForm({ members }: { members: { id: number; name: string; membershipId: string | null; busy: boolean }[] }) {
  const [state, action] = useActionState<LoanState, FormData>(applyForLoan, {});
  const v = state.values ?? {};
  const [amount, setAmount] = useState(v.amount ?? "");
  const [period, setPeriod] = useState(v.repayment_period ?? "");
  const monthly = Number(amount) > 0 && Number(period) > 0 ? Math.ceil(Number(amount) / Number(period)) : 0;
  const options = (
    <>
      <option value="">Select a member…</option>
      {members.map((m) => (
        <option key={m.id} value={m.id} disabled={m.busy}>
          {m.name}
          {m.membershipId ? ` (${m.membershipId})` : ""}
          {m.busy ? " — already guaranteeing a loan" : ""}
        </option>
      ))}
    </>
  );
  return (
    <form action={action} autoComplete="off">
      <ErrorList errors={state.errors} />
      <div className="card border-0 shadow-sm mb-4">
        <div className="card-header fw-semibold bg-primary text-white"><i className="bi bi-cash-coin me-2" />Loan Details</div>
        <div className="card-body p-4">
          <div className="row g-3">
            <div className="col-sm-6">
              <label className="form-label fw-semibold">Amount (₦) <span className="text-danger">*</span></label>
              <input type="number" name="amount" className="form-control" min={1000} step="0.01" required value={amount} onChange={(e) => setAmount(e.target.value)} />
            </div>
            <div className="col-sm-6">
              <label className="form-label fw-semibold">Repayment Period <span className="text-danger">*</span></label>
              <select name="repayment_period" className="form-select" required value={period} onChange={(e) => setPeriod(e.target.value)}>
                <option value="">Select…</option>
                {Array.from({ length: 24 }, (_, i) => i + 1).map((m) => (
                  <option key={m} value={m}>{m} month{m > 1 ? "s" : ""}</option>
                ))}
              </select>
            </div>
            {monthly > 0 && (
              <div className="col-12">
                <div className="alert alert-light border small mb-0">
                  Monthly repayment: <strong>{naira(monthly)}</strong> (+ ₦150 transaction fee per payment)
                </div>
              </div>
            )}
            <div className="col-12">
              <label className="form-label fw-semibold">Purpose <span className="text-danger">*</span></label>
              <textarea name="purpose" className="form-control" rows={3} required defaultValue={v.purpose} placeholder="What is the loan for?" />
            </div>
          </div>
        </div>
      </div>
      <div className="card border-0 shadow-sm mb-4">
        <div className="card-header fw-semibold bg-white"><i className="bi bi-bank2 me-2" />Your Bank Account (for disbursement)</div>
        <div className="card-body p-4 row g-3">
          <div className="col-sm-6">
            <label className="form-label fw-semibold">Bank Name <span className="text-danger">*</span></label>
            <input type="text" name="bank_name" className="form-control" maxLength={100} required defaultValue={v.bank_name} />
          </div>
          <div className="col-sm-6">
            <label className="form-label fw-semibold">Account Number <span className="text-danger">*</span></label>
            <input type="text" name="account_number" className="form-control" inputMode="numeric" pattern="\d{10}" maxLength={10} required defaultValue={v.account_number} />
          </div>
          <div className="col-12">
            <label className="form-label fw-semibold">Account Name <span className="text-danger">*</span></label>
            <input type="text" name="account_name" className="form-control" maxLength={200} required defaultValue={v.account_name} />
          </div>
        </div>
      </div>
      <div className="card border-0 shadow-sm mb-4">
        <div className="card-header fw-semibold bg-white"><i className="bi bi-people me-2" />Guarantors</div>
        <div className="card-body p-4">
          <p className="small text-muted">Select two active members. Each must accept before the loan goes to the admin for approval.</p>
          <div className="row g-3">
            <div className="col-sm-6">
              <label className="form-label fw-semibold">Guarantor 1 <span className="text-danger">*</span></label>
              <select name="guarantor1" className="form-select" required defaultValue={v.guarantor1 ?? ""}>{options}</select>
            </div>
            <div className="col-sm-6">
              <label className="form-label fw-semibold">Guarantor 2 <span className="text-danger">*</span></label>
              <select name="guarantor2" className="form-select" required defaultValue={v.guarantor2 ?? ""}>{options}</select>
            </div>
          </div>
        </div>
      </div>
      <SubmitButton icon="bi-send" className="btn btn-primary w-100 py-2 fw-semibold">Submit Application</SubmitButton>
    </form>
  );
}
