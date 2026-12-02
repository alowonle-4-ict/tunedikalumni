import Link from "next/link";
import { asc, eq } from "drizzle-orm";
import { getDb, schema } from "@/db";
import { requireRole } from "@/lib/auth";
import { campaignFigures, listCampaigns } from "@/lib/community";
import { fmtDate, naira } from "@/lib/format";
import { Flash } from "@/components/Flash";
import { ActionForm } from "@/components/ActionForm";
import { PostForm } from "@/components/PostForm";
import { SubmitButton } from "@/components/forms";
import { CopyLink } from "@/components/staff/CopyLink";
import { BeneficiaryFields } from "@/components/staff/BeneficiaryFields";
import { campaignListAction, createCampaign } from "../../community-actions";

export const metadata = { title: "Donations" };

const STATUS_BADGE = { active: "success", closed: "secondary", draft: "warning text-dark" } as const;

export default async function AdminDonationsPage() {
  await requireRole("admin");
  const db = await getDb();
  const U = schema.users;
  const [campaigns, members] = await Promise.all([
    listCampaigns(),
    db.select({ id: U.id, firstName: U.firstName, lastName: U.lastName }).from(U).where(eq(U.isActive, true)).orderBy(asc(U.firstName), asc(U.lastName)),
  ]);
  const totals = campaigns.reduce((a, c) => ({ raised: a.raised + Number(c.raised), withdrawn: a.withdrawn + Number(c.withdrawn), donors: a.donors + c.donors }), { raised: 0, withdrawn: 0, donors: 0 });

  return (
    <>
      <div className="mb-4">
        <h4 className="fw-bold mb-1"><i className="bi bi-heart-fill text-danger me-2" />Donation Campaigns</h4>
        <p className="text-muted small mb-0">Create campaigns and share their public donation link.</p>
      </div>
      <Flash />
      <div className="row g-3 mb-4">
        {[
          ["Campaigns", String(campaigns.length), "primary"],
          ["Total Raised", naira(totals.raised), "success"],
          ["Disbursed", naira(totals.withdrawn), "warning"],
          ["Donations", totals.donors.toLocaleString(), "info"],
        ].map(([label, v, color]) => (
          <div key={label} className="col-6 col-md-3">
            <div className="card shadow-sm"><div className="card-body py-3"><div className={`fs-5 fw-bold text-${color}`}>{v}</div><div className="small text-muted">{label}</div></div></div>
          </div>
        ))}
      </div>
      <div className="row g-4">
        <div className="col-lg-4">
          <div className="card shadow-sm">
            <div className="card-header bg-white fw-semibold py-3"><i className="bi bi-plus-circle me-2" />New Campaign</div>
            <div className="card-body">
              <ActionForm action={createCampaign}>
                <div className="mb-2">
                  <label className="form-label small fw-semibold">Title <span className="text-danger">*</span></label>
                  <input type="text" name="title" className="form-control form-control-sm" maxLength={255} required />
                </div>
                <div className="mb-2">
                  <label className="form-label small fw-semibold">Description</label>
                  <textarea name="description" className="form-control form-control-sm" rows={3} />
                </div>
                <div className="mb-2">
                  <label className="form-label small fw-semibold">Target amount (₦, 0 = no target)</label>
                  <input type="number" name="target_amount" className="form-control form-control-sm" min={0} step="0.01" defaultValue={0} />
                </div>
                <BeneficiaryFields members={members.map((m) => ({ id: m.id, name: `${m.firstName} ${m.lastName}` }))} />
                <div className="row g-2 mb-2">
                  <div className="col-6">
                    <label className="form-label small fw-semibold">Deadline</label>
                    <input type="date" name="deadline" className="form-control form-control-sm" />
                  </div>
                  <div className="col-6">
                    <label className="form-label small fw-semibold">Status</label>
                    <select name="status" className="form-select form-select-sm" defaultValue="active">
                      <option value="active">Active</option>
                      <option value="draft">Draft</option>
                    </select>
                  </div>
                </div>
                <div className="form-check mb-3">
                  <input className="form-check-input" type="checkbox" name="show_donors" id="show_donors" defaultChecked />
                  <label className="form-check-label small" htmlFor="show_donors">Show donors list on the public page</label>
                </div>
                <SubmitButton icon="bi-plus-lg" className="btn btn-sm btn-primary">Create Campaign</SubmitButton>
              </ActionForm>
            </div>
          </div>
        </div>
        <div className="col-lg-8">
          {campaigns.length === 0 ? (
            <div className="card shadow-sm"><div className="card-body text-center text-muted py-5">No campaigns yet.</div></div>
          ) : (
            <div className="d-flex flex-column gap-3">
              {campaigns.map((c) => {
                const f = campaignFigures(c);
                return (
                  <div key={c.id} className="card shadow-sm">
                    <div className="card-body">
                      <div className="d-flex justify-content-between align-items-start gap-2 flex-wrap">
                        <div>
                          <Link href={`/admin/donations/${c.id}`} className="fw-bold text-decoration-none">{c.title}</Link>{" "}
                          <span className={`badge bg-${STATUS_BADGE[c.status]}`}>{c.status}</span>
                          {f.deadlinePassed && c.status === "active" && <span className="badge bg-warning text-dark ms-1">Deadline passed</span>}
                          <div className="small text-muted">
                            {f.beneficiary.label ? `For: ${f.beneficiary.label} · ` : ""}
                            {c.deadline ? `Deadline ${fmtDate(c.deadline)} · ` : ""}
                            Created {fmtDate(c.created_at)}
                          </div>
                        </div>
                        <div className="d-flex gap-1">
                          <Link href={`/admin/donations/${c.id}`} className="btn btn-sm btn-outline-primary" title="Manage"><i className="bi bi-gear" /></Link>
                          {c.status !== "draft" && (
                            <PostForm action={campaignListAction}>
                              <input type="hidden" name="action" value="toggle_status" />
                              <input type="hidden" name="campaign_id" value={c.id} />
                              <button className="btn btn-sm btn-outline-secondary" title={c.status === "active" ? "Close" : "Reopen"}>
                                <i className={`bi ${c.status === "active" ? "bi-lock" : "bi-unlock"}`} />
                              </button>
                            </PostForm>
                          )}
                          {c.donors === 0 && (
                            <PostForm action={campaignListAction} confirm={`Delete campaign "${c.title}"?`}>
                              <input type="hidden" name="action" value="delete" />
                              <input type="hidden" name="campaign_id" value={c.id} />
                              <button className="btn btn-sm btn-outline-danger" title="Delete"><i className="bi bi-trash" /></button>
                            </PostForm>
                          )}
                        </div>
                      </div>
                      <div className="row g-2 mt-2 small">
                        <div className="col-6 col-md-3"><span className="text-muted">Raised</span><div className="fw-semibold text-success">{naira(f.raised)}</div></div>
                        <div className="col-6 col-md-3"><span className="text-muted">Disbursed</span><div className="fw-semibold">{naira(f.withdrawn)}</div></div>
                        <div className="col-6 col-md-3"><span className="text-muted">Available</span><div className="fw-semibold">{naira(f.available)}</div></div>
                        <div className="col-6 col-md-3"><span className="text-muted">Donors</span><div className="fw-semibold">{c.donors}</div></div>
                      </div>
                      {f.target > 0 && (
                        <div className="progress mt-2" style={{ height: 6 }}>
                          <div className="progress-bar bg-success" style={{ width: `${f.pct}%` }} />
                        </div>
                      )}
                      {c.status !== "draft" && <CopyLink path={`/donate?ref=${c.slug}`} />}
                    </div>
                  </div>
                );
              })}
            </div>
          )}
        </div>
      </div>
    </>
  );
}
