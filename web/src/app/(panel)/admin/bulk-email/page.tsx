import { and, count, eq, gte, isNull, lte } from "drizzle-orm";
import { getDb, schema } from "@/db";
import { requireRole } from "@/lib/auth";
import { smtpConfigured } from "@/lib/mailer";
import { todayLagos } from "@/lib/format";
import { Flash } from "@/components/Flash";
import { ActionForm } from "@/components/ActionForm";
import { SubmitButton } from "@/components/forms";
import { bulkEmailAction } from "../../actions";

export const metadata = { title: "Bulk Email" };
// Sending to every member can take a few minutes; allow the longest run Vercel permits.
export const maxDuration = 300;

export default async function BulkEmailPage() {
  await requireRole("admin");
  const db = await getDb();
  const U = schema.users;
  const M = schema.memberships;
  const today = todayLagos();
  const in30 = new Date(Date.now() + 30 * 86400_000).toISOString().slice(0, 10);
  const [[all], [active], [unpaid], [expiring], configured] = await Promise.all([
    db.select({ n: count() }).from(U).where(and(eq(U.role, "member"), eq(U.isActive, true))),
    db.select({ n: count() }).from(U).innerJoin(M, eq(M.userId, U.id)).where(and(eq(M.status, "active"), eq(U.isActive, true))),
    db.select({ n: count() }).from(U).leftJoin(M, and(eq(M.userId, U.id), eq(M.status, "active"))).where(and(eq(U.role, "member"), eq(U.isActive, true), isNull(M.id))),
    db.select({ n: count() }).from(U).innerJoin(M, eq(M.userId, U.id)).where(and(eq(M.status, "active"), gte(M.membershipExpiryDate, today), lte(M.membershipExpiryDate, in30), eq(U.isActive, true))),
    smtpConfigured(),
  ]);
  const options = [
    { v: "all_members", label: "All Members", icon: "bi-people-fill", color: "primary", n: all.n },
    { v: "active_members", label: "Active Members only", icon: "bi-patch-check-fill", color: "success", n: active.n },
    { v: "unpaid_members", label: "Unpaid Members only", icon: "bi-exclamation-circle", color: "warning", n: unpaid.n },
    { v: "expiring_30", label: "Expiring in 30 days", icon: "bi-clock-history", color: "danger", n: expiring.n },
  ];
  return (
    <>
      <div className="mb-4">
        <h4 className="fw-bold mb-1"><i className="bi bi-envelope-fill me-2 text-primary" />Bulk Email</h4>
        <p className="text-muted small mb-0">Send an email to a group of members using the site&apos;s SMTP account.</p>
      </div>
      <Flash />
      {!configured && (
        <div className="alert alert-warning small">
          <i className="bi bi-exclamation-triangle me-1" />
          Email (SMTP) is not set up yet. Add it under Settings → Email (SMTP) or as Vercel environment variables before sending.
        </div>
      )}
      <div className="row g-4">
        <div className="col-lg-8">
          <div className="card shadow-sm">
            <div className="card-body">
              <ActionForm action={bulkEmailAction} confirm="Send this email to the selected members now?">
                <label className="form-label fw-semibold">Send To <span className="text-danger">*</span></label>
                <div className="row g-2 mb-3">
                  {options.map((o, i) => (
                    <div className="col-sm-6" key={o.v}>
                      <label className="w-100 border rounded p-3 d-flex align-items-center gap-3" style={{ cursor: "pointer" }}>
                        <input type="radio" name="audience" value={o.v} defaultChecked={i === 0} className="form-check-input mt-0" />
                        <i className={`bi ${o.icon} text-${o.color} fs-5`} />
                        <div>
                          <div className="fw-semibold small">{o.label}</div>
                          <div className="text-muted" style={{ fontSize: ".75rem" }}>{o.n} recipient(s)</div>
                        </div>
                      </label>
                    </div>
                  ))}
                </div>
                <div className="mb-3">
                  <label className="form-label fw-semibold">Subject <span className="text-danger">*</span></label>
                  <input type="text" name="subject" className="form-control" maxLength={200} required />
                </div>
                <div className="mb-3">
                  <label className="form-label fw-semibold">Message <span className="text-danger">*</span></label>
                  <textarea name="body" className="form-control" rows={10} required placeholder={"Write your message here...\n\nYou can personalise with: {first_name}, {last_name}, {email}"} />
                  <div className="form-text">
                    Use <code>{"{first_name}"}</code>, <code>{"{last_name}"}</code>, <code>{"{email}"}</code> as personalisation tokens.
                  </div>
                </div>
                <SubmitButton icon="bi-send" className="btn btn-primary">Send Email</SubmitButton>
              </ActionForm>
            </div>
          </div>
        </div>
        <div className="col-lg-4">
          <div className="card">
            <div className="card-body small">
              <h6 className="fw-bold mb-3"><i className="bi bi-lightbulb me-1 text-warning" />Tips</h6>
              <ul className="ps-3 mb-0">
                <li className="mb-2">Use <strong>{"{first_name}"}</strong> to greet each member by name.</li>
                <li className="mb-2">Keep the subject short and specific.</li>
                <li className="mb-2">Large sends take a few minutes — keep this page open until it finishes.</li>
              </ul>
            </div>
          </div>
        </div>
      </div>
    </>
  );
}
