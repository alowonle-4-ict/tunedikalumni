import Link from "next/link";
import type { User } from "@/db/schema";
import { getSettings } from "@/lib/settings";
import { uploadUrl } from "@/lib/uploads";
import { PanelNav, type PanelNavItem } from "./PanelNav";

/**
 * Staff panel frame (port of admin/includes/admin_header.php + footer, also used for
 * the finance panel): top bar with role badge, sidebar on desktop, off-canvas on phones.
 */
export async function PanelShell({
  user,
  badge,
  home,
  items,
  children,
}: {
  user: User;
  badge: string;
  home: string;
  items: PanelNavItem[];
  children: React.ReactNode;
}) {
  const s = await getSettings();
  const siteName = s.site_name || "TUNEDIK Alumni";
  const logo = uploadUrl("logo", s.logo);
  const wa = s.whatsapp_number;
  return (
    <>
      <nav className="navbar navbar-dark bg-primary-custom py-2 sticky-top">
        <div className="container-fluid">
          <Link className="navbar-brand fw-bold d-flex align-items-center gap-2" href={home}>
            {logo ? (
              // eslint-disable-next-line @next/next/no-img-element
              <img src={logo} alt="Logo" height={28} />
            ) : (
              <i className="bi bi-mortarboard-fill" />
            )}
            <span className="d-none d-md-inline">{siteName}</span>
            <span className="badge bg-warning text-dark ms-1 small">{badge}</span>
          </Link>
          <div className="d-flex align-items-center gap-2">
            <span className="text-white-50 small d-none d-md-inline">
              <i className="bi bi-person me-1" />
              {user.firstName}
            </span>
            <Link href="/dashboard" className="btn btn-sm btn-outline-light d-none d-md-inline-flex align-items-center gap-1">
              <i className="bi bi-person-circle" />
              <span>My Account</span>
            </Link>
            <a href="/logout" className="btn btn-sm btn-outline-light d-none d-md-inline-flex align-items-center gap-1">
              <i className="bi bi-box-arrow-right" />
              <span>Logout</span>
            </a>
            <button className="btn btn-sm btn-outline-light d-md-none" type="button" data-bs-toggle="offcanvas" data-bs-target="#panelOffcanvas" aria-label="Open menu">
              <i className="bi bi-list fs-5" />
            </button>
          </div>
        </div>
      </nav>

      <div className="offcanvas offcanvas-start" tabIndex={-1} id="panelOffcanvas" style={{ width: 240, background: "var(--primary)" }}>
        <div className="offcanvas-header border-bottom border-white border-opacity-25 pb-3">
          <span className="fw-bold text-white">Navigation</span>
          <button type="button" className="btn-close btn-close-white" data-bs-dismiss="offcanvas" />
        </div>
        <div className="offcanvas-body p-0">
          <PanelNav items={items} variant="offcanvas" />
        </div>
      </div>

      <div className="admin-wrapper">
        <nav className="admin-sidebar d-none d-md-block">
          <div className="admin-sidebar-inner">
            <div className="sidebar-header">Navigation</div>
            <PanelNav items={items} variant="side" />
          </div>
        </nav>
        <div className="admin-main">
          {children}
          <footer className="mt-5 py-3 border-top d-flex flex-wrap align-items-center justify-content-between gap-2 px-2" style={{ background: "var(--gray-100)", fontSize: ".78rem", color: "#888" }}>
            <span>&copy; {new Date().getFullYear()} {siteName}. All rights reserved.</span>
            <span className="d-flex gap-3">
              <Link href="/dashboard" className="text-muted text-decoration-none"><i className="bi bi-person-circle me-1" />Member View</Link>
              <a href="/logout" className="text-muted text-decoration-none"><i className="bi bi-box-arrow-right me-1" />Logout</a>
            </span>
          </footer>
        </div>
      </div>

      {wa && (
        <a href={`https://wa.me/${wa.replace(/\D/g, "")}?text=Hello%2C%20admin%20assistance%20needed.`} className="wa-float" target="_blank" rel="noopener" title="Chat on WhatsApp">
          <i className="bi bi-whatsapp" />
          <span className="wa-tooltip">Chat on WhatsApp</span>
        </a>
      )}
    </>
  );
}
