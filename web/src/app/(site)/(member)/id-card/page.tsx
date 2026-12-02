import Link from "next/link";
import { redirect } from "next/navigation";
import QRCode from "qrcode";
import { sql } from "drizzle-orm";
import { getDb } from "@/db";
import { requireUser } from "@/lib/auth";
import { getMembership } from "@/lib/membership";
import { appUrl, getSettings } from "@/lib/settings";
import { avatarUrl, uploadUrl } from "@/lib/uploads";
import { fmtMonthYear } from "@/lib/format";
import { PrintButton } from "@/components/PrintButton";
import { IdCardScaler } from "./IdCardScaler";

export const metadata = { title: "My ID Card" };

/** Printable 85.6 × 54 mm membership card, front and back (port of pages/id_card.php; same CSS). */
export default async function IdCardPage() {
  const user = await requireUser();
  const membership = await getMembership(user.id);
  if (!membership || membership.status !== "active") redirect("/dashboard?idcard=inactive");

  const s = await getSettings();
  const siteName = s.site_name || "TUNEDIK Alumni";
  const orgName = siteName.trim().split(/\s+/).slice(0, 2).join(" ").toUpperCase();
  const logo = uploadUrl("logo", s.logo);
  const presidentSig = uploadUrl("signatures", s.president_signature);
  const memberSig = uploadUrl("member_signatures", user.signatureFile);
  const qr = await QRCode.toDataURL(`${appUrl()}/member-profile?mid=${encodeURIComponent(membership.membershipId)}`, { width: 120, margin: 1, errorCorrectionLevel: "M" });

  // Elected executive position, if this member won a finished election.
  const db = await getDb();
  const exco = await db.execute<{ title: string }>(sql`
    SELECT ep.title FROM election_applications ea
    JOIN election_positions ep ON ep.id = ea.position_id
    WHERE ea.user_id = ${user.id} AND ea.status = 'approved' AND ep.voting_end < now()
      AND ea.id = (SELECT ev.application_id FROM election_votes ev WHERE ev.position_id = ep.id
                   GROUP BY ev.application_id ORDER BY count(*) DESC LIMIT 1)
    LIMIT 1`);
  const excoRows = (Array.isArray(exco) ? exco : (exco as { rows: { title: string }[] }).rows) as { title: string }[];
  const excoTitle = excoRows[0]?.title ?? null;

  return (
    <section className="py-4 bg-light">
      <link rel="stylesheet" href="/id-card.css" precedence="default" />
      <div className="container">
        <div className="text-center mb-5">
          <h4 className="fw-bold"><i className="bi bi-person-badge-fill me-2" />My Membership ID Card</h4>
          <p className="text-muted small mb-0">
            85.6 × 54 mm (ISO/IEC 7810) &nbsp;&middot;&nbsp; Print: <strong>Portrait · Scale 100% · Margins Default</strong>
          </p>
        </div>

        <IdCardScaler>
          <div className="card-wrap">
            <p className="card-label no-print">FRONT</p>
            <div className="id-card" id="card-front">
              <div className="ic-left">
                <div className="ic-left-head">
                  {logo ? (
                    <div className="ic-ll-wrap">
                      {/* eslint-disable-next-line @next/next/no-img-element */}
                      <img src={logo} alt="" className="ic-ll" />
                    </div>
                  ) : (
                    <i className="bi bi-mortarboard-fill ic-ll-icon" />
                  )}
                  <div className="ic-left-org"><span className="ic-left-name">{orgName}</span></div>
                </div>
                <div className="ic-cutout" />
                <div className="ic-left-foot">
                  <div className="ic-valid-val">{fmtMonthYear(membership.membershipStartDate)} – {fmtMonthYear(membership.membershipExpiryDate)}</div>
                  <div className="ic-valid-lbl">Valid Period</div>
                </div>
              </div>
              <div className="ic-photo-wrap">
                {/* eslint-disable-next-line @next/next/no-img-element */}
                <img src={avatarUrl(user)} alt="Photo" className="ic-photo" />
              </div>
              <div className="ic-right">
                <div className="ic-card-badge">MEMBERSHIP CARD</div>
                <div className="ic-member-name">
                  {user.firstName.toUpperCase()}
                  <br />
                  {user.lastName.toUpperCase()}
                </div>
                {excoTitle ? (
                  <div className="ic-role ic-role-exco">★ {excoTitle}</div>
                ) : (
                  user.currentJobRole && <div className="ic-role">{user.currentJobRole}</div>
                )}
                <div className="ic-divider" />
                <div className="ic-rows">
                  <Row label="ID Card" value={membership.membershipId} id />
                  {user.email && <Row label="Email" value={user.email} />}
                  {user.department && <Row label="Dept" value={user.department} />}
                  {user.phone ? <Row label="Phone" value={user.phone} /> : user.graduationYear ? <Row label="Class" value={String(user.graduationYear)} /> : null}
                </div>
                <div className="ic-sig-row">
                  <div className="ic-sig-block">
                    {memberSig ? (
                      // eslint-disable-next-line @next/next/no-img-element
                      <img src={memberSig} alt="Sig" className="ic-sig-img" />
                    ) : (
                      <div className="ic-sig-blank" />
                    )}
                    <span className="ic-sig-lbl">Member&apos;s Signature</span>
                  </div>
                </div>
              </div>
            </div>
          </div>

          <div className="card-wrap">
            <p className="card-label no-print">BACK</p>
            <div className="id-card" id="card-back">
              <div className="ic-right-panel">
                <div className="ic-rp-head"><div className="ic-rp-year">ISSUED {new Date().getFullYear()}</div></div>
                <div className="ic-rp-qr" id="back-qr">
                  {/* eslint-disable-next-line @next/next/no-img-element */}
                  <img src={qr} alt="Verification QR code" style={{ width: 60, height: 60, display: "block" }} />
                </div>
                <div className="ic-rp-foot"><span className="ic-rp-verify">Scan to Verify</span></div>
              </div>
              <div className="ic-back-left">
                <div className="ic-bl-head">
                  {logo ? (
                    // eslint-disable-next-line @next/next/no-img-element
                    <img src={logo} alt="" className="ic-bl-logo" />
                  ) : (
                    <i className="bi bi-mortarboard-fill" style={{ fontSize: 20, color: "var(--ic-blue)" }} />
                  )}
                  <div className="ic-bl-orgname">{orgName}</div>
                </div>
                <div className="ic-bl-body" style={{ whiteSpace: "pre-line" }}>
                  {s.id_card_back_content || `This card is the property of ${siteName}. If found, please return to the association. Unauthorised use is prohibited.`}
                </div>
                <div className="ic-bl-sig">
                  {presidentSig ? (
                    // eslint-disable-next-line @next/next/no-img-element
                    <img src={presidentSig} alt="" className="ic-bl-sigimg" />
                  ) : (
                    <div className="ic-bl-sigline" />
                  )}
                  <span className="ic-bl-siglbl">President&apos;s Signature</span>
                </div>
              </div>
            </div>
          </div>
        </IdCardScaler>

        <div className="d-flex gap-2 justify-content-center mt-5 flex-wrap px-2 no-print">
          <PrintButton className="btn btn-primary px-5" icon="bi-printer" label="Print / Save as PDF" />
          {!user.signatureFile && (
            <Link href="/profile#signature" className="btn btn-outline-success"><i className="bi bi-pen me-2" />Upload My Signature</Link>
          )}
          <Link href="/dashboard" className="btn btn-outline-secondary"><i className="bi bi-arrow-left me-2" />Dashboard</Link>
        </div>
      </div>
    </section>
  );
}

function Row({ label, value, id }: { label: string; value: string; id?: boolean }) {
  return (
    <div className="ic-row">
      <span className="ic-rl">{label}</span>
      <span className="ic-rs">:</span>
      <span className={`ic-rv${id ? " ic-rv-id" : ""}`}>{value}</span>
    </div>
  );
}
