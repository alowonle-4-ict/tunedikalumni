"use client";
import Link from "next/link";
import { useState } from "react";
import { naira } from "@/lib/format";

/** Step 2 of manual clearance: type, period, amount (auto-filled, editable), method, reference, notes. */
export function ClearanceForm({
  action,
  userId,
  back,
  registrationFee,
  periods,
  isActive,
  cancelHref,
}: {
  action: (fd: FormData) => Promise<void>;
  userId: number;
  back: string;
  registrationFee: number;
  periods: { value: string; label: string; amount: number }[];
  isActive: boolean;
  cancelHref: string;
}) {
  const [type, setType] = useState("dues");
  const [period, setPeriod] = useState("annually");
  const auto = type === "registration" ? registrationFee : (periods.find((p) => p.value === period)?.amount ?? 0);
  const [amount, setAmount] = useState(String(auto));
  const sync = (t: string, p: string) => setAmount(String(t === "registration" ? registrationFee : (periods.find((x) => x.value === p)?.amount ?? 0)));
  const confirmText = isActive
    ? "This will RESET this member's active membership to start today for the selected dues period. Continue?"
    : "This will clear the payment and immediately activate membership for this member. Continue?";
  return (
    <form action={action} onSubmit={(e) => { if (!confirm(confirmText)) e.preventDefault(); }}>
      <input type="hidden" name="user_id" value={userId} />
      <input type="hidden" name="back" value={back} />
      <div className="row g-3">
        <div className="col-sm-6">
          <label className="form-label fw-semibold">Payment Type <span className="text-danger">*</span></label>
          <select name="payment_type" className="form-select" value={type} onChange={(e) => { setType(e.target.value); sync(e.target.value, period); }} required>
            <option value="registration">Registration Fee (one-time)</option>
            <option value="dues">Membership Dues</option>
          </select>
        </div>
        {type === "dues" && (
          <div className="col-sm-6">
            <label className="form-label fw-semibold">Dues Period <span className="text-danger">*</span></label>
            <select name="dues_period" className="form-select" value={period} onChange={(e) => { setPeriod(e.target.value); sync(type, e.target.value); }}>
              {periods.map((p) => (
                <option key={p.value} value={p.value}>{p.label} ({naira(p.amount)})</option>
              ))}
            </select>
          </div>
        )}
        <div className="col-sm-6">
          <label className="form-label fw-semibold">Amount Paid <span className="text-danger">*</span></label>
          <div className="input-group">
            <span className="input-group-text">₦</span>
            <input type="number" name="amount" className="form-control" step="0.01" min="1" value={amount} onChange={(e) => setAmount(e.target.value)} required />
          </div>
          <div className="form-text">Auto-filled from the selected type/period — you can override it.</div>
        </div>
        <div className="col-sm-6">
          <label className="form-label fw-semibold">Payment Method <span className="text-danger">*</span></label>
          <select name="pay_method" className="form-select" required>
            <option value="bank_transfer">Bank Transfer</option>
            <option value="cash">Cash Payment</option>
            <option value="cheque">Cheque</option>
            <option value="manual">Manual / Other</option>
          </select>
        </div>
        <div className="col-sm-6">
          <label className="form-label fw-semibold">Transaction / Teller Reference</label>
          <input type="text" name="reference" className="form-control" placeholder="e.g. Bank teller number, transfer ref..." />
          <div className="form-text">Leave blank to auto-generate a reference.</div>
        </div>
        <div className="col-sm-6">
          <label className="form-label fw-semibold">Internal Notes</label>
          <input type="text" name="notes" className="form-control" placeholder="e.g. Confirmed by branch manager on 10 Apr 2026" />
        </div>
      </div>
      <div className="mt-4 d-flex gap-2">
        <button type="submit" className="btn btn-success px-4">
          <i className="bi bi-check2-circle me-2" />
          {isActive ? "Reset & Clear Payment" : "Clear Payment"}
        </button>
        <Link href={cancelHref} className="btn btn-outline-secondary">Cancel</Link>
      </div>
    </form>
  );
}
