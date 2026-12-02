"use client";

import { useActionState, useState } from "react";
import { useFormStatus } from "react-dom";
import { naira } from "@/lib/format";
import { startDonation, type DonateState } from "./actions";

const PRESETS = [500, 1000, 2000, 5000, 10000, 20000];

function DonateButton({ amount }: { amount: number }) {
  const { pending } = useFormStatus();
  const ok = amount >= 100;
  return (
    <button type="submit" className="btn btn-primary btn-lg w-100 py-3 fw-bold" disabled={!ok || pending}>
      {pending ? <span className="spinner-border spinner-border-sm me-2" /> : <i className="bi bi-lock-fill me-2" />}
      {pending ? "Redirecting to Paystack…" : ok ? `Donate ${naira(amount)}` : "Select an amount to continue"}
    </button>
  );
}

export function DonateForm({ slug }: { slug: string }) {
  const [state, action] = useActionState<DonateState, FormData>(startDonation, {});
  const [choice, setChoice] = useState<number | "custom" | null>(null);
  const [custom, setCustom] = useState("");
  const amount = choice === "custom" ? Number(custom) || 0 : (choice ?? 0);
  const v = state.values ?? {};

  return (
    <form action={action}>
      {state.error && <div className="alert alert-danger">{state.error}</div>}
      <input type="hidden" name="slug" value={slug} />
      <input type="hidden" name="amount" value={amount || ""} />
      <div className="mb-4">
        <label className="form-label fw-semibold">Select or Enter Amount</label>
        <div className="d-flex flex-wrap gap-2 mb-2">
          {PRESETS.map((p) => (
            <button key={p} type="button" className={`amount-btn ${choice === p ? "active" : ""}`} onClick={() => setChoice(p)}>
              {naira(p).replace(".00", "")}
            </button>
          ))}
          <button type="button" className={`amount-btn ${choice === "custom" ? "active" : ""}`} onClick={() => setChoice("custom")}>
            Custom
          </button>
        </div>
        {choice === "custom" && (
          <div className="input-group">
            <span className="input-group-text">₦</span>
            <input type="number" className="form-control" placeholder="Enter amount" min={100} step="0.01" value={custom} onChange={(e) => setCustom(e.target.value)} autoFocus />
          </div>
        )}
        <div className="form-text">Minimum donation: ₦100</div>
      </div>
      <div className="row g-3 mb-3">
        <div className="col-sm-6">
          <label className="form-label fw-semibold">Your Name <span className="text-danger">*</span></label>
          <input type="text" name="donor_name" className="form-control" defaultValue={v.donor_name} placeholder="Full name" maxLength={255} required />
        </div>
        <div className="col-sm-6">
          <label className="form-label fw-semibold">Email Address <span className="text-danger">*</span></label>
          <input type="email" name="donor_email" className="form-control" defaultValue={v.donor_email} placeholder="your@email.com" maxLength={255} required />
          <div className="form-text">Paystack sends your receipt here.</div>
        </div>
      </div>
      <div className="mb-3">
        <label className="form-label fw-semibold">Leave a Message (optional)</label>
        <textarea name="message" className="form-control" rows={2} defaultValue={v.message} maxLength={2000} placeholder="Words of encouragement or a note to the beneficiary..." />
      </div>
      <div className="mb-4 form-check">
        <input type="checkbox" className="form-check-input" name="is_anonymous" id="anon-check" />
        <label className="form-check-label" htmlFor="anon-check">Donate anonymously (your name won&apos;t appear on the donors list)</label>
      </div>
      <DonateButton amount={amount} />
      <div className="text-center mt-2 small text-muted">
        <i className="bi bi-shield-check me-1 text-success" />
        Secured by Paystack
      </div>
    </form>
  );
}
