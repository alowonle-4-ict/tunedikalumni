import Link from "next/link";
import QRCode from "qrcode";
import { desc, eq, sql } from "drizzle-orm";
import { getDb, schema } from "@/db";
import { requireUser } from "@/lib/auth";
import { getLatestPayment, getMembership, profileCompleteness } from "@/lib/membership";
import { getSetting } from "@/lib/settings";
import { generateTotpSecret, totpUri } from "@/lib/totp";
import { signValue } from "@/lib/session";
import { uploadUrl } from "@/lib/uploads";
import { daysUntil, fmtDate, naira, ucfirst } from "@/lib/format";
import { Flash } from "@/components/Flash";
import { Countdown } from "@/components/Countdown";
import { ActionForm, ConfirmButtonForm } from "@/components/ActionForm";
import { confirmTotpSetup, disableTwoFa } from "../actions";

export const metadata = { title: "My Dashboard" };

export default async function DashboardPage({ searchParams }: { searchParams: Promise<{ denied?: string; paid?: string; idcard?: string }> }) {
  const user = await requireUser();
  const [membership, latest, sp] = await Promise.all([getMembership(user.id), getLatestPayment(user.id), searchParams]);
  const db = await getDb();
  const [recentPayments, myDonations, myApps, constitution, waLink, siteName] = await Promise.all([
    db.select().from(schema.payments).where(eq(schema.payments.userId, user.id)).orderBy(desc(schema.payments.createdAt)).limit(5),
    user.email
      ? db
          .select({
            amount: schema.donationPayments.amount,
            status: schema.donationPayments.status,
            createdAt: schema.donationPayments.createdAt,
            title: schema.donationCampaigns.title,
            slug: schema.donationCampaigns.slug,
            target: schema.donationCampaigns.targetAmount,
            beneficiaryName: schema.donationCampaigns.beneficiaryName,
            benefFirst: sql<string | null>`bu.first_name`,
            benefLast: sql<string | null>`bu.last_name`,
            raised: sql<string>`coalesce((select sum(dp2.amount) from donation_payments dp2 where dp2.campaign_id = ${schema.donationCampaigns.id} and dp2.status = 'success'), 0)`,
          })
          .from(schema.donationPayments)
          .innerJoin(schema.donationCampaigns, eq(schema.donationCampaigns.id, schema.donationPayments.campaignId))
          .leftJoin(sql`users bu`, sql`bu.id = ${schema.donationCampaigns.beneficiaryUserId}`)
          .where(eq(schema.donationPayments.donorEmail, user.email))
          .orderBy(desc(schema.donationPayments.createdAt))
          .limit(10)
      : Promise.resolve([]),
    db
      .select({ title: schema.electionPositions.title, status: schema.electionApplications.status, createdAt: schema.electionApplications.createdAt })
      .from(schema.electionApplications)
      .innerJoin(schema.electionPositions, eq(schema.electionPositions.id, schema.electionApplications.positionId))
      .where(eq(schema.electionApplications.userId, user.id))
      .orderBy(desc(schema.electionApplications.createdAt))
      .limit(5),
    getSetting("constitution_pdf"),
    user.isDemo ? Promise.resolve("") : getSetting("whatsapp_group_link"),
    getSetting("site_name", "TUNEDIK Alumni"),
  ]);

  const active = membership?.status === "active";
  const daysLeft = active ? Math.max(0, daysUntil(membership!.membershipExpiryDate)) : 0;
  const completeness = profileCompleteness(user);
  const status = membership?.status ?? "Not Registered";
  const statusClass = { active: "text-success", pending: "text-warning", expired: "text-danger" }[status] ?? "text-muted";

  // 2FA setup: a fresh secret travels inside a signed form token until the member confirms a code.
  let totp: { secret: string; token: string; qr: string } | null = null;
  if (!user.twoFaEnabled) {
    const secret = generateTotpSecret();
    const qr = await QRCode.toDataURL(totpUri(secret, user.email ?? user.phone ?? `member-${user.id}`, siteName), { width: 200, margin: 1 });
    totp = { secret, token: await signValue("totp_setup", secret), qr };
  }

  const today = new Date().toLocaleDateString("en-GB", { weekday: "long", day: "2-digit", month: "long", year: "numeric", timeZone: "Africa/Lagos" });

  return (
    <>
      <Flash />
      {sp.denied && <div className="alert alert-danger">You do not have permission to access that page.</div>}
      {sp.idcard && <div className="alert alert-warning">You need an active membership to view your ID card.</div>}
      {sp.paid === "active" && <div className="alert alert-info">Your membership is currently active. You can pay your next dues once it expires.</div>}

      <div className="d-flex align-items-center justify-content-between flex-wrap gap-3 mb-4">
        <div>
          <h2 className="fw-bold mb-0">Welcome back, {user.firstName}!</h2>
          <p className="text-muted mb-0 small">{today}</p>
        </div>
        <div className="d-flex gap-2 flex-wrap">
          {constitution && (
            <a href={uploadUrl("constitution", constitution)!} target="_blank" className="btn btn-danger btn-sm" download="Alumni_Constitution.pdf">
              <i className="bi bi-file-earmark-pdf me-1" />
              View Constitution
            </a>
          )}
          <Link href="/profile" className="btn btn-outline-primary btn-sm">
            <i className="bi bi-person-gear me-1" />
            Edit Profile
          </Link>
        </div>
      </div>

      {membership?.status === "expired" && (
        <div className="alert alert-warning d-flex align-items-center gap-2">
          <i className="bi bi-exclamation-triangle-fill fs-5" />
          <div>
            Your membership expired on <strong>{fmtDate(membership.membershipExpiryDate)}</strong>.{" "}
            <Link href="/payment" className="alert-link fw-bold">Renew now →</Link>
          </div>
        </div>
      )}

      <div className="row g-4">
        <div className="col-12 col-lg-5">
          {active ? (
            <>
              <div className="membership-badge mb-3">
                <p className="small opacity-75 mb-1 text-uppercase tracking-wide">Membership ID</p>
                <div className="membership-id mb-2">{membership!.membershipId}</div>
                <span className="badge bg-success rounded-pill px-3 py-2 mb-3">
                  <i className="bi bi-check-circle me-1" /> ACTIVE
                </span>
                <div className="small opacity-75 mb-1">Time Remaining</div>
                <Countdown expiry={membership!.membershipExpiryDate!} />
                <div className="row text-center mt-3">
                  <div className="col-6">
                    <div className="small opacity-60">Start Date</div>
                    <div className="fw-semibold small">{fmtDate(membership!.membershipStartDate)}</div>
                  </div>
                  <div className="col-6">
                    <div className="small opacity-60">Expiry Date</div>
                    <div className="fw-semibold small">{fmtDate(membership!.membershipExpiryDate)}</div>
                  </div>
                </div>
              </div>
              {daysLeft <= 30 && daysLeft > 0 && (
                <div className="alert alert-warning small mt-2 mb-0 text-center">
                  <i className="bi bi-exclamation-triangle-fill me-1" />
                  Your membership expires in <strong>{daysLeft} day{daysLeft !== 1 ? "s" : ""}</strong>. Please renew before it expires.
                </div>
              )}
              {waLink && (
                <a href={waLink} target="_blank" rel="noopener" className="btn btn-success w-100 mt-3">
                  <i className="bi bi-whatsapp me-2" />
                  Join Alumni WhatsApp Group
                </a>
              )}
            </>
          ) : membership?.status === "expired" ? (
            <div className="card border-danger h-100">
              <div className="card-body text-center py-4">
                <i className="bi bi-x-circle-fill text-danger" style={{ fontSize: "3rem" }} />
                <h5 className="fw-bold mt-3">Membership Expired</h5>
                <p className="text-muted small">Expired on {fmtDate(membership.membershipExpiryDate)}</p>
                <p className="text-muted small">
                  Your ID: <strong>{membership.membershipId}</strong>
                </p>
                <Link href="/payment" className="btn btn-warning fw-bold">
                  <i className="bi bi-arrow-repeat me-2" />
                  Pay Membership Dues
                </Link>
              </div>
            </div>
          ) : (
            <div className="card border-warning h-100">
              <div className="card-body text-center py-4">
                <i className="bi bi-clock-fill text-warning" style={{ fontSize: "3rem" }} />
                <h5 className="fw-bold mt-3">Membership Not Active</h5>
                {latest?.status === "pending" ? (
                  <>
                    <p className="text-muted small">
                      Your payment is <strong>pending verification</strong>.<br />
                      You&apos;ll be notified once approved.
                    </p>
                    <span className="badge bg-warning text-dark px-3 py-2">Awaiting Approval</span>
                  </>
                ) : (
                  <>
                    <p className="text-muted small">Complete your registration fee payment to activate your account and receive your membership ID.</p>
                    <Link href="/payment" className="btn btn-primary fw-bold">
                      <i className="bi bi-credit-card me-2" />
                      Pay Registration Fee
                    </Link>
                  </>
                )}
              </div>
            </div>
          )}
        </div>

        <div className="col-12 col-lg-7">
          <div className="row g-3">
            <Stat cls="" icon="blue bi-award-fill" label="Status">
              <div className={`fw-bold ${statusClass} text-capitalize`}>{ucfirst(status)}</div>
            </Stat>
            <Stat cls="accent" icon="orange bi-calendar-event-fill" label="Days Remaining">
              <div className="fw-bold fs-4">{active ? daysLeft : "—"}</div>
            </Stat>
            <Stat cls="success" icon="green bi-geo-alt-fill" label="Location">
              <div className="fw-bold small">{user.country === "Nigeria" ? (user.state || "—") : user.country}</div>
            </Stat>
            <Stat cls="danger" icon="red bi-mortarboard-fill" label="Graduation">
              <div className="fw-bold">{user.graduationYear ?? "—"}</div>
            </Stat>
          </div>

          <div className="card mt-4">
            <div className="card-header bg-white d-flex align-items-center justify-content-between py-3">
              <h6 className="fw-bold mb-0">
                <i className="bi bi-receipt me-2" />
                Recent Payments
              </h6>
              <Link href="/payments" className="btn btn-sm btn-outline-primary">View All</Link>
            </div>
            <div className="card-body p-0">
              {recentPayments.length ? (
                <div className="table-responsive">
                  <table className="table table-custom mb-0">
                    <thead>
                      <tr><th>Date</th><th>Amount</th><th>Method</th><th>Status</th></tr>
                    </thead>
                    <tbody>
                      {recentPayments.map((p) => (
                        <tr key={p.id}>
                          <td className="small">{fmtDate(p.createdAt)}</td>
                          <td>{naira(p.amount)}</td>
                          <td><span className="badge bg-light text-dark text-capitalize">{p.method}</span></td>
                          <td><span className={`status-badge badge-${p.status}`}>{ucfirst(p.status)}</span></td>
                        </tr>
                      ))}
                    </tbody>
                  </table>
                </div>
              ) : (
                <div className="text-center py-4 text-muted">
                  <i className="bi bi-inbox fs-2" />
                  <p className="small mt-2">No payment records yet.</p>
                </div>
              )}
            </div>
          </div>
        </div>
      </div>

      {myDonations.length > 0 && (
        <div className="mt-4">
          <div className="card">
            <div className="card-header bg-white py-3">
              <h6 className="fw-bold mb-0">
                <i className="bi bi-heart-fill text-danger me-2" />
                My Donations
              </h6>
            </div>
            <div className="card-body p-0">
              <div className="table-responsive">
                <table className="table table-custom mb-0">
                  <thead>
                    <tr><th>Campaign</th><th>Amount</th><th>Progress</th><th>Status</th><th>Date</th></tr>
                  </thead>
                  <tbody>
                    {myDonations.map((d, i) => {
                      const target = Number(d.target);
                      const pct = target > 0 ? Math.min(100, Math.round((Number(d.raised) / target) * 100)) : null;
                      const forWho = d.benefFirst ? `${d.benefFirst} ${d.benefLast}` : d.beneficiaryName;
                      return (
                        <tr key={i}>
                          <td>
                            <span className="fw-semibold small">{d.title}</span>
                            {forWho && (
                              <div className="text-muted" style={{ fontSize: ".72rem" }}>
                                <i className="bi bi-person me-1" />
                                {forWho}
                              </div>
                            )}
                          </td>
                          <td className="fw-semibold text-primary">{naira(d.amount)}</td>
                          <td style={{ minWidth: 110 }}>
                            {pct !== null ? (
                              <>
                                <div className="progress" style={{ height: 7, borderRadius: 4 }}>
                                  <div className={`progress-bar ${pct >= 100 ? "bg-success" : pct >= 50 ? "bg-info" : "bg-warning"}`} style={{ width: `${pct}%`, borderRadius: 4 }} />
                                </div>
                                <div style={{ fontSize: ".7rem" }} className="text-muted mt-1">{pct}% of goal</div>
                              </>
                            ) : (
                              <span className="text-muted small">Open fundraising</span>
                            )}
                          </td>
                          <td>
                            <span className={`status-badge ${{ success: "badge-success", pending: "badge-pending", failed: "badge-rejected" }[d.status]}`}>{ucfirst(d.status)}</span>
                          </td>
                          <td className="text-muted small">{fmtDate(d.createdAt)}</td>
                        </tr>
                      );
                    })}
                  </tbody>
                </table>
              </div>
            </div>
          </div>
        </div>
      )}

      {completeness.pct < 100 && (
        <div className="card mt-4 border-warning">
          <div className="card-body">
            <div className="d-flex align-items-center justify-content-between mb-2">
              <h6 className="fw-bold mb-0">
                <i className="bi bi-person-fill-check me-2 text-warning" />
                Complete Your Profile
              </h6>
              <span className="fw-bold text-warning">{completeness.pct}%</span>
            </div>
            <div className="progress mb-2" style={{ height: 8 }}>
              <div className="progress-bar bg-warning" style={{ width: `${completeness.pct}%` }} />
            </div>
            <p className="text-muted small mb-2">A complete profile makes it easier for fellow alumni to connect with you.</p>
            <div className="d-flex flex-wrap gap-1 mb-3">
              {completeness.missing.map((f) => (
                <span key={f} className="badge bg-light text-dark border">{f}</span>
              ))}
            </div>
            <Link href="/profile" className="btn btn-warning btn-sm">
              <i className="bi bi-pencil me-1" />
              Update Profile
            </Link>
          </div>
        </div>
      )}

      <div className="card mt-4">
        <div className="card-body">
          <h6 className="fw-bold mb-3">
            <i className="bi bi-shield-lock-fill me-2 text-primary" />
            Account Security
          </h6>
          {user.twoFaEnabled ? (
            <div className="d-flex align-items-center justify-content-between flex-wrap gap-2">
              <div>
                <div className="fw-semibold small">Two-Factor Authentication (2FA)</div>
                <div className="text-muted small">Enabled — via Authenticator App.</div>
              </div>
              <ConfirmButtonForm action={disableTwoFa} className="btn btn-sm btn-outline-danger" confirm="Turn off two-factor authentication?">
                <i className="bi bi-toggle-off me-1" />
                Disable 2FA
              </ConfirmButtonForm>
            </div>
          ) : (
            <>
              <div className="fw-semibold small mb-1">Two-Factor Authentication (2FA)</div>
              <div className="text-muted small mb-3">Disabled — Enable for extra login security.</div>
              <button type="button" className="btn btn-sm btn-outline-primary" data-bs-toggle="modal" data-bs-target="#totpSetupModal">
                <i className="bi bi-qr-code me-1" />
                Set Up Authenticator App
              </button>
            </>
          )}
        </div>
      </div>

      {totp && (
        <div className="modal fade" id="totpSetupModal" tabIndex={-1} aria-hidden="true">
          <div className="modal-dialog modal-dialog-centered">
            <div className="modal-content">
              <ActionForm action={confirmTotpSetup}>
                <input type="hidden" name="pending" value={totp.token} />
                <div className="modal-header">
                  <h6 className="modal-title fw-bold">
                    <i className="bi bi-qr-code me-2" />
                    Set Up Authenticator App
                  </h6>
                  <button type="button" className="btn-close" data-bs-dismiss="modal" aria-label="Close" />
                </div>
                <div className="modal-body text-center">
                  <p className="text-muted small">Scan this QR code with Google Authenticator, Authy, or any TOTP app.</p>
                  {/* eslint-disable-next-line @next/next/no-img-element */}
                  <img src={totp.qr} alt="Authenticator QR code" width={200} height={200} className="my-3" />
                  <p className="text-muted small mb-1">Can&apos;t scan? Enter this key manually:</p>
                  <code className="d-block mb-3" style={{ letterSpacing: 1, wordBreak: "break-all" }}>{totp.secret}</code>
                  <div className="mb-2 text-start">
                    <label className="form-label fw-semibold small">Enter the 6-digit code from your app</label>
                    <input type="text" name="totp_code" className="form-control text-center fw-bold" style={{ fontSize: "1.4rem", letterSpacing: 6 }} maxLength={6} pattern="[0-9]{6}" inputMode="numeric" required placeholder="000000" />
                  </div>
                </div>
                <div className="modal-footer">
                  <button type="button" className="btn btn-secondary btn-sm" data-bs-dismiss="modal">Cancel</button>
                  <button type="submit" className="btn btn-primary btn-sm">
                    <i className="bi bi-check-circle me-1" />
                    Verify &amp; Enable
                  </button>
                </div>
              </ActionForm>
            </div>
          </div>
        </div>
      )}

      {myApps.length > 0 && (
        <div className="card mt-4">
          <div className="card-header bg-white py-3">
            <h6 className="fw-bold mb-0">
              <i className="bi bi-person-raised-hand me-2" />
              My Election Applications
            </h6>
          </div>
          <div className="card-body p-0">
            <div className="table-responsive">
              <table className="table table-custom mb-0">
                <thead>
                  <tr><th>Position</th><th>Status</th><th>Applied</th></tr>
                </thead>
                <tbody>
                  {myApps.map((a, i) => (
                    <tr key={i}>
                      <td className="fw-semibold small">{a.title}</td>
                      <td>
                        <span className={`badge bg-${{ pending: "warning", approved: "success", rejected: "danger" }[a.status]}`}>{ucfirst(a.status)}</span>
                      </td>
                      <td className="text-muted small">{fmtDate(a.createdAt)}</td>
                    </tr>
                  ))}
                </tbody>
              </table>
            </div>
          </div>
        </div>
      )}
    </>
  );
}

function Stat({ cls, icon, label, children }: { cls: string; icon: string; label: string; children: React.ReactNode }) {
  const [color, bi] = icon.split(" ");
  return (
    <div className="col-12 col-sm-6">
      <div className={`stat-card ${cls}`}>
        <div className={`stat-icon ${color}`}>
          <i className={`bi ${bi}`} />
        </div>
        <div>
          <div className="stat-label">{label}</div>
          {children}
        </div>
      </div>
    </div>
  );
}
