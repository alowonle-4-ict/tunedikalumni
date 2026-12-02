"use client";
import Link from "next/link";
import { usePathname } from "next/navigation";

export type PanelNavItem = { href: string; label: string; icon: string; soon?: boolean; exact?: boolean };

export function PanelNav({ items, variant }: { items: PanelNavItem[]; variant: "side" | "offcanvas" }) {
  const path = usePathname();
  const isActive = (it: PanelNavItem) => (it.exact ? path === it.href : path === it.href || path.startsWith(it.href + "/"));
  return (
    <ul className={`nav flex-column ${variant === "side" ? "py-1" : "py-2"}`}>
      {items.map((it) => {
        const active = isActive(it);
        const cls =
          variant === "side"
            ? `nav-link ${active ? "active" : ""}`
            : `nav-link text-white px-3 py-2 ${active ? "fw-bold bg-white bg-opacity-25 rounded mx-2" : ""}`;
        return (
          <li className="nav-item" key={it.href}>
            {it.soon ? (
              <span className={`${cls} opacity-50`} style={{ cursor: "default", fontSize: variant === "offcanvas" ? ".9rem" : undefined }} title="Coming in a later phase of the new site">
                <i className={`bi ${it.icon} ${variant === "offcanvas" ? "me-2" : ""}`} />
                {it.label} <small className="ms-1">(soon)</small>
              </span>
            ) : (
              <Link href={it.href} className={cls} style={variant === "offcanvas" ? { fontSize: ".9rem" } : undefined} data-bs-dismiss={variant === "offcanvas" ? "offcanvas" : undefined}>
                <i className={`bi ${it.icon} ${variant === "offcanvas" ? "me-2" : ""}`} />
                {it.label}
              </Link>
            )}
          </li>
        );
      })}
    </ul>
  );
}
