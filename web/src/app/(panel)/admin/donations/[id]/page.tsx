import Link from "next/link";
import { notFound } from "next/navigation";
import { desc, eq } from "drizzle-orm";
import { getDb, schema } from "@/db";
import { requireRole } from "@/lib/auth";
import { campaignFigures, listCampaigns } from "@/lib/community";
import { fmtDate, fmtDateTime, naira } from "@/lib/format";
import { Flash } from "@/components/Flash";
import { PostForm } from "@/components/PostForm";
import { SubmitButton } from "@/components/forms";
import { CopyLink } from "@/components/staff/CopyLink";
import { campaignViewAction } from "../../../community-actions";

export const metadata = { title: "Campaign" };

const DON_BADGE = { success: "success", pending: "warning text-dark", failed: "danger" } as const;

export default async function AdminCampaignView({ params }: { params: Promise<{ id: string }> }) {
  await requireRole("admin");
  const id = Number((await params).id) || 0;
  const [c] = await listCampaigns({ id });
  if (!c) notFound();
  const f = campaignFigures(c);
  const db = await getDb();
  const DP = schema.donationPayments;
  const W = schema.donationWithdrawals;
  const U = schema.users;
  const [donations, withdrawals] = await Promise.all([
    db.select().from(DP).where(eq(DP.campaignId, id)).orderBy(desc(DP.createdAt)),
    db.select({ w: W, firstName: U.firstName, lastName: U.lastName }).from(W).innerJoin(U, eq(U.id, W.withdrawnBy)).where(eq(W.campaignId, id)).orderBy(desc(W.createdAt)),
  ]);

  return (
    <>
      <Link href="/admin/donations" className="text-decoration-none text-muted small"><i className="bi bi-arrow-left me-1" />All Campaigns</Link>
      <div className="d-flex justify-content-between align-items-start flex-wrap gap-2 mt-2 mb-3">
        <div>
          <h4 className="fw-bold mb-1">{c.title}</h4>
          <div className="small text-muted">
            <span className="badge bg-secondary me-1">{c.status}</span>
            {f.beneficiary.label ? `For: ${f.beneficiary.label}` : "General fund"}
            {c.deadline ? ` · Deadline ${fmtDate(c.deadline)}` : ""}
          </div>
        </div>
      </div>
      <Flash />
      <div className="row g-3 mb-3">
        {[
          ["Raised", naira(f.raised), "success"],
          ["Disbursed", naira(f.withdrawn), "warning"],
          ["Available", naira(f.available), "primary"],
          ["Target", f.target > 0 ? `${naira(f.target)} (${f.pct}%)` : "None", "secondary"],
        ].map(([label, v, color]) => (
          <div key={label} className="col-6 col-md-3">
            <div className="card shadow-sm"><div className="card-body py-3"><div className={`fw-bold text-${color}`}>{v}</div><div className="small text-muted">{label}</div></div></div>
          </div>
        ))}
      </div>
      {c.status !== "draft" && <div className="mb-4"><CopyLink path={`/donate?ref=${c.slug}`} /></div>}

      <div className="row g-4">
        <div className="col-lg-8">
          <div className="card shadow-sm mb-4">
            <div className="card-header bg-white fw-semibold py-3">Donations <span className="badge bg-secondary ms-1">{donations.length}</span></div>
            {donations.length === 0 ? (
              <div className="card-body text-center text-muted py-4 small">No donations yet.</div>
            ) : (
              <div className="table-responsive">
                <table className="table table-hover align-middle mb-0 small">
                  <thead className="table-light">
                    <tr><th>Donor</th><th>Amount</th><th>Method</th><th>Status</th><th>Date</th><th /></tr>
                  </thead>
                  <tbody>
                    {donations.map((d) => (
                      <tr key={d.id}>
                        <td>
                          <div className="fw-semibold">{d.donorName}{d.isAnonymous && <span className="badge bg-light text-muted border ms-1">anonymous</span>}</div>
                          <div className="text-muted" style={{ fontSize: ".72rem" }}>{d.donorEmail}</div>
                          {d.message && <div className="text-muted fst-italic" style={{ fontSize: ".72rem" }}>&ldquo;{d.message}&rdquo;</div>}
                        </td>
                        <td className="fw-semibold text-nowrap">{naira(d.amount)}</td>
                        <td>{d.method === "manual" ? "Manual" : "Paystack"}</td>
                        <td><span className={`badge bg-${DON_BADGE[d.status]}`}>{d.status}</span></td>
                        <td className="text-nowrap">{fmtDateTime(d.createdAt)}</td>
                        <td>
                          <PostForm action={campaignViewAction} confirm="Remove this donation record?">
                            <input type="hidden" name="campaign_id" value={id} />
                            <input type="hidden" name="action" value="delete_donation" />
                            <input type="hidden" name="donation_id" value={d.id} />
                            <button className="btn btn-sm btn-outline-danger" title="Remove"><i className="bi bi-trash" /></button>
                          </PostForm>
                        </td>
                      </tr>
                    ))}
                  </tbody>
                </table>
              </div>
            )}
          </div>

          <div className="card shadow-sm">
            <div className="card-header bg-white fw-semibold py-3">Withdrawals / Disbursements</div>
            {withdrawals.length === 0 ? (
              <div className="card-body text-center text-muted py-4 small">No withdrawals recorded.</div>
            ) : (
              <div className="list-group list-group-flush">
                {withdrawals.map(({ w, firstName, lastName }) => (
                  <div key={w.id} className="list-group-item d-flex justify-content-between small">
                    <div>
                      <div className="fw-semibold">{naira(w.amount)}</div>
                      <div className="text-muted">{w.notes ?? "—"}</div>
                    </div>
                    <div className="text-end text-muted">{firstName} {lastName}<div>{fmtDateTime(w.createdAt)}</div></div>
                  </div>
                ))}
              </div>
            )}
          </div>
        </div>

        <div className="col-lg-4">
          <div className="card shadow-sm mb-3">
            <div className="card-header bg-white fw-semibold py-3"><i className="bi bi-cash me-2" />Record Manual Donation</div>
            <div className="card-body">
              <PostForm action={campaignViewAction}>
                <input type="hidden" name="campaign_id" value={id} />
                <input type="hidden" name="action" value="manual_donation" />
                <input type="text" name="donor_name" className="form-control form-control-sm mb-2" placeholder="Donor name *" maxLength={255} required />
                <input type="email" name="donor_email" className="form-control form-control-sm mb-2" placeholder="Donor email *" maxLength={255} required />
                <input type="number" name="amount" className="form-control form-control-sm mb-2" placeholder="Amount (₦) *" min={1} step="0.01" required />
                <textarea name="notes" className="form-control form-control-sm mb-2" rows={2} placeholder="Notes / message (optional)" />
                <div className="form-check mb-2">
                  <input className="form-check-input" type="checkbox" name="is_anonymous" id="m_anon" />
                  <label className="form-check-label small" htmlFor="m_anon">Anonymous</label>
                </div>
                <SubmitButton icon="bi-plus-lg" className="btn btn-sm btn-success w-100">Record Donation</SubmitButton>
              </PostForm>
            </div>
          </div>

          <div className="card shadow-sm mb-3">
            <div className="card-header bg-white fw-semibold py-3"><i className="bi bi-box-arrow-up me-2" />Record Withdrawal</div>
            <div className="card-body">
              <PostForm action={campaignViewAction} confirm="Record this withdrawal?">
                <input type="hidden" name="campaign_id" value={id} />
                <input type="hidden" name="action" value="withdraw" />
                <input type="number" name="withdraw_amount" className="form-control form-control-sm mb-2" placeholder={`Amount (₦), available ${naira(f.available)}`} min={1} step="0.01" required />
                <textarea name="withdraw_notes" className="form-control form-control-sm mb-2" rows={2} placeholder="What was it used for?" />
                <SubmitButton icon="bi-check2" className="btn btn-sm btn-warning w-100">Record Withdrawal</SubmitButton>
              </PostForm>
            </div>
          </div>

          <div className="card shadow-sm">
            <div className="card-header bg-white fw-semibold py-3"><i className="bi bi-pencil me-2" />Edit Campaign</div>
            <div className="card-body">
              <PostForm action={campaignViewAction}>
                <input type="hidden" name="campaign_id" value={id} />
                <input type="hidden" name="action" value="edit_campaign" />
                <label className="form-label small fw-semibold">Title</label>
                <input type="text" name="title" className="form-control form-control-sm mb-2" defaultValue={c.title} maxLength={255} required />
                <label className="form-label small fw-semibold">Description</label>
                <textarea name="description" className="form-control form-control-sm mb-2" rows={3} defaultValue={c.description ?? ""} />
                <div className="row g-2 mb-2">
                  <div className="col-6">
                    <label className="form-label small fw-semibold">Target (₦)</label>
                    <input type="number" name="target_amount" className="form-control form-control-sm" min={0} step="0.01" defaultValue={Number(c.target_amount)} />
                  </div>
                  <div className="col-6">
                    <label className="form-label small fw-semibold">Deadline</label>
                    <input type="date" name="deadline" className="form-control form-control-sm" defaultValue={c.deadline ?? ""} />
                  </div>
                </div>
                <label className="form-label small fw-semibold">Status</label>
                <select name="status" className="form-select form-select-sm mb-2" defaultValue={c.status}>
                  <option value="active">Active</option>
                  <option value="closed">Closed</option>
                  <option value="draft">Draft</option>
                </select>
                <div className="form-check mb-3">
                  <input className="form-check-input" type="checkbox" name="show_donors" id="e_show" defaultChecked={c.show_donors} />
                  <label className="form-check-label small" htmlFor="e_show">Show donors publicly</label>
                </div>
                <SubmitButton icon="bi-check2" className="btn btn-sm btn-outline-primary w-100">Save Changes</SubmitButton>
              </PostForm>
            </div>
          </div>
        </div>
      </div>
    </>
  );
}
