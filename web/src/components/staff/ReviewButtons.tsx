"use client";
import { useState } from "react";

type Action = (fd: FormData) => Promise<void>;

export function ApproveButton({ action, paymentId, back, scope }: { action: Action; paymentId: number; back: string; scope: string }) {
  return (
    <form action={action} className="d-inline" onSubmit={(e) => { if (!confirm("Approve this payment and activate membership?")) e.preventDefault(); }}>
      <input type="hidden" name="decision" value="approve" />
      <input type="hidden" name="payment_id" value={paymentId} />
      <input type="hidden" name="back" value={back} />
      <input type="hidden" name="scope" value={scope} />
      <button type="submit" className="btn btn-sm btn-success">
        <i className="bi bi-check-lg me-1" />Approve
      </button>
    </form>
  );
}

/** Reject with an optional reason (inline, replaces the PHP Bootstrap modal). */
export function RejectButton({ action, paymentId, back, scope, name }: { action: Action; paymentId: number; back: string; scope: string; name: string }) {
  const [open, setOpen] = useState(false);
  if (!open) {
    return (
      <button type="button" className="btn btn-sm btn-danger ms-1" onClick={() => setOpen(true)}>
        <i className="bi bi-x-lg me-1" />Reject
      </button>
    );
  }
  return (
    <form action={action} className="mt-2 p-2 border rounded bg-light text-start" style={{ minWidth: 240, whiteSpace: "normal" }}>
      <input type="hidden" name="decision" value="reject" />
      <input type="hidden" name="payment_id" value={paymentId} />
      <input type="hidden" name="back" value={back} />
      <input type="hidden" name="scope" value={scope} />
      <div className="small text-muted mb-1">Reject {name}&apos;s payment and notify them by email.</div>
      <textarea name="notes" className="form-control form-control-sm mb-2" rows={2} placeholder="Reason (optional), e.g. receipt unclear" />
      <button type="submit" className="btn btn-sm btn-danger">Reject Payment</button>{" "}
      <button type="button" className="btn btn-sm btn-outline-secondary" onClick={() => setOpen(false)}>Cancel</button>
    </form>
  );
}
