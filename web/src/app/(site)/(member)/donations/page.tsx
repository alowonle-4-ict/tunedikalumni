import { requireUser } from "@/lib/auth";
import { campaignFigures, listCampaigns } from "@/lib/community";
import { fmtDate, naira } from "@/lib/format";

export const metadata = { title: "Donation Campaigns" };

export default async function DonationsPage() {
  await requireUser();
  const campaigns = await listCampaigns({ statuses: ["active", "closed"] });

  return (
    <>
      <div className="mb-4">
        <h2 className="fw-bold mb-1"><i className="bi bi-heart-fill text-danger me-2" />Donation Campaigns</h2>
        <p className="text-muted small mb-0">Support a cause or a fellow alumni member</p>
      </div>
      {campaigns.length === 0 ? (
        <div className="card">
          <div className="card-body text-center py-5 text-muted">
            <i className="bi bi-heart fs-1 d-block mb-3 text-danger opacity-25" />
            <h6>No active campaigns at the moment</h6>
            <p className="small mb-0">Check back soon for new donation campaigns.</p>
          </div>
        </div>
      ) : (
        <div className="row g-4">
          {campaigns.map((c) => {
            const f = campaignFigures(c);
            return (
              <div key={c.id} className="col-md-6">
                <div className={`card h-100 shadow-sm ${f.isClosed ? "opacity-75" : ""}`}>
                  <div className="card-body d-flex flex-column">
                    <div className="d-flex justify-content-between align-items-start gap-2 mb-2">
                      <h6 className="fw-bold mb-0">{c.title}</h6>
                      {f.isClosed ? (
                        <span className="badge bg-secondary">Closed</span>
                      ) : f.deadlinePassed ? (
                        <span className="badge bg-warning text-dark">Ended</span>
                      ) : (
                        <span className="badge bg-success">Active</span>
                      )}
                    </div>
                    {f.beneficiary.label && (
                      <div className="small text-muted mb-2">
                        <i className={`bi bi-${f.beneficiary.type === "member" ? "person" : "collection"} me-1`} />
                        For: {f.beneficiary.label}
                      </div>
                    )}
                    {c.description && <p className="small text-muted mb-3">{c.description.length > 140 ? `${c.description.slice(0, 140)}…` : c.description}</p>}
                    <div className="mt-auto">
                      {f.target > 0 ? (
                        <>
                          <div className="d-flex justify-content-between small mb-1">
                            <strong>{naira(f.available)}</strong>
                            <span className="text-muted">of {naira(f.target)}</span>
                          </div>
                          <div className="progress mb-2" style={{ height: 8 }}>
                            <div className={`progress-bar ${(f.pct ?? 0) >= 100 ? "bg-success" : "bg-primary"}`} style={{ width: `${f.pct}%` }} />
                          </div>
                        </>
                      ) : (
                        <div className="small mb-2"><strong>{naira(f.available)}</strong> <span className="text-muted">available</span></div>
                      )}
                      <div className="d-flex justify-content-between small text-muted mb-3">
                        <span><i className="bi bi-people me-1" />{c.donors} donor{c.donors === 1 ? "" : "s"}</span>
                        {c.deadline && <span><i className="bi bi-calendar me-1" />{f.daysLeft !== null ? `${f.daysLeft} day${f.daysLeft === 1 ? "" : "s"} left` : `Ended ${fmtDate(c.deadline)}`}</span>}
                      </div>
                      <a href={`/donate?ref=${c.slug}`} className={`btn w-100 fw-semibold ${f.canDonate ? "btn-primary" : "btn-outline-secondary"}`}>
                        <i className={`bi ${f.canDonate ? "bi-heart" : "bi-eye"} me-2`} />
                        {f.canDonate ? "Donate Now" : "View Campaign"}
                      </a>
                    </div>
                  </div>
                </div>
              </div>
            );
          })}
        </div>
      )}
    </>
  );
}
