"use client";
import Link from "next/link";
import { usePathname } from "next/navigation";

export type NavItem = { href: string; label: string; icon: string; bg: string; fg: string; soon?: boolean; badge?: number; dividerBefore?: boolean };

/** Dashboard sidebar links (desktop) and the same list in the mobile off-canvas menu. */
export function MemberNav({ items, variant }: { items: NavItem[]; variant: "side" | "offcanvas" }) {
  const path = usePathname();
  const linkCls = variant === "side" ? "dash-sidelink" : "dash-oc-link";
  const iconCls = variant === "side" ? "dash-sideicon" : "dash-oc-icon";
  const divCls = variant === "side" ? "dash-sidebar-divider" : "dash-oc-divider";
  return (
    <nav className={variant === "side" ? "dash-sidenav mt-2" : "dash-oc-nav mt-1"}>
      {items.map((it) => (
        <div key={it.href}>
          {it.dividerBefore && <div className={divCls} />}
          {it.soon ? (
            <span className={`${linkCls} opacity-50`} title="Coming in a later phase of the new site" style={{ cursor: "default" }}>
              <span className={iconCls} style={{ background: it.bg, color: it.fg }}>
                <i className={`bi ${it.icon}`} />
              </span>
              {it.label}
              <span className="badge bg-light text-muted border ms-auto" style={{ fontSize: ".6rem" }}>
                soon
              </span>
            </span>
          ) : (
            <Link
              href={it.href}
              className={`${linkCls} ${path === it.href || path.startsWith(it.href + "/") ? "active" : ""}`}
              data-bs-dismiss={variant === "offcanvas" ? "offcanvas" : undefined}
            >
              <span className={iconCls} style={{ background: it.bg, color: it.fg }}>
                <i className={`bi ${it.icon}`} />
              </span>
              {it.label}
              {!!it.badge && (
                <span className="badge bg-danger ms-auto" style={{ fontSize: ".6rem" }}>
                  {it.badge}
                </span>
              )}
            </Link>
          )}
        </div>
      ))}
    </nav>
  );
}
