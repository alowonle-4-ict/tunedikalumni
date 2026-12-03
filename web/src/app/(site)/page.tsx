import Link from "next/link";
import { createHash } from "node:crypto";
import { and, count, countDistinct, desc, eq, gte, isNotNull, isNull, ne, or, sql } from "drizzle-orm";
import { getDb, schema } from "@/db";
import { getCurrentUser } from "@/lib/auth";
import { getSettings } from "@/lib/settings";
import { avatarUrl } from "@/lib/uploads";
import { daysUntil, naira, todayLagos } from "@/lib/format";
import { Flash } from "@/components/Flash";
import { WelcomePopup } from "@/components/WelcomePopup";

export async function generateMetadata() {
  const s = await getSettings();
  return { title: { absolute: `Home — ${s.site_name || "TUNEDIK Alumni"}` } };
}

const statBadge = (n: number) => (n < 100 ? `${n}+` : `${Math.floor(n / 100) * 100}+`);

export default async function HomePage() {
  const [s, user] = await Promise.all([getSettings(), getCurrentUser()]);
  const siteName = s.site_name || "TUNEDIK Alumni";
  const fee = naira(s.registration_fee || "5000");
  const db = await getDb();
  const { users, memberships, donationCampaigns: dc, donationPayments: dp } = schema;
  const today = todayLagos();

  const [celebrants, [{ n: totalUsers }], [{ n: activeMembers }], [{ n: statesCount }], campaigns] = await Promise.all([
    db
      .select({
        firstName: users.firstName,
        lastName: users.lastName,
        profilePicture: users.profilePicture,
        currentJobRole: users.currentJobRole,
        department: users.department,
      })
      .from(users)
      .innerJoin(memberships, eq(memberships.userId, users.id))
      .where(
        and(
          eq(memberships.status, "active"),
          isNotNull(users.dateOfBirth),
          sql`to_char(${users.dateOfBirth}, 'MM-DD') = ${today.slice(5)}`,
        ),
      )
      .orderBy(users.firstName),
    db.select({ n: count() }).from(users).where(and(eq(users.role, "member"), eq(users.isActive, true))),
    db.select({ n: count() }).from(memberships).where(eq(memberships.status, "active")),
    db
      .select({ n: countDistinct(users.state) })
      .from(users)
      .where(and(eq(users.role, "member"), eq(users.isActive, true), isNotNull(users.state), ne(users.state, ""))),
    db
      .select({
        c: dc,
        benefFirst: sql<string | null>`bu.first_name`,
        benefLast: sql<string | null>`bu.last_name`,
        raised: sql<string>`coalesce((select sum(${dp.amount}) from ${dp} where ${dp.campaignId} = "donation_campaigns"."id" and ${dp.status} = 'success'), 0)`,
        donors: sql<number>`(select count(*)::int from ${dp} where ${dp.campaignId} = "donation_campaigns"."id" and ${dp.status} = 'success')`,
      })
      .from(dc)
      .leftJoin(sql`users bu`, sql`bu.id = ${dc.beneficiaryUserId}`)
      .where(and(eq(dc.status, "active"), or(isNull(dc.deadline), gte(dc.deadline, today))))
      .orderBy(desc(dc.createdAt))
      .limit(6),
  ]);
  const years = Math.max(1, new Date().getFullYear() - 2008);

  const stats = [
    { value: statBadge(totalUsers), label: "Registered Members", icon: "bi-people-fill", color: "#0f4c75", bg: "#dbeafe" },
    { value: statBadge(activeMembers), label: "Active Members", icon: "bi-patch-check-fill", color: "#16a34a", bg: "#dcfce7" },
    { value: statBadge(statesCount), label: "States Represented", icon: "bi-geo-alt-fill", color: "#d97706", bg: "#fef3c7" },
    { value: `${years}+`, label: "Years of Excellence", icon: "bi-mortarboard-fill", color: "#7c3aed", bg: "#ede9fe" },
  ];
  const steps = [
    { icon: "bi-person-plus-fill", title: "Register", desc: "Create your account with your personal and academic details." },
    { icon: "bi-credit-card-2-front-fill", title: "Pay Registration Fee", desc: `Pay the one-time registration fee (${fee}) online or via bank transfer.` },
    { icon: "bi-check-circle-fill", title: "Pay Dues & Get Activated", desc: "Choose Monthly, Quarterly, Biannual, or Annual dues and get your unique membership ID." },
    { icon: "bi-people-fill", title: "Stay Connected", desc: "Access your alumni community and renew your dues on your chosen schedule." },
  ];
  const popup =
    s.welcome_popup_enabled === "1" && !user && (s.welcome_popup_content ?? "").trim()
      ? {
          key: `tunedik_wp_${createHash("md5").update(`${s.welcome_popup_title ?? ""}|${s.welcome_popup_content}`).digest("hex")}`,
          title: s.welcome_popup_title || `Welcome to ${siteName}`,
          content: s.welcome_popup_content!,
        }
      : null;

  return (
    <>
      <div className="container pt-3">
        <Flash />
      </div>
      <section className="hero-section">
        <div className="container text-center">
          <div className="mb-4">
            <i className="bi bi-mortarboard-fill" style={{ fontSize: "4rem", color: "var(--accent)" }} />
          </div>
          <h1 className="display-5 fw-bold mb-3">{siteName}</h1>
          <p className="lead mb-4 opacity-75">
            Connecting alumni across Nigeria and beyond. Join your community, renew your membership, and stay engaged with fellow graduates.
          </p>
          {!user ? (
            <div className="d-flex flex-wrap gap-3 justify-content-center mt-2">
              <Link href="/register" className="btn btn-warning btn-lg fw-bold px-5"><i className="bi bi-person-plus me-2" />Join Now</Link>
              <Link href="/login" className="btn btn-outline-light btn-lg px-5"><i className="bi bi-box-arrow-in-right me-2" />Member Login</Link>
            </div>
          ) : (
            <Link href="/dashboard" className="btn btn-warning btn-lg fw-bold px-5"><i className="bi bi-speedometer2 me-2" />Go to Dashboard</Link>
          )}
        </div>
      </section>

      {celebrants.length > 0 && (
        <section className="py-4" style={{ background: "linear-gradient(135deg,#fff8e1,#fff3cd)" }}>
          <div className="container">
            <div className="text-center mb-4">
              <div className="d-inline-flex align-items-center gap-2 px-4 py-2 rounded-pill mb-2" style={{ background: "#fff9c4", border: "2px solid #f9a825" }}>
                <span style={{ fontSize: "1.6rem" }}>🎂</span>
                <span className="fw-bold" style={{ color: "#e65100", fontSize: "1.05rem", letterSpacing: ".01em" }}>
                  Today&apos;s Birthday Celebrant{celebrants.length > 1 ? "s" : ""}
                </span>
                <span style={{ fontSize: "1.6rem" }}>🎉</span>
              </div>
              <p className="text-muted small mb-0">Join us in wishing our fellow alumna/alumnus a wonderful birthday!</p>
            </div>
            <div className="row g-3 justify-content-center">
              {celebrants.map((c, i) => (
                <div className="col-12 col-sm-6 col-md-4 col-lg-3" key={i}>
                  <div className="card border-0 shadow text-center h-100" style={{ borderRadius: 16, overflow: "hidden", background: "#fff" }}>
                    <div style={{ height: 6, background: "linear-gradient(90deg,#f9a825,#e91e63,#f9a825)", backgroundSize: "200% 100%", animation: "bdayStripe 2s linear infinite" }} />
                    <div className="card-body px-3 py-4">
                      <div className="position-relative d-inline-block mb-3">
                        <div className="bday-ring">
                          {/* eslint-disable-next-line @next/next/no-img-element */}
                          <img src={avatarUrl(c, "f9a825")} alt={`${c.firstName} ${c.lastName}`} style={{ width: 88, height: 88, borderRadius: "50%", objectFit: "cover", objectPosition: "center 5%", border: "3px solid #fff", boxShadow: "0 4px 14px rgba(0,0,0,.15)" }} />
                        </div>
                        <span className="position-absolute bottom-0 end-0" style={{ fontSize: "1.4rem", lineHeight: 1 }}>🎈</span>
                      </div>
                      <h6 className="fw-bold mb-1" style={{ color: "#1a1a2e" }}>{c.firstName} {c.lastName}</h6>
                      {c.currentJobRole && (
                        <p className="mb-1 small" style={{ color: "#666" }}><i className="bi bi-briefcase-fill me-1" style={{ color: "#f9a825" }} />{c.currentJobRole}</p>
                      )}
                      {c.department && (
                        <p className="mb-2 small" style={{ color: "#888" }}><i className="bi bi-building me-1" />{c.department}</p>
                      )}
                      <div className="mt-3 pt-3 border-top">
                        <p className="mb-0 fw-semibold" style={{ color: "#e65100", fontSize: ".85rem" }}>🥳 Happy Birthday, {c.firstName}!</p>
                        <p className="mb-0 text-muted" style={{ fontSize: ".75rem" }}>Wishing you joy, good health &amp; many blessings!</p>
                      </div>
                    </div>
                  </div>
                </div>
              ))}
            </div>
          </div>
        </section>
      )}

      <section className="py-5">
        <div className="container">
          <div className="text-center mb-5">
            <h2 className="fw-bold">Why Join {siteName}?</h2>
            <p className="text-muted">Everything you need in one place.</p>
          </div>
          <div className="row g-4">
            <Feature bg="#dbeafe" icon="bi-people-fill" color="var(--primary)" title="Alumni Network" text="Connect with thousands of alumni across all Nigerian states and around the world." />
            <Feature bg="var(--accent-lt)" icon="bi-credit-card-fill" color="var(--accent-dk)" title="Easy Payment" text="Pay online via Paystack or upload a bank transfer receipt for offline verification." />
            <Feature bg="var(--success-lt)" icon="bi-award-fill" color="var(--success)" title="Official Membership ID">
              Receive your unique membership ID in the format <code>08/TUN/XXX/0001</code> upon activation.
            </Feature>
          </div>
        </div>
      </section>

      <section className="py-5 stats-counter-section">
        <div className="container">
          <div className="text-center mb-4">
            <h2 className="fw-bold">Our Community in Numbers</h2>
            <p className="text-muted">Growing stronger every year.</p>
          </div>
          <div className="row g-4 justify-content-center">
            {stats.map((st) => (
              <div className="col-6 col-md-3" key={st.label}>
                <div className="stats-card text-center h-100">
                  <div className="stats-icon-wrap mx-auto mb-3" style={{ background: st.bg }}>
                    <i className={`bi ${st.icon}`} style={{ color: st.color, fontSize: "1.6rem" }} />
                  </div>
                  <div className="stats-number" style={{ color: st.color }}>{st.value}</div>
                  <div className="stats-label">{st.label}</div>
                </div>
              </div>
            ))}
          </div>
        </div>
      </section>

      <section className="py-5 bg-white">
        <div className="container">
          <div className="text-center mb-5"><h2 className="fw-bold">How It Works</h2></div>
          <div className="row g-4 text-center">
            {steps.map((st, i) => (
              <div className="col-12 col-sm-6 col-lg-3" key={st.title}>
                <div className="p-3">
                  <div className="rounded-circle d-inline-flex align-items-center justify-content-center mb-3" style={{ width: 64, height: 64, background: "var(--primary)", color: "white", fontSize: "1.6rem" }}>
                    <i className={`bi ${st.icon}`} />
                  </div>
                  <h6 className="fw-bold">Step {i + 1}: {st.title}</h6>
                  <p className="text-muted small">{st.desc}</p>
                </div>
              </div>
            ))}
          </div>
        </div>
      </section>

      {campaigns.length > 0 && (
        <section className="py-5" style={{ background: "#f8f9fa" }}>
          <div className="container">
            <div className="text-center mb-5">
              <h2 className="fw-bold"><i className="bi bi-heart-fill me-2 text-danger" />Support a Cause</h2>
              <p className="text-muted">Help fellow alumni and community projects through our fundraising campaigns.</p>
            </div>
            <div className="row g-4">
              {campaigns.map(({ c, benefFirst, benefLast, raised, donors }) => {
                const target = Number(c.targetAmount);
                const got = Number(raised);
                const pct = target > 0 ? Math.min(100, Math.round((got / target) * 100)) : null;
                const bar = pct === null ? "bg-primary" : pct >= 100 ? "bg-success" : pct >= 50 ? "bg-info" : pct >= 25 ? "bg-warning" : "bg-danger";
                const benef = c.beneficiaryUserId && benefFirst ? { label: `${benefFirst} ${benefLast}`, icon: "bi-person-fill text-primary" } : c.beneficiaryName ? { label: c.beneficiaryName, icon: "bi-folder-fill text-secondary" } : null;
                const left = c.deadline ? daysUntil(c.deadline) : null;
                return (
                  <div className="col-12 col-md-6 col-lg-4" key={c.id}>
                    <div className="card h-100 shadow-sm border-0" style={{ borderRadius: 12, overflow: "hidden" }}>
                      <div style={{ height: 5, background: "linear-gradient(90deg,var(--primary),#1565c0)" }} />
                      <div className="card-body d-flex flex-column p-4">
                        {benef && <div className="small text-muted mb-1"><i className={`bi ${benef.icon} me-1`} />For: <strong>{benef.label}</strong></div>}
                        <h6 className="fw-bold mb-2" style={{ lineHeight: 1.3 }}>{c.title}</h6>
                        {c.description && (
                          <p className="text-muted small mb-3" style={{ display: "-webkit-box", WebkitLineClamp: 2, WebkitBoxOrient: "vertical", overflow: "hidden" }}>{c.description}</p>
                        )}
                        <div className="mt-auto">
                          {target > 0 ? (
                            <>
                              <div className="d-flex justify-content-between small mb-1">
                                <span className="fw-semibold text-primary">{naira(got)}</span>
                                <span className="text-muted">of {naira(target)}</span>
                              </div>
                              <div className="progress mb-1" style={{ height: 8, borderRadius: 4 }}>
                                <div className={`progress-bar ${bar}`} style={{ width: `${pct}%`, borderRadius: 4 }} />
                              </div>
                              <div className="d-flex justify-content-between" style={{ fontSize: ".75rem" }}>
                                <span className="text-muted">{pct}% funded</span>
                                <span className="text-muted">{donors} donor{donors !== 1 ? "s" : ""}</span>
                              </div>
                            </>
                          ) : (
                            <>
                              <div className="d-flex justify-content-between small">
                                <span className="fw-semibold text-primary">{naira(got)} raised</span>
                                <span className="text-muted">{donors} donor{donors !== 1 ? "s" : ""}</span>
                              </div>
                              <div className="progress mt-1 mb-1" style={{ height: 8, borderRadius: 4 }}>
                                <div className="progress-bar bg-primary progress-bar-striped" style={{ width: "100%", borderRadius: 4 }} />
                              </div>
                            </>
                          )}
                          {left !== null && left >= 0 && (
                            <div className="mt-1 small text-muted"><i className="bi bi-clock me-1" />{left} day{left !== 1 ? "s" : ""} left</div>
                          )}
                        </div>
                      </div>
                      <div className="card-footer bg-white border-0 pt-0 pb-3 px-4">
                        <a href={`/donate?ref=${c.slug}`} className="btn btn-primary w-100 fw-semibold"><i className="bi bi-heart me-2" />Donate Now</a>
                      </div>
                    </div>
                  </div>
                );
              })}
            </div>
          </div>
        </section>
      )}

      {!user && (
        <section className="py-5" style={{ background: "linear-gradient(135deg,var(--primary),var(--primary-lt))" }}>
          <div className="container text-center text-white">
            <h2 className="fw-bold mb-3">Ready to Join?</h2>
            <p className="opacity-75 mb-4">One-time registration fee: <strong>{fee}</strong> — then choose your dues plan</p>
            <Link href="/register" className="btn btn-warning btn-lg px-5 fw-bold"><i className="bi bi-person-plus me-2" />Register Now</Link>
          </div>
        </section>
      )}

      {popup && <WelcomePopup storageKey={popup.key} title={popup.title} content={popup.content} />}
    </>
  );
}

function Feature({ bg, icon, color, title, text, children }: { bg: string; icon: string; color: string; title: string; text?: string; children?: React.ReactNode }) {
  return (
    <div className="col-12 col-md-4">
      <div className="feature-card h-100">
        <div className="icon-wrap" style={{ background: bg }}>
          <i className={`bi ${icon}`} style={{ color }} />
        </div>
        <h5 className="fw-bold">{title}</h5>
        <p className="text-muted small">{text ?? children}</p>
      </div>
    </div>
  );
}
