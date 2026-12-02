import { requireRole } from "@/lib/auth";
import { PanelShell } from "@/components/PanelShell";
import type { PanelNavItem } from "@/components/PanelNav";

const ITEMS: PanelNavItem[] = [
  { href: "/admin", label: "Dashboard", icon: "bi-speedometer2", exact: true },
  { href: "/admin/users", label: "Users", icon: "bi-people-fill" },
  { href: "/admin/bulk-upload", label: "Bulk Upload", icon: "bi-file-earmark-spreadsheet" },
  { href: "/admin/payments", label: "Payments", icon: "bi-cash-stack" },
  { href: "/admin/donations", label: "Donations", icon: "bi-heart-fill", soon: true },
  { href: "/admin/committees", label: "Committees", icon: "bi-people-fill", soon: true },
  { href: "/admin/announcements", label: "Announcements", icon: "bi-megaphone-fill", soon: true },
  { href: "/admin/broadcast", label: "Broadcast", icon: "bi-broadcast" },
  { href: "/admin/bulk-email", label: "Bulk Email", icon: "bi-envelope-fill" },
  { href: "/admin/events", label: "Events", icon: "bi-calendar-event-fill", soon: true },
  { href: "/admin/forum", label: "Forum", icon: "bi-chat-dots-fill", soon: true },
  { href: "/admin/memberships", label: "Memberships", icon: "bi-award-fill" },
  { href: "/admin/loans", label: "Loans", icon: "bi-bank", soon: true },
  { href: "/admin/clear-payment", label: "Clear Payment", icon: "bi-shield-check" },
  { href: "/admin/reports", label: "Reports", icon: "bi-file-earmark-bar-graph-fill" },
  { href: "/admin/audit-log", label: "Audit Log", icon: "bi-journal-text" },
  { href: "/nec", label: "Elections (NEC)", icon: "bi-ballot-fill", soon: true },
  { href: "/admin/settings", label: "Settings", icon: "bi-gear-fill" },
  { href: "/dashboard", label: "My Account", icon: "bi-person-circle" },
];

export default async function AdminLayout({ children }: { children: React.ReactNode }) {
  const user = await requireRole("admin");
  return (
    <PanelShell user={user} badge="ADMIN" home="/admin" items={ITEMS}>
      {children}
    </PanelShell>
  );
}
