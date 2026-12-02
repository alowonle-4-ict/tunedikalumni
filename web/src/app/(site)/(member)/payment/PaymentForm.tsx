"use client";
import { useState } from "react";
import { naira } from "@/lib/format";
import { ActionForm, FileWithPreview } from "@/components/ActionForm";
import { SubmitButton } from "@/components/forms";
import { startPaystackPayment, submitOfflineReceipt } from "../actions";

type Period = { value: string; label: string; amount: number };

/** Dues period cards + Paystack / bank-transfer panels (same layout as pages/payment.php). */
export function PaymentForm({
  type,
  registrationFee,
  periods,
  online,
  offline,
  bank,
}: {
  type: "registration" | "dues";
  registrationFee: number;
  periods: Period[];
  online: boolean;
  offline: boolean;
  bank: { bankName: string; accNum: string; accName: string } | null;
}) {
  const [period, setPeriod] = useState("annually");
  const [method, setMethod] = useState<"paystack" | "offline" | null>(online ? "paystack" : offline ? "offline" : null);
  const amount = type === "dues" ? (periods.find((p) => p.value === period)?.amount ?? 0) : registrationFee;
  const label = type === "dues" ? "Membership Dues" : "Registration Fee";

  return (
    <>
      <div className="text-center mb-4">
        <h2 className="fw-bold">
          <i className="bi bi-credit-card-fill me-2" style={{ color: "var(--primary)" }} />
          {type === "dues" ? "Pay Membership Dues" : "Registration Payment"}
        </h2>
        <p className="text-muted">
          {label}: <strong className="text-primary">{naira(amount)}</strong>
        </p>
      </div>

      {type === "dues" && (
        <div className="card mb-4">
          <div className="card-body">
            <h6 className="fw-bold mb-3">
              <i className="bi bi-calendar-range me-2 text-primary" />
              Choose Your Dues Period
            </h6>
            <div className="row g-2">
              {periods.map((p) => (
                <div className="col-6 col-sm-3" key={p.value}>
                  <button type="button" className={`period-card h-100 w-100 text-center py-3 ${period === p.value ? "selected" : ""}`} onClick={() => setPeriod(p.value)}>
                    <div className="fw-bold">{p.label}</div>
                    <div className="text-primary fw-semibold small">{naira(p.amount)}</div>
                  </button>
                </div>
              ))}
            </div>
          </div>
        </div>
      )}

      {!method ? (
        <div className="alert alert-warning">
          <i className="bi bi-exclamation-triangle me-1" />
          No payment methods are currently available. Please contact the administrator.
        </div>
      ) : (
        <>
          <div className="row g-3 mb-4">
            <MethodCard id="paystack" enabled={online} checked={method === "paystack"} onPick={() => setMethod("paystack")} icon="bi-credit-card text-primary" title="Pay Online" sub="Paystack — Card, Bank Transfer, USSD" />
            <MethodCard id="offline" enabled={offline} checked={method === "offline"} onPick={() => setMethod("offline")} icon="bi-bank text-warning" title="Bank Transfer" sub="Upload receipt for verification" />
          </div>

          {method === "paystack" && online && (
            <div className="card mb-3">
              <div className="card-body">
                <h6 className="fw-bold mb-3">
                  <i className="bi bi-shield-check me-2 text-success" />
                  Secure Online Payment
                </h6>
                <ul className="list-unstyled text-muted small mb-3">
                  <li><i className="bi bi-check2 me-2 text-success" />Card (Visa, Mastercard, Verve)</li>
                  <li><i className="bi bi-check2 me-2 text-success" />Bank Transfer</li>
                  <li><i className="bi bi-check2 me-2 text-success" />USSD</li>
                  <li><i className="bi bi-check2 me-2 text-success" />Instant activation after payment</li>
                </ul>
                <ActionForm action={startPaystackPayment}>
                  {type === "dues" && <input type="hidden" name="dues_period" value={period} />}
                  <SubmitButton icon="bi-lock-fill">
                    Pay {naira(amount)} — {label}
                  </SubmitButton>
                </ActionForm>
              </div>
            </div>
          )}

          {method === "offline" && offline && (
            <div className="card mb-3">
              <div className="card-body">
                <h6 className="fw-bold mb-3">
                  <i className="bi bi-bank me-2 text-warning" />
                  Bank Transfer Details
                </h6>
                {bank ? (
                  <>
                    <table className="table table-bordered table-sm mb-3">
                      <tbody>
                        <tr><th className="bg-light" style={{ width: "40%" }}>Bank Name</th><td>{bank.bankName}</td></tr>
                        <tr><th className="bg-light">Account Number</th><td className="fw-bold font-monospace">{bank.accNum}</td></tr>
                        <tr><th className="bg-light">Account Name</th><td>{bank.accName}</td></tr>
                        <tr><th className="bg-light">Amount</th><td className="fw-bold text-primary">{naira(amount)}</td></tr>
                      </tbody>
                    </table>
                    <div className="alert alert-info small">
                      <i className="bi bi-info-circle me-1" />
                      Transfer the exact amount, then upload your receipt below. Your membership will be activated once verified (usually within 24 hours).
                    </div>
                  </>
                ) : (
                  <div className="alert alert-warning">Bank details have not been configured. Please contact the administrator.</div>
                )}
                <ActionForm action={submitOfflineReceipt}>
                  {type === "dues" && <input type="hidden" name="dues_period" value={period} />}
                  <div className="mb-3">
                    <label className="form-label fw-semibold">
                      Upload Payment Receipt <span className="text-danger">*</span>
                    </label>
                    <FileWithPreview name="receipt" accept="image/jpeg,image/png,image/gif,application/pdf" maxMB={10} required />
                    <div className="form-text">Accepted formats: JPG, PNG, PDF. Max size: 10 MB.</div>
                  </div>
                  <SubmitButton icon="bi-upload" className="btn btn-warning w-100 py-2 fw-semibold">
                    Submit Receipt for Verification
                  </SubmitButton>
                </ActionForm>
              </div>
            </div>
          )}
        </>
      )}
    </>
  );
}

function MethodCard({ id, enabled, checked, onPick, icon, title, sub }: { id: string; enabled: boolean; checked: boolean; onPick: () => void; icon: string; title: string; sub: string }) {
  return (
    <div className="col-6">
      <label className="d-block w-100 h-100">
        <div className={`payment-method-card h-100 ${enabled ? "" : "opacity-50"} ${checked ? "selected" : ""}`}>
          <div className="d-flex align-items-center gap-3">
            <input type="radio" name="payment_method" value={id} className="form-check-input mt-0" disabled={!enabled} checked={checked} onChange={onPick} />
            <div>
              <div className="fw-bold">
                <i className={`bi ${icon} me-1`} />
                {title}
              </div>
              <div className="text-muted small">{sub}</div>
            </div>
          </div>
        </div>
      </label>
    </div>
  );
}
