import { requireRole } from "@/lib/auth";
import { PanelShell } from "@/components/PanelShell";
import type { PanelNavItem } from "@/components/PanelNav";

export default async function NecLayout({ children }: { children: React.ReactNode }) {
  const user = await requireRole("nec_member", "admin");
  const items: PanelNavItem[] = [
    { href: "/nec", label: "Dashboard", icon: "bi-speedometer2", exact: true },
    { href: "/nec/positions", label: "Positions", icon: "bi-list-columns-reverse" },
    { href: "/nec/applications", label: "Applications", icon: "bi-person-check-fill" },
    { href: "/nec/results", label: "Results", icon: "bi-bar-chart-fill" },
    ...(user.role === "admin" ? [{ href: "/admin", label: "Admin Panel", icon: "bi-shield-fill-check" }] : []),
    { href: "/dashboard", label: "My Account", icon: "bi-person-circle" },
  ];
  return (
    <PanelShell user={user} badge="NEC" home="/nec" items={items}>
      {children}
    </PanelShell>
  );
}
