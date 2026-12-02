import { requireRole } from "@/lib/auth";

export const metadata = { title: "Finance Panel" };

// Phase 1 placeholder: only the right roles get past requireRole(). Built out in phase 3.
export default async function Page() {
  const user = await requireRole("financial_secretary", "admin");
  return (
    <div className="container py-5">
      <div className="card shadow-sm p-4">
        <h2 className="fw-bold">Finance Panel</h2>
        <p className="text-muted mb-0">Hello {user.firstName}. This panel is rebuilt in phase 3 of the Vercel move.</p>
      </div>
    </div>
  );
}
