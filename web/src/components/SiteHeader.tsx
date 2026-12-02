import Link from "next/link";
import { and, count, desc, eq } from "drizzle-orm";
import { getDb, schema } from "@/db";
import { getCurrentUser, ROLE_LABELS } from "@/lib/auth";
import { getSetting } from "@/lib/settings";
import { avatarUrl, uploadUrl } from "@/lib/uploads";
import { markNotificationsRead } from "@/app/(site)/(member)/actions";
import { NavToggler } from "./NavToggler";

const NOTIF_ICONS: Record<string, string> = {
  info: "bi-info-circle text-primary",
  success: "bi-check-circle text-success",
  warning: "bi-exclamation-triangle text-warning",
  danger: "bi-x-circle text-danger",
};

function fmtShort(d: Date) {
  return d.toLocaleString("en-GB", { day: "2-digit", month: "short", hour: "2-digit", minute: "2-digit", timeZone: "Africa/Lagos" });
}

export async function SiteHeader() {
  const [siteName, logo, user] = await Promise.all([
    getSetting("site_name", "TUNEDIK Alumni"),
    getSetting("logo"),
    getCurrentUser(),
  ]);
  const logoSrc = uploadUrl("logo", logo);
  const shortName = siteName.trim().split(" ").filter(Boolean).slice(0, 2).join(" ");

  let unread = 0;
  let notifs: (typeof schema.notifications.$inferSelect)[] = [];
  if (user) {
    const db = await getDb();
    const [[c], list] = await Promise.all([
      db
        .select({ n: count() })
        .from(schema.notifications)
        .where(and(eq(schema.notifications.userId, user.id), eq(schema.notifications.isRead, false))),
      db
        .select()
        .from(schema.notifications)
        .where(eq(schema.notifications.userId, user.id))
        .orderBy(desc(schema.notifications.createdAt))
        .limit(8),
    ]);
    unread = c?.n ?? 0;
    notifs = list;
  }

  const panel =
    user?.role === "admin"
      ? { href: "/admin", label: "Admin Panel", icon: "bi-shield-fill-check", sub: "Manage the platform" }
      : user?.role === "financial_secretary"
        ? { href: "/financial", label: "Finance Panel", navLabel: "Finance", icon: "bi-cash-coin", sub: "Manage payments" }
        : user?.role === "nec_member"
          ? { href: "/nec", label: "NEC Panel", icon: "bi-award-fill", sub: "Executive dashboard" }
          : null;

  return (
    <>
      <nav className="navbar navbar-expand-lg navbar-dark bg-primary-custom shadow-sm sticky-top">
        <div className="container">
          <Link className="navbar-brand fw-bold d-flex align-items-center gap-2" href="/">
            {logoSrc ? (
              // eslint-disable-next-line @next/next/no-img-element
              <img src={logoSrc} alt="Logo" height={36} />
            ) : (
              <i className="bi bi-mortarboard-fill fs-4" />
            )}
            <span className="d-none d-md-inline">{siteName}</span>
            <span className="d-md-none text-truncate" style={{ maxWidth: "55vw" }}>{shortName}</span>
          </Link>

          {/* Right-hand group: the bell stays visible on phones, next to the single menu button */}
          <div className="d-flex align-items-center gap-1 ms-auto order-lg-2 ms-lg-2">
            {user && (
              <div className="dropdown">
                <a className="nav-link position-relative text-white px-2" href="#" data-bs-toggle="dropdown" id="notifBell" aria-label="Notifications">
                  <i className="bi bi-bell-fill" />
                  {unread > 0 && (
                    <span className="position-absolute top-0 start-100 translate-middle badge rounded-pill bg-danger" style={{ fontSize: ".6rem" }}>
                      {unread > 9 ? "9+" : unread}
                    </span>
                  )}
                </a>
                <ul className="dropdown-menu dropdown-menu-end" style={{ minWidth: 300, maxWidth: "92vw", maxHeight: 400, overflowY: "auto" }}>
                  <li className="px-3 py-2 d-flex justify-content-between align-items-center border-bottom">
                    <span className="fw-semibold small">Notifications</span>
                    {unread > 0 && (
                      <form action={markNotificationsRead}>
                        <button type="submit" className="btn btn-link btn-sm p-0 small text-primary text-decoration-none">Mark all read</button>
                      </form>
                    )}
                  </li>
                  {notifs.length === 0 ? (
                    <li className="px-3 py-4 text-center text-muted small">
                      <i className="bi bi-bell-slash d-block fs-3 mb-2" />
                      No notifications
                    </li>
                  ) : (
                    notifs.map((n) => (
                      <li key={n.id}>
                        <a href={n.link || "#"} className={`dropdown-item py-2 ${n.isRead ? "" : "bg-light"}`} style={{ whiteSpace: "normal" }}>
                          <div className="d-flex gap-2 align-items-start">
                            <i className={`bi ${NOTIF_ICONS[n.type] ?? "bi-bell text-secondary"} mt-1 flex-shrink-0`} />
                            <div>
                              <div className="small fw-semibold">{n.title}</div>
                              {n.message && <div className="text-muted" style={{ fontSize: ".75rem" }}>{n.message.slice(0, 80)}</div>}
                              <div className="text-muted" style={{ fontSize: ".7rem" }}>{fmtShort(n.createdAt)}</div>
                            </div>
                          </div>
                        </a>
                      </li>
                    ))
                  )}
                </ul>
              </div>
            )}
            <NavToggler />
          </div>

          <div className="collapse navbar-collapse order-lg-1" id="mainNav">
            <ul className="navbar-nav ms-auto align-items-lg-center gap-lg-1">
              <li className="nav-item">
                <Link className="nav-link" href="/">Home</Link>
              </li>
              {user ? (
                <>
                  <li className="nav-item">
                    <Link className="nav-link" href="/dashboard">Dashboard</Link>
                  </li>
                  {panel && (
                    <li className="nav-item">
                      <Link className="nav-link" href={panel.href}>{panel.navLabel ?? panel.label}</Link>
                    </li>
                  )}
                  <li className="nav-item">
                    <a className="nav-link d-flex align-items-center gap-2" href="#" data-bs-toggle="offcanvas" data-bs-target="#userSidebar">
                      {/* eslint-disable-next-line @next/next/no-img-element */}
                      <img
                        src={avatarUrl(user)}
                        alt=""
                        style={{ width: 28, height: 28, objectFit: "cover", borderRadius: "50%", border: "2px solid rgba(255,255,255,.5)" }}
                      />
                      <span className="d-none d-lg-inline">{user.firstName}</span>
                    </a>
                  </li>
                </>
              ) : (
                <>
                  <li className="nav-item">
                    <Link className="nav-link" href="/login">Login</Link>
                  </li>
                  <li className="nav-item">
                    <Link className="btn btn-warning btn-sm ms-lg-2 fw-semibold" href="/register">Register</Link>
                  </li>
                </>
              )}
            </ul>
          </div>
        </div>
      </nav>

      {user && (
        <div className="offcanvas offcanvas-end" id="userSidebar" tabIndex={-1} style={{ maxWidth: 300 }}>
          <div className="offcanvas-header text-white" style={{ background: "linear-gradient(135deg,#0d3b6e,#1a5e9e)" }}>
            <div className="d-flex align-items-center gap-3 w-100">
              {/* eslint-disable-next-line @next/next/no-img-element */}
              <img
                src={avatarUrl(user)}
                alt="Avatar"
                style={{ width: 52, height: 52, objectFit: "cover", borderRadius: "50%", border: "3px solid rgba(255,255,255,.4)" }}
              />
              <div className="flex-grow-1 overflow-hidden">
                <div className="fw-bold text-truncate">{user.firstName}</div>
                <div style={{ fontSize: ".75rem", opacity: 0.8 }}>{user.email ?? ""}</div>
                <span className="badge mt-1" style={{ background: "rgba(255,255,255,.25)", fontSize: ".7rem" }}>
                  {ROLE_LABELS[user.role]}
                </span>
              </div>
            </div>
            <button type="button" className="btn-close btn-close-white ms-2" data-bs-dismiss="offcanvas" />
          </div>
          <div className="offcanvas-body p-0 d-flex flex-column">
            <nav className="list-group list-group-flush">
              <SidebarLink href="/dashboard" icon="bi-speedometer2 text-primary" title="Dashboard" sub="Your overview" />
              <SidebarLink href="/profile" icon="bi-person-fill text-success" title="My Profile" sub="Edit your details" />
              <SidebarLink href="/id-card" icon="bi-person-badge-fill text-info" title="My ID Card" sub="Print or download" />
              <SidebarLink href="/directory" icon="bi-people-fill text-secondary" title="Member Directory" sub="Find fellow alumni" />
              {panel && <SidebarLink href={panel.href} icon={`${panel.icon} text-warning`} title={panel.label} sub={panel.sub} />}
            </nav>
            <div className="px-4 py-3 border-top mt-auto">
              <a href="/logout" className="btn btn-outline-danger w-100 d-flex align-items-center justify-content-center gap-2">
                <i className="bi bi-box-arrow-right" /> Sign Out
              </a>
            </div>
          </div>
        </div>
      )}
    </>
  );
}

function SidebarLink({ href, icon, title, sub }: { href: string; icon: string; title: string; sub: string }) {
  return (
    <Link href={href} className="list-group-item list-group-item-action d-flex align-items-center gap-3 px-4 py-3">
      <i className={`bi ${icon} fs-5`} />
      <div>
        <div className="fw-semibold small">{title}</div>
        <div className="text-muted" style={{ fontSize: ".75rem" }}>{sub}</div>
      </div>
    </Link>
  );
}
