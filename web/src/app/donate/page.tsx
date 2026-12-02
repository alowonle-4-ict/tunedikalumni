import type { Metadata } from "next";
import { notFound } from "next/navigation";
import { and, desc, eq } from "drizzle-orm";
import { getDb, schema } from "@/db";
import { campaignFigures, listCampaigns } from "@/lib/community";
import { fmtDate, naira } from "@/lib/format";
import { paystackEnabled } from "@/lib/paystack";
import { getSetting } from "@/lib/settings";
import { Flash } from "@/components/Flash";
import { DonateForm } from "./DonateForm";

type Props = { searchParams: Promise<{ ref?: string; donated?: string }> };

async function load(slug: string | undefined) {
  if (!slug || !/^[a-z0-9]{1,32}$/i.test(slug)) return null;
  const [c] = await listCampaigns({ slug, statuses: ["active", "closed"] });
  return c ?? null;
}

export async function generateMetadata({ searchParams }: Props): Promise<Metadata> {
  const c = await load((await searchParams).ref);
  return c ? { title: c.title, description: (c.description ?? "").slice(0, 200) } : { title: "Campaign not found" };
}

/** Public donation page — anyone with the link can give (pages/donate.php). */
export default async function DonatePage({ searchParams }: Props) {
  const sp = await searchParams;
  const c = await load(sp.ref);
  if (!c) notFound();
  const f = campaignFigures(c);
  const db = await getDb();
  const DP = schema.donationPayments;
  const [siteName, online, donors] = await Promise.all([
    getSetting("site_name", "TUNEDIK Alumni"),
    paystackEnabled(),
    c.show_donors
      ? db
          .select({ name: DP.donorName, amount: DP.amount, message: DP.message, anon: DP.isAnonymous, at: DP.createdAt })
          .from(DP)
          .where(and(eq(DP.campaignId, c.id), eq(DP.status, "success")))
          .orderBy(desc(DP.createdAt))
          .limit(50)
      : Promise.resolve([]),
  ]);
  const plural = (n: number, w: string) => `${n.toLocaleString()} ${w}${n === 1 ? "" : "s"}`;

  return (
    <div className="donate-page">
      <nav className="navbar navbar-dark py-2" style={{ background: "rgba(0,0,0,.15)", position: "absolute", width: "100%", zIndex: 10 }}>
        <div className="container">
          <a className="navbar-brand fw-bold small" href="/">
            <i className="bi bi-mortarboard-fill me-1" />
            {siteName}
          </a>
        </div>
      </nav>
      <div className="donate-hero pt-5">
        <div className="container" style={{ maxWidth: 760 }}>
          <div className="pt-4 pb-2">
            {f.beneficiary.type === "member" && <span className="badge bg-white text-primary mb-2"><i className="bi bi-person-fill me-1" />Support for a Member</span>}
            {f.beneficiary.type === "project" && <span className="badge bg-white text-secondary mb-2"><i className="bi bi-folder-fill me-1" />Project / Cause</span>}
            <h1 className="fw-bold mb-2">{c.title}</h1>
            {f.beneficiary.label && (
              <p className="mb-3 opacity-75">
                <i className={`bi bi-${f.beneficiary.type === "member" ? "person" : "collection"} me-1`} />
                For: <strong>{f.beneficiary.label}</strong>
              </p>
            )}
            {c.description && <p className="opacity-75" style={{ maxWidth: 560, whiteSpace: "pre-wrap" }}>{c.description}</p>}
            <div className="mt-4">
              {f.target > 0 ? (
                <>
                  <div className="d-flex justify-content-between mb-1">
                    <strong>{naira(f.available)} available</strong>
                    <span className="opacity-75">of {naira(f.target)} goal</span>
                  </div>
                  <div className="progress progress-hero mb-2">
                    <div className={`progress-bar ${(f.pct ?? 0) >= 100 ? "bg-success" : "bg-warning"}`} style={{ width: `${f.pct}%` }} />
                  </div>
                  <div className="d-flex justify-content-between opacity-75 small">
                    <span>{f.pct}% funded</span>
                    <span>{plural(c.donors, "donor")}</span>
                  </div>
                </>
              ) : (
                <div className="d-flex gap-4">
                  <div><div className="fw-bold fs-4">{naira(f.available)}</div><div className="opacity-75 small">available</div></div>
                  <div><div className="fw-bold fs-4">{c.donors.toLocaleString()}</div><div className="opacity-75 small">donor{c.donors === 1 ? "" : "s"}</div></div>
                </div>
              )}
              {f.withdrawn > 0 && (
                <div className="mt-2 small opacity-75"><i className="bi bi-info-circle me-1" />{naira(f.raised)} raised — {naira(f.withdrawn)} disbursed</div>
              )}
              {f.daysLeft !== null && !f.isClosed && (
                <div className="mt-2 small opacity-75"><i className="bi bi-clock me-1" />{plural(f.daysLeft, "day")} remaining</div>
              )}
            </div>
          </div>
        </div>
      </div>

      <div className="container pb-5" style={{ maxWidth: 760 }}>
        <div className="donate-card p-4 p-md-5 mb-4">
          {sp.donated && (
            <div className="alert alert-success d-flex gap-2 align-items-center mb-4">
              <i className="bi bi-heart-fill fs-4 text-danger" />
              <div>
                <strong>Thank you for your donation!</strong>
                <br />
                <span className="small">Your contribution has been received and will be applied to this campaign.</span>
              </div>
            </div>
          )}
          <Flash />
          {f.isClosed ? (
            <div className="text-center py-4">
              <i className="bi bi-lock-fill text-muted" style={{ fontSize: "3rem" }} />
              <h4 className="fw-bold mt-3">This campaign has ended</h4>
              <p className="text-muted">Thank you to everyone who contributed.</p>
              {f.raised > 0 && (
                <div className="mt-3 p-3 bg-light rounded">
                  <div className="fw-bold fs-5">{naira(f.raised)} raised</div>
                  {f.withdrawn > 0 && <div className="text-muted small">{naira(f.withdrawn)} disbursed · {naira(f.available)} remaining</div>}
                  <div className="text-muted small">from {plural(c.donors, "donor")}</div>
                </div>
              )}
            </div>
          ) : f.deadlinePassed ? (
            <div className="text-center py-4">
              <i className="bi bi-calendar-x text-warning" style={{ fontSize: "3rem" }} />
              <h4 className="fw-bold mt-3">Campaign deadline has passed</h4>
              <p className="text-muted">This campaign&apos;s deadline was {fmtDate(c.deadline)}.</p>
            </div>
          ) : !online ? (
            <div className="alert alert-warning mb-0">
              <i className="bi bi-exclamation-triangle me-2" />
              Online payment is not currently available. Please contact the alumni association to donate directly.
            </div>
          ) : (
            <>
              {f.goalMet && (
                <div className="alert alert-success text-center mb-4">
                  <i className="bi bi-trophy-fill fs-3 text-warning" />
                  <div className="fw-bold mt-2">Goal Reached!</div>
                  <div className="small">This campaign has met its target of {naira(f.target)}. You can still give.</div>
                </div>
              )}
              <h5 className="fw-bold mb-4"><i className="bi bi-heart me-2 text-danger" />Make a Donation</h5>
              <DonateForm slug={c.slug} />
            </>
          )}
        </div>

        {donors.length > 0 && (
          <div className="card">
            <div className="card-header bg-white py-3">
              <h6 className="fw-bold mb-0"><i className="bi bi-people-fill me-2 text-primary" />Donors ({donors.length.toLocaleString()})</h6>
            </div>
            <div className="card-body">
              {donors.map((d, i) => (
                <div key={i} className="donor-item d-flex justify-content-between align-items-start">
                  <div>
                    <div className="fw-semibold small">{d.anon ? <span className="text-muted fst-italic">Anonymous</span> : d.name}</div>
                    {d.message && <div className="text-muted" style={{ fontSize: ".78rem", fontStyle: "italic" }}>&ldquo;{d.message}&rdquo;</div>}
                    <div className="text-muted" style={{ fontSize: ".72rem" }}>{fmtDate(d.at)}</div>
                  </div>
                  <div className="fw-bold small text-success text-nowrap">{naira(d.amount)}</div>
                </div>
              ))}
            </div>
          </div>
        )}
        <div className="text-center mt-4 small text-muted">
          <a href="/" className="text-muted text-decoration-none"><i className="bi bi-house me-1" />{siteName}</a>
        </div>
      </div>
    </div>
  );
}
