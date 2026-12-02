import { requireRole } from "@/lib/auth";
import { PanelShell } from "@/components/PanelShell";
import type { PanelNavItem } from "@/components/PanelNav";

const ITEMS: PanelNavItem[] = [
  { href: "/financial", label: "Dashboard", icon: "bi-speedometer2", exact: true },
  { href: "/financial/payments", label: "Payments", icon: "bi-cash-stack" },
  { href: "/financial/clear-payment", label: "Clear Payment", icon: "bi-shield-check" },
  { href: "/financial/report", label: "Reports", icon: "bi-bar-chart-fill" },
  { href: "/dashboard", label: "My Account", icon: "bi-person-circle" },
];

export default async function FinancialLayout({ children }: { children: React.ReactNode }) {
  const user = await requireRole("financial_secretary", "admin");
  return (
    <PanelShell user={user} badge="FINANCE" home="/financial" items={ITEMS}>
      {children}
    </PanelShell>
  );
}
