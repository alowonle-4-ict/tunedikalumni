import { requireUser } from "@/lib/auth";
import { getMembership } from "@/lib/membership";
import { checkAndExpireMembership } from "@/lib/security";
import { avatarUrl } from "@/lib/uploads";
import { MemberNav, type NavItem } from "@/components/MemberNav";

/**
 * Member area shell: the dashboard's left sidebar (desktop) and off-canvas menu (mobile),
 * wrapped around every member page — replaces the PHP dashboard's AJAX page loader.
 */
export default async function MemberLayout({ children }: { children: React.ReactNode }) {
  const user = await requireUser();
  await checkAndExpireMembership(user.id);
  const membership = await getMembership(user.id);
  const active = membership?.status === "active";

  const items: NavItem[] = [
    { href: "/dashboard", label: "Dashboard", icon: "bi-speedometer2", bg: "#e8f0fe", fg: "#1a73e8" },
    { href: "/profile", label: "Profile", icon: "bi-person-fill", bg: "#e8f0fe", fg: "#1a73e8" },
    active
      ? { href: "/id-card", label: "ID Card", icon: "bi-person-badge-fill", bg: "#e6f4ea", fg: "#1e8e3e" }
      : { href: "/payment", label: "Pay Dues", icon: "bi-credit-card-fill", bg: "#fff3e0", fg: "#f57c00" },
    { href: "/announcements", label: "Notices", icon: "bi-megaphone-fill", bg: "#fff8e1", fg: "#f9a825", soon: true },
    { href: "/events", label: "Events", icon: "bi-calendar-event-fill", bg: "#fce4ec", fg: "#d81b60", soon: true },
    { href: "/elections", label: "Elections", icon: "bi-ballot-fill", bg: "#ede7f6", fg: "#6200ea", soon: true },
    { href: "/committees", label: "Committees", icon: "bi-people-fill", bg: "#e0f7fa", fg: "#00838f", soon: true },
    { href: "/directory", label: "Directory", icon: "bi-person-lines-fill", bg: "#e8f5e9", fg: "#2e7d32", dividerBefore: true },
    { href: "/forum", label: "Forum", icon: "bi-chat-dots-fill", bg: "#e3f2fd", fg: "#1565c0", soon: true },
    { href: "/donations", label: "Donate", icon: "bi-heart-fill", bg: "#fce4ec", fg: "#c62828", soon: true },
    { href: "/payments", label: "Receipts", icon: "bi-receipt-cutoff", bg: "#e8f5e9", fg: "#1b5e20" },
    ...(active ? [{ href: "/my-loans", label: "Loans", icon: "bi-bank", bg: "#e8eaf6", fg: "#3949ab", soon: true }] : []),
  ];

  const panel: NavItem | null =
    user.role === "admin"
      ? { href: "/admin", label: "Admin Panel", icon: "bi-shield-fill-check", bg: "#fff8e1", fg: "#f57c00" }
      : user.role === "financial_secretary"
        ? { href: "/financial", label: "Finance Panel", icon: "bi-cash-coin", bg: "#fff8e1", fg: "#f57c00" }
        : user.role === "nec_member"
          ? { href: "/nec", label: "NEC Panel", icon: "bi-award-fill", bg: "#fff8e1", fg: "#f57c00" }
          : null;
  const avatar = avatarUrl(user);
  return (
    <>
      <div className="offcanvas offcanvas-start d-md-none" tabIndex={-1} id="dashOffcanvas">
        <div className="offcanvas-header" style={{ background: "var(--primary,#1a73e8)", color: "#fff" }}>
          <div className="d-flex align-items-center gap-2">
            {/* eslint-disable-next-line @next/next/no-img-element */}
            <img src={avatar} style={{ width: 36, height: 36, objectFit: "cover", borderRadius: "50%", border: "2px solid rgba(255,255,255,.5)" }} alt="" />
            <div>
              <div className="fw-semibold small">{user.firstName}</div>
              {active && <div style={{ fontSize: ".68rem", opacity: 0.8 }}>Active Member</div>}
            </div>
          </div>
          <button type="button" className="btn-close btn-close-white" data-bs-dismiss="offcanvas" />
        </div>
        <div className="offcanvas-body p-0 overflow-y-auto d-flex flex-column">
          {/* Phones have a single menu button, so this menu also carries the site links. */}
          <MemberNav items={[{ href: "/", label: "Home", icon: "bi-house-fill", bg: "#eef2f7", fg: "#0d3b6e" }, ...items, ...(panel ? [{ ...panel, dividerBefore: true }] : [])]} variant="offcanvas" />
          <div className="px-3 py-3 border-top mt-auto">
            <a href="/logout" className="btn btn-outline-danger w-100 d-flex align-items-center justify-content-center gap-2">
              <i className="bi bi-box-arrow-right" /> Sign Out
            </a>
          </div>
        </div>
      </div>

      <div className="dash-layout">
        <aside className="dash-sidebar">
          <div className="px-3 pb-3 d-none d-md-block text-center">
            {/* eslint-disable-next-line @next/next/no-img-element */}
            <img src={avatar} alt="" style={{ width: 52, height: 52, objectFit: "cover", borderRadius: "50%", border: "2px solid var(--bs-primary)" }} />
            <div className="fw-semibold small mt-2 text-truncate">{user.firstName}</div>
            {user.matricNumber && (
              <div className="badge bg-secondary mt-1" style={{ fontSize: ".68rem" }}>
                <i className="bi bi-hash me-1" />
                {user.matricNumber}
              </div>
            )}
            {active && (
              <span className="badge bg-success-subtle text-success mt-1" style={{ fontSize: ".68rem" }}>
                Active Member
              </span>
            )}
          </div>
          <div className="dash-sidebar-divider d-none d-lg-block" />
          <MemberNav items={items} variant="side" />
        </aside>
        <div className="dash-content">{children}</div>
      </div>
    </>
  );
}
