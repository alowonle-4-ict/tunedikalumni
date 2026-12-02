import { requireRole } from "@/lib/auth";

export const metadata = { title: "NEC Panel" };

// Phase 1 placeholder: only the right roles get past requireRole(). Built out in phase 5.
export default async function Page() {
  const user = await requireRole("nec_member", "admin");
  return (
    <div className="container py-5">
      <div className="card shadow-sm p-4">
        <h2 className="fw-bold">NEC Panel</h2>
        <p className="text-muted mb-0">Hello {user.firstName}. This panel is rebuilt in phase 5 of the Vercel move.</p>
      </div>
    </div>
  );
}
