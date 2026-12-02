import { requireUser, ROLE_LABELS } from "@/lib/auth";
import { Flash } from "@/components/Flash";

export const metadata = { title: "Dashboard" };

// Phase 1 placeholder: proves login, roles and the layout work. The full dashboard is phase 2.
export default async function DashboardPage({ searchParams }: { searchParams: Promise<{ denied?: string }> }) {
  const user = await requireUser();
  const { denied } = await searchParams;
  return (
    <div className="container py-5">
      <Flash />
      {denied && <div className="alert alert-danger">You do not have permission to access that page.</div>}
      <div className="card shadow-sm p-4">
        <h2 className="fw-bold mb-1">Welcome, {user.firstName}</h2>
        <p className="text-muted mb-3">
          Signed in as <strong>{user.email ?? user.phone}</strong> · {ROLE_LABELS[user.role]}
        </p>
        <div className="alert alert-info mb-0">
          <i className="bi bi-tools me-2" />
          This is the new site preview (phase 1). Your membership, payments and profile pages arrive in phase 2.
        </div>
      </div>
    </div>
  );
}
