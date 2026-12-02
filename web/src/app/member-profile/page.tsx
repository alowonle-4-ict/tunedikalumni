import { eq } from "drizzle-orm";
import { getDb, schema } from "@/db";
import { getSettings } from "@/lib/settings";
import { avatarUrl, uploadUrl } from "@/lib/uploads";
import { fmtMonthYear } from "@/lib/format";

export const metadata = { title: "Member Profile" };

/** Public "verified member" page opened by scanning the ID card QR code. No login needed; public-safe fields only. */
export default async function MemberProfilePage({ searchParams }: { searchParams: Promise<{ mid?: string }> }) {
  const mid = ((await searchParams).mid ?? "").trim();
  const db = await getDb();
  const [row] = mid
    ? await db
        .select({
          firstName: schema.users.firstName,
          lastName: schema.users.lastName,
          department: schema.users.department,
          currentJobRole: schema.users.currentJobRole,
          profilePicture: schema.users.profilePicture,
          membershipId: schema.memberships.membershipId,
          status: schema.memberships.status,
          start: schema.memberships.membershipStartDate,
          expiry: schema.memberships.membershipExpiryDate,
        })
        .from(schema.memberships)
        .innerJoin(schema.users, eq(schema.users.id, schema.memberships.userId))
        .where(eq(schema.memberships.membershipId, mid))
        .limit(1)
    : [];
  const s = await getSettings();
  const siteName = s.site_name || "TUNEDIK Alumni";
  const orgName = siteName.trim().split(/\s+/).slice(0, 2).join(" ").toUpperCase();
  const logo = uploadUrl("logo", s.logo);
  const found = row && row.status === "active";

  return (
    <div className="mp-root">
      <link rel="stylesheet" href="/member-profile.css" precedence="default" />
      <div style={{ background: "#1a3a5c", padding: "10px 20px" }} className="d-flex align-items-center gap-3">
        {logo ? (
          // eslint-disable-next-line @next/next/no-img-element
          <img src={logo} alt="Logo" style={{ height: 36, background: "#fff", borderRadius: 5, padding: "3px 6px", objectFit: "contain" }} />
        ) : (
          <i className="bi bi-mortarboard-fill text-white fs-4" />
        )}
        <span className="text-white fw-bold" style={{ fontSize: ".85rem", letterSpacing: ".06em" }}>{orgName}</span>
      </div>
      <div className="flex-grow-1 d-flex align-items-center justify-content-center py-5 px-3">
        {!found ? (
          <div className="text-center">
            <i className="bi bi-person-x-fill text-secondary" style={{ fontSize: "4rem" }} />
            <h5 className="mt-3 fw-bold text-secondary">Member Not Found</h5>
            <p className="text-muted small">This QR code is invalid or the membership is no longer active.</p>
          </div>
        ) : (
          <div className="profile-card">
            <div className="card border-0 shadow-sm rounded-4 overflow-hidden">
              <div style={{ background: "linear-gradient(135deg,#1a3a5c,#0d2237)", height: 70 }} />
              <div className="px-4" style={{ marginTop: -55 }}>
                {/* eslint-disable-next-line @next/next/no-img-element */}
                <img src={avatarUrl(row, "1a3a5c")} alt={`${row.firstName} ${row.lastName}`} className="avatar-ring" />
              </div>
              <div className="px-4 pb-4 pt-2">
                <div className="d-flex align-items-center gap-2 flex-wrap">
                  <h5 className="fw-bold mb-0" style={{ color: "#1a1a2e" }}>{row.firstName} {row.lastName}</h5>
                  <span className="badge-active">Active Member</span>
                </div>
                {row.currentJobRole && (
                  <p className="text-muted small mb-0 mt-1"><i className="bi bi-briefcase-fill me-1" style={{ color: "#1a3a5c" }} />{row.currentJobRole}</p>
                )}
                <hr className="my-3" />
                <Info icon="bi-credit-card-fill" label="Membership ID" value={row.membershipId} mono />
                {row.department && <Info icon="bi-building-fill" label="Department" value={row.department} />}
                {row.currentJobRole && <Info icon="bi-briefcase-fill" label="Job Role" value={row.currentJobRole} />}
                <Info icon="bi-calendar-check-fill" label="Valid Period" value={`${fmtMonthYear(row.start)} – ${fmtMonthYear(row.expiry)}`} />
                <div className="text-center mt-4">
                  <span className="verify-pill"><i className="bi bi-patch-check-fill me-1" />VERIFIED MEMBER</span>
                  <p className="text-muted mt-2 mb-0" style={{ fontSize: ".65rem" }}>This profile is auto-generated from the {siteName} database.</p>
                </div>
              </div>
            </div>
          </div>
        )}
      </div>
    </div>
  );
}

function Info({ icon, label, value, mono }: { icon: string; label: string; value: string; mono?: boolean }) {
  return (
    <div className="info-row">
      <div className="info-icon"><i className={`bi ${icon}`} /></div>
      <div>
        <div className="info-label">{label}</div>
        <div className="info-value" style={mono ? { fontFamily: "'Courier New',monospace" } : undefined}>{value}</div>
      </div>
    </div>
  );
}
